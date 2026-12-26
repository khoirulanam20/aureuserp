<?php

namespace Webkul\Sale\Services;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Webkul\Account\Enums\MoveState;
use Webkul\Account\Enums\MoveType;
use Webkul\Account\Facades\Account as AccountFacade;
use Webkul\Account\Models\Move;
use Webkul\Inventory\Enums\LocationType;
use Webkul\Inventory\Enums\OperationState;
use Webkul\PluginManager\Package;
use Webkul\Sale\Enums\InvoiceStatus;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Events\OrderCanceled;
use Webkul\Sale\Events\OrderConfirmed;
use Webkul\Sale\Events\OrderDrafted;
use Webkul\Sale\Events\OrderLocked;
use Webkul\Sale\Events\OrderUnlocked;
use Webkul\Sale\Models\Order;
use Webkul\Sale\Models\OrderLine;
use Webkul\Sale\Settings\QuotationAndOrderSettings;

class OrderWorkflow
{
    public function __construct(protected QuotationAndOrderSettings $settings) {}

    public function sendByEmail(Order $record, array $data = []): array
    {
        $result = app(OrderMailer::class)->sendQuotation($record, $data);

        if (! empty($result['sent'])) {
            app(OrderCalculator::class)->recompute($record);
        }

        return $result;
    }

    public function toggleLock(Order $record): Order
    {
        $record->update(['locked' => ! $record->locked]);

        $record = app(OrderCalculator::class)->recompute($record);

        $record->locked
            ? OrderLocked::dispatch($record)
            : OrderUnlocked::dispatch($record);

        return $record;
    }

    public function confirm(Order $record): Order
    {
        $this->assertHasQuantities($record);

        if ($record->isAwaitingApproval()) {
            throw ValidationException::withMessages(['state' => __('support::approval.still-waiting')]);
        }

        if ($record->usesApprovalLevels()) {
            $record = app(OrderCalculator::class)->recompute($record);

            if ($record->submitForApproval()) {
                $record->update(['state' => OrderState::TO_APPROVE]);

                return app(OrderCalculator::class)->recompute($record);
            }
        } else {
            $record->clearApproval();
        }

        return $this->confirmApproved($record);
    }

    /**
     * Turns a quotation that needs no (more) approval into a sales order.
     */
    public function confirmApproved(Order $record): Order
    {
        $record->update([
            'state'          => OrderState::SALE,
            'invoice_status' => InvoiceStatus::TO_INVOICE,
        ]);

        app(ProcurementRequester::class)->requestForLines($record->lines);

        $record->update(['locked' => $this->settings->enable_lock_confirm_sales]);

        $record = app(OrderCalculator::class)->recompute($record);

        OrderConfirmed::dispatch($record);

        return $record;
    }

    /**
     * An order needs at least one product, and every product a quantity above zero: a negative one would move goods the wrong way.
     */
    protected function assertHasQuantities(Order $record): void
    {
        $lines = $record->lines()
            ->with('product')
            ->get()
            ->filter(fn (OrderLine $line) => ! $line->display_type && ! $line->is_downpayment);

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('sales::system.order.no-products')]);
        }

        $withoutQuantity = $lines->filter(fn (OrderLine $line) => (float) $line->product_qty <= 0);

        if ($withoutQuantity->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'lines' => __('sales::system.order.invalid-quantities', [
                'products' => $withoutQuantity
                    ->map(fn (OrderLine $line) => $line->product?->name ?? $line->name)
                    ->unique()
                    ->implode(', '),
            ]),
        ]);
    }

    public function backToQuotation(Order $record): Order
    {
        $record->update([
            'state'          => OrderState::DRAFT,
            'invoice_status' => InvoiceStatus::NO,
        ]);

        $record = app(OrderCalculator::class)->recompute($record);

        OrderDrafted::dispatch($record);

        return $record;
    }

    public function cancel(Order $record, array $data = []): Order
    {
        $this->assertCancelable($record);

        $record->clearApproval();

        $record->update([
            'state'          => OrderState::CANCEL,
            'invoice_status' => InvoiceStatus::NO,
        ]);

        $this->orderMoves($record)
            ->where('state', MoveState::DRAFT)
            ->each(fn (Move $move) => AccountFacade::cancelMove($move));

        if ($data !== []) {
            app(OrderMailer::class)->sendCancellation($record, $data);
        }

        $record = app(OrderCalculator::class)->recompute($record);

        app(ProcurementRequester::class)->cancelOperations($record);

        OrderCanceled::dispatch($record);

        return $record;
    }

    /**
     * Goods still with the customer or a posted invoice without a credit note would be left behind by a cancelled order.
     */
    protected function assertCancelable(Order $record): void
    {
        $messages = [];

        $deliveredLines = $record->lines()->with('product')->get()
            ->filter(fn (OrderLine $line) => ! $line->display_type && (float) $line->qty_delivered > 0);

        if ($deliveredLines->isNotEmpty()) {
            $deliveries = $this->deliveryNames($record);

            $messages[] = __('sales::system.order.cancel-delivered', [
                'documents' => ($deliveries->isNotEmpty() ? $deliveries : $deliveredLines->map(fn (OrderLine $line) => $line->product?->name ?? $line->name)->unique())->implode(', '),
            ]);
        }

        $invoices = $this->uncreditedInvoiceNames($record);

        if ($invoices->isNotEmpty()) {
            $messages[] = __('sales::system.order.cancel-invoiced', ['documents' => $invoices->implode(', ')]);
        }

        if ($messages !== []) {
            throw ValidationException::withMessages(['order' => implode(' ', $messages)]);
        }
    }

    protected function deliveryNames(Order $record): Collection
    {
        if (! Package::isPluginInstalled('inventories')) {
            return collect();
        }

        return $record->operations()
            ->withoutGlobalScopes()
            ->where('state', OperationState::DONE)
            ->whereHas('destinationLocation', fn ($query) => $query->where('type', LocationType::CUSTOMER))
            ->pluck('name');
    }

    protected function uncreditedInvoiceNames(Order $record): Collection
    {
        $invoices = $this->orderMoves($record)
            ->where('state', MoveState::POSTED)
            ->where('move_type', MoveType::OUT_INVOICE);

        $credited = Move::query()
            ->withoutGlobalScopes()
            ->whereIn('reversed_entry_id', $invoices->pluck('id'))
            ->where('state', MoveState::POSTED)
            ->get()
            ->groupBy('reversed_entry_id')
            ->map(fn (Collection $creditNotes) => $creditNotes->sum(fn (Move $creditNote) => abs((float) $creditNote->amount_total)));

        return $invoices
            ->filter(fn (Move $invoice) => round(abs((float) $invoice->amount_total) - ($credited[$invoice->id] ?? 0), 2) > 0
                || ! $credited->has($invoice->id))
            ->pluck('name')
            ->values();
    }

    /**
     * Read without ownership scopes: an invoice the user cannot open still stands in the way.
     */
    protected function orderMoves(Order $record): Collection
    {
        return $record->accountMoves()->withoutGlobalScopes()->get();
    }
}
