<?php

namespace Webkul\Manufacturing\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Webkul\Inventory\Models\Lot;
use Webkul\Inventory\Models\Product as InventoryProduct;
use Webkul\Product\Models\Category;
use Webkul\Product\Models\Product;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Company;
use Webkul\Support\Services\SequenceService;

class LotNumberService
{
    /**
     * Product categories that get their own batch sequence, with the code used in the prefix.
     *
     * @var array<string, string>
     */
    public const BATCH_CATEGORIES = [
        'Raw Material'   => 'RM',
        'Semi-finished'  => 'SF',
        'Finished Goods' => 'FG',
    ];

    /**
     * Next batch number for a product: from the sequence of its batch category (or the nearest
     * parent category that has one), otherwise the per-product numbering of Lot::getNextSerial().
     */
    public static function next(Company $company, Product $product): string
    {
        $category = static::batchCategoryFor($product);

        if (! $category) {
            return Lot::getNextSerial($company, $product instanceof InventoryProduct ? $product : InventoryProduct::query()->findOrFail($product->id));
        }

        return SequenceService::nextFor($category, '', $company->id, static::sequenceDefaults($company, $category));
    }

    /**
     * The product's category, or its nearest parent, that is one of the Raw Material /
     * Semi-finished / Finished Goods categories under "All".
     */
    public static function batchCategoryFor(Product $product): ?Category
    {
        if (! $product->category_id) {
            return null;
        }

        $category = Category::query()->find($product->category_id);

        $root = static::rootCategory();

        if (! $category || ! $root) {
            return null;
        }

        $candidateIds = array_reverse(array_merge(
            array_map('intval', array_filter(explode('/', (string) $category->parent_path))),
            [$category->id],
        ));

        $batchCategories = Category::query()
            ->whereIn('id', $candidateIds)
            ->where('parent_id', $root->id)
            ->whereIn('name', array_keys(static::BATCH_CATEGORIES))
            ->get()
            ->keyBy('id');

        foreach ($candidateIds as $candidateId) {
            if ($batchCategories->has($candidateId)) {
                return $batchCategories->get($candidateId);
            }
        }

        return null;
    }

    /**
     * Create the Raw Material, Semi-finished and Finished Goods categories under "All" when missing.
     *
     * @return Collection<string, Category> keyed by category name
     */
    public static function ensureBatchCategories(): Collection
    {
        $root = static::rootCategory();

        return collect(static::BATCH_CATEGORIES)->map(function (string $code, string $name) use ($root): Category {
            $existing = Category::query()
                ->where('parent_id', $root?->id)
                ->where('name', $name)
                ->first();

            if ($existing) {
                return $existing;
            }

            return Category::withoutEvents(fn (): Category => Category::query()->create([
                'name'        => $name,
                'parent_id'   => $root?->id,
                'parent_path' => $root ? $root->parent_path.$root->id.'/' : '/',
                'full_name'   => $root ? $root->full_name.' / '.$name : $name,
                'creator_id'  => Auth::id() ?? User::query()->orderBy('id')->value('id'),
            ]));
        });
    }

    /**
     * Make sure the company has a batch sequence for each batch category.
     */
    public static function ensureSequences(Company $company): void
    {
        foreach (static::ensureBatchCategories() as $category) {
            SequenceService::ensureFor($category, '', $company->id, static::sequenceDefaults($company, $category));
        }
    }

    public static function ensureSequencesForAllCompanies(): void
    {
        Company::query()->withoutGlobalScopes()->each(fn (Company $company) => static::ensureSequences($company));
    }

    /**
     * Short company code built from the initials of its name, e.g. "My Company" becomes "MC".
     */
    public static function companyCode(Company $company): string
    {
        $words = preg_split('/\s+/', trim((string) preg_replace('/[^\pL\pN\s]+/u', ' ', (string) $company->name))) ?: [];

        $words = array_values(array_filter($words, fn (string $word): bool => $word !== ''));

        if ($words === []) {
            return 'CO';
        }

        $code = count($words) === 1
            ? Str::substr($words[0], 0, 3)
            : implode('', array_map(fn (string $word): string => Str::substr($word, 0, 1), $words));

        return Str::upper($code);
    }

    protected static function rootCategory(): ?Category
    {
        return Category::query()->whereNull('parent_id')->where('name', 'All')->first();
    }

    /**
     * Defaults for a new batch sequence: "{company code}/{category code}/", five digits, continuing
     * after the highest existing lot that already carries that prefix.
     *
     * @return array<string, mixed>
     */
    protected static function sequenceDefaults(Company $company, Category $category): array
    {
        $prefix = static::companyCode($company).'/'.static::categoryCode($category).'/';

        return [
            'name'         => 'Batch: '.$category->name,
            'prefix'       => $prefix,
            'padding'      => 5,
            'initial_from' => Lot::query()
                ->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('name', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix).'%'),
        ];
    }

    /**
     * Code of the batch category in the prefix: RM, SF or FG.
     */
    protected static function categoryCode(Category $category): string
    {
        return static::BATCH_CATEGORIES[$category->name];
    }
}
