<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\ListManufacturingOrders;
use Webkul\Manufacturing\Models\Order;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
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

    FilamentHelper::actingAs([
        'view_any_manufacturing_order',
        'delete_manufacturing_order',
        'delete_any_manufacturing_order',
    ]);

    $this->warehouse = InventoryHelper::warehouse();

    $this->finished = ManufacturingHelper::product();
    $this->component = ManufacturingHelper::product();

    InventoryHelper::stockUp($this->component, $this->warehouse->lotStockLocation, 100);

    $this->bom = ManufacturingHelper::bom($this->finished, [[$this->component, 2]]);
});

function confirmedOrderWithWorkOrder(object $test): Order
{
    $order = ManufacturingHelper::order($test->warehouse, $test->finished, $test->bom, 1);

    ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    return ManufacturingHelper::confirm($order)->refresh();
}

it('deletes a draft manufacturing order', function () {
    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 1);

    Livewire::test(ListManufacturingOrders::class)
        ->callAction(TestAction::make('delete')->table($order))
        ->assertNotified(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.table.actions.delete.notification.title'));

    expect(Order::find($order->id))->toBeNull();
});

it('explains that a confirmed manufacturing order has to be cancelled instead of deleted', function () {
    $order = confirmedOrderWithWorkOrder($this);

    Livewire::test(ListManufacturingOrders::class)
        ->mountAction(TestAction::make('delete')->table($order))
        ->assertMountedActionModalSee(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.table.actions.delete.not-deletable.heading'))
        ->assertMountedActionModalSee('Cancel it instead.');
});

it('keeps a confirmed manufacturing order without a database error when its deletion is forced', function () {
    $order = confirmedOrderWithWorkOrder($this);

    Livewire::test(ListManufacturingOrders::class)
        ->callAction(TestAction::make('delete')->table($order))
        ->assertHasNoErrors();

    expect(Order::find($order->id))->not->toBeNull();
});

it('shows a message instead of a database error when a draft order is still referenced', function () {
    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 1);

    ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    Livewire::test(ListManufacturingOrders::class)
        ->callAction(TestAction::make('delete')->table($order))
        ->assertNotified(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.table.actions.delete.failed.title'));

    expect(Order::find($order->id))->not->toBeNull();
});

it('bulk deletes only the draft orders and reports the confirmed ones', function () {
    $draft = ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 1);
    $confirmed = confirmedOrderWithWorkOrder($this);

    Livewire::test(ListManufacturingOrders::class)
        ->selectTableRecords([$draft->id, $confirmed->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified();

    expect(Order::find($draft->id))->toBeNull()
        ->and(Order::find($confirmed->id))->not->toBeNull();
});
