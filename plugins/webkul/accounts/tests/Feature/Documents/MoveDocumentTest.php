<?php

use Webkul\Account\Enums\MoveType;
use Webkul\Support\Models\State;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/AccountHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('accounts');

    AccountHelper::actingAsAdmin();
});

it('shows readable dates, quantities with their unit and no empty address parts', function (MoveType $type, string $view) {
    $isSale = in_array($type, [MoveType::OUT_INVOICE, MoveType::OUT_REFUND]);

    $move = AccountHelper::invoice($type, journal: $isSale ? null : AccountHelper::purchaseJournal());

    $line = AccountHelper::productLine($move, AccountHelper::account($isSale ? 'income' : 'expense'), qty: 26000.5, priceUnit: 2);
    $line->forceFill(['uom_id' => UOM::query()->where('name', 'kg')->value('id')])->saveQuietly();

    $move->forceFill(['invoice_date' => '2026-12-26', 'invoice_date_due' => '2027-01-05'])->saveQuietly();

    $state = State::query()->firstOrFail();

    foreach ([$move->company->partner, $move->partner] as $partner) {
        $partner->forceFill(['street1' => null, 'street2' => null, 'city' => null, 'zip' => null, 'state_id' => $state->id])->saveQuietly();
    }

    $html = view($view, ['record' => $move->fresh(), 'isRtl' => false])->render();

    expect($html)
        ->toContain('26 December 2026')
        ->toContain('05 January 2027')
        ->toContain('<td class="numeric">'.format_number(26000.5).' kg</td>')
        ->toContain('<div>'.e($state->name).'</div>')
        ->not->toContain('00:00:00')
        ->not->toMatch('/>\s*,|,\s*</');
})->with([
    'invoice'     => [MoveType::OUT_INVOICE, 'accounts::invoice/actions/preview.index'],
    'credit note' => [MoveType::OUT_REFUND, 'accounts::credit-note/actions/preview.index'],
    'bill'        => [MoveType::IN_INVOICE, 'accounts::bill/actions/preview.index'],
    'refund'      => [MoveType::IN_REFUND, 'accounts::refund/actions/preview.index'],
]);
