<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Webkul\Inventory\Enums\GroupPropagation;
use Webkul\Inventory\Enums\ProcureMethod;
use Webkul\Inventory\Enums\RuleAction;
use Webkul\Inventory\Enums\RuleAuto;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Models\Product as InventoryProduct;
use Webkul\Inventory\Models\Route;
use Webkul\Inventory\Models\Rule;
use Webkul\Inventory\Services\ProcurementRunner;
use Webkul\Inventory\Support\ProcurementOptions;
use Webkul\Inventory\Support\ProcurementRequest;
use Webkul\Partner\Models\Partner;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Product\Models\Product;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Models\Order;
use Webkul\Purchase\Models\ProductSupplier;
use Webkul\Purchase\Services\PurchasingProcurementRunner;
use Webkul\Purchase\Settings\OrderSettings;
use Webkul\Security\Enums\PermissionType;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/PurchaseHelper.php';

beforeEach(function () {
    foreach (['inventories', 'purchases', 'accounts'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }

    foreach (['inventories', 'purchases', 'accounts'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    PurchaseHelper::actingAsAdmin();

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;

    $company = PurchaseHelper::company();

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

    $this->route = $route;
    $this->vendor = PurchaseHelper::partner();
    $this->product = buyableProduct($route);
});

function buyableProduct(Route $route, array $overrides = []): Product
{
    $product = PurchaseHelper::product($overrides);

    InventoryProduct::query()->find($product->id)->routes()->attach($route->id);

    return $product;
}

function vendorPrice(Product $product, $partner, array $overrides = []): ProductSupplier
{
    return ProductSupplier::create(array_merge([
        'product_id'  => $product->id,
        'partner_id'  => $partner->id,
        'price'       => 25,
        'min_qty'     => 0,
        'delay'       => 0,
        'currency_id' => PurchaseHelper::currency()->id,
        'company_id'  => PurchaseHelper::company()->id,
        'uom_id'      => $product->uom_id,
    ], $overrides));
}

function shortageOf(Product $product, $stock, float $quantity, ?string $origin = 'MO/00001'): ProcurementRequest
{
    return new ProcurementRequest(
        product: InventoryProduct::query()->find($product->id),
        quantity: $quantity,
        uom: PurchaseHelper::unitsUom(),
        location: $stock,
        name: 'Replenish',
        origin: $origin,
        company: PurchaseHelper::company(),
        options: ProcurementOptions::make()->plannedAt(now()->addDays(2)),
    );
}

it('creates a draft purchase order for the default vendor of the product', function () {
    vendorPrice($this->product, $this->vendor, ['price' => 25, 'delay' => 5]);
    vendorPrice($this->product, Partner::factory()->create(), ['price' => 10]);

    Inventory::runProcurements(collect([shortageOf($this->product, $this->stock, 10)]));

    $order = Order::query()->with('lines')->sole();

    expect($order->state)->toBe(OrderState::DRAFT)
        ->and($order->partner_id)->toBe($this->vendor->id)
        ->and($order->origin)->toBe('MO/00001')
        ->and($order->operation_type_id)->toBe($this->warehouse->in_type_id)
        ->and($order->lines)->toHaveCount(1)
        ->and((float) $order->lines->first()->product_qty)->toBe(10.0)
        ->and((float) $order->lines->first()->price_unit)->toBe(25.0)
        ->and((float) $order->total_amount)->toBe(250.0)
        ->and((int) round(now()->diffInDays($order->lines->first()->planned_at, true)))->toBe(5);
});

it('applies the purchase taxes of the product to the draft', function () {
    vendorPrice($this->product, $this->vendor, ['price' => 100]);

    $tax = PurchaseHelper::tax(10);

    $this->product->supplierTaxes()->attach($tax->id);

    Inventory::runProcurements(collect([shortageOf($this->product, $this->stock, 2)]));

    $order = Order::query()->sole();

    expect((float) $order->untaxed_amount)->toBe(200.0)
        ->and((float) $order->tax_amount)->toBe(20.0)
        ->and((float) $order->total_amount)->toBe(220.0);
});

it('groups products of the same vendor and origin in one draft and does not buy twice', function () {
    $second = buyableProduct($this->route);

    vendorPrice($this->product, $this->vendor);
    vendorPrice($second, $this->vendor, ['price' => 40]);

    $requests = collect([
        shortageOf($this->product, $this->stock, 3),
        shortageOf($second, $this->stock, 4),
    ]);

    Inventory::runProcurements($requests);
    Inventory::runProcurements($requests);

    $order = Order::query()->with('lines')->sole();

    expect($order->lines)->toHaveCount(2)
        ->and((float) $order->total_amount)->toBe(75.0 + 160.0);
});

it('refuses a product without a valid vendor and creates nothing', function () {
    $covered = buyableProduct($this->route);

    vendorPrice($covered, $this->vendor);
    vendorPrice($this->product, $this->vendor, ['min_qty' => 100]);
    vendorPrice($this->product, $this->vendor, ['ends_at' => now()->subDay()]);

    $run = fn () => Inventory::runProcurements(collect([
        shortageOf($covered, $this->stock, 1),
        shortageOf($this->product, $this->stock, 5),
    ]));

    expect($run)->toThrow(Exception::class, $this->product->name)
        ->and(Order::query()->count())->toBe(0);
});

it('lets the purchasing team confirm the draft through the existing workflow', function () {
    vendorPrice($this->product, $this->vendor);

    Inventory::runProcurements(collect([shortageOf($this->product, $this->stock, 6)]));

    $order = PurchaseHelper::confirm(Order::query()->sole());

    expect($order->state)->toBe(OrderState::PURCHASE)
        ->and($order->operations)->toHaveCount(1);
});

it('sends the draft to approval when order approval is on and the buyer cannot approve', function () {
    $settings = settings(OrderSettings::class);
    $settings->enable_order_approval = true;
    $settings->order_validation_amount = 0;
    $settings->save();

    vendorPrice($this->product, $this->vendor);

    Inventory::runProcurements(collect([shortageOf($this->product, $this->stock, 6)]));

    Auth::user()->forceFill(['resource_permission' => PermissionType::INDIVIDUAL])->saveQuietly();

    expect(PurchaseHelper::confirm(Order::query()->sole())->state)->toBe(OrderState::TO_APPROVE);

    Auth::user()->forceFill(['resource_permission' => PermissionType::GLOBAL])->saveQuietly();

    expect(PurchaseHelper::confirm(Order::query()->sole())->state)->toBe(OrderState::PURCHASE);
});

it('keeps the freight on the order without changing its total', function () {
    $order = PurchaseHelper::order(['freight_amount' => 1500]);

    PurchaseHelper::line($order, $this->product, qty: 2, priceUnit: 100);

    $order = PurchaseHelper::compute($order);

    expect((float) $order->refresh()->freight_amount)->toBe(1500.0)
        ->and((float) $order->total_amount)->toBe(200.0);
});

it('wraps the bound procurement runner instead of replacing it', function () {
    expect(app(ProcurementRunner::class))->toBeInstanceOf(PurchasingProcurementRunner::class);
});
