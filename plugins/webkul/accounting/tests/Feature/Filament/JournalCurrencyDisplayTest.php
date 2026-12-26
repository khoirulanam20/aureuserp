<?php

use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Enums\MoveState;
use Webkul\Accounting\Filament\Clusters\Accounting\Resources\JournalEntryResource\Pages\ViewJournalEntry;
use Webkul\Accounting\Filament\Clusters\Accounting\Resources\JournalItemResource\Pages\ListJournalItems;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../accounts/tests/Helpers/AccountHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('accounting');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    AccountHelper::actingAsAdmin();
});

it('shows debit, credit and balance of a foreign currency line in the company currency', function () {
    $foreign = AccountHelper::otherCurrency();
    $company = AccountHelper::company()->currency->name;

    $entry = AccountHelper::journalEntry();
    $debit = AccountHelper::entryLine($entry, AccountHelper::account('expense'), debit: 4000000, credit: 0);
    $credit = AccountHelper::entryLine($entry, AccountHelper::account('income'), debit: 0, credit: 4000000);

    foreach ([$debit, $credit] as $line) {
        $line->forceFill(['currency_id' => $foreign->id, 'parent_state' => MoveState::POSTED])->saveQuietly();
    }

    Livewire::test(ListJournalItems::class)
        ->assertTableColumnFormattedStateSet('debit', money(4000000, $company), $debit)
        ->assertTableColumnFormattedStateSet('credit', money(4000000, $company), $credit)
        ->assertTableColumnFormattedStateSet('balance', money((float) $debit->refresh()->balance, $company), $debit);

    Livewire::test(ViewJournalEntry::class, ['record' => $entry->id])
        ->assertSee(money(4000000, $company))
        ->assertDontSee(money(4000000, $foreign->name));
});
