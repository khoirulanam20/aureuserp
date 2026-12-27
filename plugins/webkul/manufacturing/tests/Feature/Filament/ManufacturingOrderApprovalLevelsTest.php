<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Facades\Manufacturing;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\EditManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\ViewManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Settings\Pages\ManageOperations;
use Webkul\Manufacturing\Models\Order;
use Webkul\Manufacturing\Settings\OperationSettings;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Security\Models\User;
use Webkul\Support\Filament\Actions\ApproveAction;
use Webkul\Support\Filament\Actions\RejectAction;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    foreach (['inventories', 'manufacturing'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);

        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    $permissions = [
        'view_any_manufacturing_order', 'view_manufacturing_order', 'update_manufacturing_order',
        'page_manufacturing_manage_operations',
    ];

    $this->director = FilamentHelper::actingAs($permissions);
    $this->manager = FilamentHelper::actingAs($permissions);
    $this->planner = FilamentHelper::actingAs($permissions);

    $this->warehouse = InventoryHelper::warehouse();

    manufacturingApproval([
        ['name' => 'Manager', 'approver_ids' => [$this->manager->id], 'min_amount' => 0],
        ['name' => 'Director', 'approver_ids' => [$this->director->id], 'min_amount' => 1000],
    ]);
});

function manufacturingApproval(array $levels, bool $enabled = true): void
{
    settings(OperationSettings::class)
        ->fill(['enable_order_approval' => $enabled, 'approval_levels' => $levels])
        ->save();
}

/**
 * One component worth the given cost, plus an operation of one hour.
 */
function manufacturingOrderCosting($warehouse, float $components, float $operation = 0): Order
{
    $product = ManufacturingHelper::product();
    $component = ManufacturingHelper::product(['cost' => $components]);

    $bom = ManufacturingHelper::bom($product, [[$component, 1]], ['operation_type_id' => $warehouse->manu_type_id]);

    $order = ManufacturingHelper::order($warehouse, $product, $bom, 1);

    $workOrder = ManufacturingHelper::workOrder($order, ManufacturingHelper::workCenter(['costs_per_hour' => $operation]));

    DB::table($workOrder->getTable())->where('id', $workOrder->id)->update(['expected_duration' => 60, 'costs_per_hour' => $operation]);

    return $order->refresh();
}

function actAsManufacturingUser(User $user): void
{
    Auth::guard('web')->setUser($user);

    Sanctum::actingAs($user, ['*']);
}

it('is confirmed only after every level approved in turn', function () {
    $order = manufacturingOrderCosting($this->warehouse, 1000);

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])
        ->callAction('confirm')
        ->assertNotified('Manufacturing order sent for approval')
        ->assertRedirect(ManufacturingOrderResource::getUrl('view', ['record' => $order]));

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::TO_APPROVE)
        ->and($order->reservation_state)->toBeNull()
        ->and($order->rawMaterialMoves->first()->state)->toBe(MoveState::DRAFT);

    Livewire::test(ViewManufacturingOrder::class, ['record' => $order->id])
        ->assertSee('Waiting: Manager (1/2)')
        ->assertActionHidden('confirm')
        ->assertActionHidden('plan')
        ->assertActionHidden('start')
        ->assertActionHidden(ApproveAction::class)
        ->assertActionHidden(RejectAction::class);

    actAsManufacturingUser($this->director);
    Livewire::test(ViewManufacturingOrder::class, ['record' => $order->id])->assertActionHidden(ApproveAction::class);

    actAsManufacturingUser($this->manager);
    Livewire::test(ViewManufacturingOrder::class, ['record' => $order->id])
        ->callAction(ApproveAction::class)
        ->assertSee('Waiting: Director (2/2)');

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::TO_APPROVE);

    actAsManufacturingUser($this->director);
    Livewire::test(ViewManufacturingOrder::class, ['record' => $order->id])->callAction(ApproveAction::class);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED)
        ->and($order->rawMaterialMoves->first()->state)->not->toBe(MoveState::DRAFT);
});

it('compares the threshold with the components and the operations together', function () {
    $below = ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 700, 299));
    $reached = ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 700, 300));

    expect($below->estimatedCost())->toBe(999.0)
        ->and(array_column($below->approval_steps, 'name'))->toBe(['Manager'])
        ->and(array_column($reached->approval_steps, 'name'))->toBe(['Manager', 'Director']);
});

it('confirms directly when no level applies to the cost', function () {
    manufacturingApproval([['name' => 'Director', 'approver_ids' => [$this->director->id], 'min_amount' => 1000]]);

    expect(ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 999))->state)->toBe(ManufacturingOrderState::CONFIRMED);
});

it('goes back to draft when it is rejected', function () {
    $order = ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 1000));

    actAsManufacturingUser($this->manager);
    Livewire::test(ViewManufacturingOrder::class, ['record' => $order->id])
        ->callAction(RejectAction::class, ['reason' => 'Too expensive']);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::DRAFT)
        ->and($order->approval_steps)->toBeNull()
        ->and($order->rawMaterialMoves)->toHaveCount(1)
        ->and($order->messages()->where('body', 'like', '%Too expensive%')->exists())->toBeTrue();
});

it('cannot be edited, planned or confirmed again while waiting, but can be cancelled', function () {
    $order = ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 1000));

    Livewire::test(EditManufacturingOrder::class, ['record' => $order->id])->assertForbidden();

    expect(fn () => Manufacturing::confirmManufacturingOrder($order))->toThrow(Exception::class)
        ->and(fn () => Manufacturing::planManufacturingOrder($order))->toThrow(Exception::class)
        ->and($order->refresh()->state)->toBe(ManufacturingOrderState::TO_APPROVE);

    Manufacturing::cancelManufacturingOrder($order);

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::CANCEL)
        ->and($order->approval_steps)->toBeNull();
});

it('does not plan a draft order that still needs approval', function () {
    $order = Manufacturing::planManufacturingOrder(manufacturingOrderCosting($this->warehouse, 1000));

    expect($order->refresh()->state)->toBe(ManufacturingOrderState::TO_APPROVE)
        ->and($order->is_planned)->toBeFalse();
});

it('confirms directly when the approval setting is off, also for a waiting order', function () {
    $waiting = ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 1000));

    manufacturingApproval([], enabled: false);

    expect(ManufacturingHelper::confirm(manufacturingOrderCosting($this->warehouse, 1000))->state)->toBe(ManufacturingOrderState::CONFIRMED);

    Livewire::test(ViewManufacturingOrder::class, ['record' => $waiting->id])->callAction('confirm');

    expect($waiting->refresh()->state)->toBe(ManufacturingOrderState::CONFIRMED);
});

it('needs at least one level to turn the approval on', function () {
    manufacturingApproval([], enabled: false);

    Livewire::test(ManageOperations::class)
        ->assertOk()
        ->assertFormFieldHidden('approval_levels')
        ->set('data.enable_order_approval', true)
        ->assertFormFieldVisible('approval_levels')
        ->call('save')
        ->assertHasFormErrors(['approval_levels']);

    expect(settings(OperationSettings::class)->refresh()->enable_order_approval)->toBeFalse();
});
