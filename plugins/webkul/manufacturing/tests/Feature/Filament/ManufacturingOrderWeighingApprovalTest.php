<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Settings\OperationSettings;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Security\Models\User;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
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

    /** Spatie only sees permissions that exist before its first lookup in a test, so create all weighing ones up front. */
    supervisor('fill_weighing', 'approve_weighing_milling', 'approve_weighing_raw_material');

    $operationSettings = settings(OperationSettings::class);
    $operationSettings->enable_byproducts = true;
    $operationSettings->save();

    $this->warehouse = InventoryHelper::warehouse();

    $this->ground = ManufacturingHelper::product(['name' => 'Hasil Giling']);
    $this->charcoal = ManufacturingHelper::product(['name' => 'Arang']);

    $this->bom = ManufacturingHelper::bom($this->ground, [[$this->charcoal, 1]], [
        'operation_type_id'    => $this->warehouse->manu_type_id,
        'uses_actual_quantity' => true,
    ]);

    $this->ashByproduct = ManufacturingHelper::byproduct($this->bom, ManufacturingHelper::product(['name' => 'Abu']), 0.1);

    $this->order = ManufacturingHelper::order($this->warehouse, $this->ground, $this->bom, 80);
    $this->order->rawMaterialMoves->first()->update(['product_uom_qty' => 100]);
});

/**
 * Logs in a supervisor holding the given weighing permissions on top of editing the order.
 */
function supervisor(string ...$abilities): User
{
    return FilamentHelper::actingAs([
        'view_any_manufacturing_order',
        'view_manufacturing_order',
        'update_manufacturing_order',
        ...array_map(fn (string $ability): string => "{$ability}_manufacturing_manufacturing::order", $abilities),
    ]);
}

function editOrder(Order $order): mixed
{
    return Livewire::test(EditManufacturingOrder::class, ['record' => $order->getRouteKey()])->assertStatus(200);
}

function weighingNotes(Order $order): array
{
    return $order->messages()->where('type', 'note')->pluck('body')->all();
}

it('locks the weighed numbers once both supervisors approve and logs each approval', function () {
    $milling = supervisor('fill_weighing', 'approve_weighing_milling');

    editOrder($this->order)
        ->assertFormFieldEnabled('quantity')
        ->callAction('weighing_approval_milling')
        ->assertFormFieldEnabled('quantity');

    $rawMaterial = supervisor('approve_weighing_raw_material');

    editOrder($this->order)->callAction('weighing_approval_raw_material');

    $order = $this->order->refresh();

    expect($order->isWeighingApproved())->toBeTrue()
        ->and($order->milling_approved_by)->toBe($milling->id)
        ->and($order->raw_material_approved_by)->toBe($rawMaterial->id)
        ->and($order->raw_material_approved_at)->not->toBeNull()
        ->and(weighingNotes($order))->toEqualCanonicalizing(['Milling Supervisor approved the weighing.', 'Raw Material Supervisor approved the weighing.']);

    $this->actingAs($milling);

    editOrder($order)
        ->assertFormFieldDisabled('quantity')
        ->assertFormFieldDisabled('actual_byproducts.byproduct-'.$this->ashByproduct->id.'.to_produce');
});

it('keeps the numbers locked after confirm until an approval is reopened', function () {
    $filler = supervisor('fill_weighing');
    $order = ManufacturingHelper::confirm($this->order);

    $milling = supervisor('approve_weighing_milling');
    $order->approveWeighing('milling', $milling);

    $component = 'rawMaterialMoves.record-'.$order->rawMaterialMoves->first()->id.'.quantity';

    $this->actingAs($filler);

    $staleTab = editOrder($order)
        ->assertFormFieldEnabled($component)
        ->assertFormFieldEnabled('quantity_producing')
        ->set("data.{$component}", 90)
        ->set('data.quantity_producing', 70);

    $order->approveWeighing('raw_material', supervisor('approve_weighing_raw_material'));

    $this->actingAs($filler);

    $before = (float) $order->rawMaterialMoves()->first()->quantity;

    $staleTab->call('save')->assertHasNoFormErrors();

    editOrder($order)
        ->assertFormFieldDisabled($component)
        ->assertFormFieldDisabled('quantity_producing');

    $order->refresh();

    expect((float) $order->rawMaterialMoves()->first()->quantity)->toBe($before)
        ->and((float) $order->quantity_producing)->toBe(0.0)
        ->and($order->isWeighingApproved())->toBeTrue();

    $order->revokeWeighing('milling');

    editOrder($order)
        ->assertFormFieldEnabled($component)
        ->assertFormFieldEnabled('quantity_producing')
        ->set("data.{$component}", 90)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $order->rawMaterialMoves()->first()->quantity)->toBe(90.0);
});

it('keeps the numbers read-only for users without the fill permission', function () {
    supervisor('approve_weighing_raw_material');

    editOrder($this->order)->assertFormFieldDisabled('quantity');
});

it('lets one person sign one slot only', function () {
    supervisor('fill_weighing', 'approve_weighing_milling', 'approve_weighing_raw_material');

    editOrder($this->order)
        ->callAction('weighing_approval_milling')
        ->assertActionDisabled('weighing_approval_raw_material');
});

it('reopens the fields when an approver revokes their own approval', function () {
    supervisor('fill_weighing', 'approve_weighing_milling');
    editOrder($this->order)->callAction('weighing_approval_milling');

    $rawMaterial = supervisor('approve_weighing_raw_material');
    editOrder($this->order)
        ->callAction('weighing_approval_raw_material')
        ->assertActionDisabled('weighing_approval_milling')
        ->callAction('weighing_approval_raw_material');

    $order = $this->order->refresh();

    expect($order->raw_material_approved_by)->toBeNull()
        ->and($order->milling_approved_by)->not->toBeNull()
        ->and(weighingNotes($order))->toContain('Raw Material Supervisor reopened the weighing approval.');

    supervisor('fill_weighing');
    editOrder($order)->assertFormFieldEnabled('quantity');
});

it('reopens existing approvals when the weighed numbers change', function () {
    supervisor('approve_weighing_raw_material');
    editOrder($this->order)->callAction('weighing_approval_raw_material');

    supervisor('fill_weighing');

    editOrder($this->order)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->order->refresh()->raw_material_approved_by)->not->toBeNull();

    editOrder($this->order)
        ->set('data.quantity', 75)
        ->call('save')
        ->assertHasNoFormErrors();

    $order = $this->order->refresh();

    expect($order->raw_material_approved_by)->toBeNull()
        ->and((float) $order->quantity)->toBe(75.0)
        ->and(weighingNotes($order))->toContain('Weighing numbers changed, so both approvals were reopened.');
});

it('confirms the order without waiting for approval', function () {
    supervisor('fill_weighing');

    editOrder($this->order)->callAction('confirm');

    expect($this->order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED);
});

it('shows no weighing approval on orders without actual quantity', function () {
    $this->bom->update(['uses_actual_quantity' => false]);

    supervisor('fill_weighing', 'approve_weighing_milling');

    editOrder($this->order)
        ->assertActionHidden('weighing_approval_milling')
        ->assertActionHidden('weighing_approval_raw_material')
        ->assertFormFieldEnabled('quantity');
});

it('refuses to approve while the weighed numbers on screen are unsaved', function () {
    supervisor('fill_weighing', 'approve_weighing_milling');

    $ashPath = 'data.actual_byproducts.byproduct-'.$this->ashByproduct->id.'.to_produce';

    editOrder($this->order)
        ->set('data.quantity', 75)
        ->callAction('weighing_approval_milling')
        ->assertNotified('Save your changes first')
        ->assertSet('data.quantity', 75)
        ->set('data.quantity', 80)
        ->set($ashPath, 5)
        ->callAction('weighing_approval_milling')
        ->assertNotified('Save your changes first')
        ->assertSet($ashPath, 5);

    expect($this->order->refresh()->milling_approved_by)->toBeNull()
        ->and((float) $this->order->quantity)->toBe(80.0);
});
