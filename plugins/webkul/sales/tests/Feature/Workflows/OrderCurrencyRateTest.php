<?php

use Webkul\Product\Models\PriceList;
use Webkul\Sale\Enums\OrderState;
use Webkul\Support\Models\Currency;
use Webkul\Support\Models\CurrencyRate;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/CompanyHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/SaleHelper.php';

beforeEach(function () {
    foreach (['inventories', 'products', 'sales'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }

    SecurityHelper::disableUserEvents();

    $this->usd = Currency::factory()->create(['name' => 'USD']);

    CurrencyRate::factory()->create(['currency_id' => $this->usd->id, 'name' => '2026-01-01', 'rate' => 0.5]);
    CurrencyRate::factory()->create(['currency_id' => $this->usd->id, 'name' => '2026-04-01', 'rate' => 0.25]);

    $priceList = PriceList::factory()->create(['currency_id' => $this->usd->id]);

    $this->usdOrder = fn (array $overrides = []) => SaleHelper::order(array_merge([
        'price_list_id' => $priceList->id,
        'date_order'    => '2026-02-10',
    ], $overrides));
});

afterEach(fn () => SecurityHelper::restoreUserEvents());

it('prices an order at the quarterly rate in force on its order date', function () {
    $order = ($this->usdOrder)();

    expect((float) $order->refresh()->currency_rate)->toBe(0.5);

    $later = ($this->usdOrder)(['date_order' => '2026-05-20']);

    expect((float) $later->refresh()->currency_rate)->toBe(0.25);
});

it('does not recompute the rate when the order is saved again', function () {
    $order = ($this->usdOrder)();

    CurrencyRate::factory()->create(['currency_id' => $this->usd->id, 'name' => '2026-02-01', 'rate' => 0.9]);

    $order->update(['note' => 'touched']);

    expect((float) $order->refresh()->currency_rate)->toBe(0.5);
});

it('recomputes the rate on a quotation when the order date moves to another quarter', function () {
    $order = ($this->usdOrder)();

    $order->update(['date_order' => '2026-06-01']);

    expect((float) $order->refresh()->currency_rate)->toBe(0.25);
});

it('keeps the rate once the order is confirmed', function () {
    $order = ($this->usdOrder)(['state' => OrderState::SALE]);

    $order->update(['date_order' => '2026-06-01']);

    expect((float) $order->refresh()->currency_rate)->toBe(0.5);
});

it('converts a price per ton to a price per kilogram with the UOM master', function () {
    $kg = UOM::query()->where('name', 'kg')->firstOrFail();
    $ton = UOM::query()->where('name', 't')->where('category_id', $kg->category_id)->firstOrFail();

    expect(round($ton->computePrice(250, $kg), 4))->toBe(0.25)
        ->and(round($kg->computePrice(0.25, $ton), 4))->toBe(250.0);
});

it('stores the price per ton on an order line', function () {
    $order = ($this->usdOrder)();

    $line = SaleHelper::line($order, SaleHelper::product(), 1000, 0.25);

    $line->update(['price_per_ton' => 250]);

    expect((float) $line->refresh()->price_per_ton)->toBe(250.0);
});
