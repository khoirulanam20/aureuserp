<?php

namespace Webkul\Inventory\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Models\Move;
use Webkul\Inventory\Models\MoveLine;
use Webkul\Inventory\Models\Operation;
use Webkul\Support\Models\UOM;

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
     * Messages for the requested quantities that put a delivery above its stock, under the key of each request.
     *
     * Requests for the same product draw on the same stock, so what one of them adds is no longer available to the others.
     *
     * @param  array<array-key, array{move: Move, quantity: float, uom: ?UOM}>  $requests
     * @return array<array-key, string>
     */
    public function stockShortages(array $requests): array
    {
        $entries = collect($requests)
            ->filter(fn (array $request) => $request['move']->isLimitedByStock())
            ->map(function (array $request): array {
                $move = $request['move'];

                $uom = $request['uom'] ?? $move->uom;

                $unbacked = $move->unbackedQuantity();

                $backed = (float) $move->lines()->sum('uom_qty') - $unbacked;

                return [
                    'move'     => $move,
                    'uom'      => $uom,
                    'unbacked' => $unbacked,
                    'backed'   => $backed,
                    'extra'    => max($uom->computeQuantity($request['quantity'], $move->product->uom, roundingMethod: 'HALF-UP') - $backed, 0),
                    'stock'    => $move->product_id.'_'.$move->source_location_id,
                ];
            });

        return $entries
            ->map(function (array $entry) use ($entries): ?string {
                $move = $entry['move'];

                $sameStock = $entries->where('stock', $entry['stock']);

                $claimed = $sameStock->sum('extra') - $entry['extra'];

                $free = max($move->freeStock($sameStock->sum('unbacked')) - $claimed, 0);

                if (float_compare($entry['extra'], $free, precisionRounding: $move->product->uom->rounding) <= 0) {
                    return null;
                }

                return $this->stockShortageMessage($move, $entry['backed'] + $free, $entry['uom']);
            })
            ->filter()
            ->all();
    }

    /**
     * @param  float  $available  In the unit of the product.
     */
    public function stockShortageMessage(Move $move, float $available, ?UOM $uom = null): string
    {
        $uom ??= $move->uom;

        return __('inventories::system.move.exceeds-available-stock', [
            'product'  => $move->product->name,
            'quantity' => Number::format($move->product->uom->computeQuantity($available, $uom, roundingMethod: 'DOWN'), maxPrecision: 4),
            'uom'      => $uom->name,
        ]);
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
