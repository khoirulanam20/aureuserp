<?php

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Manufacturing\Enums\BillOfMaterialConsumption;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Enums\WorkOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Models\Order;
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
    $this->finished = ManufacturingHelper::product(['name' => 'Briket']);
    $this->tapioca = ManufacturingHelper::product(['name' => 'Tapioka']);
});

/**
 * Confirms an order for 10 pieces that needs 50 of the component, scheduled now so a later order loses its reservation first.
 */
function shortageOrder(object $test, $component, BillOfMaterialConsumption $consumption): Order
{
    $bom = ManufacturingHelper::bom($test->finished, [[$component, 5]], ['consumption' => $consumption]);

    $order = ManufacturingHelper::order($test->warehouse, $test->finished, $bom, 10);

    $order->rawMaterialMoves()->update(['scheduled_at' => now()]);

    ManufacturingHelper::confirm($order->refresh());

    return $order->refresh();
}

function editPage(Order $order)
{
    return Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()]);
}

function notificationText(): string
{
    app(NotificationMailbox::class)->flush();

    $notifications = new Notifications;
    $notifications->mount();
    $notifications->pullNotificationsFromSession();

    return $notifications->notifications->map->getBody()->implode(' ');
}

dataset('consumption modes', BillOfMaterialConsumption::cases());

it('refuses to produce when a component is short and leaves the order untouched', function (BillOfMaterialConsumption $consumption) {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 30);

    $order = shortageOrder($this, $this->tapioca, $consumption);

    editPage($order)->callAction('done');

    expect(notificationText())->toContain('Tapioka (needs 50 ')->toContain('on hand 30 ')
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $order->quantity_producing)->toBe(0.0)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(30.0)
        ->and($order->rawMaterialMoves->first()->is_picked)->toBeFalse()
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(30.0)
        ->and(InventoryHelper::reserved($this->tapioca, $this->stock))->toBe(30.0);
})->with('consumption modes');

it('produces when the stock covers the components exactly', function (BillOfMaterialConsumption $consumption) {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 50);

    $order = shortageOrder($this, $this->tapioca, $consumption);

    editPage($order)->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(0.0);
})->with('consumption modes');

it('produces a smaller quantity that the stock can cover', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 30);

    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);
    $order->update(['quantity_producing' => 6]);
    $order->refresh()->setQuantityProducing();

    editPage($order)->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(0.0);
});

it('refuses a typed consumption above the stock', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 60);

    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::FLEXIBLE);
    $order->update(['quantity_producing' => 10]);
    $order->rawMaterialMoves->first()->update(['quantity' => 70, 'is_picked' => true]);

    editPage($order)->callAction('done');

    expect(notificationText())->toContain('Tapioka (needs 70 ')
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(60.0);
});

it('refuses Set Quantities and Confirm when the expected quantity is not in stock', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 30);

    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::WARNING);
    $order->update(['quantity_producing' => 10]);
    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 30, 'is_picked' => true]);

    expect($order->refresh()->getConsumptionIssues())->toHaveCount(1);

    editPage($order)
        ->callAction([TestAction::make('done'), TestAction::make('set-quantities')]);

    expect(notificationText())->toContain('Tapioka (needs 50 ')
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(30.0)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(30.0);
});

it('refuses to take more from a lot than the lot holds', function () {
    $charcoal = ManufacturingHelper::product(['name' => 'Arang', 'tracking' => ProductTracking::LOT]);
    $first = InventoryHelper::lot($charcoal, 'ARANG-001');
    $second = InventoryHelper::lot($charcoal, 'ARANG-002');

    InventoryHelper::stockUp($charcoal, $this->stock, 50, $first->id);

    $order = shortageOrder($this, $charcoal, BillOfMaterialConsumption::FLEXIBLE);

    InventoryHelper::stockUp($charcoal, $this->stock, 100, $second->id);

    $order->update(['quantity_producing' => 10]);
    $order->rawMaterialMoves->first()->update(['is_picked' => true]);
    $order->rawMaterialMoves->first()->lines()->first()->update(['qty' => 60]);

    editPage($order)->callAction('done');

    expect(notificationText())->toContain('Arang (needs 60 ')
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) InventoryHelper::quantOf($charcoal, $this->stock, $first->id)->quantity)->toBe(50.0);
});

it('does not finish the work orders when the order is refused', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 30);

    $bom = ManufacturingHelper::bom($this->finished, [[$this->tapioca, 5]]);
    $workCenter = ManufacturingHelper::workCenter();
    $operation = ManufacturingHelper::operation($bom, $workCenter);
    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $bom, 10);
    $workOrder = ManufacturingHelper::workOrder($order, $workCenter, $operation);

    ManufacturingHelper::confirm($order);

    $order->refresh()->setQuantities();

    expect(fn () => ManufacturingHelper::produce($order))->toThrow(Exception::class, 'Tapioka')
        ->and($workOrder->refresh()->state)->not->toBe(WorkOrderState::DONE)
        ->and($order->refresh()->state)->not->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(30.0);
});

it('warns before using stock reserved for another order and only takes it once continued', function (BillOfMaterialConsumption $consumption) {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 60);

    $owner = shortageOrder($this, $this->tapioca, $consumption);
    $order = shortageOrder($this, $this->tapioca, $consumption);

    $page = editPage($order)
        ->mountAction('done')
        ->assertActionMounted('done')
        ->assertMountedActionModalSee([__('manufacturing::filament/clusters/operations/actions/done.modal.reservation-warning.heading'), 'Tapioka', '40', $owner->name]);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $order->quantity_producing)->toBe(0.0)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(10.0)
        ->and((float) $owner->refresh()->rawMaterialMoves->first()->quantity)->toBe(50.0)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(60.0)
        ->and(InventoryHelper::reserved($this->tapioca, $this->stock))->toBe(60.0);

    $page->callMountedAction();

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $owner->refresh()->rawMaterialMoves->first()->quantity)->toBe(10.0)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(10.0);
})->with('consumption modes');

it('leaves both orders untouched when the reserved stock warning is cancelled', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 50);

    $owner = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);
    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);

    editPage($order)->mountAction('done')->assertActionMounted('done')->unmountAction();

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $order->quantity_producing)->toBe(0.0)
        ->and((float) $owner->refresh()->rawMaterialMoves->first()->quantity)->toBe(50.0)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(50.0);
});

it('does not warn when its own reservation or free stock covers the components', function (float $stock, bool $withOtherOrder) {
    InventoryHelper::stockUp($this->tapioca, $this->stock, $stock);

    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);
    $owner = $withOtherOrder ? shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT) : null;

    editPage($order)->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and($order->getReservationConflicts())->toBe([])
        ->and((float) ($owner?->refresh()->rawMaterialMoves->first()->quantity ?? $stock - 50))->toBe($stock - 50);
})->with([
    'only its own reservation'               => [50.0, false],
    'both orders reserved their full share'  => [100.0, true],
    'the other order reserved what was left' => [70.0, true],
]);

it('names the delivery and the lot whose reserved stock would be used', function () {
    $charcoal = ManufacturingHelper::product(['name' => 'Arang', 'tracking' => ProductTracking::LOT]);
    $reserved = InventoryHelper::lot($charcoal, 'ARANG-001');
    $free = InventoryHelper::lot($charcoal, 'ARANG-002');

    InventoryHelper::stockUp($charcoal, $this->stock, 50, $reserved->id);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$charcoal, 50]]);
    Inventory::confirmTransfer($delivery);

    InventoryHelper::stockUp($charcoal, $this->stock, 100, $free->id);

    $order = shortageOrder($this, $charcoal, BillOfMaterialConsumption::FLEXIBLE);
    $order->update(['quantity_producing' => 10]);
    $order->rawMaterialMoves->first()->update(['is_picked' => true]);

    expect($order->refresh()->getReservationConflicts())->toBe([]);

    $order->rawMaterialMoves->first()->lines()->first()->update(['lot_id' => $reserved->id]);

    expect($order->refresh()->getReservationConflicts())->toHaveCount(1)
        ->and($order->getReservationConflicts()[0])->toMatchArray([
            'component' => 'Arang (ARANG-001)',
            'quantity'  => 50.0,
            'document'  => $delivery->refresh()->name,
        ]);

    editPage($order)->mountAction('done')->assertMountedActionModalSee(['Arang (ARANG-001)', $delivery->name]);
});

it('refuses to use more reserved stock than the warning showed', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 100);

    $owner = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);
    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);

    $order->rawMaterialMoves->first()->lines()->first()->update(['qty' => 40]);

    $another = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::STRICT);

    expect((float) $another->rawMaterialMoves->first()->quantity)->toBe(10.0);

    $page = editPage($order)->mountAction('done')->assertMountedActionModalSee([$another->name]);

    InventoryHelper::quantOf($this->tapioca, $this->stock)->update(['quantity' => 70]);

    $page->callMountedAction();

    expect(notificationText())->toContain('would also use stock reserved for other documents')->toContain($owner->name)
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $owner->refresh()->rawMaterialMoves->first()->quantity)->toBe(50.0)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe(70.0);
});

it('refuses Set Quantities and Confirm when it needs reserved stock that was not shown', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 80);

    $owner = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::WARNING);
    $order = shortageOrder($this, $this->tapioca, BillOfMaterialConsumption::WARNING);
    $order->update(['quantity_producing' => 10]);
    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 30, 'is_picked' => true]);

    editPage($order)->callAction([TestAction::make('done'), TestAction::make('set-quantities')]);

    expect(notificationText())->toContain('Tapioka (20 ')->toContain($owner->name)
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $owner->refresh()->rawMaterialMoves->first()->quantity)->toBe(50.0);
});
