<?php

use Illuminate\Support\Facades\DB;
use Webkul\Support\Models\UOM;
use Webkul\Support\Models\UOMCategory;

require_once __DIR__.'/../../Helpers/TestBootstrapHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensureERPInstalled();
});

function refineWeightRounding(): void
{
    (require __DIR__.'/../../../database/migrations/2026_12_26_120000_refine_rounding_of_weight_units.php')->up();
}

it('keeps a quantity that already fits the precision when rounding up', function (float $quantity, float $precision) {
    $unit = UOM::factory()->reference()->create(['rounding' => $precision]);

    expect($unit->computeQuantity($quantity, $unit))->toEqualWithDelta($quantity, 1e-9)
        ->and(float_round($quantity, precisionRounding: $precision, roundingMethod: 'UP'))->toEqualWithDelta($quantity, 1e-9);
})->with([
    [0.07, 0.01],
    [0.28, 0.01],
    [0.0051, 0.0001],
    [100.255, 0.0001],
]);

it('keeps a quantity that already fits the precision when rounding down', function () {
    expect(float_round(0.29, precisionRounding: 0.01, roundingMethod: 'DOWN'))->toEqualWithDelta(0.29, 1e-9);
});

it('still rounds up what does not fit the precision', function () {
    $unit = UOM::factory()->reference()->create(['rounding' => 0.01]);

    expect($unit->computeQuantity(0.071, $unit))->toEqualWithDelta(0.08, 1e-9)
        ->and(float_round(0.0701, precisionRounding: 0.01, roundingMethod: 'UP'))->toEqualWithDelta(0.08, 1e-9)
        ->and(float_round(-0.0701, precisionRounding: 0.01, roundingMethod: 'UP'))->toEqualWithDelta(-0.08, 1e-9);
});

it('keeps four decimals on the weight units', function () {
    expect(UOM::query()->whereIn('name', ['kg', 'g', 't', 'lb', 'oz'])->whereRelation('category', 'name', 'Weight')->pluck('rounding')->map(fn ($rounding) => (float) $rounding)->unique()->all())
        ->toBe([0.0001]);
});

it('refines only the weight units that still have the two decimal rounding', function () {
    $weight = UOMCategory::query()->where('name', 'Weight')->firstOrFail();

    $default = UOM::factory()->create(['category_id' => $weight->id, 'rounding' => 0.01]);
    $changedByHand = UOM::factory()->create(['category_id' => $weight->id, 'rounding' => 0.5]);
    $piece = UOM::factory()->create(['category_id' => UOMCategory::factory()->create()->id, 'rounding' => 0.01]);

    refineWeightRounding();

    $rounding = fn (UOM $unit): float => (float) DB::table('unit_of_measures')->where('id', $unit->id)->value('rounding');

    expect($rounding($default))->toBe(0.0001)
        ->and($rounding($changedByHand))->toBe(0.5)
        ->and($rounding($piece))->toBe(0.01);
});
