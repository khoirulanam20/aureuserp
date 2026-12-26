<?php

namespace Webkul\Purchase\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Webkul\Account\Enums\TypeTaxUse;
use Webkul\Account\Models\Tax;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Models\Location;
use Webkul\Inventory\Models\Move;
use Webkul\Inventory\Models\Rule;
use Webkul\Inventory\Support\ProcurementRequest;
use Webkul\PluginManager\Package;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Enums\QtyReceivedMethod;
use Webkul\Purchase\Facades\PurchaseOrder as PurchaseOrderFacade;
use Webkul\Purchase\Models\Order;
use Webkul\Purchase\Models\OrderLine;
use Webkul\Purchase\Models\Product;
use Webkul\Purchase\Models\ProductSupplier;
use Webkul\Support\Models\Company;
use Webkul\Support\Models\UOM;

/**
 * Turns a procurement shortage into draft purchase orders addressed to the
 * product's default vendor, and builds the same defaults for the manual
 * "Create Purchase" link.
 */
class ProcurementPurchaser
{
    /**
     * Create (or extend) one draft purchase order per vendor for every procurement reaching a "Buy" rule.
     *
     * @param  Collection<int, array{0: ProcurementRequest, 1: Rule}>  $pairs
     */
    public function buy(Collection $pairs): void
    {
        $resolved = [];

        $errors = [];

        foreach ($pairs as [$request, $rule]) {
            $product = Product::query()->withTrashed()->find($request->product->id);

            $companyId = $rule->company_id ?? $request->company?->id ?? $request->effectiveCompany()?->id;

            $quantity = $request->uom->computeQuantity($request->quantity, $product->uom, roundingMethod: 'HALF-UP');

            $seller = $this->vendorFor($product, $quantity, $companyId);

            if (! $seller) {
                $errors[] = __('purchases::system.procurement.no-vendor', ['product' => $product->name]);

                continue;
            }

            $resolved[] = [$request, $rule, $product, $quantity, $seller, $companyId];
        }

        if ($errors !== []) {
            throw new \Exception(implode("\n", $errors));
        }

        foreach ($resolved as [$request, $rule, $product, $quantity, $seller, $companyId]) {
            $this->addToDraft($request, $rule, $product, $quantity, $seller, $companyId);
        }
    }

    /**
     * Default vendor of a product: the first price line, by sequence, that is valid today for the quantity.
     *
     * ponytail: min_qty is compared in the product UoM, not converted to the vendor UoM.
     */
    public function vendorFor(Product $product, float $quantity, ?int $companyId, ?Carbon $date = null): ?ProductSupplier
    {
        $date ??= today();

        return $product->sellers()
            ->where('min_qty', '<=', $quantity)
            ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $companyId))
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhereDate('starts_at', '<=', $date))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $date))
            ->orderBy('sort')
            ->orderBy('id')
            ->first();
    }

    /**
     * Form state for a new purchase order buying one product, as used by the "Create Purchase" link.
     *
     * @return array<string, mixed>
     */
    public function formDefaults(Product $product, float $quantity, ?string $origin = null): array
    {
        $companyId = current_company_id();

        $seller = $this->vendorFor($product, $quantity, $companyId);

        $arrival = $this->arrivalDate(null, $seller);

        $line = $this->lineData($product, $quantity, $seller, $companyId);

        return [
            'partner_id'  => $seller?->partner_id,
            'currency_id' => $line['currency_id'],
            'origin'      => $origin,
            'planned_at'  => $arrival,
            'ordered_at'  => $arrival->copy()->subDays($seller?->delay ?? 0),
            'products'    => [
                [
                    'product_id'      => $product->id,
                    'planned_at'      => $arrival,
                    'product_qty'     => $line['product_qty'],
                    'product_uom_qty' => $line['product_uom_qty'],
                    'uom_id'          => $line['uom_id'],
                    'price_unit'      => $line['price_unit'],
                    'discount'        => $line['discount'],
                    'taxes'           => $line['taxes'],
                    'price_subtotal'  => round($line['price_unit'] * $line['product_qty'], 4),
                ],
            ],
        ];
    }

    /**
     * Lines already buying the products for an origin (a manufacturing order name) whose goods are still to come.
     * Orders of every user count, so two people cannot buy the same shortage unnoticed.
     *
     * @param  array<int, int>  $productIds
     * @return Collection<int, OrderLine>
     */
    public function openLines(?string $origin, array $productIds, ?int $companyId): Collection
    {
        if (blank($origin) || $productIds === []) {
            return collect();
        }

        $orders = Order::query()
            ->withoutGlobalScopes()
            ->where('origin', $origin)
            ->where('company_id', $companyId)
            ->where('state', '!=', OrderState::CANCELED)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        if ($orders->isEmpty()) {
            return collect();
        }

        return OrderLine::query()
            ->withoutGlobalScopes()
            ->with(['uom', 'product.uom', 'inventoryMoves.destinationLocation'])
            ->whereIn('order_id', $orders->keys())
            ->whereIn('product_id', $productIds)
            ->orderBy('id')
            ->get()
            ->each(fn (OrderLine $line) => $line->setRelation('order', $orders->get($line->order_id)))
            ->filter(fn (OrderLine $line) => $this->openQuantity($line) > 0)
            ->values();
    }

    /**
     * Quantity of an order line still to come, in the product UoM. A cancelled receipt is not coming anymore.
     */
    public function openQuantity(OrderLine $line): float
    {
        $ordered = $line->uom->computeQuantity((float) $line->product_qty, $line->product->uom, roundingMethod: 'HALF-UP');

        $isConfirmed = in_array($line->order->state, [OrderState::PURCHASE, OrderState::DONE], true);

        if (! $isConfirmed || ! Package::isPluginInstalled('inventories') || $line->inventoryMoves->isEmpty()) {
            $received = $line->uom->computeQuantity((float) $line->qty_received, $line->product->uom, roundingMethod: 'HALF-UP');

            return max($ordered - $received, 0);
        }

        $incoming = $line->inventoryMoves
            ->reject(fn (Move $move) => $move->isPurchaseReturn())
            ->sum(fn (Move $move) => $this->incomingQuantity($move, $line->order->operationType?->warehouse?->lotStockLocation));

        return min((float) $incoming, $ordered);
    }

    /**
     * Quantity a receipt has not brought to stock yet, following the next steps of a multi-step receipt.
     */
    protected function incomingQuantity(Move $move, ?Location $stock): float
    {
        if ($move->state === MoveState::CANCELED) {
            return 0;
        }

        if ($move->state !== MoveState::DONE) {
            return (float) $move->product_qty;
        }

        if (! $stock || $move->destinationLocation->isDescendantOf($stock)) {
            return 0;
        }

        return (float) $move->moveDestinations->sum(fn (Move $next) => $this->incomingQuantity($next, $stock));
    }

    protected function addToDraft(ProcurementRequest $request, Rule $rule, Product $product, float $quantity, ProductSupplier $seller, ?int $companyId): void
    {
        $line = $this->lineData($product, $quantity, $seller, $companyId);

        $arrival = $this->arrivalDate($request->options->plannedDate(), $seller);

        $origin = filled($request->origin) && $request->origin !== '/' ? $request->origin : null;

        $order = $origin ? $this->findDraft($seller, $companyId, $line['currency_id'], $origin) : null;

        if ($order?->lines()->where('product_id', $product->id)->exists()) {
            return;
        }

        $order ??= Order::create([
            'state'             => OrderState::DRAFT,
            'partner_id'        => $seller->partner_id,
            'company_id'        => $companyId,
            'currency_id'       => $line['currency_id'],
            'origin'            => $origin,
            'user_id'           => Auth::id(),
            'operation_type_id' => $rule->operation_type_id,
            'ordered_at'        => $arrival->copy()->subDays($seller->delay ?? 0),
            'planned_at'        => $arrival,
        ]);

        $orderLine = $order->lines()->create([
            'name'                => $product->name,
            'state'               => $order->state,
            'qty_received_method' => Package::isPluginInstalled('inventories') ? QtyReceivedMethod::STOCK_MOVE : QtyReceivedMethod::MANUAL,
            'product_id'          => $product->id,
            'uom_id'              => $line['uom_id'],
            'product_qty'         => $line['product_qty'],
            'product_uom_qty'     => $line['product_uom_qty'],
            'price_unit'          => $line['price_unit'],
            'discount'            => $line['discount'],
            'planned_at'          => $arrival,
            'partner_id'          => $order->partner_id,
            'currency_id'         => $order->currency_id,
            'company_id'          => $order->company_id,
            'propagate_cancel'    => $rule->propagate_cancel,
            'final_location_id'   => $request->options->destinationLocation()?->id,
        ]);

        $orderLine->taxes()->sync($line['taxes']);

        $orderLine->moveDestinations()->syncWithoutDetaching($request->options->destinationMoves()->pluck('id')->all());

        if ($order->planned_at?->gt($arrival)) {
            $order->update(['planned_at' => $arrival]);
        }

        PurchaseOrderFacade::computePurchaseOrder($order->refresh());
    }

    protected function findDraft(ProductSupplier $seller, ?int $companyId, ?int $currencyId, string $origin): ?Order
    {
        return Order::query()
            ->where('state', OrderState::DRAFT)
            ->where('partner_id', $seller->partner_id)
            ->where('company_id', $companyId)
            ->where('currency_id', $currencyId)
            ->where('origin', $origin)
            ->first();
    }

    /**
     * Arrival date: the date the goods are needed, pushed back when the vendor lead time cannot be met.
     */
    protected function arrivalDate(?Carbon $needed, ?ProductSupplier $seller): Carbon
    {
        $earliest = now()->addDays($seller?->delay ?? 0);

        return $needed && $needed->gt($earliest) ? $needed->copy() : $earliest;
    }

    /**
     * Quantity, price and tax defaults of one order line, in the vendor price line's UoM and currency.
     * The quantity given is in the product UoM.
     *
     * @return array{uom_id: int, product_qty: float, product_uom_qty: float, price_unit: float, discount: float, taxes: array<int, int>, currency_id: ?int}
     */
    protected function lineData(Product $product, float $quantity, ?ProductSupplier $seller, ?int $companyId): array
    {
        $uom = UOM::query()->find($seller?->uom_id ?? $product->uom_po_id ?? $product->uom_id);

        return [
            'uom_id'          => $uom->id,
            'product_qty'     => $product->uom->computeQuantity($quantity, $uom, roundingMethod: 'HALF-UP'),
            'product_uom_qty' => $quantity,
            'price_unit'      => (float) ($seller?->price ?? ($product->cost ?: $product->price)),
            'discount'        => (float) ($seller?->discount ?? 0),
            'taxes'           => Tax::forProduct($product, TypeTaxUse::PURCHASE, $companyId),
            'currency_id'     => $seller?->currency_id ?? Company::query()->whereKey($companyId)->value('currency_id'),
        ];
    }
}
