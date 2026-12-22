<?php

require_once __DIR__.'/../../Helpers/TestBootstrapHelper.php';

beforeEach(function () {
    app()->setLocale('en');
    config(['app.locale' => 'en']);
});

it('formats money amounts without exposing the ICU skeleton', function (float $amount) {
    $formatted = compact_money($amount, 'IDR');

    expect($formatted)
        ->toContain('IDR')
        ->not->toContain('compact-short')
        ->not->toContain('currency/');

    if (version_compare(INTL_ICU_VERSION, '62', '<')) {
        expect($formatted)->toBe(money($amount, 'IDR'));
    }
})->with([0.0, 1250000.0, -1250000.0]);

it('retains compact formatting for large amounts on supported ICU versions', function () {
    $formatted = compact_money(1250000, 'IDR');

    if (version_compare(INTL_ICU_VERSION, '62', '<')) {
        expect($formatted)->toBe(money(1250000, 'IDR'));

        return;
    }

    expect($formatted)->not->toBe(money(1250000, 'IDR'));
});
