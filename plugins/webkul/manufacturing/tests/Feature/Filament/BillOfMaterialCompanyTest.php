<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Manufacturing\Filament\Clusters\Products\Resources\BillsOfMaterialResource\Pages\CreateBillOfMaterial;
use Webkul\Manufacturing\Filament\Clusters\Products\Resources\ProductResource\Pages\ManageBillsOfMaterials;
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

    $this->companyId = ManufacturingHelper::company()->id;

    $this->product = ManufacturingHelper::product();
    $this->product->update(['company_id' => null]);
});

it('keeps the company when a product shared between companies is selected', function () {
    Livewire::test(CreateBillOfMaterial::class)
        ->set('data.company_id', $this->companyId)
        ->set('data.product_id', $this->product->id)
        ->assertSet('data.company_id', $this->companyId);
});

it('keeps the company when a variant shared between companies is selected', function () {
    $variant = ManufacturingHelper::product(['parent_id' => $this->product->id]);
    $variant->update(['company_id' => null]);

    Livewire::test(CreateBillOfMaterial::class)
        ->set('data.company_id', $this->companyId)
        ->set('data.product_id', $this->product->id)
        ->set('data.product_variant_id', $variant->id)
        ->assertSet('data.company_id', $this->companyId);
});

it('prefills the current company when creating from a product shared between companies', function () {
    Livewire::test(ManageBillsOfMaterials::class, ['record' => $this->product->getRouteKey()])
        ->mountTableAction('create')
        ->assertTableActionDataSet(['company_id' => current_company_id()]);

    expect(current_company_id())->not->toBeNull();
});
