<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\ViewManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\WorkOrderResource\Pages\ListWorkOrders;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Services\LotNumberService;
use Webkul\Manufacturing\Settings\OperationSettings;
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
        'view_manufacturing_order',
        'update_manufacturing_order',
        'view_any_manufacturing_work::order',
    ]);

    $operationSettings = settings(OperationSettings::class);
    $operationSettings->enable_work_orders = true;
    $operationSettings->save();

    $this->warehouse = InventoryHelper::warehouse();
});

dataset('manufacturing order pages with lot column', [
    'edit' => [EditManufacturingOrder::class],
    'view' => [ViewManufacturingOrder::class],
]);

/**
 * @return array{0: Order, 1: ?string}
 */
function lotColumnOrder(object $test, bool $generateLot): array
{
    $company = ManufacturingHelper::company();

    LotNumberService::ensureSequences($company);

    $finishedGoods = LotNumberService::ensureBatchCategories()['Finished Goods'];

    $product = ManufacturingHelper::product([
        'tracking'    => ProductTracking::LOT,
        'category_id' => $finishedGoods->id,
    ]);

    $bom = ManufacturingHelper::bom($product, [[ManufacturingHelper::product(), 1]]);
    $order = ManufacturingHelper::order($test->warehouse, $product, $bom, 1);
    $order->update(['producing_lot_id' => null]);

    ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());

    if ($generateLot) {
        $order->generateLot();
    }

    return [$order->refresh(), $order->producingLot?->name];
}

it('shows the batch number in the lot/serial column of the work orders tab', function (string $page) {
    [$order, $lotName] = lotColumnOrder($this, generateLot: true);

    expect($lotName)->toStartWith(LotNumberService::companyCode(ManufacturingHelper::company()).'/FG/');

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->assertSee(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.lot-serial'))
        ->assertSee($lotName);
})->with('manufacturing order pages with lot column');

it('shows a dash in the lot/serial column before a lot is generated', function (string $page) {
    [$order] = lotColumnOrder($this, generateLot: false);

    Livewire::test($page, ['record' => $order->getRouteKey()])
        ->assertSee(__('manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.work-orders.columns.lot-serial'))
        ->assertDontSee(LotNumberService::companyCode(ManufacturingHelper::company()).'/FG/');
})->with('manufacturing order pages with lot column');

it('shows the batch number in the lot/serial column of the work orders list by default', function () {
    [$order, $lotName] = lotColumnOrder($this, generateLot: true);

    Livewire::test(ListWorkOrders::class)
        ->assertTableColumnVisible('manufacturingOrder.producingLot.name')
        ->assertTableColumnStateSet('manufacturingOrder.producingLot.name', $lotName, $order->workOrders()->first());
});
