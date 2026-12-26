<?php

use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Models\Partner;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Filament\Admin\Clusters\Configurations\Resources\VendorPriceResource\Pages\CreateVendorPrice;
use Webkul\Purchase\Filament\Admin\Clusters\Configurations\Resources\VendorPriceResource\Pages\ListVendorPrices;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseAgreementResource\Pages\CreatePurchaseAgreement;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\QuotationResource\Pages\CreateQuotation;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\QuotationResource\Pages\EditQuotation;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/PurchaseHelper.php';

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

    PurchaseHelper::actingAsAdmin();

    $partner = fn (array $values): Partner => Partner::factory()->create([
        'company_id'    => null,
        'user_id'       => null,
        'sub_type'      => 'partner',
        'supplier_rank' => null,
        'customer_rank' => null,
        ...$values,
    ]);

    $this->vendor = $partner(['name' => 'Vendor Kelapa', 'supplier_rank' => 1]);
    $this->customer = $partner(['name' => 'Customer Briket', 'customer_rank' => 1]);
    $this->staffUser = $partner(['name' => 'Rudi', 'user_id' => PurchaseHelper::actingAsAdmin()->id]);
    $this->staffEmployee = $partner(['name' => 'Rudi', 'sub_type' => 'employee']);
    $this->unranked = $partner(['name' => 'Vendor Lama']);
});

function vendorOptions(mixed $component): array
{
    $options = [];

    $component->assertFormFieldExists('partner_id', function (Select $field) use (&$options): bool {
        $options = $field->getOptions();

        return true;
    });

    return $options;
}

it('offers only vendors', function (string $page) {
    $options = vendorOptions(Livewire::test($page)->assertOk());

    expect($options)->toHaveKey($this->vendor->id)
        ->not->toHaveKeys([$this->customer->id])
        ->not->toHaveKeys([$this->staffUser->id])
        ->not->toHaveKeys([$this->staffEmployee->id])
        ->and($options)->not->toContain('Rudi');
})->with([
    'quotation'          => CreateQuotation::class,
    'purchase agreement' => CreatePurchaseAgreement::class,
    'vendor price'       => CreateVendorPrice::class,
]);

it('offers only vendors in the vendor price list filter', function () {
    $options = Livewire::test(ListVendorPrices::class)->instance()
        ->getTableFiltersForm()->getFlatFields()['partner_id.values']->getOptions();

    expect($options)->toHaveKey($this->vendor->id)->not->toContain('Customer Briket')->not->toContain('Rudi');
});

it('keeps the partner already chosen on an old order', function () {
    $order = PurchaseHelper::order(['state' => OrderState::DRAFT, 'partner_id' => $this->customer->id]);

    $options = vendorOptions(Livewire::test(EditQuotation::class, ['record' => $order->id])->assertOk());

    expect($options)->toHaveKeys([$this->vendor->id, $this->customer->id])->not->toContain('Rudi');
});

it('marks a partner created from the order form as a vendor', function () {
    $component = Livewire::test(CreateQuotation::class)
        ->callFormComponentAction('partner_id', 'createOption', ['name' => 'Vendor Baru', 'account_type' => 'company'])
        ->assertHasNoFormComponentActionErrors();

    $created = Partner::query()->where('name', 'Vendor Baru')->firstOrFail();

    expect((int) $created->supplier_rank)->toBe(1)
        ->and(vendorOptions($component))->toHaveKey($created->id);
});

it('backfills vendors already used in purchases, staff excluded', function () {
    foreach ([$this->unranked, $this->staffUser, $this->staffEmployee] as $partner) {
        PurchaseHelper::order(['partner_id' => $partner->id]);
    }

    (require __DIR__.'/../../../database/migrations/2026_12_24_100000_mark_purchased_partners_as_vendors.php')->up();

    expect($this->unranked->refresh()->supplier_rank)->toBe(1)
        ->and($this->staffUser->refresh()->supplier_rank)->toBeNull()
        ->and($this->staffEmployee->refresh()->supplier_rank)->toBeNull()
        ->and($this->customer->refresh()->supplier_rank)->toBeNull();
});
