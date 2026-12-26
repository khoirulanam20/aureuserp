<?php

use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Models\ProductQuantity;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/InventoryHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');

    InventoryHelper::actingAsAdmin();

    $this->warehouse = InventoryHelper::warehouse();
    $this->product = InventoryHelper::lotTrackedProduct();
    $this->stock = $this->warehouse->lotStockLocation;
    $this->lot = InventoryHelper::lot($this->product, 'AZL15/8');
});

function reserveLotDelivery($warehouse, $product, float $demand)
{
    $delivery = InventoryHelper::delivery($warehouse, [[$product, $demand]]);

    Inventory::confirmTransfer($delivery);

    Inventory::reserveTransfer($delivery->refresh());

    return $delivery->refresh();
}

function lotStockFigures($product, $location, ?int $lotId): array
{
    $stock = InventoryHelper::quantOf($product, $location, $lotId);

    return [(float) $stock?->quantity, (float) $stock?->reserved_quantity];
}

it('reserves and consumes the lot row when a row without a lot exists in the same location', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 4920, $this->lot->id);

    $first = reserveLotDelivery($this->warehouse, $this->product, 1200);

    ProductQuantity::applyReservationDelta($this->product, $this->stock, 50);

    $orderA = reserveLotDelivery($this->warehouse, $this->product, 3720);
    $orderB = reserveLotDelivery($this->warehouse, $this->product, 3720);

    expect((float) $orderA->moves->first()->quantity)->toBe(3720.0)
        ->and((float) $orderB->moves->first()->quantity)->toBe(0.0)
        ->and(lotStockFigures($this->product, $this->stock, $this->lot->id))->toBe([4920.0, 4920.0])
        ->and(lotStockFigures($this->product, $this->stock, null))->toBe([0.0, 50.0]);

    InventoryHelper::pick($first->moves->first(), 1100);

    Inventory::completeTransfer($first->refresh(), cancelBackorder: true);

    expect(lotStockFigures($this->product, $this->stock, $this->lot->id))->toBe([3820.0, 3720.0])
        ->and(lotStockFigures($this->product, $this->stock, null))->toBe([0.0, 50.0]);
});

it('releases a lot reservation from the lot row', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 100, $this->lot->id);

    ProductQuantity::applyReservationDelta($this->product, $this->stock, 5);

    $delivery = reserveLotDelivery($this->warehouse, $this->product, 40);

    expect(lotStockFigures($this->product, $this->stock, $this->lot->id))->toBe([100.0, 40.0]);

    Inventory::cancelTransfer($delivery);

    expect(lotStockFigures($this->product, $this->stock, $this->lot->id))->toBe([100.0, 0.0])
        ->and(lotStockFigures($this->product, $this->stock, null))->toBe([0.0, 5.0]);
});

it('still uses the row without a lot when the lot has no row of its own', function () {
    InventoryHelper::stockUp($this->product, $this->stock, 100);

    ProductQuantity::applyReservationDelta($this->product, $this->stock, 30, $this->lot);

    expect(lotStockFigures($this->product, $this->stock, null))->toBe([100.0, 30.0])
        ->and(InventoryHelper::quantOf($this->product, $this->stock, $this->lot->id))->toBeNull();
});
