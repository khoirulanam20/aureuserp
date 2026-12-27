<?php

use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Field;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Inventory\Models\ProductQuantity;
use Webkul\Manufacturing\Enums\BillOfMaterialConsumption;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\CreateManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Models\BillOfMaterial;
use Webkul\Manufacturing\Models\Lot;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Models\Product;
use Webkul\Manufacturing\Settings\OperationSettings;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Support\Enums\UOMType;
use Webkul\Support\Models\UOM;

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

    $operationSettings = settings(OperationSettings::class);
    $operationSettings->enable_byproducts = true;
    $operationSettings->save();

    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;

    $this->ground = ManufacturingHelper::product(['name' => 'Hasil Giling', 'tracking' => ProductTracking::LOT]);
    $this->charcoal = ManufacturingHelper::product(['name' => 'Arang', 'tracking' => ProductTracking::LOT]);
    $this->ash = ManufacturingHelper::product(['name' => 'Abu', 'tracking' => ProductTracking::LOT]);
    $this->mogolan = ManufacturingHelper::product(['name' => 'Mogolan', 'tracking' => ProductTracking::LOT]);

    $this->bom = ManufacturingHelper::bom($this->ground, [[$this->charcoal, 1]], [
        'operation_type_id'    => $this->warehouse->manu_type_id,
        'uses_actual_quantity' => true,
    ]);

    $this->ashByproduct = ManufacturingHelper::byproduct($this->bom, $this->ash, 0.1);
    $this->mogolanByproduct = ManufacturingHelper::byproduct($this->bom, $this->mogolan, 0.05);
});

/**
 * Create form with the milling product picked and its actual-quantity BoM applied.
 */
function millingForm(object $test): mixed
{
    return Livewire::test(CreateManufacturingOrder::class)
        ->fillForm([
            'product_id'          => $test->ground->id,
            'bill_of_material_id' => $test->bom->id,
        ]);
}

/**
 * Types the weighed numbers into the create form.
 */
function weigh(object $test, mixed $component, float $charcoal, float $ground, ?float $ash, ?float $mogolan): mixed
{
    $componentKey = array_key_first($component->get('data.rawMaterialMoves'));

    return $component
        ->set("data.rawMaterialMoves.{$componentKey}.product_uom_qty", $charcoal)
        ->set('data.quantity', $ground)
        ->set('data.actual_byproducts.byproduct-'.$test->ashByproduct->id.'.to_produce', $ash)
        ->set('data.actual_byproducts.byproduct-'.$test->mogolanByproduct->id.'.to_produce', $mogolan);
}

it('keeps the ratio for a bill of material without actual quantity', function () {
    $this->bom->update(['uses_actual_quantity' => false]);

    $component = millingForm($this)->set('data.quantity', 3);

    expect((float) collect($component->get('data.rawMaterialMoves'))->first()['product_uom_qty'])->toBe(3.0)
        ->and($component->get('data.actual_byproducts'))->toBeEmpty();
});

it('keeps a typed component when the milled quantity changes', function () {
    $component = millingForm($this);

    $key = array_key_first($component->get('data.rawMaterialMoves'));

    $component
        ->set("data.rawMaterialMoves.{$key}.product_uom_qty", 100)
        ->set('data.quantity', 80)
        ->assertSet("data.rawMaterialMoves.{$key}.product_uom_qty", 100)
        ->assertSee('Process Loss');
});

/**
 * To Consume per component and To Produce per by-product as shown on the form, keyed by product name.
 */
function formWeights(mixed $page): array
{
    $components = collect($page->get('data.rawMaterialMoves'))
        ->mapWithKeys(fn (array $move) => [Product::query()->find($move['product_id'])->name => (float) $move['product_uom_qty']]);

    $byproducts = collect($page->get('data.actual_byproducts'))
        ->mapWithKeys(fn (array $row) => [$row['product'] => (float) $row['to_produce']]);

    return $components->merge($byproducts)->all();
}

function componentPath(mixed $page, $product): string
{
    $key = collect($page->get('data.rawMaterialMoves'))->search(fn (array $move) => (int) $move['product_id'] === $product->id);

    return "data.rawMaterialMoves.{$key}.product_uom_qty";
}

/**
 * Briquette recipe per kg: 1 ground charcoal, 0.015 chemical and 0.05 tapioca.
 */
function briquetteBom(object $test): BillOfMaterial
{
    $test->briquette = ManufacturingHelper::product(['name' => 'Briket C25', 'tracking' => ProductTracking::LOT]);
    $test->chemical = ManufacturingHelper::product(['name' => 'Chemical Super']);
    $test->tapioca = ManufacturingHelper::product(['name' => 'Tapioka']);

    return ManufacturingHelper::bom($test->briquette, [[$test->ground, 1], [$test->chemical, 0.015], [$test->tapioca, 0.05]], [
        'operation_type_id'    => $test->warehouse->manu_type_id,
        'uses_actual_quantity' => true,
    ]);
}

function briquetteForm(object $test): mixed
{
    $bom = briquetteBom($test);

    return Livewire::test(CreateManufacturingOrder::class)
        ->fillForm(['product_id' => $test->briquette->id, 'bill_of_material_id' => $bom->id]);
}

it('fills the milling components and by-products from the recipe', function () {
    $this->bom->lines()->update(['quantity' => 1.2]);

    $page = millingForm($this);

    foreach ([1, 10, 100, 1000] as $typed) {
        $page->set('data.quantity', $typed);
    }

    expect(formWeights($page))->toBe(['Arang' => 1200.0, 'Abu' => 100.0, 'Mogolan' => 50.0]);

    $page->call('create')->assertHasNoFormErrors();

    $order = Order::query()->latest('id')->firstOrFail();

    expect((float) $order->rawMaterialMoves->first()->product_uom_qty)->toBe(1200.0)
        ->and((float) $order->finishedMoves->firstWhere('byproduct_id', $this->ashByproduct->id)->product_uom_qty)->toBe(100.0)
        ->and((float) $order->finishedMoves->firstWhere('byproduct_id', $this->mogolanByproduct->id)->product_uom_qty)->toBe(50.0);
});

it('fills every briquette component from the recipe and saves the order', function () {
    $page = briquetteForm($this)->set('data.quantity', 1000);

    expect(formWeights($page))->toBe(['Hasil Giling' => 1000.0, 'Chemical Super' => 15.0, 'Tapioka' => 50.0]);

    $page->call('create')->assertHasNoFormErrors();

    expect(Order::query()->latest('id')->firstOrFail()->rawMaterialMoves->sum('product_uom_qty'))->toEqual(1065);
});

it('keeps the typed rows and rescales the others', function () {
    $page = briquetteForm($this)->set('data.quantity', 1000);

    $page->set(componentPath($page, $this->chemical), 17.5)->set('data.quantity', 2000);

    expect(formWeights($page))->toBe(['Hasil Giling' => 2000.0, 'Chemical Super' => 17.5, 'Tapioka' => 100.0]);
});

it('keeps a typed number that happens to match the recipe', function () {
    $page = briquetteForm($this);

    $page->set(componentPath($page, $this->ground), 1000)->set('data.quantity', 1000)->set('data.quantity', 980);

    expect(formWeights($page))->toBe(['Hasil Giling' => 1000.0, 'Chemical Super' => 14.7, 'Tapioka' => 49.0]);
});

it('keeps a typed by-product and rescales the other one', function () {
    $page = millingForm($this)->set('data.quantity', 100);

    $page->set('data.actual_byproducts.byproduct-'.$this->ashByproduct->id.'.to_produce', 3)->set('data.quantity', 200);

    expect(formWeights($page))->toBe(['Arang' => 200.0, 'Abu' => 3.0, 'Mogolan' => 10.0]);
});

it('fills all rows again when the bill of material is replaced', function () {
    $page = briquetteForm($this)->set('data.quantity', 1000);

    $page->set(componentPath($page, $this->chemical), 17.5);

    $other = ManufacturingHelper::bom($this->briquette, [[$this->ground, 1.1], [$this->chemical, 0.02]], [
        'operation_type_id'    => $this->warehouse->manu_type_id,
        'uses_actual_quantity' => true,
    ]);

    $page->fillForm(['bill_of_material_id' => $other->id])->callMountedAction();

    expect(formWeights($page))->toBe(['Hasil Giling' => 1100.0, 'Chemical Super' => 20.0]);

    $page->set('data.quantity', 2000);

    expect(formWeights($page))->toBe(['Hasil Giling' => 2200.0, 'Chemical Super' => 40.0]);
});

it('rescales when the unit of measure changes', function () {
    $page = briquetteForm($this);

    $unit = $this->briquette->uom;
    $ton = UOM::factory()->create(['category_id' => $unit->category_id, 'type' => UOMType::BIGGER, 'factor' => 0.001, 'name' => 'Ton uji']);

    $page->set('data.quantity', 2)->set('data.uom_id', $ton->id);

    $expected = 2 * $ton->computeQuantity(1, $unit);

    expect($expected)->toBe(2000.0)
        ->and(formWeights($page))->toBe(['Hasil Giling' => 2000.0, 'Chemical Super' => 30.0, 'Tapioka' => 100.0]);

    $page->set('data.quantity', 3);

    expect(formWeights($page)['Hasil Giling'])->toBe(3000.0);
});

it('rescales a saved draft but keeps the numbers typed before saving', function () {
    $page = briquetteForm($this)->set('data.quantity', 1000);
    $page->set(componentPath($page, $this->chemical), 17.5)->call('create')->assertHasNoFormErrors();

    $order = Order::query()->latest('id')->firstOrFail();

    $edit = Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->set('data.quantity', 500);

    expect(formWeights($edit))->toBe(['Hasil Giling' => 500.0, 'Chemical Super' => 17.5, 'Tapioka' => 25.0]);

    $edit->call('save')->assertHasNoFormErrors();

    expect($order->refresh()->rawMaterialMoves->map(fn ($move) => (float) $move->product_uom_qty)->all())->toBe([500.0, 17.5, 25.0]);
});

it('labels the weight fields, so they can be told apart on a phone', function () {
    $order = confirmedMilling($this);
    $row = 'rawMaterialMoves.record-'.$order->rawMaterialMoves->first()->id;

    $labelled = fn (string $label): Closure => fn (Field $field): bool => ! $field->isLabelHidden() && $field->getLabel() === $label;

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->assertFormFieldExists("$row.product_uom_qty", $labelled('To Consume'))
        ->assertFormFieldExists("$row.quantity", $labelled('Quantity'))
        ->assertFormFieldExists("$row.uom_id", $labelled('UoM'));

    millingForm($this)
        ->assertFormFieldExists('actual_byproducts.byproduct-'.$this->ashByproduct->id.'.to_produce', $labelled('To Produce'));
});

it('does not rescale a confirmed order', function () {
    $order = confirmedMilling($this);

    $page = Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->set('data.quantity', 500);

    expect((float) collect($page->get('data.rawMaterialMoves'))->first()['product_uom_qty'])->toBe(100.0);
});

it('stores the weighed quantities, zero included, on the order moves', function () {
    weigh($this, millingForm($this), charcoal: 100, ground: 80, ash: 12, mogolan: 0)
        ->call('create')
        ->assertHasNoFormErrors();

    $order = Order::query()->latest('id')->firstOrFail();

    $finished = $order->finishedMoves->keyBy('product_id');

    expect((float) $order->quantity)->toBe(80.0)
        ->and((float) $order->rawMaterialMoves->first()->product_uom_qty)->toBe(100.0)
        ->and((float) $finished[$this->ground->id]->product_uom_qty)->toBe(80.0)
        ->and((float) $finished[$this->ash->id]->product_uom_qty)->toBe(12.0)
        ->and((float) $finished[$this->mogolan->id]->product_uom_qty)->toBe(0.0);
});

it('reloads weighed by-products on edit and saves the corrected numbers', function () {
    $order = ManufacturingHelper::order($this->warehouse, $this->ground, $this->bom, 80);
    $order->rawMaterialMoves->first()->update(['product_uom_qty' => 100]);
    $order->applyActualByproductQuantities([
        ['byproduct_id' => $this->ashByproduct->id, 'to_produce' => 12],
        ['byproduct_id' => $this->mogolanByproduct->id, 'to_produce' => 3],
    ]);

    $ashPath = 'data.actual_byproducts.byproduct-'.$this->ashByproduct->id.'.to_produce';

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->assertSet($ashPath, 12.0)
        ->set($ashPath, 7)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $order->refresh()->finishedMoves->firstWhere('byproduct_id', $this->ashByproduct->id)->product_uom_qty)->toBe(7.0);
});

it('rejects output heavier than the charcoal consumed', function () {
    weigh($this, millingForm($this), charcoal: 100, ground: 80, ash: 15, mogolan: 6)
        ->call('create')
        ->assertHasFormErrors(['quantity']);

    expect(Order::query()->count())->toBe(0);
});

it('rejects an empty by-product quantity', function () {
    weigh($this, millingForm($this), charcoal: 100, ground: 80, ash: null, mogolan: 0)
        ->call('create')
        ->assertHasFormErrors(['actual_byproducts.byproduct-'.$this->ashByproduct->id.'.to_produce' => 'required']);
});

it('produces the milled product, ash and mogolan under the charcoal lot', function () {
    $charcoalLot = InventoryHelper::lot($this->charcoal, 'ARANG-001');

    InventoryHelper::stockUp($this->charcoal, $this->stock, 100, $charcoalLot->id);

    $order = ManufacturingHelper::order($this->warehouse, $this->ground, $this->bom, 80);
    $order->update(['producing_lot_id' => null]);

    $order->rawMaterialMoves->first()->update(['product_uom_qty' => 100]);
    $order->applyActualByproductQuantities([
        ['byproduct_id' => $this->ashByproduct->id, 'to_produce' => 12],
        ['byproduct_id' => $this->mogolanByproduct->id, 'to_produce' => 5],
    ]);

    ManufacturingHelper::confirm($order);

    $order->refresh()->setQuantities();

    ManufacturingHelper::produce($order, 80);

    $lotOf = fn ($product) => Lot::query()->where('product_id', $product->id)->pluck('name')->all();

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and($order->producingLot->name)->toBe('ARANG-001')
        ->and($lotOf($this->ground))->toBe(['ARANG-001'])
        ->and($lotOf($this->ash))->toBe(['ARANG-001'])
        ->and($lotOf($this->mogolan))->toBe(['ARANG-001'])
        ->and(InventoryHelper::onHand($this->ground, $this->stock))->toBe(80.0)
        ->and(InventoryHelper::onHand($this->ash, $this->stock))->toBe(12.0)
        ->and(InventoryHelper::onHand($this->mogolan, $this->stock))->toBe(5.0);
});

it('stops Produce All on the edit page when the charcoal comes from two lots', function () {
    InventoryHelper::stockUp($this->charcoal, $this->stock, 50, InventoryHelper::lot($this->charcoal, 'ARANG-UJI-02')->id);
    InventoryHelper::stockUp($this->charcoal, $this->stock, 50, InventoryHelper::lot($this->charcoal, 'ARANG-UJI-03')->id);

    $order = ManufacturingHelper::order($this->warehouse, $this->ground, $this->bom, 80);
    $order->update(['producing_lot_id' => null]);
    $order->rawMaterialMoves->first()->update(['product_uom_qty' => 100]);

    ManufacturingHelper::confirm($order);

    expect($order->refresh()->rawMaterialMoves->first()->lines->pluck('lot.name')->sort()->values()->all())
        ->toBe(['ARANG-UJI-02', 'ARANG-UJI-03']);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('done');

    app(NotificationMailbox::class)->flush();

    $notifications = new Notifications;
    $notifications->mount();
    $notifications->pullNotificationsFromSession();

    expect($notifications->notifications->map->getBody()->implode(' '))
        ->toContain('must consume a single lot')
        ->toContain('ARANG-UJI-02, ARANG-UJI-03')
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and($order->producing_lot_id)->toBeNull()
        ->and(Lot::query()->where('product_id', $this->ground->id)->count())->toBe(0);
});

it('refuses a milling order whose charcoal comes from two lots', function () {
    InventoryHelper::stockUp($this->charcoal, $this->stock, 50, InventoryHelper::lot($this->charcoal, 'ARANG-001')->id);
    InventoryHelper::stockUp($this->charcoal, $this->stock, 50, InventoryHelper::lot($this->charcoal, 'ARANG-002')->id);

    $order = ManufacturingHelper::order($this->warehouse, $this->ground, $this->bom, 80);
    $order->update(['producing_lot_id' => null]);

    $order->rawMaterialMoves->first()->update(['product_uom_qty' => 100]);

    ManufacturingHelper::confirm($order);

    expect(fn () => $order->refresh()->generateLot())
        ->toThrow(Exception::class, 'ARANG-001, ARANG-002');
});

/**
 * Creates the order from the form with 1200 kg typed against a 1000 kg ratio, then confirms it.
 */
function overweightOrder(object $test): Order
{
    $test->bom->update(['consumption' => BillOfMaterialConsumption::WARNING]);

    InventoryHelper::stockUp($test->charcoal, $test->stock, 1200, InventoryHelper::lot($test->charcoal, 'ARANG-001')->id);

    weigh($test, millingForm($test), charcoal: 1200, ground: 1000, ash: 0, mogolan: 0)
        ->call('create')
        ->assertHasNoFormErrors();

    $order = Order::query()->latest('id')->firstOrFail();

    expect((float) $order->rawMaterialMoves->first()->product_uom_qty)->toBe(1200.0);

    ManufacturingHelper::confirm($order);

    return $order->refresh();
}

it('produces all without a consumption warning when the typed quantity is consumed', function () {
    $order = overweightOrder($this);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('done');

    expect($order->refresh()->getConsumptionIssues())->toBeEmpty()
        ->and($order->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(1200.0)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(0.0);
});

it('compares the consumption with the typed quantity, not the bill of material ratio', function () {
    $order = overweightOrder($this);
    $order->setQuantities();

    $order->refresh()->rawMaterialMoves->first()->update(['quantity' => 1100, 'is_picked' => true]);

    [[, , $consumed, $toConsume]] = $order->refresh()->getConsumptionIssues();

    expect($consumed)->toBe(1100.0)->and($toConsume)->toBe(1200.0);
});

it('still compares with the ratio when the bill of material has no actual quantity', function () {
    $order = overweightOrder($this);
    $this->bom->update(['uses_actual_quantity' => false]);

    $order->refresh()->setQuantities();

    [[, , $consumed, $toConsume]] = $order->refresh()->getConsumptionIssues();

    expect($consumed)->toBe(1200.0)->and($toConsume)->toBe(1000.0);
});

/**
 * Types 1000 kg being produced and then 1100 kg consumed on the edit page, as the operator does.
 */
function underConsumedOrder(object $test): Order
{
    $order = overweightOrder($test);

    $consumed = 'data.rawMaterialMoves.record-'.$order->rawMaterialMoves->first()->id.'.quantity';

    foreach (['data.quantity_producing' => 1000, $consumed => 1100] as $path => $value) {
        Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
            ->set($path, $value)
            ->call('save')
            ->assertHasNoFormErrors();
    }

    expect((float) $order->refresh()->quantity_producing)->toBe(1000.0)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(1100.0)
        ->and($order->producing_lot_id)->toBeNull();

    return $order;
}

it('sets the typed quantity from the consumption warning under the same lot', function () {
    $order = underConsumedOrder($this);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->callAction([TestAction::make('done'), TestAction::make('set-quantities')]);

    $move = $order->refresh()->rawMaterialMoves->first();

    expect($order->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $move->quantity)->toBe(1200.0)
        ->and($move->lines->pluck('lot.name')->unique()->values()->all())->toBe(['ARANG-001'])
        ->and($order->producingLot->name)->toBe('ARANG-001')
        ->and(InventoryHelper::onHand($this->ground, $this->stock))->toBe(1000.0)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(0.0)
        ->and((float) ProductQuantity::query()->where('product_id', $this->charcoal->id)->sum('reserved_quantity'))->toBe(0.0);
});

it('does not take more from the lot than it has free', function () {
    $order = underConsumedOrder($this);

    ProductQuantity::query()
        ->where('product_id', $this->charcoal->id)
        ->where('location_id', $this->stock->id)
        ->update(['quantity' => 1150]);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->callAction([TestAction::make('done'), TestAction::make('set-quantities')]);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(1100.0);
});

it('keeps the consumed quantity typed together with the quantity producing', function (bool $usesActualQuantity, array $fields, float $consumed) {
    $order = overweightOrder($this);
    $this->bom->update(['uses_actual_quantity' => $usesActualQuantity]);

    $page = Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()]);

    foreach ($fields as $field => $value) {
        $page->set($field === 'consumed'
            ? 'data.rawMaterialMoves.record-'.$order->rawMaterialMoves->first()->id.'.quantity'
            : 'data.quantity_producing', $value);
    }

    $page->call('save')->assertHasNoFormErrors();

    $move = $order->refresh()->rawMaterialMoves->first();

    expect((float) $order->quantity_producing)->toBe((float) $fields['producing'])
        ->and((float) $move->quantity)->toBe($consumed)
        ->and((float) $move->lines->sum('qty'))->toBe($consumed);
})->with([
    'typed after the quantity producing'      => [true, ['producing' => 1000, 'consumed' => 1100], 1100.0],
    'typed before the quantity producing'     => [true, ['consumed' => 1100, 'producing' => 1000], 1100.0],
    'typed on a bill of material with ratio'  => [false, ['producing' => 1000, 'consumed' => 1100], 1100.0],
    'left alone, so it stays as weighed'      => [true, ['producing' => 500], 1200.0],
    'left alone on a ratio bill of material'  => [false, ['producing' => 500], 600.0],
]);

/**
 * Confirmed milling order planned at 80 from 100 weighed charcoal of one lot.
 */
function confirmedMilling(object $test, float $stock = 100, float $ash = 0, float $mogolan = 0): Order
{
    $test->bom->update(['consumption' => BillOfMaterialConsumption::WARNING]);

    InventoryHelper::stockUp($test->charcoal, $test->stock, $stock, InventoryHelper::lot($test->charcoal, 'ARANG-001')->id);

    weigh($test, millingForm($test), charcoal: 100, ground: 80, ash: $ash, mogolan: $mogolan)
        ->call('create')
        ->assertHasNoFormErrors();

    return ManufacturingHelper::confirm(Order::query()->latest('id')->firstOrFail())->refresh();
}

function saveProducing(Order $order, float $producing, ?float $consumed = null): mixed
{
    $page = Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->set('data.quantity_producing', $producing);

    if ($consumed !== null) {
        $page->set('data.rawMaterialMoves.record-'.$order->rawMaterialMoves->first()->id.'.quantity', $consumed);
    }

    return $page->call('save');
}

function onHandPerLot(object $test, $product): array
{
    return ProductQuantity::query()
        ->where('product_id', $product->id)
        ->where('location_id', $test->stock->id)
        ->with('lot')
        ->get()
        ->mapWithKeys(fn (ProductQuantity $quant) => [$quant->lot?->name ?? 'none' => (float) $quant->quantity])
        ->all();
}

it('produces more than planned into the charcoal lot without taking more charcoal than weighed', function () {
    $order = confirmedMilling($this, ash: 10, mogolan: 5);

    saveProducing($order, 82)->assertHasNoFormErrors();

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and($order->getConsumptionIssues())->toBeEmpty()
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(100.0)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(0.0)
        ->and(onHandPerLot($this, $this->ground))->toBe(['ARANG-001' => 82.0])
        ->and(onHandPerLot($this, $this->ash))->toBe(['ARANG-001' => 10.0])
        ->and(onHandPerLot($this, $this->mogolan))->toBe(['ARANG-001' => 5.0]);
});

it('produces more briquettes than planned from ground charcoal and chemicals', function () {
    $briquette = ManufacturingHelper::product(['name' => 'Briket', 'tracking' => ProductTracking::LOT]);
    $chemical = ManufacturingHelper::product(['name' => 'Tapioka']);
    $bom = ManufacturingHelper::bom($briquette, [[$this->ground, 1], [$chemical, 0.05]], [
        'operation_type_id'    => $this->warehouse->manu_type_id,
        'uses_actual_quantity' => true,
    ]);

    InventoryHelper::stockUp($this->ground, $this->stock, 1000, InventoryHelper::lot($this->ground, 'GILING-001')->id);
    InventoryHelper::stockUp($chemical, $this->stock, 50);

    $order = ManufacturingHelper::order($this->warehouse, $briquette, $bom, 1000);
    $order->update(['producing_lot_id' => null]);
    ManufacturingHelper::confirm($order);

    saveProducing($order->refresh(), 1010)->assertHasNoFormErrors();

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(onHandPerLot($this, $briquette))->toBe([$order->producingLot->name => 1010.0])
        ->and(InventoryHelper::onHand($this->ground, $this->stock))->toBe(0.0)
        ->and(InventoryHelper::onHand($chemical, $this->stock))->toBe(0.0);
});

it('still scales the components of a ratio bill of material when more is produced', function () {
    $order = confirmedMilling($this, stock: 200);
    $this->bom->update(['uses_actual_quantity' => false]);

    $order->refresh()->update(['quantity_producing' => 100]);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('done');

    expect((float) $order->refresh()->rawMaterialMoves->first()->quantity)->toBe(125.0);
});

it('rejects a quantity producing above the charcoal consumed, and saves the corrected one', function () {
    $order = confirmedMilling($this, stock: 200, ash: 10, mogolan: 5);

    $page = saveProducing($order, 150)->assertHasFormErrors(['quantity_producing']);

    expect((float) $order->refresh()->quantity_producing)->toBe(0.0)
        ->and((float) $order->rawMaterialMoves->first()->quantity)->toBe(100.0)
        ->and((bool) $order->rawMaterialMoves->first()->is_picked)->toBeFalse();

    $page->set('data.quantity_producing', 86)->call('save')->assertHasFormErrors(['quantity_producing']);

    $page->set('data.quantity_producing', 85)->call('save')->assertHasNoFormErrors();

    expect((float) $order->refresh()->quantity_producing)->toBe(85.0);
});

it('compares the output with the consumption the operator typed', function () {
    $order = confirmedMilling($this, stock: 200);

    $page = saveProducing($order, 105, consumed: 102)->assertHasFormErrors(['quantity_producing']);

    $page->set('data.quantity_producing', 101)->call('save')->assertHasNoFormErrors();

    expect((float) $order->refresh()->rawMaterialMoves->first()->quantity)->toBe(102.0)
        ->and((float) $order->quantity_producing)->toBe(101.0);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('refuses Produce when the output is above the charcoal consumed', function () {
    $order = confirmedMilling($this, stock: 200);

    $order->update(['quantity_producing' => 150]);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('done')
        ->assertNotified(
            Notification::make()->danger()->body('Output (150 Units) cannot exceed the components consumed (100 Units).')
        );

    expect(fn () => ManufacturingHelper::produce($order, 150))
        ->toThrow(ValidationException::class, 'Output (150 Units) cannot exceed the components consumed (100 Units).')
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(200.0)
        ->and(InventoryHelper::onHand($this->ground, $this->stock))->toBe(0.0);
});

it('does not mistake the rounding of a partial output for too much output', function () {
    $order = confirmedMilling($this, ash: 13.33, mogolan: 6.67);

    foreach ([33.33, 47.77, 11.11] as $producing) {
        saveProducing($order, $producing)->assertHasNoFormErrors();
    }
});

function storedWeights(Order $order): array
{
    return $order->refresh()->rawMaterialMoves
        ->merge($order->finishedMoves->whereNotNull('byproduct_id'))
        ->mapWithKeys(fn ($move) => [$move->product->name => (float) $move->quantity])
        ->all();
}

it('stores the weighed quantities as typed when less is produced than planned', function () {
    $order = confirmedMilling($this, stock: 200, ash: 12, mogolan: 5);

    saveProducing($order, 70)->assertHasNoFormErrors();

    expect(storedWeights($order))->toBe(['Arang' => 100.0, 'Abu' => 12.0, 'Mogolan' => 5.0]);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and($order->getConsumptionIssues())->toBeEmpty()
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(100.0)
        ->and(onHandPerLot($this, $this->ground))->toBe(['ARANG-001' => 70.0])
        ->and(onHandPerLot($this, $this->ash))->toBe(['ARANG-001' => 12.0])
        ->and(onHandPerLot($this, $this->mogolan))->toBe(['ARANG-001' => 5.0]);
});

it('leaves the by-products alone when the charcoal is typed again', function () {
    $order = confirmedMilling($this, stock: 200, ash: 12, mogolan: 5);

    saveProducing($order, 70, consumed: 98)->assertHasNoFormErrors();

    expect(storedWeights($order))->toBe(['Arang' => 98.0, 'Abu' => 12.0, 'Mogolan' => 5.0]);

    saveProducing($order, 72)->assertHasNoFormErrors();

    expect(storedWeights($order))->toBe(['Arang' => 98.0, 'Abu' => 12.0, 'Mogolan' => 5.0]);
});

it('keeps the charcoal typed in an earlier save', function () {
    $order = confirmedMilling($this, stock: 200);
    $this->bom->update(['consumption' => BillOfMaterialConsumption::FLEXIBLE]);
    $order->update(['consumption' => BillOfMaterialConsumption::FLEXIBLE]);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])
        ->set('data.rawMaterialMoves.record-'.$order->rawMaterialMoves->first()->id.'.quantity', 90)
        ->call('save')
        ->assertHasNoFormErrors();

    saveProducing($order, 70)->assertHasNoFormErrors();

    expect(storedWeights($order)['Arang'])->toBe(90.0);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(110.0);
});

it('consumes the weighed quantities when a work order is finished', function () {
    $order = confirmedMilling($this, stock: 200);
    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter());
    $order->rawMaterialMoves->first()->update(['work_order_id' => $workOrder->id]);

    Order::withoutEvents(fn () => $order->update(['quantity_producing' => 70]));

    ManufacturingHelper::finishWorkOrder($workOrder);

    expect(storedWeights($order)['Arang'])->toBe(100.0);
});

/**
 * A unit 1000 times the unit of the products, as a ton is to a kg.
 */
function tonOf($product): UOM
{
    return UOM::factory()->create(['category_id' => $product->uom->category_id, 'type' => UOMType::BIGGER, 'factor' => 0.001, 'name' => 'Ton uji']);
}

function weighInUnits(object $test, float $charcoal, UOM $charcoalUom, float $ground, UOM $groundUom, float $ash = 0): mixed
{
    $page = millingForm($test)
        ->set('data.uom_id', $groundUom->id)
        ->set('data.quantity', $ground);

    return $page
        ->set(str_replace('product_uom_qty', 'uom_id', componentPath($page, $test->charcoal)), $charcoalUom->id)
        ->set(componentPath($page, $test->charcoal), $charcoal)
        ->set("data.actual_byproducts.byproduct-{$test->ashByproduct->id}.to_produce", $ash)
        ->set("data.actual_byproducts.byproduct-{$test->mogolanByproduct->id}.to_produce", 0);
}

it('accepts 800 kg from 1 ton of charcoal and shows the loss in kg', function () {
    $unit = $this->charcoal->uom;

    weighInUnits($this, 1, tonOf($this->charcoal), 800, $unit)
        ->assertSee('200 kg (20%)')
        ->call('create')
        ->assertHasNoFormErrors();
});

it('rejects 1 ton from 100 kg of charcoal', function () {
    weighInUnits($this, 100, $this->charcoal->uom, 1, tonOf($this->charcoal))
        ->call('create')
        ->assertHasFormErrors(['quantity'])
        ->assertSee('Output (1,000 Units) cannot exceed the components consumed (100 Units).');

    expect(Order::query()->count())->toBe(0);
});

it('converts a by-product weighed in another unit', function () {
    $ton = tonOf($this->charcoal);
    $this->ashByproduct->update(['uom_id' => $ton->id]);

    weighInUnits($this, 1, $ton, 800, $this->charcoal->uom, ash: 0.25)
        ->call('create')
        ->assertHasFormErrors(['quantity'])
        ->set("data.actual_byproducts.byproduct-{$this->ashByproduct->id}.to_produce", 0.2)
        ->call('create')
        ->assertHasNoFormErrors();
});

it('keeps the limit in mixed units after the order is confirmed', function () {
    InventoryHelper::stockUp($this->charcoal, $this->stock, 1000, InventoryHelper::lot($this->charcoal, 'ARANG-001')->id);

    weighInUnits($this, 1, tonOf($this->charcoal), 800, $this->charcoal->uom)->call('create')->assertHasNoFormErrors();

    $order = ManufacturingHelper::confirm(Order::query()->latest('id')->firstOrFail())->refresh();

    saveProducing($order, 1001)->assertHasFormErrors(['quantity_producing']);

    expect(fn () => ManufacturingHelper::produce($order->refresh(), 1001))
        ->toThrow(ValidationException::class, 'Output (1,001 Units) cannot exceed the components consumed (1,000 Units).');

    saveProducing($order->refresh(), 900)->assertHasNoFormErrors();

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->callAction('done');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($this->charcoal, $this->stock))->toBe(0.0)
        ->and(InventoryHelper::onHand($this->ground, $this->stock))->toBe(900.0);
});
