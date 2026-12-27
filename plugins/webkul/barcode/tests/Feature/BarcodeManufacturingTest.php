<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Webkul\Barcode\Livewire\ManufacturingOrder;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../../manufacturing/tests/Helpers/ManufacturingHelper.php';

beforeEach(function () {
    foreach (['products', 'inventories', 'manufacturing', 'barcode'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }

    foreach (['products', 'inventories', 'manufacturing', 'barcode'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    if (! Route::has('barcode.dashboard')) {
        require base_path('plugins/webkul/barcode/routes/web.php');

        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    ManufacturingHelper::actingAsAdmin();

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;
    $this->component = ManufacturingHelper::product(['name' => 'Tapioka']);

    $finished = ManufacturingHelper::product();

    $this->order = ManufacturingHelper::order(
        $this->warehouse,
        $finished,
        ManufacturingHelper::bom($finished, [[$this->component, 5]]),
        10,
    );
});

it('refuses to complete an order whose components are short', function () {
    InventoryHelper::stockUp($this->component, $this->stock, 30);

    ManufacturingHelper::confirm($this->order);

    $page = Livewire::test(ManufacturingOrder::class, ['order' => $this->order->refresh()])
        ->call('executeAction', 'done')
        ->assertSet('noticeColor', 'danger');

    expect($page->get('notice'))->toContain('Tapioka (needs 50 ')
        ->and($this->order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and(InventoryHelper::onHand($this->component, $this->stock))->toBe(30.0)
        ->and(InventoryHelper::reserved($this->component, $this->stock))->toBe(30.0);
});

it('completes an order whose components are in stock', function () {
    InventoryHelper::stockUp($this->component, $this->stock, 50);

    ManufacturingHelper::confirm($this->order);

    Livewire::test(ManufacturingOrder::class, ['order' => $this->order->refresh()])
        ->call('executeAction', 'done');

    expect($this->order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->component, $this->stock))->toBe(0.0);
});

it('refuses more output than the components of an actual-quantity order', function () {
    $this->order->billOfMaterial->update(['uses_actual_quantity' => true]);

    InventoryHelper::stockUp($this->component, $this->stock, 100);

    ManufacturingHelper::confirm($this->order);

    $page = Livewire::test(ManufacturingOrder::class, ['order' => $this->order->refresh()])
        ->set('quantityProducing', 60)
        ->call('executeAction', 'done')
        ->assertSet('noticeColor', 'danger');

    expect($page->get('notice'))->toBe('Output (60 Units) cannot exceed the components consumed (50 Units).')
        ->and($this->order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $this->order->quantity_producing)->toBe(0.0);
});

it('asks to press Done again before using stock reserved for another order', function () {
    InventoryHelper::stockUp($this->component, $this->stock, 50);

    $owner = ManufacturingHelper::confirm(ManufacturingHelper::order($this->warehouse, $this->order->product, $this->order->billOfMaterial, 10));

    ManufacturingHelper::confirm($this->order);

    $page = Livewire::test(ManufacturingOrder::class, ['order' => $this->order->refresh()])
        ->call('executeAction', 'done')
        ->assertSet('noticeColor', 'warning');

    expect($page->get('notice'))->toContain('Tapioka (50 ')->toContain($owner->refresh()->name)
        ->and($this->order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $owner->rawMaterialMoves->first()->quantity)->toBe(50.0);

    $page->call('executeAction', 'done');

    expect($this->order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $owner->refresh()->rawMaterialMoves->first()->quantity)->toBe(0.0)
        ->and(InventoryHelper::onHand($this->component, $this->stock))->toBe(0.0);
});
