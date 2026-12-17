<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Webkul\Inventory\Enums\ProductTracking;
use Webkul\Manufacturing\Services\LotNumberService;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Product\Models\Category;
use Webkul\Product\Models\Product;
use Webkul\Support\Filament\Resources\SequenceResource;
use Webkul\Support\Models\Company;
use Webkul\Support\Models\Scopes\CompanyScope;
use Webkul\Support\Models\Sequence;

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

    $this->company = ManufacturingHelper::company();
    $this->code = LotNumberService::companyCode($this->company);
    $this->warehouse = InventoryHelper::warehouse();

    LotNumberService::ensureSequences($this->company);

    $this->categories = LotNumberService::ensureBatchCategories();

    batchSequencesOf($this->company)->each->update(['next_number' => 1]);

    $this->component = ManufacturingHelper::product();
});

function batchSequencesOf(Company $company): Collection
{
    return Sequence::withoutGlobalScope(CompanyScope::class)
        ->where('company_id', $company->id)
        ->where('scope_type', (new Category)->getMorphClass())
        ->get();
}

function batchSequenceFor(Company $company, Category $category): Sequence
{
    return batchSequencesOf($company)->firstWhere('scope_id', $category->id);
}

function lotTrackedProductIn(?Category $category): Product
{
    return ManufacturingHelper::product([
        'tracking'    => ProductTracking::LOT,
        'category_id' => $category?->id,
    ]);
}

function producedLotName(object $test, Product $product): string
{
    $bom = ManufacturingHelper::bom($product, [[$test->component, 1]]);

    $order = ManufacturingHelper::order($test->warehouse, $product, $bom, 1);

    $order->generateLot();

    return $order->refresh()->producingLot->name;
}

it('creates the raw material, semi-finished and finished goods categories under All', function () {
    expect($this->categories->keys()->all())->toBe(['Raw Material', 'Semi-finished', 'Finished Goods'])
        ->and($this->categories->map->full_name->values()->all())->toBe([
            'All / Raw Material',
            'All / Semi-finished',
            'All / Finished Goods',
        ]);
});

it('keeps one batch sequence per category, prefixed with the company code and listed under the category', function () {
    $sequences = batchSequencesOf($this->company)->keyBy('scope_id');

    expect($sequences)->toHaveCount(3);

    foreach (LotNumberService::BATCH_CATEGORIES as $name => $code) {
        $sequence = $sequences[$this->categories[$name]->id];

        expect($sequence->prefix)->toBe("{$this->code}/{$code}/")
            ->and($sequence->name)->toBe("Batch: {$name}")
            ->and(SequenceResource::scopeLabel($sequence->load('scope')))->toBe($name);
    }
});

it('numbers lots by the sequence of the product category', function () {
    expect(producedLotName($this, lotTrackedProductIn($this->categories['Finished Goods'])))->toBe("{$this->code}/FG/00001")
        ->and(producedLotName($this, lotTrackedProductIn($this->categories['Finished Goods'])))->toBe("{$this->code}/FG/00002")
        ->and(producedLotName($this, lotTrackedProductIn($this->categories['Semi-finished'])))->toBe("{$this->code}/SF/00001")
        ->and(producedLotName($this, lotTrackedProductIn($this->categories['Raw Material'])))->toBe("{$this->code}/RM/00001");
});

it('uses the batch sequence of the parent category for a product in a subcategory', function () {
    $subcategory = Category::query()->create([
        'name'      => 'Briket Subcategory',
        'parent_id' => $this->categories['Finished Goods']->id,
    ]);

    expect(producedLotName($this, lotTrackedProductIn($subcategory)))->toBe("{$this->code}/FG/00001");
});

it('follows the category, not the bill of materials', function () {
    $semiFinished = lotTrackedProductIn($this->categories['Finished Goods']);

    ManufacturingHelper::bom(lotTrackedProductIn($this->categories['Finished Goods']), [[$semiFinished, 1]]);

    expect(producedLotName($this, $semiFinished))->toBe("{$this->code}/FG/00001");
});

it('keeps the per-product numbering for a product outside the batch categories', function () {
    $saleable = Category::query()->create(['name' => 'Batch Test Saleable']);

    $product = lotTrackedProductIn($saleable);

    expect(producedLotName($this, $product))->toBe('0001')
        ->and(producedLotName($this, $product))->toBe('0002');
});

it('stores the lot under the company of the manufacturing order', function () {
    $product = lotTrackedProductIn($this->categories['Finished Goods']);
    $bom = ManufacturingHelper::bom($product, [[$this->component, 1]]);
    $order = ManufacturingHelper::order($this->warehouse, $product, $bom, 1);

    $order->generateLot();

    expect($order->refresh()->producingLot->company_id)->toBe($this->company->id)
        ->and($order->producingLot->product_id)->toBe($product->id);
});

it('follows a prefix changed in the sequence settings', function () {
    batchSequenceFor($this->company, $this->categories['Finished Goods'])->update(['prefix' => 'BRK/%(year)/']);

    expect(producedLotName($this, lotTrackedProductIn($this->categories['Finished Goods'])))
        ->toBe('BRK/'.now()->format('Y').'/00001');
});

it('continues after the highest existing batch number when a deleted sequence is recreated', function () {
    $product = lotTrackedProductIn($this->categories['Finished Goods']);

    InventoryHelper::lot($product, "{$this->code}/FG/00041");

    batchSequenceFor($this->company, $this->categories['Finished Goods'])->delete();

    expect(producedLotName($this, lotTrackedProductIn($this->categories['Finished Goods'])))->toBe("{$this->code}/FG/00042")
        ->and(batchSequenceFor($this->company, $this->categories['Finished Goods'])->prefix)->toBe("{$this->code}/FG/");
});

it('builds the company code from the initials of the company name', function (string $name, string $expected) {
    expect(LotNumberService::companyCode(new Company(['name' => $name])))->toBe($expected);
})->with([
    'two words'   => ['My Company', 'MC'],
    'three words' => ['PT Mulia Jaya', 'PMJ'],
    'one word'    => ['Bricket', 'BRI'],
    'symbols'     => ['Arang & Co.', 'AC'],
]);
