<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Models\Order;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('manufacturing');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    $this->permissions = [
        'view_any_manufacturing_order',
        'view_manufacturing_order',
        'update_manufacturing_order',
    ];

    FilamentHelper::actingAs([...$this->permissions, 'create_manufacturing_order']);

    $this->warehouse = InventoryHelper::warehouse();

    $this->finished = ManufacturingHelper::product();
    $this->component = ManufacturingHelper::product();
    $this->material = ManufacturingHelper::product();

    $this->bom = ManufacturingHelper::bom($this->finished, [[$this->component, 2]]);

    $this->orderWithStock = function (float $stock): Order {
        if ($stock > 0) {
            InventoryHelper::stockUp($this->component, $this->warehouse->lotStockLocation, $stock);
        }

        return ManufacturingHelper::confirm(ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5));
    };

    $this->editPage = fn (Order $order) => Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])->assertOk();

    $this->createAction = fn (Order $order): TestAction => TestAction::make('createManufacturingOrder')
        ->schemaComponent('rawMaterialMoves')
        ->arguments(['item' => 'record-'.$order->rawMaterialMoves->sole()->id]);
});

it('creates one draft manufacturing order for the missing quantity of a component', function () {
    ManufacturingHelper::bom($this->component, [[$this->material, 3]], ['operation_type_id' => null]);

    $order = ($this->orderWithStock)(4);
    $action = ($this->createAction)($order);

    ($this->editPage)($order)
        ->assertActionVisible($action)
        ->callAction($action)
        ->assertNotified()
        ->assertActionHidden($action);

    $created = Order::query()->where('product_id', $this->component->id)->sole();

    expect($created->state)->toBe(ManufacturingOrderState::DRAFT)
        ->and((float) $created->quantity)->toBe(6.0)
        ->and($created->origin)->toBe($order->name)
        ->and($created->company_id)->toBe($order->company_id)
        ->and($created->rawMaterialMoves->sole()->product_id)->toBe($this->material->id)
        ->and((float) $created->rawMaterialMoves->sole()->product_uom_qty)->toBe(18.0)
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED);
});

it('offers the action again once the created order is cancelled', function () {
    ManufacturingHelper::bom($this->component, [[$this->material, 3]], ['operation_type_id' => null]);

    $order = ($this->orderWithStock)(4);
    $action = ($this->createAction)($order);

    ($this->editPage)($order)->callAction($action);

    Order::query()->where('product_id', $this->component->id)->sole()->update(['state' => ManufacturingOrderState::CANCEL]);

    ($this->editPage)($order)->assertActionVisible($action);
});

it('warns and creates nothing when the component has no bill of material', function () {
    $order = ($this->orderWithStock)(4);
    $action = ($this->createAction)($order);

    ($this->editPage)($order)
        ->assertActionVisible($action)
        ->mountAction($action)
        ->assertActionNotMounted()
        ->assertNotified('Cannot create a manufacturing order');

    expect(Order::query()->where('product_id', $this->component->id)->exists())->toBeFalse();
});

it('hides the action when the component is covered by stock', function () {
    ManufacturingHelper::bom($this->component, [[$this->material, 3]], ['operation_type_id' => null]);

    $order = ($this->orderWithStock)(10);

    ($this->editPage)($order)->assertActionHidden(($this->createAction)($order));
});

it('hides the action from users who cannot create manufacturing orders', function () {
    ManufacturingHelper::bom($this->component, [[$this->material, 3]], ['operation_type_id' => null]);

    $order = ($this->orderWithStock)(4);

    FilamentHelper::actingAs($this->permissions);

    ($this->editPage)($order)->assertActionHidden(($this->createAction)($order));
});
