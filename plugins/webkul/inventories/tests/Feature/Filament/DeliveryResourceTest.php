<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\OperationState;
use Webkul\Inventory\Enums\OperationType as OperationTypeEnum;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Filament\Clusters\Operations\Actions as OperationActions;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\DeliveryResource\Pages\CreateDelivery;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\DeliveryResource\Pages\EditDelivery;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\DeliveryResource\Pages\ListDeliveries;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\DeliveryResource\Pages\ViewDelivery;
use Webkul\Inventory\Models\MoveLine;
use Webkul\Inventory\Models\OperationType;
use Webkul\Inventory\Models\ProductQuantity;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/CompanyHelper.php';
require_once __DIR__.'/../../Helpers/InventoryHelper.php';

beforeEach(function () {
    foreach (['products', 'inventories'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);

        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    $this->warehouse = InventoryHelper::warehouse();
    $this->product = InventoryHelper::product();
    $this->stock = $this->warehouse->lotStockLocation;
});

it('forbids listing deliveries without permission', function () {
    FilamentHelper::actingAs([]);

    Livewire::test(ListDeliveries::class)->assertForbidden();
});

it('lists deliveries for authorized users', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery']);

    Livewire::test(ListDeliveries::class)->assertOk();
});

it('lists a delivery with its key columns for authorized users', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Livewire::test(ListDeliveries::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$delivery])
        ->assertCanRenderTableColumn('name')
        ->assertCanRenderTableColumn('state')
        ->assertCanRenderTableColumn('scheduled_at')
        ->assertCanRenderTableColumn('company.name')
        ->assertTableColumnExists('sourceLocation.full_name')
        ->assertTableColumnExists('destinationLocation.full_name');
});

it('finds a delivery by searching its reference', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Livewire::test(ListDeliveries::class)
        ->searchTable($delivery->name)
        ->assertCanSeeTableRecords([$delivery]);
});

it('renders the delivery create page', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'create_inventory_delivery']);

    Livewire::test(CreateDelivery::class)->assertOk();
});

it('defaults a new delivery to the oldest operation type once other warehouses exist', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'create_inventory_delivery']);

    InventoryHelper::warehouse();

    $operationTypes = OperationType::where('type', OperationTypeEnum::OUTGOING)
        ->where('company_id', InventoryHelper::company()->id)
        ->orderBy('id')
        ->get();

    expect($operationTypes->count())->toBeGreaterThan(1);

    $oldest = $operationTypes->first();

    $oldest->update(['name' => $oldest->name.' Updated']);

    Livewire::test(CreateDelivery::class)
        ->assertOk()
        ->assertSet('data.operation_type_id', $oldest->id);
});

it('renders the delivery edit page', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Livewire::test(EditDelivery::class, ['record' => $delivery->id])->assertOk();
});

it('warns about insufficient stock on a draft delivery that exceeds the free quantity', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 11]]);

    expect((float) $delivery->moves->first()->forecast_availability)->toBe(-1.0);

    Livewire::test(EditDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertSee(InventoryHelper::insufficientStockTooltip());
});

it('does not warn about insufficient stock on a draft delivery that is covered', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    expect((float) $delivery->moves->first()->forecast_availability)->toBe(10.0);

    Livewire::test(EditDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertDontSee(InventoryHelper::insufficientStockTooltip());
});

it('does not warn about insufficient stock on a delivery that is exactly covered', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 10]]);

    Livewire::test(EditDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertDontSee(InventoryHelper::insufficientStockTooltip());
});

it('warns about insufficient stock on a draft delivery when there is no stock at all', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    expect((float) $delivery->moves->first()->forecast_availability)->toBe(-5.0);

    Livewire::test(EditDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertSee(InventoryHelper::insufficientStockTooltip());
});

it('stops warning about insufficient stock once a quantity has been picked', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 11]]);

    Livewire::test(EditDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertSee(InventoryHelper::insufficientStockTooltip());

    InventoryHelper::pick($delivery->moves->first(), 10);

    Livewire::test(EditDelivery::class, ['record' => $delivery->refresh()->id])
        ->assertOk()
        ->assertDontSee(InventoryHelper::insufficientStockTooltip());
});

it('does not warn about insufficient stock on an outgoing delivery that has left draft', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Inventory::confirmTransfer($delivery);

    Livewire::test(EditDelivery::class, ['record' => $delivery->refresh()->id])
        ->assertOk()
        ->assertDontSee(InventoryHelper::insufficientStockTooltip());
});

it('offers the todo action on a draft delivery', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'view_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertActionVisible(OperationActions\TodoAction::class)
        ->assertActionHidden(OperationActions\CheckAvailabilityAction::class);
});

it('offers the check availability action once the delivery is confirmed', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'view_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Inventory::confirmTransfer($delivery);

    expect($delivery->refresh()->state)->toBe(OperationState::CONFIRMED);

    Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertActionVisible(OperationActions\CheckAvailabilityAction::class)
        ->assertActionHidden(OperationActions\TodoAction::class);
});

it('offers the return action only once the delivery is done', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'view_inventory_delivery']);

    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertActionHidden(OperationActions\ReturnAction::class);

    Inventory::confirmTransfer($delivery);
    Inventory::completeTransfer($delivery->refresh());

    expect($delivery->refresh()->state)->toBe(OperationState::DONE);

    Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->assertActionVisible(OperationActions\ReturnAction::class)
        ->assertActionHidden(OperationActions\ValidateAction::class)
        ->assertActionHidden(OperationActions\CancelAction::class);
});

it('cancels a delivery through the cancel action', function () {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'view_inventory_delivery']);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
        ->assertOk()
        ->callAction(OperationActions\CancelAction::class);

    expect($delivery->refresh()->state)->toBe(OperationState::CANCELED);
});

it('lists a delivery to a user of the owning company', function () {
    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    FilamentHelper::actingAsCompanyUser(InventoryHelper::company(), ['view_any_inventory_delivery']);

    Livewire::test(ListDeliveries::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$delivery]);
});

it('hides a delivery owned by another company from the list', function () {
    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), ['view_any_inventory_delivery']);

    Livewire::test(ListDeliveries::class)
        ->assertOk()
        ->assertCanNotSeeTableRecords([$delivery]);
});

it('does not find a delivery of another company by searching its reference', function () {
    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), ['view_any_inventory_delivery']);

    Livewire::test(ListDeliveries::class)
        ->searchTable($delivery->name)
        ->assertCanNotSeeTableRecords([$delivery]);
});

it('refuses to open a delivery owned by another company', function () {
    $delivery = InventoryHelper::delivery($this->warehouse, [[$this->product, 5]]);

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), [
        'view_any_inventory_delivery',
        'view_inventory_delivery',
    ]);

    Livewire::test(ViewDelivery::class, ['record' => $delivery->id])
        ->assertNotFound();
});

it('rejects a return above the delivered quantity in the dialog', function (bool $tracked) {
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'view_inventory_delivery', 'update_inventory_delivery']);

    $product = $tracked ? InventoryHelper::lotTrackedProduct() : $this->product;

    InventoryHelper::stockUp($product, $this->stock, 200, $tracked ? InventoryHelper::lot($product, 'LOT-RETUR')->id : null);

    $delivery = InventoryHelper::delivery($this->warehouse, [[$product, 50]]);
    Inventory::confirmTransfer($delivery);
    Inventory::reserveTransfer($delivery->refresh());
    Inventory::completeTransfer($delivery->refresh());

    $page = Livewire::test(ViewDelivery::class, ['record' => $delivery->id])->mountAction(OperationActions\ReturnAction::class);
    $path = 'mountedActions.0.data.return_moves';
    $path .= '.'.array_key_first($page->get($path)).'.qty';

    $page->set($path, 80)->callMountedAction()->assertHasErrors([$path => 'Only 50 Units of '.$product->name.' can still be returned.']);

    expect($delivery->returns()->count())->toBe(0)
        ->and(InventoryHelper::onHand($product, $this->stock))->toBe(150.0);

    $page->set($path, 50)->callMountedAction()->assertHasNoErrors();

    expect((float) $delivery->returns()->sole()->moves->sole()->product_uom_qty)->toBe(50.0);
})->with(['without lot' => false, 'with lot' => true]);

function reservedDelivery($warehouse, array $lines)
{
    $delivery = InventoryHelper::delivery($warehouse, $lines);

    Inventory::confirmTransfer($delivery);

    Inventory::reserveTransfer($delivery->refresh());

    return $delivery->refresh();
}

function editDeliveryPage($delivery)
{
    FilamentHelper::actingAs(['view_any_inventory_delivery', 'update_inventory_delivery']);

    return Livewire::test(EditDelivery::class, ['record' => $delivery->id])->assertOk();
}

function deliveryQuantityField($move): string
{
    return "moves.record-{$move->id}.quantity";
}

function deliveryStockSnapshot($delivery, array $products): array
{
    $productIds = collect($products)->pluck('id');

    return [
        DB::table('inventories_moves')->where('operation_id', $delivery->id)->orderBy('id')->get(['id', 'quantity', 'state'])->toArray(),
        MoveLine::where('operation_id', $delivery->id)->orderBy('id')->toBase()->get(['id', 'qty', 'uom_qty', 'lot_id', 'source_location_id'])->toArray(),
        ProductQuantity::whereIn('product_id', $productIds)->orderBy('id')->toBase()->get(['id', 'quantity', 'reserved_quantity', 'lot_id', 'location_id'])->toArray(),
    ];
}

function notEnoughStockMessage($product, string $quantity, ?string $uom = null): string
{
    return __('inventories::system.move.exceeds-available-stock', [
        'quantity' => $quantity,
        'uom'      => $uom ?? $product->uom->name,
        'product'  => $product->name,
    ]);
}

it('refuses to save a delivery quantity above the available stock', function (bool $tracked) {
    $product = $tracked ? InventoryHelper::lotTrackedProduct() : $this->product;

    InventoryHelper::stockUp($product, $this->stock, 10, $tracked ? InventoryHelper::lot($product, 'LOT-A')->id : null);

    $delivery = reservedDelivery($this->warehouse, [[$product, 50]]);
    $move = $delivery->moves->first();

    expect((float) $move->quantity)->toBe(10.0);

    $before = deliveryStockSnapshot($delivery, [$product]);

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 50)
        ->call('save')
        ->assertHasFormErrors([deliveryQuantityField($move)])
        ->assertSee(notEnoughStockMessage($product, '10'));

    expect(deliveryStockSnapshot($delivery, [$product]))->toEqual($before);
})->with(['without lot' => false, 'with lot' => true]);

it('saves a delivery quantity up to the available stock', function () {
    $product = InventoryHelper::lotTrackedProduct();
    $lotA = InventoryHelper::lot($product, 'LOT-A');
    $lotB = InventoryHelper::lot($product, 'LOT-B');

    InventoryHelper::stockUp($product, $this->stock, 10, $lotA->id);

    $delivery = reservedDelivery($this->warehouse, [[$product, 50]]);
    $move = $delivery->moves->first();

    InventoryHelper::stockUp($product, $this->stock, 40, $lotB->id);

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 50)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $move->refresh()->quantity)->toBe(50.0)
        ->and((float) InventoryHelper::quantOf($product, $this->stock, $lotA->id)->reserved_quantity)->toBe(10.0)
        ->and((float) InventoryHelper::quantOf($product, $this->stock, $lotB->id)->reserved_quantity)->toBe(40.0)
        ->and(ProductQuantity::where('product_id', $product->id)->whereNull('lot_id')->exists())->toBeFalse();
});

it('saves a lowered delivery quantity and still creates the backorder', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = reservedDelivery($this->warehouse, [[$this->product, 50]]);
    $move = $delivery->moves->first();

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 6)
        ->call('save')
        ->assertHasNoFormErrors();

    Inventory::completeTransfer($delivery->refresh());

    expect((float) InventoryHelper::backorderOf($delivery->refresh())->moves->first()->product_uom_qty)->toBe(44.0)
        ->and(InventoryHelper::onHand($this->product, $this->stock))->toBe(4.0);
});

it('does not let a delivery take stock reserved by another delivery', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 10);

    reservedDelivery($this->warehouse, [[$this->product, 7]]);

    $delivery = reservedDelivery($this->warehouse, [[$this->product, 5]]);
    $move = $delivery->moves->first();

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 5)
        ->call('save')
        ->assertHasFormErrors([deliveryQuantityField($move)])
        ->assertSee(notEnoughStockMessage($this->product, '3'));
});

it('compares the delivery quantity in the unit of the line', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 24);

    $dozens = InventoryHelper::dozensUom();
    $delivery = reservedDelivery($this->warehouse, [[$this->product, 1, $dozens]]);
    $move = $delivery->moves->first();

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 3)
        ->call('save')
        ->assertHasFormErrors([deliveryQuantityField($move)])
        ->assertSee(notEnoughStockMessage($this->product, '2', $dozens->name))
        ->set('data.'.deliveryQuantityField($move), 2)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(InventoryHelper::reserved($this->product, $this->stock))->toBe(24.0);
});

it('refuses detailed lines above the stock and keeps the dialog usable', function () {
    $product = InventoryHelper::lotTrackedProduct();

    InventoryHelper::trackLots($this->warehouse->outType);
    InventoryHelper::enableLocations();
    InventoryHelper::stockUp($product, $this->stock, 10, InventoryHelper::lot($product, 'LOT-A')->id);

    $delivery = reservedDelivery($this->warehouse, [[$product, 50]]);
    $move = $delivery->moves->first();
    $line = $move->lines->first();
    $before = deliveryStockSnapshot($delivery, [$product]);

    $page = editDeliveryPage($delivery)
        ->mountAction(TestAction::make('manageLines')->schemaComponent(deliveryQuantityField($move)))
        ->set("mountedActions.0.data.lines.record-{$line->id}.qty", 50)
        ->callMountedAction()
        ->assertHasErrors(['mountedActions.0.data.lines']);

    expect(implode($page->effects['partials'] ?? []))->toContain(e(notEnoughStockMessage($product, '10')));

    expect(deliveryStockSnapshot($delivery, [$product]))->toEqual($before);

    $page->set("mountedActions.0.data.lines.record-{$line->id}.qty", 8)
        ->callMountedAction();

    expect((float) $move->refresh()->quantity)->toBe(8.0)
        ->and(InventoryHelper::reserved($product, $this->stock))->toBe(8.0);
});

/**
 * A delivery saved before the stock limit existed: 10 in stock, and a line that reserves 40 more without any stock.
 */
function overReservedDelivery($warehouse, $product, array $stockPerLot)
{
    foreach ($stockPerLot as $lot => $quantity) {
        InventoryHelper::stockUp($product, $warehouse->lotStockLocation, $quantity, $lot ? InventoryHelper::lot($product, $lot)->id : null);
    }

    $delivery = reservedDelivery($warehouse, [[$product, 50]]);

    $delivery->moves->first()->lines->first()->replicate()->fill(['lot_id' => null, 'qty' => 40, 'uom_qty' => 40])->save();

    return $delivery->refresh();
}

it('refuses a quantity above the stock on a delivery that was already saved above it', function (bool $tracked) {
    $product = $tracked ? InventoryHelper::lotTrackedProduct() : $this->product;

    $delivery = overReservedDelivery($this->warehouse, $product, $tracked ? ['LOT-A' => 6, 'LOT-B' => 4] : ['' => 10]);
    $move = $delivery->moves->first();

    expect((float) $move->quantity)->toBe(50.0);

    $before = deliveryStockSnapshot($delivery, [$product]);

    $page = editDeliveryPage($delivery);

    foreach ([50, 11] as $quantity) {
        $page->set('data.'.deliveryQuantityField($move), $quantity)
            ->call('save')
            ->assertHasFormErrors([deliveryQuantityField($move)])
            ->assertSee(notEnoughStockMessage($product, '10'));

        expect(deliveryStockSnapshot($delivery, [$product]))->toEqual($before);
    }

    $page->set('data.'.deliveryQuantityField($move), 10)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $move->refresh()->quantity)->toBe(10.0)
        ->and(InventoryHelper::reserved($product, $this->stock))->toBe(10.0)
        ->and($move->lines->sum('qty'))->toEqual(10)
        ->and($move->lines->whereNull('lot_id')->count())->toBe($tracked ? 0 : 1);
})->with(['without lot' => false, 'with lots' => true]);

it('releases the reservation without stock first, even when its line is older than the lots', function () {
    $product = InventoryHelper::lotTrackedProduct();

    $delivery = overReservedDelivery($this->warehouse, $product, ['LOT-A' => 6]);
    $move = $delivery->moves->first();

    $lotB = InventoryHelper::lot($product, 'LOT-B');
    InventoryHelper::stockUp($product, $this->stock, 4, $lotB->id);
    $move->lines->first()->replicate()->fill(['lot_id' => $lotB->id, 'qty' => 4, 'uom_qty' => 4])->save();

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 10)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($move->refresh()->lines->sortBy('id')->map(fn ($line) => [$line->lot?->name, (float) $line->qty])->values()->all())
        ->toBe([['LOT-A', 6.0], ['LOT-B', 4.0]]);
});

it('still saves a delivery whose stock another delivery reserved too much of', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 10);

    $delivery = reservedDelivery($this->warehouse, [[$this->product, 7]]);
    $move = $delivery->moves->first();

    $other = reservedDelivery($this->warehouse, [[$this->product, 50]]);
    $other->moves->first()->lines->first()->replicate()->fill(['qty' => 40, 'uom_qty' => 40])->save();

    editDeliveryPage($delivery)
        ->set('data.'.deliveryQuantityField($move), 7)
        ->call('save')
        ->assertHasNoFormErrors();

    editDeliveryPage($other)
        ->set('data.'.deliveryQuantityField($other->moves->first()), 4)
        ->call('save')
        ->assertHasFormErrors([deliveryQuantityField($other->moves->first())])
        ->assertSee(notEnoughStockMessage($this->product, '3'));
});

it('shows the real stock in the dialog of a delivery that was already saved above it', function () {
    $product = InventoryHelper::lotTrackedProduct();

    InventoryHelper::trackLots($this->warehouse->outType);
    InventoryHelper::enableLocations();

    $delivery = overReservedDelivery($this->warehouse, $product, ['LOT-A' => 6, 'LOT-B' => 4]);
    $move = $delivery->moves->first();
    $lotLine = $move->lines->whereNotNull('lot_id')->first();
    $before = deliveryStockSnapshot($delivery, [$product]);

    $page = editDeliveryPage($delivery)
        ->mountAction(TestAction::make('manageLines')->schemaComponent(deliveryQuantityField($move)))
        ->set("mountedActions.0.data.lines.record-{$lotLine->id}.qty", 9)
        ->callMountedAction()
        ->assertHasErrors(['mountedActions.0.data.lines']);

    expect(implode($page->effects['partials'] ?? []))->toContain(e(notEnoughStockMessage($product, '10')));

    expect(deliveryStockSnapshot($delivery, [$product]))->toEqual($before);
});
