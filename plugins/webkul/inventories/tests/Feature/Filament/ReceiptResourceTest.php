<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Inventory\Enums\OperationState;
use Webkul\Inventory\Enums\OperationType as OperationTypeEnum;
use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Filament\Clusters\Operations\Actions as OperationActions;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\ReceiptResource\Pages\CreateReceipt;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\ReceiptResource\Pages\EditReceipt;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\ReceiptResource\Pages\ListReceipts;
use Webkul\Inventory\Filament\Clusters\Operations\Resources\ReceiptResource\Pages\ViewReceipt;
use Webkul\Inventory\Models\OperationType;
use Webkul\Inventory\Models\ProductQuantity;
use Webkul\Inventory\Settings\TraceabilitySettings;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Support\Models\UOM;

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
});

it('forbids listing receipts without permission', function () {
    FilamentHelper::actingAs([]);

    Livewire::test(ListReceipts::class)->assertForbidden();
});

it('lists receipts for authorized users', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt']);

    Livewire::test(ListReceipts::class)->assertOk();
});

it('renders the receipt create page', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'create_inventory_receipt']);

    Livewire::test(CreateReceipt::class)->assertOk();
});

it('defaults a new receipt to the oldest operation type once other warehouses exist', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'create_inventory_receipt']);

    InventoryHelper::warehouse();

    $operationTypes = OperationType::where('type', OperationTypeEnum::INCOMING)
        ->where('company_id', InventoryHelper::company()->id)
        ->orderBy('id')
        ->get();

    expect($operationTypes->count())->toBeGreaterThan(1);

    $oldest = $operationTypes->first();

    $oldest->update(['name' => $oldest->name.' Updated']);

    Livewire::test(CreateReceipt::class)
        ->assertOk()
        ->assertSet('data.operation_type_id', $oldest->id);
});

it('lists a receipt with its key columns for authorized users', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    Livewire::test(ListReceipts::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$receipt])
        ->assertCanRenderTableColumn('name')
        ->assertCanRenderTableColumn('state')
        ->assertCanRenderTableColumn('scheduled_at')
        ->assertCanRenderTableColumn('company.name')
        ->assertTableColumnExists('operationType.name');
});

it('finds a receipt by searching its reference', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    Livewire::test(ListReceipts::class)
        ->searchTable($receipt->name)
        ->assertCanSeeTableRecords([$receipt]);
});

it('renders the receipt edit page', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'update_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    Livewire::test(EditReceipt::class, ['record' => $receipt->id])->assertOk();
});

it('never warns about insufficient stock on a receipt because an incoming move adds stock', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'update_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    Livewire::test(EditReceipt::class, ['record' => $receipt->id])
        ->assertOk()
        ->assertDontSee(InventoryHelper::insufficientStockTooltip());
});

it('offers the todo action on a draft receipt', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'view_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    expect($receipt->state)->toBe(OperationState::DRAFT);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->id])
        ->assertOk()
        ->assertActionVisible(OperationActions\TodoAction::class);
});

it('hides the todo action once the receipt leaves draft', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'view_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    Inventory::confirmTransfer($receipt);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->refresh()->id])
        ->assertOk()
        ->assertActionHidden(OperationActions\TodoAction::class);
});

it('offers the return action only once the receipt is done', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'view_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $product = InventoryHelper::product();
    $receipt = InventoryHelper::receipt($warehouse, [[$product, 5]]);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->id])
        ->assertOk()
        ->assertActionHidden(OperationActions\ReturnAction::class);

    Inventory::confirmTransfer($receipt);
    InventoryHelper::pick($receipt->refresh()->moves->first(), 5);
    Inventory::completeTransfer($receipt->refresh());

    expect($receipt->refresh()->state)->toBe(OperationState::DONE);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->id])
        ->assertOk()
        ->assertActionVisible(OperationActions\ReturnAction::class);
});

it('hides the validate and cancel actions on a done receipt', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'view_inventory_receipt']);

    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    Inventory::confirmTransfer($receipt);
    InventoryHelper::pick($receipt->refresh()->moves->first(), 5);
    Inventory::completeTransfer($receipt->refresh());

    Livewire::test(ViewReceipt::class, ['record' => $receipt->id])
        ->assertOk()
        ->assertActionHidden(OperationActions\ValidateAction::class)
        ->assertActionHidden(OperationActions\CancelAction::class);
});

it('lists a receipt to a user of the owning company', function () {
    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    FilamentHelper::actingAsCompanyUser(InventoryHelper::company(), ['view_any_inventory_receipt']);

    Livewire::test(ListReceipts::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$receipt]);
});

it('hides a receipt owned by another company from the list', function () {
    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), ['view_any_inventory_receipt']);

    Livewire::test(ListReceipts::class)
        ->assertOk()
        ->assertCanNotSeeTableRecords([$receipt]);
});

it('refuses to open a receipt owned by another company', function () {
    $warehouse = InventoryHelper::warehouse();
    $receipt = InventoryHelper::receipt($warehouse, [[InventoryHelper::product(), 5]]);

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), [
        'view_any_inventory_receipt',
        'view_inventory_receipt',
    ]);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->id])
        ->assertNotFound();
});

it('saves a receipt quantity above the demand without any stock', function () {
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'update_inventory_receipt']);

    $receipt = InventoryHelper::receipt(InventoryHelper::warehouse(), [[InventoryHelper::product(), 5]]);

    Inventory::confirmTransfer($receipt);

    $move = $receipt->refresh()->moves->first();

    Livewire::test(EditReceipt::class, ['record' => $receipt->id])
        ->set("data.moves.record-{$move->id}.quantity", 8)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $move->refresh()->quantity)->toBe(8.0);
});

function lotReceipt($product, float $demand)
{
    app(TraceabilitySettings::class)->fill(['enable_lots_serial_numbers' => true])->save();

    $warehouse = InventoryHelper::warehouse();

    InventoryHelper::trackLots($warehouse->inType);

    $receipt = InventoryHelper::receipt($warehouse, [[$product, $demand]]);

    Inventory::confirmTransfer($receipt);

    return $receipt->refresh();
}

function generateLotsDialog($receipt)
{
    FilamentHelper::actingAs(['view_any_inventory_receipt', 'update_inventory_receipt']);

    $move = $receipt->moves->first();

    return Livewire::test(EditReceipt::class, ['record' => $receipt->id])
        ->assertOk()
        ->mountAction(TestAction::make('manageLines')->schemaComponent("moves.record-{$move->id}.quantity"))
        ->mountAction(TestAction::make('generateLots')->schemaComponent());
}

function generatedLots($page): array
{
    return collect($page->get('mountedActions.0.data.lines'))
        ->map(fn (array $line): array => [$line['lot_name'], (float) $line['qty']])
        ->values()
        ->all();
}

it('receives the exact decimal quantity when lots are generated', function (float $demand) {
    $kg = UOM::query()->where('name', 'kg')->firstOrFail();

    $product = InventoryHelper::lotTrackedProduct(['uom_id' => $kg->id, 'uom_po_id' => $kg->id]);
    $receipt = lotReceipt($product, $demand);

    $page = generateLotsDialog($receipt);

    expect((float) $page->get('mountedActions.1.data.quantity_per_lot'))->toBe($demand)
        ->and((float) $page->get('mountedActions.1.data.quantity_received'))->toBe($demand);

    $page->set('mountedActions.1.data.first_lot', 'LOT-01')
        ->callMountedAction()
        ->assertHasNoErrors();

    expect(generatedLots($page))->toBe([['LOT-01', $demand]]);

    $page->callMountedAction()
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoFormErrors();

    Inventory::completeTransfer($receipt->refresh());

    $stock = ProductQuantity::where('product_id', $product->id)
        ->where('location_id', $receipt->destination_location_id)
        ->sole();

    expect($receipt->refresh()->state)->toBe(OperationState::DONE)
        ->and((float) $receipt->moves->first()->quantity)->toBe($demand)
        ->and((float) $stock->quantity)->toBe($demand)
        ->and($stock->lot->name)->toBe('LOT-01');
})->with(['above one' => 495.2, 'below one' => 0.625]);

it('splits a decimal quantity over the generated lots', function (float $perLot, array $quantities) {
    $page = generateLotsDialog(lotReceipt(InventoryHelper::lotTrackedProduct(), 495.2))
        ->set('mountedActions.1.data.first_lot', 'LOT-01')
        ->set('mountedActions.1.data.quantity_per_lot', $perLot)
        ->callMountedAction()
        ->assertHasNoErrors();

    expect(array_column(generatedLots($page), 1))->toBe($quantities);
})->with([
    'evenly'           => [123.8, [123.8, 123.8, 123.8, 123.8]],
    'with a remainder' => [200, [200.0, 200.0, 95.2]],
]);

it('refuses to generate lots without a quantity per lot', function (?int $perLot) {
    $page = generateLotsDialog(lotReceipt(InventoryHelper::lotTrackedProduct(), 495.2));

    $before = generatedLots($page);

    $page->set('mountedActions.1.data.first_lot', 'LOT-01')
        ->set('mountedActions.1.data.quantity_per_lot', $perLot)
        ->callMountedAction()
        ->assertHasErrors(['mountedActions.1.data.quantity_per_lot']);

    expect(generatedLots($page))->toBe($before);
})->with(['empty' => null, 'zero' => 0]);

it('generates whole serial numbers only', function () {
    $page = generateLotsDialog(lotReceipt(InventoryHelper::serialTrackedProduct(), 3))
        ->set('mountedActions.1.data.first_lot', 'SN-01')
        ->set('mountedActions.1.data.quantity_received', 2.5)
        ->callMountedAction()
        ->assertHasErrors(['mountedActions.1.data.quantity_received'])
        ->set('mountedActions.1.data.quantity_received', 3)
        ->callMountedAction()
        ->assertHasNoErrors();

    expect(generatedLots($page))->toBe([['SN-01', 1.0], ['SN-02', 1.0], ['SN-03', 1.0]]);
});
