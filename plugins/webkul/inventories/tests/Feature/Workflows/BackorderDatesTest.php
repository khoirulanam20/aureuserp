<?php

use Webkul\Inventory\Facades\Inventory;
use Webkul\Inventory\Models\Move;
use Webkul\Inventory\Models\Operation;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/InventoryHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');

    $this->originalTimezone = date_default_timezone_get();

    config(['app.timezone' => 'Asia/Jakarta']);
    date_default_timezone_set('Asia/Jakarta');

    $this->travelTo('2026-12-26 08:00:00');

    InventoryHelper::actingAsAdmin();

    Move::forgetAdditionalFlag();
});

afterEach(function () {
    Move::forgetAdditionalFlag();

    date_default_timezone_set($this->originalTimezone);
});

it('keeps the dates of a transfer that is partially processed twice', function (string $type) {
    $warehouse = InventoryHelper::warehouse();
    $product = InventoryHelper::product();

    InventoryHelper::stockUp($product, $warehouse->lotStockLocation, 50);

    $operation = InventoryHelper::{$type}($warehouse, [[$product, 50]]);

    $operation->moves->first()->update([
        'scheduled_at'     => '2026-12-26 00:00:00',
        'deadline'         => '2026-12-28 00:00:00',
        'reservation_date' => '2026-12-26',
    ]);

    $operation->refresh()->update(['scheduled_at' => '2026-12-26 00:00:00']);

    Inventory::confirmTransfer($operation->refresh());

    $transfers = [$operation];

    foreach ([40, 5] as $quantity) {
        $current = end($transfers)->refresh();

        InventoryHelper::pick($current->moves->first(), $quantity);

        Inventory::completeTransfer($current->refresh());

        $transfers[] = InventoryHelper::backorderOf($current);
    }

    $moves = Move::query()->where('product_id', $product->id)->get();

    expect(collect($transfers)->map(fn (Operation $transfer): string => $transfer->refresh()->scheduled_at->toDateTimeString())->all())
        ->toBe(array_fill(0, 3, '2026-12-26 00:00:00'))
        ->and(end($transfers)->moves->first()->scheduled_at->toDateTimeString())->toBe('2026-12-26 00:00:00')
        ->and($moves->map(fn (Move $move): string => $move->deadline->toDateTimeString())->all())
        ->toBe(array_fill(0, 3, '2026-12-28 00:00:00'))
        ->and($moves->map(fn (Move $move): string => $move->reservation_date->toDateString())->all())
        ->toBe(array_fill(0, 3, '2026-12-26'));
})->with(['delivery', 'receipt']);
