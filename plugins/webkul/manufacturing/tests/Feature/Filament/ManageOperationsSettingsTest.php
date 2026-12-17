<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Filament\Clusters\Operations\Resources\ManufacturingOrderResource\Pages\CreateManufacturingOrder;
use Webkul\Manufacturing\Filament\Clusters\Products\Resources\BillsOfMaterialResource\Pages\CreateBillOfMaterial;
use Webkul\Manufacturing\Filament\Clusters\Settings\Pages\ManageOperations;
use Webkul\Manufacturing\Settings\OperationSettings;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Security\PermissionRegistrar;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';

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

    FilamentHelper::actingAs(['page_manufacturing_manage_operations']);
});

it('shows the byproducts toggle on the manage operations settings page', function () {
    Livewire::test(ManageOperations::class)
        ->assertOk()
        ->assertFormFieldExists('enable_byproducts')
        ->assertFormFieldVisible('enable_byproducts');
});

it('enables byproducts from the manage operations settings page', function () {
    $settings = app(OperationSettings::class);
    $settings->enable_byproducts = false;
    $settings->save();

    Livewire::test(ManageOperations::class)
        ->fillForm(['enable_byproducts' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(OperationSettings::class)->refresh()->enable_byproducts)->toBeTrue();
});

it('disables byproducts from the manage operations settings page', function () {
    $settings = app(OperationSettings::class);
    $settings->enable_byproducts = true;
    $settings->save();

    Livewire::test(ManageOperations::class)
        ->fillForm(['enable_byproducts' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(OperationSettings::class)->refresh()->enable_byproducts)->toBeFalse();
});

it('saves the maximum total loss from the manage operations settings page', function () {
    Livewire::test(ManageOperations::class)
        ->fillForm(['max_total_loss_percent' => 30])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(OperationSettings::class)->refresh()->max_total_loss_percent)->toBe(30.0);
});

it('places the byproducts toggle right below the work orders toggle', function () {
    $prefix = 'manufacturing::filament/clusters/settings/pages/manage-operations.form';

    Livewire::test(ManageOperations::class)
        ->assertSeeInOrder([
            __("{$prefix}.enable-work-orders.helper-text"),
            __("{$prefix}.enable-byproducts.helper-text"),
            __("{$prefix}.enable-work-order-dependencies.helper-text"),
        ]);
});

it('shows the by-products tab on the create page only while byproducts are enabled', function (string $page, string $resource, string $tabLabelKey) {
    FilamentHelper::actingAs(["view_any_{$resource}", "create_{$resource}"]);

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $settings = settings(OperationSettings::class);

    $settings->enable_byproducts = true;
    $settings->save();

    Livewire::test($page)
        ->assertOk()
        ->assertSee(__($tabLabelKey));

    $settings->enable_byproducts = false;
    $settings->save();

    Livewire::test($page)
        ->assertOk()
        ->assertDontSee(__($tabLabelKey));
})->with([
    'bill of material' => [
        CreateBillOfMaterial::class,
        'manufacturing_bills::of::material',
        'manufacturing::filament/clusters/products/resources/bill-of-material.form.tabs.by-products.title',
    ],
    'manufacturing order' => [
        CreateManufacturingOrder::class,
        'manufacturing_manufacturing::order',
        'manufacturing::filament/clusters/operations/resources/manufacturing-order.form.tabs.by-products.title',
    ],
]);
