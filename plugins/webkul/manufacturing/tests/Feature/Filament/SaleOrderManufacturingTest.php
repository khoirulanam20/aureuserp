<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\ViewManufacturingOrder;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Services\SaleOrderManufacturer;
use Webkul\Partner\Models\Partner;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\CreateManufacturingOrdersAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\ViewQuotation;
use Webkul\Support\Models\Country;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../../../sales/tests/Helpers/SaleHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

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

    $this->countries = Country::query()->limit(2)->get();

    $this->customer = Partner::factory()->create([
        'name'       => 'Tanaka Furniture',
        'country_id' => $this->countries->first()->id,
    ]);

    $this->table = ManufacturingHelper::product();
    $this->chair = ManufacturingHelper::product();
    $this->wood = ManufacturingHelper::product();

    ManufacturingHelper::bom($this->table, [[$this->wood, 2]], ['operation_type_id' => null]);
    ManufacturingHelper::bom($this->chair, [[$this->wood, 1]], ['operation_type_id' => null]);

    $this->saleOrder = SaleHelper::order([
        'state'        => OrderState::SALE,
        'partner_id'   => $this->customer->id,
        'warehouse_id' => $this->warehouse->id,
    ]);
});

it('creates one draft manufacturing order per product linked to the sale order', function () {
    SaleHelper::line($this->saleOrder, $this->table, 3, 100);
    SaleHelper::line($this->saleOrder, $this->table, 2, 100);
    SaleHelper::line($this->saleOrder, $this->chair, 4, 50);

    ['created' => $created, 'skipped' => $skipped] = app(SaleOrderManufacturer::class)->createFor($this->saleOrder->refresh());

    expect($created)->toHaveCount(2)
        ->and($skipped)->toBeEmpty();

    $tableOrder = $created->firstWhere('product_id', $this->table->id);

    expect($tableOrder->state)->toBe(ManufacturingOrderState::DRAFT)
        ->and((float) $tableOrder->quantity)->toBe(5.0)
        ->and($tableOrder->sale_order_id)->toBe($this->saleOrder->id)
        ->and($tableOrder->origin)->toBe($this->saleOrder->name)
        ->and($tableOrder->rawMaterialMoves)->toHaveCount(1)
        ->and((float) $tableOrder->rawMaterialMoves->first()->product_uom_qty)->toBe(10.0);
});

it('does not create duplicate manufacturing orders when run twice', function () {
    SaleHelper::line($this->saleOrder, $this->table, 3, 100);

    app(SaleOrderManufacturer::class)->createFor($this->saleOrder->refresh());

    ['created' => $created] = app(SaleOrderManufacturer::class)->createFor($this->saleOrder->refresh());

    expect($created)->toBeEmpty()
        ->and(Order::query()->where('sale_order_id', $this->saleOrder->id)->count())->toBe(1);
});

it('skips products without a bill of material', function () {
    $service = ManufacturingHelper::product(['name' => 'Polish Kit']);

    SaleHelper::line($this->saleOrder, $service, 1, 10);

    ['created' => $created, 'skipped' => $skipped] = app(SaleOrderManufacturer::class)->createFor($this->saleOrder->refresh());

    expect($created)->toBeEmpty()
        ->and($skipped->all())->toBe(['Polish Kit']);
});

it('shows the customer and the current customer country on the manufacturing order', function (string $page) {
    SaleHelper::line($this->saleOrder, $this->table, 1, 100);

    ['created' => $created] = app(SaleOrderManufacturer::class)->createFor($this->saleOrder->refresh());

    Livewire::test($page, ['record' => $created->first()->id])
        ->assertSee('Tanaka Furniture')
        ->assertSee($this->countries->first()->name);

    $this->customer->update(['country_id' => $this->countries->last()->id]);

    Livewire::test($page, ['record' => $created->first()->id])
        ->assertSee($this->countries->last()->name);
})->with([
    'view page' => ViewManufacturingOrder::class,
    'edit page' => EditManufacturingOrder::class,
]);

it('leaves customer and country empty on a manual manufacturing order', function (string $page) {
    $bom = ManufacturingHelper::bom($this->table, [[$this->wood, 1]]);

    $order = ManufacturingHelper::order($this->warehouse, $this->table, $bom, 1);

    expect($order->sale_order_id)->toBeNull();

    Livewire::test($page, ['record' => $order->id])
        ->assertDontSee('Tanaka Furniture');
})->with([
    'view page' => ViewManufacturingOrder::class,
    'edit page' => EditManufacturingOrder::class,
]);

it('creates manufacturing orders from the confirmed sale order page', function () {
    SaleHelper::line($this->saleOrder, $this->table, 2, 100);

    Livewire::test(ViewQuotation::class, ['record' => $this->saleOrder->id])
        ->assertActionVisible(CreateManufacturingOrdersAction::class)
        ->callAction(CreateManufacturingOrdersAction::class)
        ->assertNotified();

    expect(Order::query()->where('sale_order_id', $this->saleOrder->id)->count())->toBe(1);
});

it('hides the create manufacturing orders action on quotations', function () {
    $this->saleOrder->update(['state' => OrderState::DRAFT]);

    Livewire::test(ViewQuotation::class, ['record' => $this->saleOrder->id])
        ->assertActionHidden(CreateManufacturingOrdersAction::class);
});
