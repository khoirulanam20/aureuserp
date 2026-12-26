<?php

namespace Webkul\Manufacturing\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Inventory\Models\OperationType;
use Webkul\Manufacturing\Enums\BillOfMaterialConsumption;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Models\BillOfMaterial;
use Webkul\Manufacturing\Models\Move;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Models\Product;
use Webkul\Product\Enums\ProductType;
use Webkul\Sale\Models\Order as SaleOrder;
use Webkul\Support\Models\Scopes\CompanyScope;

class SaleOrderManufacturer
{
    /**
     * Create one draft manufacturing order per product of the sale order.
     *
     * Products that already have a non-cancelled manufacturing order for this
     * sale order are ignored; products without a bill of material are skipped.
     *
     * @return array{created: Collection<int, Order>, skipped: Collection<int, string>}
     */
    public function createFor(SaleOrder $saleOrder): array
    {
        $alreadyManufacturedProductIds = Order::query()
            ->where('sale_order_id', $saleOrder->id)
            ->where('state', '!=', ManufacturingOrderState::CANCEL)
            ->pluck('product_id');

        $quantitiesByProduct = $saleOrder->lines
            ->filter(fn ($line): bool => $line->product_id
                && ! $line->display_type
                && $line->product?->type === ProductType::GOODS
                && (float) $line->product_qty > 0
                && ! $alreadyManufacturedProductIds->contains($line->product_id))
            ->groupBy('product_id')
            ->map(fn (Collection $lines): float => (float) $lines->sum('product_qty'));

        $created = collect();

        $skipped = collect();

        DB::transaction(function () use ($saleOrder, $quantitiesByProduct, $created, $skipped): void {
            foreach ($quantitiesByProduct as $productId => $quantity) {
                $product = Product::query()->withTrashed()->find($productId);

                $billOfMaterialId = BillOfMaterial::defaultIdFor($product, $saleOrder->company_id);

                if (! $billOfMaterialId) {
                    $skipped->push($product->name);

                    continue;
                }

                $created->push($this->createOrder(
                    $saleOrder,
                    $product,
                    BillOfMaterial::query()->withTrashed()->find($billOfMaterialId),
                    $quantity,
                ));
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    protected function createOrder(SaleOrder $saleOrder, Product $product, BillOfMaterial $billOfMaterial, float $quantity): Order
    {
        $companyId = $billOfMaterial->company_id ?? $saleOrder->company_id;

        $operationTypeId = $billOfMaterial->operation_type_id ?? $saleOrder->warehouse?->manu_type_id;

        $operationType = $operationTypeId
            ? OperationType::withoutGlobalScope(CompanyScope::class)->withTrashed()->find($operationTypeId)
            : OperationType::query()->withTrashed()->where('type', 'manufacture')->where('company_id', $companyId)->first();

        return $this->createManufacturingOrder($product, $billOfMaterial, $quantity, $operationType, [
            'origin'        => $saleOrder->name,
            'sale_order_id' => $saleOrder->id,
            'company_id'    => $companyId,
        ]);
    }

    /**
     * Create a draft manufacturing order for the missing quantity of a component.
     */
    public function createForShortage(Move $move): Order
    {
        $parentOrder = $move->rawMaterialOrder;

        $product = Product::query()->withTrashed()->find($move->product_id);

        $billOfMaterial = BillOfMaterial::query()
            ->withTrashed()
            ->findOrFail(BillOfMaterial::defaultIdFor($product, $parentOrder->company_id));

        return DB::transaction(fn (): Order => $this->createManufacturingOrder(
            $product,
            $billOfMaterial,
            $move->uom->computeQuantity($move->shortageQuantity(), $product->uom, roundingMethod: 'HALF-UP'),
            $billOfMaterial->operationType ?? $parentOrder->operationType,
            [
                'origin'     => $parentOrder->name,
                'company_id' => $parentOrder->company_id,
            ],
        ));
    }

    /**
     * Create a draft manufacturing order with its finished move, component moves
     * and work orders taken from the bill of material.
     *
     * The finished move is chained to the given destination moves, so a delivery
     * waiting for this production becomes available once the order is done.
     *
     * @param  array<string, mixed>  $attributes
     * @param  Collection<int, \Webkul\Inventory\Models\Move>|null  $destinationMoves
     */
    public function createManufacturingOrder(
        Product $product,
        BillOfMaterial $billOfMaterial,
        float $quantity,
        ?OperationType $operationType,
        array $attributes = [],
        ?Collection $destinationMoves = null,
    ): Order {
        $order = Order::create([
            'state'                   => ManufacturingOrderState::DRAFT,
            'consumption'             => $billOfMaterial->consumption ?? BillOfMaterialConsumption::FLEXIBLE,
            'product_id'              => $product->id,
            'uom_id'                  => $product->uom_id,
            'bill_of_material_id'     => $billOfMaterial->id,
            'quantity'                => $quantity,
            'quantity_producing'      => 0,
            'operation_type_id'       => $operationType?->id,
            'source_location_id'      => $operationType?->source_location_id,
            'destination_location_id' => $operationType?->destination_location_id,
            'company_id'              => $billOfMaterial->company_id,
            ...$attributes,
        ]);

        $order->refresh()->computeFinishedMoves();

        if ($destinationMoves?->isNotEmpty()) {
            $destinationMoveIds = $destinationMoves->pluck('id')->all();

            Move::query()->whereIn('id', $destinationMoveIds)->update(['created_order_id' => $order->id]);

            $order->finishedMoves()
                ->where('product_id', $product->id)
                ->first()
                ?->moveDestinations()
                ->syncWithoutDetaching($destinationMoveIds);
        }

        foreach ($order->getMovesRawValues() as $values) {
            Move::create($values);
        }

        foreach ($billOfMaterial->operations()->orderBy('sort')->get() as $operation) {
            $order->workOrders()->create([
                'operation_id'       => $operation->id,
                'name'               => $operation->name,
                'work_center_id'     => $operation->work_center_id,
                'product_id'         => $product->id,
                'uom_id'             => $product->uom_id,
                'expected_duration'  => $operation->getExpectedDuration($product, $quantity),
                'duration'           => 0,
            ]);
        }

        return $order->refresh();
    }
}
