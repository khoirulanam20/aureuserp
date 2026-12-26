<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Facades\SaleOrder;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\CancelQuotationAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\ConfirmAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\EditQuotation;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\ViewQuotation;
use Webkul\Sale\Filament\Clusters\Settings\Pages\ManageQuotationAndOrder;
use Webkul\Sale\Models\Order;
use Webkul\Sale\Settings\QuotationAndOrderSettings;
use Webkul\Security\Models\User;
use Webkul\Support\Filament\Actions\ApproveAction;
use Webkul\Support\Filament\Actions\RejectAction;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/CompanyHelper.php';
require_once __DIR__.'/../../Helpers/SaleHelper.php';

beforeEach(function () {
    foreach (['inventories', 'sales', 'accounts'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);

        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    $permissions = [
        'view_any_sale_quotation', 'view_sale_quotation', 'update_sale_quotation',
        'view_any_sale_order', 'view_sale_order', 'update_sale_order',
        'page_sale_manage_quotation_and_order',
    ];

    $this->director = FilamentHelper::actingAs($permissions);
    $this->manager = FilamentHelper::actingAs($permissions);
    $this->salesperson = FilamentHelper::actingAs($permissions);

    quotationApproval([
        ['name' => 'Manager', 'approver_ids' => [$this->manager->id], 'min_amount' => 0],
        ['name' => 'Director', 'approver_ids' => [$this->director->id], 'min_amount' => 1000],
    ]);
});

function quotationApproval(array $levels, bool $enabled = true): void
{
    settings(QuotationAndOrderSettings::class)
        ->fill(['enable_order_approval' => $enabled, 'approval_levels' => $levels])
        ->save();
}

function quotationWorth(float $amount): Order
{
    $order = SaleHelper::order(['user_id' => Auth::id()]);

    SaleHelper::line($order, SaleHelper::product(), qty: 1, priceUnit: $amount);

    return SaleHelper::compute($order);
}

function actAsSalesUser(User $user): void
{
    Auth::guard('web')->setUser($user);

    Sanctum::actingAs($user, ['*']);
}

it('becomes a sales order only after every level approved in turn', function () {
    $order = quotationWorth(1000);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->callAction(ConfirmAction::class)
        ->assertNotified('Quotation sent for approval')
        ->assertRedirect(QuotationResource::getUrl('view', ['record' => $order]));

    expect($order->refresh()->state)->toBe(OrderState::TO_APPROVE)
        ->and($order->lines->first()->state)->toBe(OrderState::TO_APPROVE)
        ->and($order->operations()->count())->toBe(0);

    Livewire::test(ViewQuotation::class, ['record' => $order->id])
        ->assertSee('Waiting: Manager (1/2)')
        ->assertActionHidden(ConfirmAction::class)
        ->assertActionHidden(ApproveAction::class)
        ->assertActionHidden(RejectAction::class);

    actAsSalesUser($this->director);
    Livewire::test(ViewQuotation::class, ['record' => $order->id])->assertActionHidden(ApproveAction::class);

    actAsSalesUser($this->manager);
    Livewire::test(ViewQuotation::class, ['record' => $order->id])
        ->callAction(ApproveAction::class)
        ->assertSee('Waiting: Director (2/2)');

    expect($order->refresh()->state)->toBe(OrderState::TO_APPROVE);

    actAsSalesUser($this->director);
    Livewire::test(ViewQuotation::class, ['record' => $order->id])->callAction(ApproveAction::class);

    expect($order->refresh()->state)->toBe(OrderState::SALE)
        ->and($order->lines->first()->state)->toBe(OrderState::SALE)
        ->and($order->operations()->count())->toBe(1);
});

it('skips the levels above the amount and confirms directly when none is left', function () {
    expect(array_column(SaleHelper::confirm(quotationWorth(999))->approval_steps, 'name'))->toBe(['Manager']);

    quotationApproval([['name' => 'Director', 'approver_ids' => [$this->director->id], 'min_amount' => 1000]]);

    expect(SaleHelper::confirm(quotationWorth(999))->state)->toBe(OrderState::SALE);
});

it('goes back to a quotation when it is rejected', function () {
    $order = SaleHelper::confirm(quotationWorth(1000));

    actAsSalesUser($this->manager);
    Livewire::test(ViewQuotation::class, ['record' => $order->id])
        ->callAction(RejectAction::class, ['reason' => 'Margin too low']);

    expect($order->refresh()->state)->toBe(OrderState::DRAFT)
        ->and($order->approval_steps)->toBeNull()
        ->and($order->messages()->where('body', 'like', '%Margin too low%')->exists())->toBeTrue();
});

it('cannot be edited while waiting, but can be cancelled', function () {
    $order = SaleHelper::confirm(quotationWorth(1000));

    Livewire::test(EditQuotation::class, ['record' => $order->id])->assertForbidden();
    Livewire::test(ViewQuotation::class, ['record' => $order->id])->assertActionVisible(CancelQuotationAction::class);

    SaleOrder::cancelSaleOrder($order);

    expect($order->refresh()->state)->toBe(OrderState::CANCEL)
        ->and($order->approval_steps)->toBeNull();
});

it('confirms directly when the approval setting is off, also for a waiting quotation', function () {
    $waiting = SaleHelper::confirm(quotationWorth(1000));

    quotationApproval([], enabled: false);

    expect(SaleHelper::confirm(quotationWorth(1000))->state)->toBe(OrderState::SALE);

    Livewire::test(ViewQuotation::class, ['record' => $waiting->id])->callAction(ConfirmAction::class);

    expect($waiting->refresh()->state)->toBe(OrderState::SALE);
});

it('holds an order confirmed through the API and refuses to change it while waiting', function () {
    $order = quotationWorth(1000);

    $this->postJson(route('admin.api.v1.sales.orders.confirm', $order->id))
        ->assertOk()
        ->assertJsonPath('message', 'Order sent for approval.')
        ->assertJsonPath('data.state', 'to_approve');

    $this->postJson(route('admin.api.v1.sales.orders.confirm', $order->id))->assertUnprocessable();

    $this->putJson(route('admin.api.v1.sales.orders.update', $order->id), [
        'partner_id'  => $order->partner_id,
        'currency_id' => $order->currency_id,
        'company_id'  => $order->company_id,
    ])->assertForbidden();
});

it('needs at least one level to turn the approval on', function () {
    quotationApproval([], enabled: false);

    Livewire::test(ManageQuotationAndOrder::class)
        ->assertOk()
        ->assertFormFieldHidden('approval_levels')
        ->set('data.enable_order_approval', true)
        ->assertFormFieldVisible('approval_levels')
        ->call('save')
        ->assertHasFormErrors(['approval_levels']);

    expect(settings(QuotationAndOrderSettings::class)->refresh()->enable_order_approval)->toBeFalse();
});
