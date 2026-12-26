<?php

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Manufacturing\Enums\BillOfMaterialConsumption;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Events\OrderDone;
use Webkul\Manufacturing\Facades\Manufacturing as ManufacturingFacade;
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
    $this->charcoal = ManufacturingHelper::product(['name' => 'Arang', 'tracking' => ProductTracking::LOT]);
    $this->lot = InventoryHelper::lot($this->charcoal, 'ARANG-001');
});

/**
 * Confirms an order for the given quantity that needs 5 of the component per piece.
 */
function produceOrder(object $test, $component, BillOfMaterialConsumption $consumption, float $quantity = 10): Order
{
    $bom = ManufacturingHelper::bom($test->finished, [[$component, 5]], ['consumption' => $consumption]);

    $order = ManufacturingHelper::order($test->warehouse, $test->finished, $bom, $quantity);

    ManufacturingHelper::confirm($order);

    return $order->refresh();
}

/**
 * An order whose hand-typed consumption of 40 differs from the expected 50 and is not picked yet.
 */
function underConsumedTapiocaOrder(object $test): Order
{
    InventoryHelper::stockUp($test->tapioca, $test->stock, 100);

    $order = produceOrder($test, $test->tapioca, BillOfMaterialConsumption::WARNING);
    $order->update(['quantity_producing' => 10]);
    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 40, 'is_picked' => false, 'manual_consumption' => true]);

    return $order->refresh();
}

/**
 * Everything a failed Produce must leave alone.
 */
function produceSnapshot(Order $order): array
{
    $moves = DB::table('inventories_moves')
        ->where('raw_material_order_id', $order->id)
        ->orWhere('order_id', $order->id)
        ->orderBy('id');

    return [
        'order' => (array) DB::table('manufacturing_orders')->where('id', $order->id)->first(['state', 'quantity_producing', 'producing_lot_id', 'reservation_state']),
        'moves' => (clone $moves)->get(['id', 'state', 'quantity', 'is_picked'])->toArray(),
        'lines' => DB::table('inventories_move_lines')->whereIn('move_id', (clone $moves)->pluck('id'))->orderBy('id')->get(['id', 'lot_id', 'qty', 'is_picked', 'state'])->toArray(),
        'stock' => DB::table('inventories_product_quantities')->orderBy('id')->get(['id', 'product_id', 'location_id', 'lot_id', 'quantity', 'reserved_quantity'])->toArray(),
        'lots'  => DB::table('inventories_lots')->count(),
    ];
}

function producePage(Order $order)
{
    return Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()]);
}

function produceNotifications(): string
{
    app(NotificationMailbox::class)->flush();

    $notifications = new Notifications;
    $notifications->mount();
    $notifications->pullNotificationsFromSession();

    return $notifications->notifications->map->getBody()->implode(' ');
}

it('changes nothing when the only lot is short', function () {
    InventoryHelper::stockUp($this->charcoal, $this->stock, 30, $this->lot->id);

    $order = produceOrder($this, $this->charcoal, BillOfMaterialConsumption::FLEXIBLE);
    $before = produceSnapshot($order);

    producePage($order)->callAction('done');

    expect(produceNotifications())->toContain('Arang')
        ->and(produceSnapshot($order))->toEqual($before);
});

it('changes nothing when part of the lot is reserved by another order', function () {
    InventoryHelper::stockUp($this->charcoal, $this->stock, 50, $this->lot->id);

    produceOrder($this, $this->charcoal, BillOfMaterialConsumption::FLEXIBLE, 4);

    $order = produceOrder($this, $this->charcoal, BillOfMaterialConsumption::FLEXIBLE);
    $before = produceSnapshot($order);

    producePage($order)->callAction('done');

    expect(produceNotifications())->toContain('Lot/Serial')
        ->and(produceSnapshot($order))->toEqual($before)
        ->and(InventoryHelper::quantOf($this->charcoal, $this->stock))->toBeNull();
});

it('changes nothing when completing the order fails halfway', function () {
    InventoryHelper::stockUp($this->tapioca, $this->stock, 50);

    $order = produceOrder($this, $this->tapioca, BillOfMaterialConsumption::FLEXIBLE);
    $before = produceSnapshot($order);

    Event::listen(OrderDone::class, fn () => throw new Exception('Gagal di tengah'));

    producePage($order)->callAction('done');

    expect(produceNotifications())->toContain('Gagal di tengah')
        ->and(produceSnapshot($order))->toEqual($before);
});

it('changes nothing when the consumption warning is cancelled', function () {
    $order = underConsumedTapiocaOrder($this);
    $before = produceSnapshot($order);

    producePage($order)
        ->mountAction('done')
        ->assertActionMounted('done')
        ->assertMountedActionModalSee('Consumption Warning')
        ->unmountAction();

    expect(produceSnapshot($order))->toEqual($before);
});

it('changes nothing when a confirmed consumption warning fails', function (array $actions) {
    $order = underConsumedTapiocaOrder($this);
    $before = produceSnapshot($order);

    Event::listen(OrderDone::class, fn () => throw new Exception('Gagal di tengah'));

    producePage($order)->callAction(array_map(fn (string $name) => TestAction::make($name), $actions));

    expect(produceNotifications())->toContain('Gagal di tengah')
        ->and(produceSnapshot($order))->toEqual($before);
})->with([
    'confirm'        => [['done']],
    'set quantities' => [['done', 'set-quantities']],
]);

it('completes a confirmed consumption warning with the right quantity', function (array $actions, float $left) {
    $order = underConsumedTapiocaOrder($this);

    producePage($order)->callAction(array_map(fn (string $name) => TestAction::make($name), $actions));

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->tapioca, $this->stock))->toBe($left)
        ->and(InventoryHelper::reserved($this->tapioca, $this->stock))->toBe(0.0);
})->with([
    'confirm'        => [['done'], 60.0],
    'set quantities' => [['done', 'set-quantities'], 50.0],
]);

it('produces after the missing lot stock has arrived', function () {
    $quantity = InventoryHelper::stockUp($this->charcoal, $this->stock, 30, $this->lot->id);

    $order = produceOrder($this, $this->charcoal, BillOfMaterialConsumption::FLEXIBLE);

    producePage($order)->callAction('done');

    $quantity->refresh()->update(['quantity' => 50]);

    ManufacturingFacade::checkAvailabilityManufacturingOrder($order->refresh());

    producePage($order)->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(0.0)
        ->and(InventoryHelper::quantOf($this->charcoal, $this->stock))->toBeNull();
});
