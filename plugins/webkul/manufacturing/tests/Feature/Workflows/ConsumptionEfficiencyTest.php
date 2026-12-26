<?php

use Webkul\Manufacturing\Models\Order;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('manufacturing');

    ManufacturingHelper::actingAsAdmin();

    $this->kg = UOM::query()->where('name', 'kg')->firstOrFail();
    $this->gram = UOM::query()->where('name', 'g')->firstOrFail();
    $this->ton = UOM::query()->where('name', 't')->firstOrFail();
});

/**
 * An order of the given quantity on a bill of material that makes 1000 kg out of 1200 kg charcoal and 50000 g starch.
 *
 * @param  array<int, float>  $consumed
 */
function efficiencyOrder(object $test, float $quantity, UOM $uom, array $consumed): Order
{
    $inKg = ['uom_id' => $test->kg->id, 'uom_po_id' => $test->kg->id];

    $briquette = ManufacturingHelper::product($inKg);
    $bom = ManufacturingHelper::bom($briquette, [[ManufacturingHelper::product($inKg), 1200]], ['quantity' => 1000]);

    ManufacturingHelper::bomLine($bom, ManufacturingHelper::product($inKg), 50000)->update(['uom_id' => $test->gram->id]);

    $order = ManufacturingHelper::order(InventoryHelper::warehouse(), $briquette, $bom->refresh(), $quantity);
    $order->fresh()->update(['uom_id' => $uom->id]);

    foreach ($order->rawMaterialMoves()->orderBy('id')->get() as $index => $move) {
        $move->forceFill(['quantity' => $consumed[$index]])->saveQuietly();
    }

    return Order::query()->findOrFail($order->id);
}

it('scales the expected components by the bill of material quantity and units', function () {
    expect(efficiencyOrder($this, 2000, $this->kg, [2400, 100000])->consumption_efficiency)->toBe(100.0)
        ->and(efficiencyOrder($this, 2000, $this->kg, [2900, 100000])->consumption_efficiency)->toBe(83.33);
});

it('converts the order quantity to the bill of material unit', function () {
    expect(efficiencyOrder($this, 2, $this->ton, [2400, 100000])->consumption_efficiency)->toBe(100.0);
});

it('has no efficiency before anything is consumed', function () {
    expect(efficiencyOrder($this, 2000, $this->kg, [0, 0])->consumption_efficiency)->toBeNull();
});
