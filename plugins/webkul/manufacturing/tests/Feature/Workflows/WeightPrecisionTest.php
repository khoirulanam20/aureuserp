<?php

use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Facades\Manufacturing;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/ManufacturingHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('manufacturing');

    ManufacturingHelper::actingAsAdmin();

    $this->kg = UOM::query()->where('name', 'kg')->firstOrFail();
    $this->warehouse = InventoryHelper::warehouse();
    $this->stock = $this->warehouse->lotStockLocation;
    $this->finished = ManufacturingHelper::product();
});

dataset('weights', [0.125, 0.0125, 0.0625, 0.07, 100.255]);

it('takes exactly the weight of the component out of stock', function (float $weight) {
    $component = ManufacturingHelper::product(['uom_id' => $this->kg->id, 'uom_po_id' => $this->kg->id]);

    InventoryHelper::stockUp($component, $this->stock, 1000);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, ManufacturingHelper::bom($this->finished, [[$component, $weight]]), 1);
    $order = ManufacturingHelper::produce(ManufacturingHelper::confirm($order));

    $move = $order->rawMaterialMoves->first();

    expect($order->state)->toBe(ManufacturingOrderState::DONE)
        ->and((float) $move->quantity)->toEqualWithDelta($weight, 0.00001)
        ->and((float) $move->lines->sum('qty'))->toEqualWithDelta($weight, 0.00001)
        ->and(InventoryHelper::onHand($component, $this->stock))->toEqualWithDelta(1000 - $weight, 0.00001);
})->with('weights');

it('takes a typed weight of three decimals out of stock as it was typed', function () {
    $component = ManufacturingHelper::product(['uom_id' => $this->kg->id, 'uom_po_id' => $this->kg->id]);

    InventoryHelper::stockUp($component, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, ManufacturingHelper::bom($this->finished, [[$component, 1]]), 1);
    $order = ManufacturingHelper::confirm($order);
    $order->update(['quantity_producing' => 1]);
    $order->rawMaterialMoves->first()->update(['quantity' => 0.125, 'is_picked' => true]);

    Manufacturing::doneManufacturingOrder($order->refresh());

    expect(InventoryHelper::onHand($component, $this->stock))->toEqualWithDelta(9.875, 0.00001);
});

it('still produces with a component whose unit keeps two decimals', function () {
    $litre = UOM::factory()->reference()->create(['rounding' => 0.01]);
    $component = ManufacturingHelper::product(['uom_id' => $litre->id, 'uom_po_id' => $litre->id]);

    InventoryHelper::stockUp($component, $this->stock, 10);

    $order = ManufacturingHelper::order($this->warehouse, $this->finished, ManufacturingHelper::bom($this->finished, [[$component, 0.125]]), 1);
    $order = ManufacturingHelper::produce(ManufacturingHelper::confirm($order));

    expect($order->state)->toBe(ManufacturingOrderState::DONE)
        ->and(InventoryHelper::onHand($component, $this->stock))->toEqualWithDelta(9.87, 0.00001);
});
