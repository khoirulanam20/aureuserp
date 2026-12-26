<?php

namespace Webkul\Manufacturing\Services;

use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Facades\Inventory as InventoryFacade;
use Webkul\Manufacturing\Enums\WorkOrderState;
use Webkul\Manufacturing\Models\Move;
use Webkul\Manufacturing\Models\Order;

class ProductionRecorder
{
    public function record(Order $order, bool $cancelBackorder = false): bool
    {
        $this->ensureProducingLot($order);

        $this->consumeComponents($order, $cancelBackorder);

        $this->stampProducedQuantity($order);

        $this->backfillWorkOrderDurations($order);

        $this->produceOutput($order, $cancelBackorder);

        $order->logTotalLossWarning();

        return true;
    }

    /**
     * Setting the quantity producing by hand skips Order::setQuantities(), which otherwise generates the lot.
     */
    protected function ensureProducingLot(Order $order): void
    {
        if ($order->product->tracking === ProductTracking::LOT && ! $order->producing_lot_id) {
            $order->generateLot();
        }
    }

    protected function consumeComponents(Order $order, bool $cancelBackorder): void
    {
        $toConsume = collect();

        $toCancel = collect();

        foreach ($order->rawMaterialMoves as $move) {
            if ($move->state === MoveState::DONE) {
                continue;
            }

            if (! $move->is_picked) {
                $toCancel->push($move->id);
            } elseif ($move->state !== MoveState::CANCELED) {
                $toConsume->push($move->id);
            }
        }

        InventoryFacade::completeMoves(
            Move::whereIn('id', $toConsume->all())->get(),
            cancelBackorder: $cancelBackorder
        );

        InventoryFacade::cancelMoves(Move::whereIn('id', $toCancel->all())->get());
    }

    /**
     * An output above the plan adds a line to the move, so the lines are loaded again before they get the lot.
     */
    protected function stampProducedQuantity(Order $order): void
    {
        $outputMoves = $order->finishedMoves->filter(
            fn (Move $move) => $move->product_id === $order->product_id
                && ! in_array($move->state, [MoveState::DONE, MoveState::CANCELED])
        );

        $producedQuantity = float_round(
            $order->quantity_producing - $order->quantity_produced,
            precisionRounding: $order->uom->rounding,
            roundingMethod: 'HALF-UP'
        );

        foreach ($outputMoves as $move) {
            $move->update(['quantity' => $producedQuantity]);

            if ($order->producing_lot_id) {
                $move->load('lines')->lines->each->update(['lot_id' => $order->producing_lot_id]);
            }
        }

        $this->stampByproductLots($order);
    }

    /**
     * Actual-quantity orders are one lot: tracked by-products carry the main product's lot name.
     */
    protected function stampByproductLots(Order $order): void
    {
        if (! $order->producing_lot_id || ! $order->billOfMaterial?->uses_actual_quantity) {
            return;
        }

        $order->finishedMoves
            ->filter(fn (Move $move) => $move->byproduct_id
                && $move->product->tracking !== ProductTracking::QTY
                && ! in_array($move->state, [MoveState::DONE, MoveState::CANCELED]))
            ->each(function (Move $move) use ($order): void {
                $lotId = $order->lotNamedFor($order->producingLot->name, $move->product_id)->id;

                $move->load('lines')->lines->each->update(['lot_id' => $lotId]);
            });
    }

    protected function backfillWorkOrderDurations(Order $order): void
    {
        foreach ($order->workOrders as $workOrder) {
            if ($workOrder->duration != 0.0) {
                continue;
            }

            $expectedDuration = in_array($workOrder->state, [WorkOrderState::DONE, WorkOrderState::CANCEL])
                ? $workOrder->expected_duration
                : $workOrder->getDurationExpected();

            $workOrder->update([
                'expected_duration' => $expectedDuration,
                'duration'          => $expectedDuration,
                'duration_per_unit' => round($expectedDuration / max($workOrder->quantity_produced, 1), 2),
            ]);

            $workOrder->refresh();

            $workOrder->setDuration();
        }
    }

    protected function produceOutput(Order $order, bool $cancelBackorder): void
    {
        $outputMoves = $order->finishedMoves()->get()->filter(
            fn (Move $move) => ! in_array($move->state, [MoveState::DONE, MoveState::CANCELED])
        );

        $outputMoves->each->update(['is_picked' => true]);

        InventoryFacade::completeMoves($outputMoves, cancelBackorder: $cancelBackorder);
    }
}
