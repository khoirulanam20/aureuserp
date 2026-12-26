<?php

namespace Webkul\Manufacturing\Services;

use Illuminate\Support\Collection;
use Webkul\Inventory\Models\Rule;
use Webkul\Inventory\Services\ProcurementRunner as BaseProcurementRunner;
use Webkul\Inventory\Support\ProcurementRequest;
use Webkul\Manufacturing\Models\BillOfMaterial;
use Webkul\Manufacturing\Models\Product;

class ProcurementRunner extends BaseProcurementRunner
{
    /**
     * Create one draft manufacturing order per procurement reaching a
     * "Manufacture" rule, linked back to the sale order of the procurement group.
     * It stays draft so it can still be edited before being confirmed manually.
     *
     * @param  Collection<int, array{0: ProcurementRequest, 1: Rule}>  $pairs
     */
    protected function runManufactureRules(Collection $pairs): void
    {
        $errors = [];

        foreach ($pairs as [$request, $rule]) {
            $product = Product::query()->withTrashed()->find($request->product->id);

            $companyId = $rule->company_id ?? $request->company?->id;

            $billOfMaterialId = BillOfMaterial::defaultIdFor($product, $companyId);

            if (! $billOfMaterialId) {
                $errors[] = __('manufacturing::system.procurement.no-bill-of-material', ['product' => $product->name]);

                continue;
            }

            $group = $request->options->procurementGroup();

            app(SaleOrderManufacturer::class)->createManufacturingOrder(
                $product,
                BillOfMaterial::query()->withTrashed()->find($billOfMaterialId),
                $request->uom->computeQuantity($request->quantity, $product->uom, roundingMethod: 'HALF-UP'),
                $rule->operationType,
                [
                    'origin'        => $request->origin,
                    'sale_order_id' => $group?->sale_order_id,
                    'company_id'    => $companyId,
                    'deadline_at'   => $request->options->deadlineDate(),
                ],
                $request->options->destinationMoves(),
            );
        }

        if ($errors !== []) {
            throw new \Exception(implode("\n", $errors));
        }
    }
}
