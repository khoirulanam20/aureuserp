<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\OverviewManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Products\Resources\BillsOfMaterialResource\Pages\BillOfMaterialOverview;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Support\Models\Currency;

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

    $warehouse = InventoryHelper::warehouse();

    ManufacturingHelper::company()->update(['currency_id' => Currency::findByCode('IDR')->id]);

    $component = ManufacturingHelper::product(['cost' => 1234]);
    $finished = ManufacturingHelper::product();

    $this->bom = ManufacturingHelper::bom($finished, [[$component, 1]], ['operation_type_id' => $warehouse->manu_type_id]);
    $this->order = ManufacturingHelper::order($warehouse, $finished, $this->bom, 1);
});

it('shows manufacturing order costs in the company currency', function () {
    Livewire::test(OverviewManufacturingOrder::class, ['record' => $this->order->getRouteKey()])
        ->assertSee(money(1234, 'IDR'))
        ->assertDontSee('$1,234.00')
        ->assertDontSee('$0.00');
});

it('shows bill of material costs in the company currency', function () {
    Livewire::test(BillOfMaterialOverview::class, ['record' => $this->bom->getRouteKey()])
        ->assertSee(money(1234, 'IDR'))
        ->assertDontSee('$1,234.00')
        ->assertDontSee('$0.00');
});
