<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\GroupPropagation;
use Webkul\Inventory\Enums\ManufactureStep;
use Webkul\Inventory\Enums\ProcureMethod;
use Webkul\Inventory\Enums\RuleAction;
use Webkul\Inventory\Enums\RuleAuto;
use Webkul\Inventory\Models\Product as InventoryProduct;
use Webkul\Inventory\Models\Route;
use Webkul\Inventory\Models\Rule;
use Webkul\Inventory\Services\ProcurementRunner;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Partner\Models\Partner;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Models\Order as PurchaseOrder;
use Webkul\Purchase\Models\ProductSupplier;
use Webkul\Purchase\Services\PurchasingProcurementRunner;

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

    FilamentHelper::actingAs(['view_any_manufacturing_order', 'view_manufacturing_order', 'update_manufacturing_order']);

    $this->warehouse = ManufacturingHelper::multiStepWarehouse(ManufactureStep::TWO_STEPS);
    $this->stock = $this->warehouse->lotStockLocation;

    Rule::query()
        ->where('source_location_id', $this->stock->id)
        ->where('destination_location_id', $this->warehouse->pbm_loc_id)
        ->update(['procure_method' => ProcureMethod::MTS_ELSE_MTO]);

    $company = ManufacturingHelper::company();

    $route = Route::create([
        'name'               => 'Buy',
        'product_selectable' => true,
        'company_id'         => $company->id,
        'creator_id'         => Auth::id(),
    ]);

    Rule::create([
        'sort'                     => 1,
        'route_sort'               => 1,
        'name'                     => $this->warehouse->code.': Buy',
        'group_propagation_option' => GroupPropagation::PROPAGATE,
        'action'                   => RuleAction::BUY,
        'procure_method'           => ProcureMethod::MAKE_TO_STOCK,
        'auto'                     => RuleAuto::MANUAL,
        'destination_location_id'  => $this->stock->id,
        'route_id'                 => $route->id,
        'operation_type_id'        => $this->warehouse->in_type_id,
        'warehouse_id'             => $this->warehouse->id,
        'company_id'               => $company->id,
        'creator_id'               => Auth::id(),
    ]);

    $this->finished = ManufacturingHelper::product();
    $this->component = ManufacturingHelper::product();

    InventoryProduct::query()->find($this->component->id)->routes()->attach($route->id);

    $this->vendor = Partner::factory()->create();

    ProductSupplier::create([
        'product_id'  => $this->component->id,
        'partner_id'  => $this->vendor->id,
        'price'       => 12,
        'min_qty'     => 0,
        'delay'       => 2,
        'currency_id' => $company->currency_id,
        'uom_id'      => $this->component->uom_id,
    ]);

    $this->bom = ManufacturingHelper::bom($this->finished, [[$this->component, 2]]);
});

it('drafts a purchase to the default vendor for the component the stock does not cover', function () {
    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5);

    $order = ManufacturingHelper::confirm($order);

    $purchase = PurchaseOrder::query()->with('lines')->sole();

    expect($order->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and($purchase->state)->toBe(OrderState::DRAFT)
        ->and($purchase->partner_id)->toBe($this->vendor->id)
        ->and($purchase->lines->sole()->product_id)->toBe($this->component->id)
        ->and((float) $purchase->lines->sole()->product_qty)->toBe(10.0)
        ->and((float) $purchase->total_amount)->toBe(120.0);
});

it('buys only the quantity that the stock leaves short', function () {
    InventoryHelper::stockUp($this->component, $this->stock, 4);

    ManufacturingHelper::confirm(ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5));

    expect((float) PurchaseOrder::query()->with('lines')->sole()->lines->sole()->product_qty)->toBe(6.0);
});

it('buys nothing when the stock covers the components', function () {
    InventoryHelper::stockUp($this->component, $this->stock, 10);

    ManufacturingHelper::confirm(ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5));

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('stops the confirmation when the short component has no vendor', function () {
    ProductSupplier::query()->where('product_id', $this->component->id)->delete();

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5);

    expect(fn () => ManufacturingHelper::confirm($order))->toThrow(Exception::class, $this->component->name)
        ->and(PurchaseOrder::query()->count())->toBe(0);
});

it('keeps manufacturing the products on a manufacture rule next to the buy rules', function () {
    expect(app(ProcurementRunner::class))
        ->toBeInstanceOf(PurchasingProcurementRunner::class);

    $reflection = new ReflectionProperty(PurchasingProcurementRunner::class, 'inner');

    expect($reflection->getValue(app(ProcurementRunner::class)))
        ->toBeInstanceOf(Webkul\Manufacturing\Services\ProcurementRunner::class);
});

it('reports the missing vendor as a notification instead of an exception page', function () {
    ProductSupplier::query()->where('product_id', $this->component->id)->delete();

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])
        ->callAction('confirm')
        ->assertNotified();

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DRAFT)
        ->and(PurchaseOrder::query()->count())->toBe(0);
});

it('does not offer Create Purchase for a shortage the automatic draft already buys', function () {
    $order = ManufacturingHelper::confirm(ManufacturingHelper::order($this->warehouse, $this->finished, $this->bom, 5));

    $purchase = PurchaseOrder::query()->sole();

    expect($purchase->origin)->toBe($order->name);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertDontSee('Create Purchase')
        ->assertSee('On order: 10 Units');
});
