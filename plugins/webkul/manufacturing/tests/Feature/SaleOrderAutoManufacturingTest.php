<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Inventory\Enums\OperationState;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Models\Product as InventoryProduct;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Models\Warehouse as ManufacturingWarehouse;
use Webkul\Manufacturing\Services\SaleOrderManufacturer;
use Webkul\Partner\Models\Partner;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\ViewQuotation;
use Webkul\Support\Models\Country;

require_once __DIR__.'/../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../../sales/tests/Helpers/SaleHelper.php';
require_once __DIR__.'/../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('sales');
    TestBootstrapHelper::ensurePluginInstalled('manufacturing');

    foreach (['inventories', 'sales', 'manufacturing'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    ManufacturingHelper::actingAsAdmin();

    $this->warehouse = InventoryHelper::warehouse();

    $this->country = Country::query()->first();

    $this->customer = Partner::factory()->create([
        'name'       => 'Tanaka Charcoal',
        'country_id' => $this->country->id,
    ]);

    $this->briquette = ManufacturingHelper::product(['name' => 'Coconut Briquette']);
    $this->charcoal = ManufacturingHelper::product(['name' => 'Coconut Charcoal']);

    ManufacturingHelper::bom($this->briquette, [[$this->charcoal, 2]], ['operation_type_id' => null]);

    $this->useManufactureRoute = function ($product): void {
        InventoryProduct::query()->find($product->id)->routes()->attach(
            ManufacturingWarehouse::resolveManufactureRouteId(InventoryHelper::company()->id)
        );
    };

    $this->confirmOrderFor = function ($product, float $qty) {
        $order = SaleHelper::order([
            'partner_id'   => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
        ]);

        SaleHelper::line($order, $product, $qty, 100);

        return SaleHelper::confirm($order);
    };
});

it('creates a draft manufacturing order chained to the delivery when a sale order is confirmed', function () {
    ($this->useManufactureRoute)($this->briquette);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    $manufacturingOrder = Order::query()->where('sale_order_id', $saleOrder->id)->sole();

    expect($manufacturingOrder->state)->toBe(ManufacturingOrderState::DRAFT)
        ->and($manufacturingOrder->product_id)->toBe($this->briquette->id)
        ->and((float) $manufacturingOrder->quantity)->toBe(5.0)
        ->and($manufacturingOrder->origin)->toContain($saleOrder->name)
        ->and($manufacturingOrder->saleOrder->partner->country_id)->toBe($this->country->id)
        ->and((float) $manufacturingOrder->rawMaterialMoves->first()->product_uom_qty)->toBe(10.0);

    $deliveryMove = SaleHelper::customerDelivery($saleOrder->refresh())->moves->first();

    expect($deliveryMove->state)->toBe(MoveState::WAITING)
        ->and($manufacturingOrder->finishedMoves->first()->moveDestinations->pluck('id')->all())->toBe([$deliveryMove->id]);
});

it('changes the quantity of an actual quantity draft from a sale order', function (float $quantity, ?float $typed, float $expected) {
    $ground = ManufacturingHelper::product(['name' => 'Hasil Giling']);

    ManufacturingHelper::bom($ground, [[$this->charcoal, 1]], ['operation_type_id' => null, 'uses_actual_quantity' => true]);

    ($this->useManufactureRoute)($ground);

    $manufacturingOrder = Order::query()->where('sale_order_id', ($this->confirmOrderFor)($ground, 50)->id)->sole();

    $toConsume = 'data.rawMaterialMoves.record-'.$manufacturingOrder->rawMaterialMoves->sole()->id.'.product_uom_qty';

    $page = Livewire::test(EditManufacturingOrder::class, ['record' => $manufacturingOrder->getRouteKey()])
        ->assertSet($toConsume, 50);

    if ($typed !== null) {
        $page->set($toConsume, $typed);
    }

    $page->set('data.quantity', $quantity)
        ->assertSet($toConsume, $expected)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $manufacturingOrder->refresh()->quantity)->toBe($quantity)
        ->and((float) $manufacturingOrder->rawMaterialMoves()->sole()->product_uom_qty)->toBe($expected);
})->with([
    'raised'                       => [60.0, null, 60.0],
    'lowered'                      => [40.0, null, 40.0],
    'raised with a typed number'   => [60.0, 70.0, 70.0],
    'lowered with a typed number'  => [40.0, 45.0, 45.0],
]);

it('makes the delivery ready once the manufacturing order is done', function () {
    ($this->useManufactureRoute)($this->briquette);

    InventoryHelper::addProductQuantity(InventoryProduct::query()->find($this->charcoal->id), $this->warehouse->lotStockLocation, 10);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    ManufacturingHelper::produce(ManufacturingHelper::confirm(Order::query()->where('sale_order_id', $saleOrder->id)->sole()));

    expect(SaleHelper::customerDelivery($saleOrder->refresh())->moves->first()->refresh()->state)
        ->toBe(MoveState::ASSIGNED);
});

it('keeps the delivery chained when the draft manufacturing order is edited before production', function () {
    ($this->useManufactureRoute)($this->briquette);

    InventoryHelper::addProductQuantity(InventoryProduct::query()->find($this->charcoal->id), $this->warehouse->lotStockLocation, 20);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    $manufacturingOrder = Order::query()->where('sale_order_id', $saleOrder->id)->sole();

    $manufacturingOrder->update(['quantity' => 6]);

    $manufacturingOrder->update(['quantity' => 5]);

    $deliveryMove = SaleHelper::customerDelivery($saleOrder->refresh())->moves->first();

    expect($manufacturingOrder->finishedMoves()->sole()->moveDestinations->pluck('id')->all())->toBe([$deliveryMove->id]);

    ManufacturingHelper::produce(ManufacturingHelper::confirm($manufacturingOrder));

    expect($deliveryMove->refresh()->state)->toBe(MoveState::ASSIGNED)
        ->and($deliveryMove->operation->state)->toBe(OperationState::ASSIGNED);
});

it('reserves the produced lot when an edited manufacturing order yields less than ordered', function () {
    ($this->useManufactureRoute)($this->briquette);

    $this->briquette->update(['tracking' => ProductTracking::LOT]);

    InventoryHelper::addProductQuantity(InventoryProduct::query()->find($this->charcoal->id), $this->warehouse->lotStockLocation, 200);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 100);

    $manufacturingOrder = Order::query()->where('sale_order_id', $saleOrder->id)->sole();

    $manufacturingOrder->update(['quantity' => 98]);

    $manufacturingOrder = ManufacturingHelper::produce(ManufacturingHelper::confirm($manufacturingOrder));

    $deliveryMove = SaleHelper::customerDelivery($saleOrder->refresh())->moves->first();

    expect($deliveryMove->state)->toBe(MoveState::PARTIALLY_ASSIGNED)
        ->and((float) $deliveryMove->quantity)->toBe(98.0)
        ->and($deliveryMove->lines->pluck('lot_id')->all())->toBe([$manufacturingOrder->producing_lot_id])
        ->and($deliveryMove->operation->state)->toBe(OperationState::ASSIGNED);
});

it('relinks a delivery that already lost its manufacturing order so its stock can be reserved', function () {
    ($this->useManufactureRoute)($this->briquette);

    InventoryHelper::addProductQuantity(InventoryProduct::query()->find($this->charcoal->id), $this->warehouse->lotStockLocation, 10);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    $manufacturingOrder = Order::query()->where('sale_order_id', $saleOrder->id)->sole();

    $manufacturingOrder->finishedMoves()->sole()->moveDestinations()->detach();

    ManufacturingHelper::produce(ManufacturingHelper::confirm($manufacturingOrder));

    $delivery = SaleHelper::customerDelivery($saleOrder->refresh());

    expect(Inventory::reserveTransfer($delivery)->refresh()->state)->toBe(OperationState::WAITING);

    (require base_path('plugins/webkul/manufacturing/database/migrations/2026_12_26_000001_relink_deliveries_to_manufacturing_orders.php'))->up();

    expect(Inventory::reserveTransfer($delivery->refresh())->refresh()->state)->toBe(OperationState::ASSIGNED)
        ->and((float) $delivery->moves()->sole()->quantity)->toBe(5.0);
});

it('does not create a manufacturing order for a product without the manufacture route', function () {
    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    expect(Order::query()->where('sale_order_id', $saleOrder->id)->exists())->toBeFalse()
        ->and(SaleHelper::customerDelivery($saleOrder->refresh()))->not->toBeNull();
});

it('reports a missing bill of material when confirming', function () {
    $withoutBom = ManufacturingHelper::product(['name' => 'Hexagon Briquette']);

    ($this->useManufactureRoute)($withoutBom);

    expect(fn () => ($this->confirmOrderFor)($withoutBom, 1))
        ->toThrow(Exception::class, 'Hexagon Briquette');
});

it('does not duplicate the automatic order from the manual button', function () {
    ($this->useManufactureRoute)($this->briquette);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    ['created' => $created] = app(SaleOrderManufacturer::class)->createFor($saleOrder->refresh());

    expect($created)->toBeEmpty()
        ->and(Order::query()->where('sale_order_id', $saleOrder->id)->count())->toBe(1);
});

it('links the manufacturing order number on the quotation', function () {
    ($this->useManufactureRoute)($this->briquette);

    $saleOrder = ($this->confirmOrderFor)($this->briquette, 5);

    $manufacturingOrder = Order::query()->where('sale_order_id', $saleOrder->id)->sole();

    Livewire::test(ViewQuotation::class, ['record' => $saleOrder->id])
        ->assertSee($manufacturingOrder->name);
});
