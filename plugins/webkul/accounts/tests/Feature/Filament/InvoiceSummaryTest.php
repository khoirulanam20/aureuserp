<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Enums\MoveType;
use Webkul\Account\Livewire\InvoiceSummary;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/AccountHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('accounts');

    DB::table('plugins')->updateOrInsert(
        ['name' => 'accounts'],
        ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
    );

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    AccountHelper::actingAsAdmin();
});

it('shows the calendar date of every payment', function (MoveType $type, string $accountType) {
    $this->travelTo('2026-12-05 10:00:00');

    $move = AccountHelper::invoice($type);

    AccountHelper::productLine($move, AccountHelper::account($accountType), 1, 500);

    $move = AccountHelper::post(AccountHelper::compute($move));

    AccountHelper::pay($move, 200);

    $this->travelTo('2026-12-29 10:00:00');

    AccountHelper::pay($move->refresh(), 300);

    Livewire::test(InvoiceSummary::class, ['record' => $move->refresh()])
        ->assertSee('Paid on Dec 05, 2026')
        ->assertSee('Paid on Dec 29, 2026')
        ->assertDontSee('Dec Sat, 2026')
        ->assertDontSee('Dec Tue, 2026');
})->with([
    'customer invoice' => [MoveType::OUT_INVOICE, 'income'],
    'vendor bill'      => [MoveType::IN_INVOICE, 'expense'],
]);
