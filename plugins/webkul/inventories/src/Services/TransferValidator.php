<?php

namespace Webkul\Inventory\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Models\Move;
use Webkul\Inventory\Models\MoveLine;
use Webkul\Inventory\Models\Operation;

class TransferValidator
{
    public function assertReadyToComplete(Operation $operation): void
    {
        if ($operation->moves->isEmpty() && $operation->moveLines->isEmpty()) {
            throw new \Exception(__('inventories::filament/clusters/operations/actions/validate.notification.warning.lines-missing.body'));
        }

        $nothingPicked = $operation->moves
            ->filter(fn (Move $move) => ! in_array($move->state, [MoveState::DONE, MoveState::CANCELED]))
            ->every(fn (Move $move) => float_is_zero($move->quantity, precisionRounding: $move->uom->quantityPrecision()));

        if ($nothingPicked) {
            throw new \Exception(__('inventories::filament/clusters/operations/actions/validate.notification.warning.no-quantities-reserved.body'));
        }

        $this->assertReturnsWithinOrigin($operation);

        $untracked = $this->linesMissingTracking($operation);

        if ($untracked->isNotEmpty()) {
            throw new \Exception(__('inventories::filament/clusters/operations/actions/validate.notification.warning.lot-missing.body', [
                'products' => $untracked->pluck('product.name')->implode(', '),
            ]));
        }
    }

    public function assertReturnable(Move $move, float $quantity): void
    {
        $returnable = $move->returnableQuantity();

        if (float_compare($quantity, $returnable, precisionRounding: $move->uom->rounding) > 0) {
            $this->refuseReturn($move, $returnable);
        }
    }

    /**
     * The quantity of a return document can still be changed, so what it takes back is compared again when it is validated.
     */
    protected function assertReturnsWithinOrigin(Operation $operation): void
    {
        $origins = Move::query()
            ->whereKey($operation->moves->pluck('origin_returned_move_id')->filter()->unique()->all())
            ->lockForUpdate()
            ->get();

        foreach ($origins as $origin) {
            $returns = $origin->directReturns();

            $current = $returns->where('operation_id', $operation->id);

            if ($current->isEmpty()) {
                continue;
            }

            $inOriginUom = fn (Collection $moves): float => (float) $moves->sum(
                fn (Move $move) => $move->uom->computeQuantity($move->quantity, $origin->uom, roundingMethod: 'HALF-UP')
            );

            $returnable = max($origin->quantity - $inOriginUom($returns->diff($current)->where('state', MoveState::DONE)), 0);

            if (float_compare($inOriginUom($current), $returnable, precisionRounding: $origin->uom->rounding) > 0) {
                $this->refuseReturn($origin, $returnable);
            }
        }
    }

    protected function refuseReturn(Move $origin, float $returnable): never
    {
        throw new \Exception(__('inventories::system.inventory-manager.return.exceeds-returnable', [
            'product'  => $origin->product->name,
            'quantity' => Number::format($returnable, maxPrecision: 4),
            'uom'      => $origin->uom->name,
        ]));
    }

    protected function linesMissingTracking(Operation $operation): Collection
    {
        if (! $operation->operationType->use_create_lots && ! $operation->operationType->use_existing_lots) {
            return collect();
        }

        return $operation->moveLines
            ->filter(fn (MoveLine $line) => $line->product
                && $line->product->tracking !== ProductTracking::QTY
                && $line->is_picked
                && float_compare($line->qty, 0, precisionRounding: $line->uom->rounding) > 0)
            ->filter(fn (MoveLine $line) => ! $line->lot_name && ! $line->lot_id)
            ->values();
    }
}
