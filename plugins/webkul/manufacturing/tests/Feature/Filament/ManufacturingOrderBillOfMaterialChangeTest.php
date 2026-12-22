<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\CreateManufacturingOrder;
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

    InventoryHelper::warehouse();

    $finished = ManufacturingHelper::product();
    $componentA = ManufacturingHelper::product();
    $componentB = ManufacturingHelper::product();

    $this->finished = $finished;
    $this->componentA = $componentA;
    $this->componentB = $componentB;

    $this->bomA = ManufacturingHelper::bom($finished, [[$componentA, 2]]);
    $this->bomB = ManufacturingHelper::bom($finished, [[$componentB, 5]]);
});

/**
 * Opens the create page with the finished product selected and returns the
 * Livewire test plus the BoM that was not picked as default.
 *
 * @return array{0: mixed, 1: int, 2: int}
 */
function createOrderWithDefaultBom(object $test): array
{
    $component = Livewire::test(CreateManufacturingOrder::class)
        ->fillForm(['product_id' => $test->finished->id]);

    $currentBomId = (int) $component->get('data.bill_of_material_id');

    $otherBomId = $currentBomId === $test->bomA->id ? $test->bomB->id : $test->bomA->id;

    return [$component, $currentBomId, $otherBomId];
}

function editFirstComponentQuantity(mixed $component, float $quantity): string
{
    $key = array_key_first($component->get('data.rawMaterialMoves'));

    $component->set("data.rawMaterialMoves.{$key}.product_uom_qty", $quantity);

    return $key;
}

it('asks for confirmation and keeps edited components until the user confirms', function () {
    [$component, $currentBomId, $otherBomId] = createOrderWithDefaultBom($this);

    $key = editFirstComponentQuantity($component, 99);

    $component
        ->fillForm(['bill_of_material_id' => $otherBomId])
        ->assertActionMounted(TestAction::make('confirmBillOfMaterialChange')->schemaComponent('bill_of_material_id'))
        ->assertSet('data.bill_of_material_id', $currentBomId)
        ->assertSet("data.rawMaterialMoves.{$key}.product_uom_qty", 99);
});

it('replaces components with the new bill of material after confirming', function () {
    [$component, , $otherBomId] = createOrderWithDefaultBom($this);

    editFirstComponentQuantity($component, 99);

    $component
        ->fillForm(['bill_of_material_id' => $otherBomId])
        ->callMountedAction()
        ->assertSet('data.bill_of_material_id', $otherBomId);

    $expectedProductId = $otherBomId === $this->bomA->id ? $this->componentA->id : $this->componentB->id;

    expect(collect($component->get('data.rawMaterialMoves'))->pluck('product_id')->map(fn ($id) => (int) $id)->all())
        ->toBe([$expectedProductId]);
});

it('restores the previous bill of material and edits when the user cancels', function () {
    [$component, $currentBomId, $otherBomId] = createOrderWithDefaultBom($this);

    $key = editFirstComponentQuantity($component, 99);

    $component
        ->fillForm(['bill_of_material_id' => $otherBomId])
        ->call('unmountAction')
        ->assertActionNotMounted(TestAction::make('confirmBillOfMaterialChange')->schemaComponent('bill_of_material_id'))
        ->assertSet('data.bill_of_material_id', $currentBomId)
        ->assertSet("data.rawMaterialMoves.{$key}.product_uom_qty", 99);
});

it('changes the bill of material without confirmation when there are no lines', function () {
    [$component, , $otherBomId] = createOrderWithDefaultBom($this);

    $component
        ->set('data.rawMaterialMoves', [])
        ->set('data.workOrders', [])
        ->fillForm(['bill_of_material_id' => $otherBomId])
        ->assertActionNotMounted(TestAction::make('confirmBillOfMaterialChange')->schemaComponent('bill_of_material_id'))
        ->assertSet('data.bill_of_material_id', $otherBomId);

    expect($component->get('data.rawMaterialMoves'))->not->toBeEmpty();
});
