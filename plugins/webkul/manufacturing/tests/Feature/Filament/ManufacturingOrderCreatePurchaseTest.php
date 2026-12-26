<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\DeliveryStep;
use Webkul\Inventory\Enums\ReceptionStep;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Manufacturing\Facades\Manufacturing;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Models\Order as PurchaseOrder;
use Webkul\Purchase\Models\ProductSupplier;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/CompanyHelper.php';
require_once __DIR__.'/../../../../purchases/tests/Helpers/PurchaseHelper.php';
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

/**
 * A purchase order for the component, created from the manufacturing order's Create Purchase link.
 */
function purchaseFor(object $test, string $origin, float $quantity, array $overrides = [], array $line = []): PurchaseOrder
{
    $purchase = PurchaseHelper::order(array_merge([
        'origin'            => $origin,
        'operation_type_id' => $test->warehouse->in_type_id,
    ], $overrides));

    PurchaseHelper::line($purchase, $test->component, $quantity, 10)->update($line);

    return $purchase->refresh();
}

function componentsTab($order)
{
    return Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])->assertOk();
}

it('replaces Create Purchase with the open purchase once the shortage is on order', function () {
    $order = confirmedOrderWithStock($this, 0);

    componentsTab($order)->assertSeeHtml('qty=10')->assertDontSee('On order');

    $purchase = PurchaseHelper::confirm(purchaseFor($this, $order->name, 10));

    expect($purchase->state)->toBe(OrderState::PURCHASE);

    componentsTab($order)
        ->assertDontSee('Create Purchase')
        ->assertSee("On order: 10 Units ({$purchase->name})");
});

it('offers only the quantity that is not on order yet', function () {
    $order = confirmedOrderWithStock($this, 0);

    PurchaseHelper::confirm(purchaseFor($this, $order->name, 6));

    componentsTab($order)
        ->assertSee('Create Purchase')
        ->assertSeeHtml('qty=4')
        ->assertSee('On order: 6 Units');
});

it('counts purchases that are not confirmed yet', function (OrderState $state) {
    $order = confirmedOrderWithStock($this, 0);

    purchaseFor($this, $order->name, 10, ['state' => $state]);

    componentsTab($order)->assertDontSee('Create Purchase')->assertSee('On order: 10 Units');
})->with([OrderState::DRAFT, OrderState::SENT, OrderState::TO_APPROVE]);

it('ignores purchases that do not cover this order', function (Closure $purchase) {
    $order = confirmedOrderWithStock($this, 0);

    $purchase->call($this, $order);

    componentsTab($order)->assertSeeHtml('qty=10')->assertDontSee('On order');
})->with([
    'cancelled'     => [fn () => fn ($order) => purchaseFor($this, $order->name, 10, ['state' => OrderState::CANCELED])],
    'other order'   => [fn () => fn ($order) => purchaseFor($this, $order->name.'9', 10)],
    'other company' => [fn () => fn ($order) => PurchaseOrder::query()
        ->whereKey(purchaseFor($this, $order->name, 10)->id)
        ->update(['company_id' => CompanyHelper::company()->id])],
]);

it('offers nothing once the goods are received and reserved', function () {
    $order = confirmedOrderWithStock($this, 0);

    PurchaseHelper::receiveChain(PurchaseHelper::confirm(purchaseFor($this, $order->name, 10)));

    Manufacturing::checkAvailabilityManufacturingOrder($order->refresh());

    expect($order->refresh()->rawMaterialMoves->sole()->shortageQuantity())->toBe(0.0);

    componentsTab($order)->assertDontSee('Create Purchase')->assertDontSee('On order');
});

it('offers Create Purchase again when the receipt is cancelled', function () {
    $order = confirmedOrderWithStock($this, 0);

    $purchase = PurchaseHelper::confirm(purchaseFor($this, $order->name, 10));

    Inventory::cancelTransfer(PurchaseHelper::vendorReceipt($purchase));

    componentsTab($order)->assertSeeHtml('qty=10')->assertDontSee('On order');
});

it('keeps counting goods that wait in the input zone of a two-step receipt', function () {
    $this->warehouse = InventoryHelper::warehouse(ReceptionStep::TWO_STEPS, DeliveryStep::ONE_STEP);

    $order = confirmedOrderWithStock($this, 0);

    $purchase = PurchaseHelper::confirm(purchaseFor($this, $order->name, 10));

    Inventory::completeTransfer(PurchaseHelper::vendorReceipt($purchase)->refresh());

    expect((float) $purchase->lines()->sole()->qty_received)->toBe(10.0);

    componentsTab($order)->assertDontSee('Create Purchase')->assertSee('On order: 10 Units');
});

it('converts the purchase unit of measure', function () {
    $this->bom->lines()->update(['quantity' => 6]);

    $order = confirmedOrderWithStock($this, 0);

    purchaseFor($this, $order->name, 2, line: ['uom_id' => InventoryHelper::dozensUom()->id, 'product_uom_qty' => 24]);

    componentsTab($order)->assertSeeHtml('qty=6&amp;')->assertSee('On order: 24 Units');
});

it('shares one purchase between two components using the same product', function () {
    ManufacturingHelper::bomLine($this->bom, $this->component, 1);

    $order = confirmedOrderWithStock($this, 0);

    expect($order->rawMaterialMoves->pluck('product_uom_qty')->all())->toBe([10.0, 5.0]);

    purchaseFor($this, $order->name, 12);

    componentsTab($order)
        ->assertSeeHtml('qty=3&amp;')
        ->assertDontSeeHtml('qty=10&amp;')
        ->assertDontSeeHtml('qty=5&amp;');
});

it('offers Create Purchase for a component with a bill of material only when it has a vendor', function () {
    $order = confirmedOrderWithStock($this, 4);

    $bom = ManufacturingHelper::bom($this->component, [[ManufacturingHelper::product(), 1]]);

    componentsTab($order)->assertDontSee('Create Purchase')->assertSee('Not fully reserved');

    ProductSupplier::create([
        'product_id'  => $this->component->id,
        'partner_id'  => PurchaseHelper::partner()->id,
        'price'       => 25,
        'min_qty'     => 0,
        'delay'       => 3,
        'currency_id' => PurchaseHelper::currency()->id,
        'uom_id'      => $this->component->uom_id,
    ]);

    componentsTab($order)->assertSee('Create Purchase');

    ProductSupplier::query()->where('product_id', $this->component->id)->delete();
    $bom->delete();

    componentsTab($order)->assertSee('Create Purchase');
});
