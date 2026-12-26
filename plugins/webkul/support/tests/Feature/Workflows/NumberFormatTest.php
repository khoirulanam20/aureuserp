<?php

use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Webkul\Support\Filament\Infolists\Components\TextEntry as SupportTextEntry;
use Webkul\Support\Filament\Tables\Columns\Summarizers\Sum as SupportSum;
use Webkul\Support\Filament\Tables\Columns\TextColumn as SupportTextColumn;

require_once __DIR__.'/../../Helpers/TestBootstrapHelper.php';

function plainSpaces(?string $formatted): string
{
    return str_replace(["\u{00a0}", "\u{202f}"], ' ', (string) $formatted);
}

function currencyFormatColumn(string $currency): TextColumn
{
    $table = Mockery::mock(Table::class);
    $table->shouldReceive('getDefaultNumberLocale')->andReturn(number_locale());
    $table->shouldReceive('getDefaultCurrency')->andReturn('IDR');

    $column = TextColumn::make('amount')->money($currency ?: null);

    return $column->table($table);
}

dataset('money amounts', [
    'whole rupiah'      => [45000000.0, 'IDR', 'Rp 45.000.000'],
    'fraction rupiah'   => [1234.5, 'IDR', 'Rp 1.234,50'],
    'float noise'       => [1234.0000001, 'IDR', 'Rp 1.234'],
    'negative rupiah'   => [-45000000.0, 'IDR', '-Rp 45.000.000'],
    'zero rupiah'       => [0.0, 'IDR', 'Rp 0'],
    'other currency'    => [1234.5, 'USD', 'US$1.234,50'],
    'whole other money' => [1000.0, 'USD', 'US$1.000,00'],
]);

it('formats money in the Indonesian format', function (float $amount, string $currency, string $expected) {
    expect(plainSpaces(money($amount, $currency)))->toBe($expected);
})->with('money amounts');

it('sets rupiah decimals explicitly instead of relying on the ICU default', function (float $amount, string $currency, ?int $expected) {
    expect(money_decimals($amount, $currency))->toBe($expected);
})->with([
    'whole rupiah'    => [45000000.0, 'IDR', 0],
    'fraction rupiah' => [1234.5, 'IDR', 2],
    'other currency'  => [1234.5, 'USD', null],
]);

it('keeps the same format whatever the interface language', function (string $language) {
    app()->setLocale($language);

    expect(plainSpaces(money(45000000, 'IDR')))->toBe('Rp 45.000.000')
        ->and(format_number(1234.5))->toBe('1.234,5');
})->with(['en', 'ar', 'fr']);

it('honours the divisor when deciding on decimals', function () {
    expect(plainSpaces(money(12345, 'IDR', 10)))->toBe('Rp 1.234,50');
});

it('formats quantities without rounding or trailing zeros', function (mixed $value, string $expected) {
    expect(format_number($value))->toBe($expected);
})->with([
    'database decimal' => ['10.0000', '10'],
    'fraction'         => ['2.5000', '2,5'],
    'thousands'        => [12500, '12.500'],
    'four decimals'    => [0.1234, '0,1234'],
    'empty'            => [null, '0'],
]);

it('formats with a fixed or a limited number of decimals', function () {
    expect(format_number(45000000, 2))->toBe('45.000.000,00')
        ->and(format_number(33.3333, maxPrecision: 2))->toBe('33,33');
});

it('formats money table columns like the helper', function (float $amount, string $currency, string $expected) {
    $column = currencyFormatColumn($currency);

    expect($column)->toBeInstanceOf(SupportTextColumn::class)
        ->and(plainSpaces($column->formatState($amount)))->toBe($expected);
})->with('money amounts');

it('replaces the money infolist entry and summarizer', function () {
    expect(TextEntry::make('amount'))->toBeInstanceOf(SupportTextEntry::class)
        ->and(Sum::make())->toBeInstanceOf(SupportSum::class);
});

it('formats money summaries like the helper', function () {
    $summary = Sum::make()->money('IDR', locale: number_locale());

    expect(plainSpaces($summary->formatState(45000000)))->toBe('Rp 45.000.000')
        ->and(plainSpaces($summary->formatState(1234.5)))->toBe('Rp 1.234,50');
});
