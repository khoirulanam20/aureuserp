<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Facades\PurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\OrderResource\Actions\ConfirmAction;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\EditPurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Settings\Pages\ManageOrders;
use Webkul\Purchase\Models\Order;
use Webkul\Purchase\Settings\OrderSettings;
use Webkul\Security\Enums\PermissionType;
use Webkul\Security\Models\User;
use Webkul\Support\Filament\Actions\ApproveAction;
use Webkul\Support\Filament\Actions\RejectAction;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/PurchaseHelper.php';

const APPROVAL_PERMISSIONS = [
    'view_any_purchase_purchase::order', 'view_purchase_purchase::order', 'update_purchase_purchase::order',
    'view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation',
    'page_purchase_manage_orders',
];

beforeEach(function () {
    foreach (['inventories', 'purchases', 'accounts'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);

        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    $this->director = FilamentHelper::actingAs(APPROVAL_PERMISSIONS);
    $this->manager = FilamentHelper::actingAs(APPROVAL_PERMISSIONS);
    $this->buyer = FilamentHelper::actingAs(APPROVAL_PERMISSIONS, global: false);
    $this->buyer->forceFill(['resource_permission' => PermissionType::INDIVIDUAL])->saveQuietly();

    approvalSettings([
        ['name' => 'Manager', 'approver_ids' => [(string) $this->manager->id], 'min_amount' => 0],
        ['name' => 'Director', 'approver_ids' => [$this->director->id], 'min_amount' => 1000],
    ]);
});

function approvalSettings(array $levels, bool $enabled = true): void
{
    $settings = settings(OrderSettings::class);
    $settings->enable_order_approval = $enabled;
    $settings->approval_levels = $levels;
    $settings->save();
}

function orderWorth(float $amount, User $buyer, array $overrides = []): Order
{
    $order = PurchaseHelper::order([
        'user_id'           => $buyer->id,
        'operation_type_id' => InventoryHelper::warehouse()->in_type_id,
        ...$overrides,
    ]);

    PurchaseHelper::line($order, PurchaseHelper::product(), qty: 1, priceUnit: $amount);

    return PurchaseHelper::compute($order);
}

function actAs(User $user): void
{
    Auth::guard('web')->setUser($user);

    Sanctum::actingAs($user, ['*']);
}

function approveAs(User $user, Order $order): void
{
    actAs($user);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertActionHidden(ConfirmAction::class)
        ->callAction(ApproveAction::class);
}

it('confirms the order only after every level approved in turn', function () {
    $order = orderWorth(1000, $this->buyer);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ConfirmAction::class)
        ->assertNotified('Order sent for approval')
        ->assertActionHidden(ConfirmAction::class)
        ->assertActionHidden(ApproveAction::class)
        ->assertActionHidden(RejectAction::class)
        ->assertSee('Waiting: Manager (1/2)');

    expect($order->refresh()->state)->toBe(OrderState::TO_APPROVE)
        ->and($order->operations()->count())->toBe(0)
        ->and($order->activities()->pluck('assigned_to')->all())->toBe([$this->manager->id]);

    actAs($this->director);
    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertActionHidden(ApproveAction::class)
        ->assertActionHidden(RejectAction::class);

    approveAs($this->manager, $order);

    expect($order->refresh()->state)->toBe(OrderState::TO_APPROVE)
        ->and($order->approvalProgressLabel())->toBe('Waiting: Director (2/2)')
        ->and($order->activities()->pluck('assigned_to')->all())->toBe([$this->director->id]);

    approveAs($this->director, $order);

    expect($order->refresh()->state)->toBe(OrderState::PURCHASE)
        ->and($order->operations()->count())->toBe(1)
        ->and($order->activities()->count())->toBe(0);
});

it('skips the levels whose minimum amount is above the order', function () {
    $order = PurchaseHelper::confirm(orderWorth(999, $this->buyer));

    expect(array_column($order->approval_steps, 'name'))->toBe(['Manager']);

    approvalSettings([['name' => 'Director', 'approver_ids' => [$this->director->id], 'min_amount' => 1000]]);

    expect(PurchaseHelper::confirm(orderWorth(999, $this->buyer))->state)->toBe(OrderState::PURCHASE);
});

it('compares the levels with the amount in the company currency', function () {
    $order = orderWorth(100, $this->buyer);
    $order->forceFill(['currency_rate' => 0.05])->saveQuietly();

    $order = PurchaseHelper::confirm($order);

    expect(array_column($order->approval_steps, 'name'))->toBe(['Manager', 'Director']);
});

it('refuses an approval out of turn and a second confirm while waiting', function () {
    $order = PurchaseHelper::confirm(orderWorth(1000, $this->buyer));

    expect(fn () => $order->approveCurrentStep($this->director))->toThrow('This document is not waiting for your approval.')
        ->and(fn () => $order->rejectCurrentStep($this->buyer, 'no'))->toThrow('This document is not waiting for your approval.')
        ->and(fn () => PurchaseOrder::confirmPurchaseOrder($order))->toThrow('This document is still waiting for approval.')
        ->and($order->refresh()->state)->toBe(OrderState::TO_APPROVE);
});

it('sends a rejected order back to draft with the reason, and starts again at the first level', function () {
    $order = PurchaseHelper::confirm(orderWorth(1000, $this->buyer));

    approveAs($this->manager, $order);

    actAs($this->director);
    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(RejectAction::class, ['reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);
    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(RejectAction::class, ['reason' => 'Price <b>too high</b>']);

    expect($order->refresh()->state)->toBe(OrderState::DRAFT)
        ->and($order->approval_steps)->toBeNull()
        ->and($order->activities()->count())->toBe(0)
        ->and($order->messages()->where('body', 'like', '%Price &lt;b&gt;too high%')->exists())->toBeTrue();

    expect(PurchaseHelper::confirm($order)->approvalProgressLabel())->toBe('Waiting: Manager (1/2)');
});

it('keeps a waiting order read-only for everyone and its levels as they were submitted', function () {
    $order = PurchaseHelper::confirm(orderWorth(1000, $this->buyer));

    approvalSettings([['name' => 'Other', 'approver_ids' => [$this->buyer->id], 'min_amount' => 0]]);

    actAs($this->manager);
    Livewire::test(EditPurchaseOrder::class, ['record' => $order->id])->assertForbidden();

    expect($order->refresh()->approvalProgressLabel())->toBe('Waiting: Manager (1/2)');
});

it('confirms a waiting order directly once the approval setting is off', function () {
    $order = PurchaseHelper::confirm(orderWorth(1000, $this->buyer));

    approvalSettings([], enabled: false);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertActionHidden(ApproveAction::class)
        ->callAction(ConfirmAction::class);

    expect($order->refresh()->state)->toBe(OrderState::PURCHASE)
        ->and($order->activities()->count())->toBe(0);
});

it('stops the approval when the order is cancelled', function () {
    $order = PurchaseOrder::cancelPurchaseOrder(PurchaseHelper::confirm(orderWorth(1000, $this->buyer)));

    expect($order->refresh()->approval_steps)->toBeNull()
        ->and($order->activities()->count())->toBe(0);
});

it('saves the levels from the settings page, starting the first one at the minimum amount', function () {
    approvalSettings([]);
    settings(OrderSettings::class)->fill(['order_validation_amount' => 7500])->save();

    actAs($this->director);

    $page = Livewire::test(ManageOrders::class)
        ->assertOk()
        ->assertFormFieldVisible('order_validation_amount')
        ->callFormComponentAction('approval_levels', 'add')
        ->assertFormFieldHidden('order_validation_amount');

    $key = array_key_first($page->get('data.approval_levels'));

    expect((float) $page->get("data.approval_levels.{$key}.min_amount"))->toBe(7500.0);

    $page->call('save')->assertHasFormErrors(["approval_levels.{$key}.name", "approval_levels.{$key}.approver_ids"]);

    $page->set("data.approval_levels.{$key}.name", 'Manager')
        ->set("data.approval_levels.{$key}.approver_ids", [$this->manager->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $levels = settings(OrderSettings::class)->refresh()->approval_levels;

    expect($levels)->toHaveCount(1)
        ->and($levels[0]['name'])->toBe('Manager')
        ->and(array_map('intval', $levels[0]['approver_ids']))->toBe([$this->manager->id]);
});
