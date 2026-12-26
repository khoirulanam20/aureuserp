<?php

use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Models\Partner;
use Webkul\Account\Models\PaymentTerm;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\CreateQuotation;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\EditQuotation;
use Webkul\Security\Models\User;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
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

    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation', 'update_sale_quotation']);

    $partner = fn (array $values): Partner => Partner::factory()->create([
        'company_id'    => null,
        'user_id'       => null,
        'sub_type'      => 'partner',
        'supplier_rank' => null,
        'customer_rank' => null,
        ...$values,
    ]);

    $this->customer = $partner(['name' => 'Customer Briket', 'customer_rank' => 1]);
    $this->customerAndVendor = $partner(['name' => 'Customer Sekaligus Vendor', 'customer_rank' => 1, 'supplier_rank' => 1]);
    $this->vendor = $partner(['name' => 'Vendor Kelapa', 'supplier_rank' => 1]);
    $this->staffUser = $partner(['name' => 'Rudi']);
    $this->staffEmployee = $partner(['name' => 'Rudi', 'sub_type' => 'employee']);
    $this->ownCompany = $partner(['name' => 'Perusahaan Sendiri', 'sub_type' => 'company']);
    $this->unranked = $partner(['name' => 'Customer Lama', 'user_id' => $user->id]);

    User::query()->whereKey($user->id)->update(['partner_id' => $this->staffUser->id]);
    DB::table('companies')->where('id', SaleHelper::company()->id)->update(['partner_id' => $this->ownCompany->id]);
});

function customerOptions(mixed $component): array
{
    $options = [];

    $component->assertFormFieldExists('partner_id', function (Select $field) use (&$options): bool {
        $options = $field->getOptions();

        return true;
    });

    return $options;
}

it('offers only customers', function () {
    $options = customerOptions(Livewire::test(CreateQuotation::class)->assertOk());

    expect($options)->toHaveKeys([$this->customer->id, $this->customerAndVendor->id])
        ->and(array_intersect(['Vendor Kelapa', 'Rudi', 'Perusahaan Sendiri'], $options))->toBe([]);
});

it('keeps the partner already chosen on an old quotation', function () {
    $order = SaleHelper::order([
        'partner_id'      => $this->staffUser->id,
        'user_id'         => auth()->id(),
        'payment_term_id' => PaymentTerm::query()->value('id'),
    ]);

    $component = Livewire::test(EditQuotation::class, ['record' => $order->id])->assertOk();

    $options = customerOptions($component);

    expect($options)->toHaveKeys([$this->customer->id, $this->staffUser->id])
        ->and(array_keys($options))->not->toContain($this->staffEmployee->id)
        ->and(array_keys($options))->not->toContain($this->vendor->id);

    $component->call('save')->assertHasNoFormErrors();

    expect($order->refresh()->partner_id)->toBe($this->staffUser->id);
});

it('marks a partner created from the quotation form as a customer', function () {
    $component = Livewire::test(CreateQuotation::class)
        ->callFormComponentAction('partner_id', 'createOption', ['name' => 'Customer Baru', 'account_type' => 'company'])
        ->assertHasNoFormComponentActionErrors();

    $created = Partner::query()->where('name', 'Customer Baru')->firstOrFail();

    expect((int) $created->customer_rank)->toBe(1)
        ->and(customerOptions($component))->toHaveKey($created->id)
        ->and(customerOptions(Livewire::test(CreateQuotation::class)))->toHaveKey($created->id);
});

it('backfills customers already used in sales, staff and own companies excluded', function () {
    foreach ([$this->unranked, $this->staffUser, $this->staffEmployee, $this->ownCompany] as $partner) {
        SaleHelper::order(['partner_id' => $partner->id]);
    }

    (require __DIR__.'/../../../database/migrations/2026_12_26_100000_mark_sold_partners_as_customers.php')->up();

    expect($this->unranked->refresh()->customer_rank)->toBe(1)
        ->and($this->staffUser->refresh()->customer_rank)->toBeNull()
        ->and($this->staffEmployee->refresh()->customer_rank)->toBeNull()
        ->and($this->ownCompany->refresh()->customer_rank)->toBeNull()
        ->and($this->vendor->refresh()->customer_rank)->toBeNull();
});
