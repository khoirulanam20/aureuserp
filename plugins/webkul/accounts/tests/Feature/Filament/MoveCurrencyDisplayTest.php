<?php

use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Enums\MoveType;
use Webkul\Account\Filament\Resources\BillResource\Pages\ListBills;
use Webkul\Account\Filament\Resources\BillResource\Pages\ViewBill;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\ViewInvoice;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../Helpers/AccountHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('accounts');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');
});

it('shows company currency amounts of a foreign currency document with the company currency', function (MoveType $type, string $listPage, string $viewPage, string $permission) {
    FilamentHelper::actingAs(["view_any_account_{$permission}", "view_account_{$permission}"]);

    $isInvoice = $type === MoveType::OUT_INVOICE;

    $foreign = AccountHelper::otherCurrency();
    AccountHelper::setCurrencyRate($foreign, 0.0000625);

    $move = AccountHelper::invoice($type, journal: $isInvoice ? null : AccountHelper::purchaseJournal(), overrides: ['currency_id' => $foreign->id]);
    AccountHelper::productLine($move, AccountHelper::account($isInvoice ? 'income' : 'expense'), qty: 1, priceUnit: 250);
    $move = AccountHelper::post(AccountHelper::compute($move));

    $company = AccountHelper::company()->currency->name;

    expect(abs((float) $move->amount_residual_signed))->toBe(4000000.0);

    Livewire::test($listPage)
        ->assertTableColumnFormattedStateSet('amount_total_in_currency_signed', money((float) $move->amount_total_in_currency_signed, $foreign->name), $move)
        ->assertTableColumnFormattedStateSet('amount_tax_signed', money((float) $move->amount_tax_signed, $company), $move)
        ->assertTableColumnFormattedStateSet('amount_residual_signed', money((float) $move->amount_residual_signed, $company), $move);

    Livewire::test($viewPage, ['record' => $move->id])
        ->assertSee(money(4000000, $company))
        ->assertDontSee(money(4000000, $foreign->name));
})->with([
    'invoice' => [MoveType::OUT_INVOICE, ListInvoices::class, ViewInvoice::class, 'invoice'],
    'bill'    => [MoveType::IN_INVOICE, ListBills::class, ViewBill::class, 'bill'],
]);
