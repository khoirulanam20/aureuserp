<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Facades\Inventory as InventoryFacade;
use Webkul\Inventory\Models\Move as InventoryMove;
use Webkul\Manufacturing\Enums\BillOfMaterialConsumption;
use Webkul\Manufacturing\Enums\ManufacturingOrderReservationState;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Enums\WorkOrderProductionAvailability;
use Webkul\Manufacturing\Enums\WorkOrderState;
use Webkul\Manufacturing\Facades\Manufacturing;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Schemas\ManufacturingOrderForm;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('manufacturing');

    foreach (['inventories', 'manufacturing'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    ManufacturingHelper::actingAsAdmin();

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;

    $this->finished = ManufacturingHelper::product();
    $this->componentA = ManufacturingHelper::product();
    $this->componentB = ManufacturingHelper::product();
});

it('explodes the bill of materials into raw and finished moves', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2], [$this->componentB, 3]]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    expect($order->state)->toBe(ManufacturingOrderState::DRAFT)
        ->and($order->rawMaterialMoves)->toHaveCount(2)
        ->and($order->finishedMoves)->toHaveCount(1);

    $rawA = $order->rawMaterialMoves->first(fn ($m) => $m->product_id === $this->componentA->id);
    $rawB = $order->rawMaterialMoves->first(fn ($m) => $m->product_id === $this->componentB->id);

    expect((float) $rawA->product_uom_qty)->toBe(10.0)
        ->and((float) $rawB->product_uom_qty)->toBe(15.0)
        ->and((float) $order->finishedMoves->first()->product_uom_qty)->toBe(5.0);
});

it('confirms the manufacturing order and its component and finished moves', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::confirm($order);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED);
});

it('consumes components and produces the finished product when the order is marked done', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2], [$this->componentB, 3]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);
    InventoryHelper::stockUp($this->componentB, $this->stock, 15);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::confirm($order);

    ManufacturingHelper::produce($order, 5);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $order->quantity_produced)->toBe(5.0)
        ->and(InventoryHelper::onHand($this->finished, $this->stock))->toBe(5.0)
        ->and(InventoryHelper::onHand($this->componentA, $this->stock))->toBe(0.0)
        ->and(InventoryHelper::onHand($this->componentB, $this->stock))->toBe(0.0);
});

it('builds a manufacturing order with manually added components and no bill of materials', function () {
    InventoryHelper::stockUp($this->componentA, $this->stock, 4);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, null, 2);

    ManufacturingHelper::addComponent($order, $this->componentA, 4);

    expect($order->refresh()->rawMaterialMoves)->toHaveCount(1);

    ManufacturingHelper::confirm($order);

    ManufacturingHelper::produce($order, 2);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $order->quantity_produced)->toBe(2.0)
        ->and(InventoryHelper::onHand($this->finished, $this->stock))->toBe(2.0)
        ->and(InventoryHelper::onHand($this->componentA, $this->stock))->toBe(0.0);
});

it('includes an extra manually added component alongside the bill of materials', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    $extra = ManufacturingHelper::product();

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);
    InventoryHelper::stockUp($extra, $this->stock, 3);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::addComponent($order, $extra, 3);

    expect($order->refresh()->rawMaterialMoves)->toHaveCount(2);

    ManufacturingHelper::confirm($order);
    ManufacturingHelper::produce($order, 5);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->componentA, $this->stock))->toBe(0.0)
        ->and(InventoryHelper::onHand($extra, $this->stock))->toBe(0.0);
});

it('flags a consumption issue when a strict bill of materials is under-consumed', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]], ['consumption' => BillOfMaterialConsumption::STRICT]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    $order->update(['quantity_producing' => 5]);

    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 8, 'is_picked' => true]);

    expect($order->refresh()->getConsumptionIssues())->not->toBeEmpty();
});

it('flags a consumption issue when a strict bill of materials is over-consumed', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]], ['consumption' => BillOfMaterialConsumption::STRICT]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    $order->update(['quantity_producing' => 5]);

    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 12, 'is_picked' => true]);

    expect($order->refresh()->getConsumptionIssues())->not->toBeEmpty();
});

it('raises no consumption issue for a flexible bill of materials', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]], ['consumption' => BillOfMaterialConsumption::FLEXIBLE]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    $order->update(['quantity_producing' => 5]);

    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 8, 'is_picked' => true]);

    expect($order->refresh()->getConsumptionIssues())->toBeEmpty();
});

it('cancels a manufacturing order and its moves', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::confirm($order);

    Manufacturing::cancelManufacturingOrder($order->refresh());

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CANCEL);
});

it('refuses to unplan a manufacturing order whose work order has already started', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);
    $workCenter = ManufacturingHelper::workCenter();
    $operation = ManufacturingHelper::operation($bom, $workCenter);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, $workCenter, $operation);

    ManufacturingHelper::confirm($order);
    ManufacturingHelper::startWorkOrder($workOrder);

    expect(fn () => Manufacturing::unplanManufacturingOrder($order->refresh()))
        ->toThrow(Exception::class, __('manufacturing::system.manufacturing-manager.unplan-order.work-orders-already-started'));
});

it('rescales the finished move when the manufacturing quantity is changed', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    expect((float) $order->finishedMoves->first()->product_uom_qty)->toBe(5.0);

    $order->update(['quantity' => 10]);

    $order->refresh()->load('finishedMoves');

    expect((float) $order->finishedMoves->first()->product_uom_qty)->toBe(10.0);
});

it('adds a raw material move for a component appended to a draft manufacturing order', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    $extra = ManufacturingHelper::product();

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    expect($order->rawMaterialMoves)->toHaveCount(1);

    ManufacturingHelper::addComponent($order, $extra, 3);

    expect($order->refresh()->rawMaterialMoves)->toHaveCount(2)
        ->and($order->rawMaterialMoves->firstWhere('product_id', $extra->id))->not->toBeNull();
});

it('confirms and consumes a component added to an already confirmed manufacturing order', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $extra = ManufacturingHelper::product();
    InventoryHelper::stockUp($extra, $this->stock, 3);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::confirm($order);

    $move = ManufacturingHelper::addComponent($order, $extra, 3);

    expect($move->refresh()->state)->not->toBe(MoveState::DRAFT)
        ->and($order->refresh()->rawMaterialMoves)->toHaveCount(2);

    ManufacturingHelper::produce($order, 5);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->finished, $this->stock))->toBe(5.0)
        ->and(InventoryHelper::onHand($this->componentA, $this->stock))->toBe(0.0)
        ->and(InventoryHelper::onHand($extra, $this->stock))->toBe(0.0);
});

it('produces a declared by-product into stock alongside the finished product', function () {
    $byproductProduct = ManufacturingHelper::product();

    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);
    ManufacturingHelper::byproduct($bom, $byproductProduct, 1);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::confirm($order);
    ManufacturingHelper::produce($order, 5);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->finished, $this->stock))->toBe(5.0)
        ->and(InventoryHelper::onHand($byproductProduct, $this->stock))->toBe(5.0);
});

it('produces a by-product tied to an operation without writing the manufacturing operation into the inventory foreign key', function () {
    $byproductProduct = ManufacturingHelper::product();

    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);
    $operation = ManufacturingHelper::operation($bom, ManufacturingHelper::workCenter());
    $byproduct = ManufacturingHelper::byproduct($bom, $byproductProduct, 1);
    $byproduct->update(['operation_id' => $operation->id]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    ManufacturingHelper::confirm($order);
    ManufacturingHelper::produce($order, 5);

    $byproductMove = $order->refresh()->finishedMoves->firstWhere('byproduct_id', $byproduct->id);

    expect($order->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($byproductProduct, $this->stock))->toBe(5.0)
        ->and($byproductMove->operation_id)->toBeNull()
        ->and($byproductMove->mo_operation_id)->toBe($operation->id);
});

it('keeps the charcoal dust by-product on its grinding operation through a quantity change, its work order and production', function () {
    $charcoal = ManufacturingHelper::product(['name' => 'Arang']);
    $charcoalDust = ManufacturingHelper::product(['name' => 'Debu Arang']);
    $workCenter = ManufacturingHelper::workCenter();

    $bom = ManufacturingHelper::bom($this->finished, [[$charcoal, 2]]);
    $grinding = ManufacturingHelper::operation($bom, $workCenter, ['name' => 'Penyerbukan']);
    $byproduct = ManufacturingHelper::byproduct($bom, $charcoalDust, 1);
    $byproduct->update(['operation_id' => $grinding->id]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    $dustMove = fn () => $order->refresh()->finishedMoves->firstWhere('byproduct_id', $byproduct->id);

    expect($dustMove()->mo_operation_id)->toBe($grinding->id)
        ->and($dustMove()->operation_id)->toBeNull();

    $order->update(['quantity' => 10]);

    expect($dustMove()->mo_operation_id)->toBe($grinding->id)
        ->and((float) $dustMove()->product_uom_qty)->toBe(10.0);

    $workOrder = ManufacturingHelper::workOrder($order, $workCenter, $grinding);

    InventoryHelper::stockUp($charcoal, $this->stock, 20);

    ManufacturingHelper::confirm($order);

    expect($dustMove()->work_order_id)->toBe($workOrder->id)
        ->and($dustMove()->mo_operation_id)->toBe($grinding->id);

    ManufacturingHelper::startWorkOrder($workOrder);
    ManufacturingHelper::finishWorkOrder($workOrder);

    expect($workOrder->refresh()->state)->toBe(WorkOrderState::DONE)
        ->and($dustMove()->is_picked)->toBeTrue()
        ->and((float) $dustMove()->quantity)->toBe(10.0);

    ManufacturingHelper::produce($order, 10);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($charcoalDust, $this->stock))->toBe(10.0)
        ->and($dustMove()->mo_operation_id)->toBe($grinding->id);
});

it('keeps the by-product on its second operation in a two-operation bill of material, picked with the production quantity once work starts', function () {
    $charcoal = ManufacturingHelper::product(['name' => 'Arang']);
    $charcoalDust = ManufacturingHelper::product(['name' => 'Debu Arang']);
    $workCenter = ManufacturingHelper::workCenter();

    $bom = ManufacturingHelper::bom($this->finished, [[$charcoal, 2]]);
    $grinding = ManufacturingHelper::operation($bom, $workCenter, ['name' => 'Penyerbukan']);
    $pressing = ManufacturingHelper::operation($bom, $workCenter, ['name' => 'Pencetakan']);
    $byproduct = ManufacturingHelper::byproduct($bom, $charcoalDust, 1);
    $byproduct->update(['operation_id' => $pressing->id]);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);

    $dustMove = fn () => $order->refresh()->finishedMoves->firstWhere('byproduct_id', $byproduct->id);

    expect($dustMove()->mo_operation_id)->toBe($pressing->id);

    $grindingWorkOrder = ManufacturingHelper::workOrder($order, $workCenter, $grinding);
    $pressingWorkOrder = ManufacturingHelper::workOrder($order, $workCenter, $pressing);

    InventoryHelper::stockUp($charcoal, $this->stock, 10);

    ManufacturingHelper::confirm($order);

    expect($dustMove()->work_order_id)->toBe($pressingWorkOrder->id)
        ->and($dustMove()->mo_operation_id)->toBe($pressing->id);

    ManufacturingHelper::startWorkOrder($grindingWorkOrder);

    expect($order->refresh()->quantity_producing)->toEqual(5.0)
        ->and($dustMove()->is_picked)->toBeTrue()
        ->and((float) $dustMove()->quantity)->toBe(5.0)
        ->and($dustMove()->mo_operation_id)->toBe($pressing->id)
        ->and($dustMove()->work_order_id)->toBe($pressingWorkOrder->id);

    ManufacturingHelper::finishWorkOrder($grindingWorkOrder);

    expect($grindingWorkOrder->refresh()->state)->toBe(WorkOrderState::DONE)
        ->and($dustMove()->mo_operation_id)->toBe($pressing->id)
        ->and($dustMove()->work_order_id)->toBe($pressingWorkOrder->id);

    ManufacturingHelper::startWorkOrder($pressingWorkOrder);
    ManufacturingHelper::finishWorkOrder($pressingWorkOrder);

    expect($pressingWorkOrder->refresh()->state)->toBe(WorkOrderState::DONE)
        ->and((float) $dustMove()->quantity)->toBe(5.0)
        ->and($dustMove()->mo_operation_id)->toBe($pressing->id);

    ManufacturingHelper::produce($order, 5);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($charcoalDust, $this->stock))->toBe(5.0)
        ->and($dustMove()->mo_operation_id)->toBe($pressing->id);
});

it('marks the work order ready when confirming an order whose components are fully reserved', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    ManufacturingHelper::confirm($order);

    expect($order->refresh()->reservation_state)->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->production_availability)->toBe(WorkOrderProductionAvailability::ASSIGNED)
        ->and($workOrder->state)->toBe(WorkOrderState::READY);
});

it('reserves waiting components and readies the work order when availability is checked after restocking', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 4);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    ManufacturingHelper::confirm($order);

    expect($workOrder->refresh()->state)->toBe(WorkOrderState::WAITING);

    InventoryHelper::stockUp($this->componentA, $this->stock, 6);

    Manufacturing::checkAvailabilityManufacturingOrder($order->refresh());

    expect($order->refresh()->reservation_state)->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->state)->toBe(WorkOrderState::READY);
});

it('readies the work order when its components are reserved from inventory without checking availability', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 4);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    ManufacturingHelper::confirm($order);

    expect($workOrder->refresh()->state)->toBe(WorkOrderState::WAITING);

    InventoryHelper::stockUp($this->componentA, $this->stock, 6);

    InventoryFacade::reserveMoves(InventoryMove::whereIn('id', $order->rawMaterialMoves()->pluck('id'))->get());

    expect($order->refresh()->reservation_state)->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->production_availability)->toBe(WorkOrderProductionAvailability::ASSIGNED)
        ->and($workOrder->state)->toBe(WorkOrderState::READY);
});

it('readies the work order when the missing components are added through a stock quantity update', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    $stockQuantity = InventoryHelper::stockUp($this->componentA, $this->stock, 4);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    ManufacturingHelper::confirm($order);

    expect($workOrder->refresh()->state)->toBe(WorkOrderState::WAITING);

    $stockQuantity->refresh()->update([
        'quantity'                => 10,
        'inventory_diff_quantity' => 6,
    ]);

    $componentMove = $order->rawMaterialMoves()->first();

    expect($componentMove->state)->toBe(MoveState::ASSIGNED)
        ->and((float) $componentMove->quantity)->toBe(10.0)
        ->and($order->refresh()->reservation_state)->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->production_availability)->toBe(WorkOrderProductionAvailability::ASSIGNED)
        ->and($workOrder->state)->toBe(WorkOrderState::READY);
});

it('readies the work order on confirmation even when the draft component moves were already loaded', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    $order->load('rawMaterialMoves');

    expect($order->rawMaterialMoves->every(fn ($move) => $move->state === MoveState::DRAFT))->toBeTrue();

    Manufacturing::confirmManufacturingOrder($order);

    expect($order->refresh()->reservation_state)->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->state)->toBe(WorkOrderState::READY);
});

it('keeps the work order waiting until every component is reserved', function () {
    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2], [$this->componentB, 1]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 5);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    ManufacturingHelper::confirm($order);

    expect($order->refresh()->reservation_state)->not->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->state)->toBe(WorkOrderState::WAITING);

    InventoryHelper::stockUp($this->componentB, $this->stock, 5);

    InventoryFacade::reserveMoves(InventoryMove::whereIn('id', $order->rawMaterialMoves()->pluck('id'))->get());

    expect($order->refresh()->reservation_state)->toBe(ManufacturingOrderReservationState::ASSIGNED)
        ->and($workOrder->refresh()->state)->toBe(WorkOrderState::READY);
});

it('previews the by-products of the selected bill of material scaled to the order quantity', function () {
    $byproductProduct = ManufacturingHelper::product();

    $bom = ManufacturingHelper::bom($this->finished, [[$this->componentA, 2]]);
    ManufacturingHelper::byproduct($bom, $byproductProduct, 1);

    expect(ManufacturingOrderForm::buildByproductsPreviewRows($bom->id, 5, $this->stock->id))
        ->toBe([[
            'product'    => $byproductProduct->name,
            'to'         => $this->stock->full_name,
            'to_produce' => '5.0000',
            'uom'        => $byproductProduct->uom->name,
        ]])
        ->and(ManufacturingOrderForm::buildByproductsPreviewRows(null, 5))->toBe([]);
});

it('records the producing lot on a lot-tracked finished product', function () {
    $tracked = ManufacturingHelper::product(['tracking' => ProductTracking::LOT]);

    $bom = ManufacturingHelper::bom($tracked, [[$this->componentA, 2]]);

    InventoryHelper::stockUp($this->componentA, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $tracked, $bom, 5);

    $lot = InventoryHelper::lot($tracked, 'FIN-LOT');
    $order->update(['producing_lot_id' => $lot->id]);

    ManufacturingHelper::confirm($order);
    ManufacturingHelper::produce($order, 5);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) InventoryHelper::onHand($tracked, $this->stock))->toBe(5.0)
        ->and(InventoryHelper::quantOf($tracked, $this->stock, $lot->id))->not->toBeNull();
});
