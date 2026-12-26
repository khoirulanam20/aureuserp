<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Sale\Filament\Clusters\Products\Resources\ProductResource\Pages\CreateProduct;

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

    FilamentHelper::actingAs(['view_any_sale_product', 'view_sale_product', 'create_sale_product', 'update_sale_product']);
});

it('leaves the invoice policy of a new product to the global setting', function (?string $chosen) {
    $name = 'Briket '.uniqid();

    $page = Livewire::test(CreateProduct::class)
        ->assertOk()
        ->assertSchemaStateSet(['invoice_policy' => null])
        ->fillForm(['name' => $name, 'price' => 100]);

    if ($chosen) {
        $page->fillForm(['invoice_policy' => $chosen]);
    }

    $page->call('create')->assertHasNoFormErrors();

    expect(DB::table('products_products')->where('name', $name)->value('invoice_policy'))->toBe($chosen);
})->with(['not chosen' => null, 'chosen' => 'delivery']);
