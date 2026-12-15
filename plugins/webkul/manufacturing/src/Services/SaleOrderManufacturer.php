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

        $order = Order::create([
            'state'                   => ManufacturingOrderState::DRAFT,
            'consumption'             => $billOfMaterial->consumption ?? BillOfMaterialConsumption::FLEXIBLE,
            'origin'                  => $saleOrder->name,
            'sale_order_id'           => $saleOrder->id,
            'product_id'              => $product->id,
            'uom_id'                  => $product->uom_id,
            'bill_of_material_id'     => $billOfMaterial->id,
            'quantity'                => $quantity,
            'quantity_producing'      => 0,
            'operation_type_id'       => $operationType?->id,
            'source_location_id'      => $operationType?->source_location_id,
            'destination_location_id' => $operationType?->destination_location_id,
            'company_id'              => $companyId,
        ]);

        $order->refresh()->computeFinishedMoves();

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
