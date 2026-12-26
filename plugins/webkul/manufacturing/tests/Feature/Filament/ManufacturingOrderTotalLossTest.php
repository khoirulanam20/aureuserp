<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Manufacturing\Facades\Manufacturing;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\CreateManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Settings\OperationSettings;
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

    $operationSettings = settings(OperationSettings::class);
    $operationSettings->max_total_loss_percent = 25;
    $operationSettings->save();

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;

    $this->charcoal = ManufacturingHelper::product(['name' => 'Arang', 'tracking' => ProductTracking::LOT]);
    $this->ground = ManufacturingHelper::product(['name' => 'Hasil Giling', 'tracking' => ProductTracking::LOT]);
    $this->briquette = ManufacturingHelper::product(['name' => 'Briket', 'tracking' => ProductTracking::LOT]);

    $actual = ['operation_type_id' => $this->warehouse->manu_type_id, 'uses_actual_quantity' => true];

    $this->millingBom = ManufacturingHelper::bom($this->ground, [[$this->charcoal, 1]], $actual);
    $this->briquetteBom = ManufacturingHelper::bom($this->briquette, [[$this->ground, 1]], $actual);

    InventoryHelper::stockUp($this->charcoal, $this->stock, 100, InventoryHelper::lot($this->charcoal, 'ARANG-001')->id);
});

/**
 * Confirms an actual-quantity order with weighed numbers, so its component lot is reserved.
 */
function weighedOrder(object $test, $product, $bom, float $component, float $output): Order
{
    $order = ManufacturingHelper::order($test->warehouse, $product, $bom, $output);
    $order->update(['producing_lot_id' => null]);
    $order->rawMaterialMoves->first()->update(['product_uom_qty' => $component]);

    ManufacturingHelper::confirm($order);

    return $order->refresh();
}

/**
 * Mills 100 kg charcoal of lot ARANG-001 into 80 kg, then confirms a briquette order on that lot.
 */
function briquetteOrder(object $test, float $briquettes): Order
{
    $milling = weighedOrder($test, $test->ground, $test->millingBom, 100, 80);
    $milling->setQuantities();
    ManufacturingHelper::produce($milling, 80);

    return weighedOrder($test, $test->briquette, $test->briquetteBom, 80, $briquettes);
}

function totalLossNotes(Order $order): int
{
    return $order->messages()->where('type', 'note')->where('body', 'like', '%ARANG-001%')->count();
}

it('shows only the process loss on a milling order', function () {
    $milling = weighedOrder($this, $this->ground, $this->millingBom, 100, 80);

    expect($milling->totalLoss())->toBeNull();

    Livewire::test(EditManufacturingOrder::class, ['record' => $milling->getRouteKey()])
        ->assertSee('Process Loss')
        ->assertSee('20 kg (20%)')
        ->assertDontSee('Total Loss');
});

it('warns and logs to chatter when the total loss of the lot is above the limit', function () {
    $briquette = briquetteOrder($this, 70);

    expect($briquette->totalLoss())->toMatchArray(['lot' => 'ARANG-001', 'input' => 100.0, 'loss' => 30.0]);

    Livewire::test(EditManufacturingOrder::class, ['record' => $briquette->getRouteKey()])
        ->assertSee('Total loss above limit')
        ->assertSee('Lot ARANG-001: total loss 30 kg (30%) is above the 25% limit. Process loss: 10 kg (12.5%).')
        ->call('save')
        ->assertHasNoFormErrors();

    expect(totalLossNotes($briquette))->toBe(1);
});

it('stays quiet when the total loss is within the limit', function () {
    $briquette = briquetteOrder($this, 78);

    Livewire::test(EditManufacturingOrder::class, ['record' => $briquette->getRouteKey()])
        ->assertSee('Total Loss')
        ->assertSee('22 kg (22%)')
        ->assertDontSee('Total loss above limit')
        ->call('save');

    expect(totalLossNotes($briquette))->toBe(0);
});

it('follows the limit set by the admin', function () {
    $operationSettings = settings(OperationSettings::class);
    $operationSettings->max_total_loss_percent = 35;
    $operationSettings->save();

    expect(briquetteOrder($this, 70)->totalLossWarning())->toBeNull();
});

it('logs to chatter when a briquette order above the limit is produced', function () {
    $briquette = briquetteOrder($this, 70);
    $briquette->setQuantities();

    ManufacturingHelper::produce($briquette, 70);

    expect(totalLossNotes($briquette))->toBe(1);
});

it('ignores the rest of a lot that other orders consumed', function () {
    $milling = weighedOrder($this, $this->ground, $this->millingBom, 100, 80);
    $milling->setQuantities();
    ManufacturingHelper::produce($milling, 80);

    $first = weighedOrder($this, $this->briquette, $this->briquetteBom, 70, 60);
    $first->setQuantities();
    ManufacturingHelper::produce($first, 60);

    $second = weighedOrder($this, $this->briquette, $this->briquetteBom, 10, 9.5);

    expect($second->totalLoss())->toMatchArray(['lot' => 'ARANG-001', 'input' => 12.5, 'loss' => 3.0, 'percent' => 24.0])
        ->and($second->totalLossWarning())->toBeNull();

    $second->update(['quantity' => 8]);

    expect($second->totalLossWarning())->toContain('total loss 4.5 kg (36%)');
});

it('shows no total loss on a new order before a lot is reserved', function () {
    Manufacturing::cancelManufacturingOrder(briquetteOrder($this, 70));

    Livewire::test(CreateManufacturingOrder::class)
        ->fillForm(['product_id' => $this->briquette->id, 'bill_of_material_id' => $this->briquetteBom->id, 'quantity' => 10])
        ->assertSee('Process Loss')
        ->assertDontSee('Total Loss')
        ->assertDontSee('Total loss above limit');

    $draft = ManufacturingHelper::order($this->warehouse, $this->briquette, $this->briquetteBom, 10);

    Livewire::test(EditManufacturingOrder::class, ['record' => $draft->getRouteKey()])
        ->assertDontSee('Total Loss')
        ->assertDontSee('Total loss above limit');
});
