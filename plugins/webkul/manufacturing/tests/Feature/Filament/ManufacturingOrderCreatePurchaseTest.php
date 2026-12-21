<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    foreach (['inventories', 'manufacturing', 'purchases', 'accounts'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }

    foreach (['inventories', 'manufacturing', 'purchases', 'accounts'] as $plugin) {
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
    ]);

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;

    $this->finished = ManufacturingHelper::product();
    $this->component = ManufacturingHelper::product();

    $this->bom = ManufacturingHelper::bom($this->finished, [[$this->component, 2]]);
});

function confirmedOrderWithStock(object $test, float $componentStock)
{
    if ($componentStock > 0) {
        InventoryHelper::stockUp($test->component, $test->stock, $componentStock);
    }

    return ManufacturingHelper::confirm(ManufacturingHelper::order($test->warehouse, $test->finished, $test->bom, 5));
}

it('measures what a component is still short of', function () {
    $order = confirmedOrderWithStock($this, 4);

    expect($order->rawMaterialMoves->sole()->shortageQuantity())->toBe(6.0);
});

it('has no shortage when the stock covers the component', function () {
    $order = confirmedOrderWithStock($this, 10);

    expect($order->rawMaterialMoves->sole()->shortageQuantity())->toBe(0.0);
});

it('offers Create Purchase on a component that is short', function () {
    $order = confirmedOrderWithStock($this, 4);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertSee('Create Purchase');
});

it('does not offer Create Purchase when the components are covered', function () {
    $order = confirmedOrderWithStock($this, 10);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertDontSee('Create Purchase');
});
