<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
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

    $settings = settings(OperationSettings::class);
    $settings->enable_work_orders = true;
    $settings->save();

    $product = ManufacturingHelper::product();
    $bom = ManufacturingHelper::bom($product, [
        [ManufacturingHelper::product(), 1],
        [ManufacturingHelper::product(), 2],
    ]);

    $this->order = ManufacturingHelper::order(InventoryHelper::warehouse(), $product, $bom, 5);
    ManufacturingHelper::workOrder($this->order, ManufacturingHelper::workCenter());
});

function editClosedOrder(object $test): mixed
{
    return Livewire::test(EditManufacturingOrder::class, ['record' => $test->order->getRouteKey()])->assertOk();
}

it('locks components and work orders on a done or canceled order', function (ManufacturingOrderState $state) {
    $this->order->forceFill(['state' => $state])->saveQuietly();

    $form = editClosedOrder($this)->instance()->form;

    foreach (['rawMaterialMoves', 'workOrders'] as $name) {
        $repeater = $form->getFlatFields(withHidden: true)[$name];

        expect($repeater->isDeletable())->toBeFalse()
            ->and($repeater->isAddable())->toBeFalse()
            ->and($repeater->isDisabled())->toBeTrue();
    }
})->with([ManufacturingOrderState::DONE, ManufacturingOrderState::CANCEL]);

it('keeps the components when a tab opened before the order was done removes a row and saves', function () {
    $staleTab = editClosedOrder($this);

    $moves = $staleTab->get('data.rawMaterialMoves');

    expect($moves)->toHaveCount(2);

    array_pop($moves);

    $staleTab->set('data.rawMaterialMoves', $moves);

    $this->order->forceFill(['state' => ManufacturingOrderState::DONE])->saveQuietly();

    $staleTab->call('save')->assertHasNoFormErrors();

    expect($this->order->rawMaterialMoves()->count())->toBe(2);
});

it('still removes a component from a draft order', function () {
    $form = editClosedOrder($this);

    $moves = $form->get('data.rawMaterialMoves');

    array_pop($moves);

    $form->set('data.rawMaterialMoves', $moves)->call('save')->assertHasNoFormErrors();

    expect($this->order->rawMaterialMoves()->count())->toBe(1);
});
