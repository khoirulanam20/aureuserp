<?php

use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Support\Filament\Resources\CurrencyResource\Pages\CreateCurrency;
use Webkul\Support\Filament\Resources\CurrencyResource\Pages\EditCurrency;
use Webkul\Support\Filament\Resources\CurrencyResource\Pages\ViewCurrency;
use Webkul\Support\Models\Currency;
use Webkul\Support\Models\CurrencyRate;

require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';

beforeEach(function () {
    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    FilamentHelper::actingAs(['view_any_support_currency', 'view_support_currency', 'create_support_currency', 'update_support_currency']);

    $this->currency = Currency::factory()->create(['name' => 'XUS', 'rounding' => 0.01, 'decimal_places' => 2]);
});

function rateRowKey($page): string
{
    return array_key_first($page->get('data.rates'));
}

it('saves the rate typed as base currency per unit and shows it again', function (float $typed, float $stored) {
    CurrencyRate::factory()->create(['currency_id' => $this->currency->id, 'company_id' => null, 'name' => '2026-01-01', 'rate' => 1]);

    $page = Livewire::test(EditCurrency::class, ['record' => $this->currency->id]);

    $page->set('data.rates.'.rateRowKey($page).'.rate_temp', $typed)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $this->currency->rates()->sole()->rate)->toEqualWithDelta($stored, $stored * 1e-10);

    $page = Livewire::test(EditCurrency::class, ['record' => $this->currency->id]);

    expect((float) $page->get('data.rates.'.rateRowKey($page).'.rate_temp'))->toBe($typed);

    $page->call('save')->assertHasNoFormErrors();

    expect((float) $this->currency->rates()->sole()->rate)->toEqualWithDelta($stored, $stored * 1e-10);
})->with([
    '16,000'    => [16000.0, 0.0000625],
    '16,350.25' => [16350.25, 0.000061161144325],
    'below one' => [0.9, 1.111111111111111],
]);

it('accepts the small rate itself and fills in the other column', function () {
    CurrencyRate::factory()->create(['currency_id' => $this->currency->id, 'company_id' => null, 'name' => '2026-01-01', 'rate' => 1]);

    $page = Livewire::test(EditCurrency::class, ['record' => $this->currency->id]);

    $key = rateRowKey($page);

    $page->set("data.rates.$key.rate", 0.0000625);

    expect((float) $page->get("data.rates.$key.rate_temp"))->toBe(16000.0);

    $page->call('save')->assertHasNoFormErrors();

    expect((float) $this->currency->rates()->sole()->rate)->toBe(0.0000625);
});

it('asks for a rate instead of assuming one to one', function () {
    $page = Livewire::test(CreateCurrency::class)->fillForm(['name' => 'XNW', 'full_name' => 'New currency']);

    $page->call('create')->assertHasFormErrors(['rates.'.rateRowKey($page).'.rate' => 'required']);

    expect(Currency::findByCode('XNW'))->toBeNull();
});

it('refuses a rate of zero or less', function (string $field, float $value) {
    $page = Livewire::test(CreateCurrency::class)->fillForm(['name' => 'XNW']);

    $key = rateRowKey($page);

    $page->set("data.rates.$key.$field", $value)
        ->call('create')
        ->assertHasFormErrors(["rates.$key.$field"]);
})->with(['rate', 'rate_temp'])->with(['zero' => 0, 'negative' => -16000]);

it('shows the full rate on the view page', function () {
    CurrencyRate::factory()->create(['currency_id' => $this->currency->id, 'company_id' => null, 'name' => '2026-01-01', 'rate' => 0.0000625]);

    Livewire::test(ViewCurrency::class, ['record' => $this->currency->id])
        ->assertSee('0.0000625')
        ->assertDontSee('0.00006250')
        ->assertSee('16000');
});

it('names the actual base currency in the rates description', function () {
    Livewire::test(EditCurrency::class, ['record' => $this->currency->id])
        ->assertSee('relative to the base currency ('.default_currency_code().')')
        ->assertDontSee(':currency');
});
