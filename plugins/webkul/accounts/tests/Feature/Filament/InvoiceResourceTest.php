<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Enums\MoveState;
use Webkul\Account\Enums\MoveType;
use Webkul\Account\Enums\PaymentState;
use Webkul\Account\Enums\PaymentStatus;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions\CancelAction;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions\ConfirmAction;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions\PayAction;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions\ResetToDraftAction;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions\ReverseAction;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions\SetAsCheckedAction;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\CreateInvoice;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use Webkul\Account\Models\Move;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../Helpers/AccountHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('accounts');

    DB::table('plugins')->updateOrInsert(
        ['name' => 'accounts'],
        ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
    );

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');
});

it('forbids listing invoices without permission', function () {
    FilamentHelper::actingAs([]);

    Livewire::test(ListInvoices::class)->assertForbidden();
});

it('lists invoices with their key columns for authorized users', function () {
    FilamentHelper::actingAs(['view_any_account_invoice']);

    Livewire::test(ListInvoices::class)
        ->assertOk()
        ->assertCanRenderTableColumn('name')
        ->assertCanRenderTableColumn('state');
});

it('renders the invoice create page', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'create_account_invoice']);

    Livewire::test(CreateInvoice::class)->assertOk();
});

it('posts a draft invoice through the confirm action', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE);
    AccountHelper::productLine($invoice, AccountHelper::account('income'), qty: 2, priceUnit: 100);
    AccountHelper::compute($invoice);

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->assertActionExists(ConfirmAction::class)
        ->callAction(ConfirmAction::class);

    expect($invoice->refresh()->state)->toBe(MoveState::POSTED);
});

it('cancels a draft invoice through the cancel action', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE);

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->callAction(CancelAction::class);

    expect($invoice->refresh()->state)->toBe(MoveState::CANCEL);
});

function postedInvoiceRecord(): Move
{
    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE);

    AccountHelper::productLine($invoice, AccountHelper::account('income'), qty: 2, priceUnit: 100);

    return AccountHelper::post($invoice);
}

it('reverses a posted invoice into a credit note through the action', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    $invoice = postedInvoiceRecord();

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->callAction(ReverseAction::class, data: [
            'reason'     => 'Test reversal',
            'journal_id' => $invoice->journal_id,
            'date'       => now(),
        ]);

    expect(
        Move::query()
            ->where('reversed_entry_id', $invoice->id)
            ->where('move_type', MoveType::OUT_REFUND)
            ->exists()
    )->toBeTrue();
});

it('resets a posted invoice to draft through the action', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    $invoice = postedInvoiceRecord();

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->callAction(ResetToDraftAction::class);

    expect($invoice->refresh()->state)->toBe(MoveState::DRAFT);
});

it('marks a posted invoice as checked through the action', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    $invoice = postedInvoiceRecord();

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->callAction(SetAsCheckedAction::class);

    expect($invoice->refresh()->checked)->toBeTrue();
});

it('registers a full payment and marks the invoice paid through the action', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    AccountHelper::bankJournal();

    $invoice = postedInvoiceRecord();

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->assertActionVisible(PayAction::class)
        ->callAction(PayAction::class)
        ->assertActionHidden(PayAction::class);

    expect($invoice->refresh()->payment_state)->toBe(PaymentState::PAID);

    expect($invoice->matchedPayments)->toHaveCount(1);

    expect($invoice->matchedPayments->first()->state)->toBe(PaymentStatus::PAID);
});

it('marks all payments paid once the invoice is fully paid in installments', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    AccountHelper::bankJournal();

    $invoice = postedInvoiceRecord();

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->callAction(PayAction::class, data: ['amount' => 100]);

    $invoice->refresh();

    expect($invoice->payment_state)->toBe(PaymentState::PARTIAL);

    expect($invoice->matchedPayments->first()->state)->toBe(PaymentStatus::IN_PROCESS);

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->assertOk()
        ->callAction(PayAction::class, data: ['amount' => 100]);

    $invoice->refresh();

    expect($invoice->payment_state)->toBe(PaymentState::PAID);

    expect($invoice->matchedPayments)->toHaveCount(2);

    $invoice->matchedPayments->each(
        fn ($payment) => expect($payment->state)->toBe(PaymentStatus::PAID)
    );
});

it('refuses to pay a invoice with an amount that is not above zero', function (float $amount) {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    AccountHelper::bankJournal();

    $invoice = postedInvoiceRecord();
    $residual = (float) $invoice->amount_residual;

    Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->callAction(PayAction::class, data: ['amount' => $amount])
        ->assertHasActionErrors(['amount' => 'gt']);

    expect($invoice->refresh()->payment_state)->toBe(PaymentState::NOT_PAID)
        ->and((float) $invoice->amount_residual)->toBe($residual)
        ->and($invoice->matchedPayments)->toHaveCount(0);
})->with(['zero' => 0, 'negative' => -5000]);

it('describes the amount to pay only when it matches the residual or an installment', function (?array $installments, ?float $amount, ?string $expectedText) {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    AccountHelper::bankJournal();

    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE, overrides: $installments
        ? ['invoice_payment_term_id' => AccountHelper::paymentTerm($installments)->id]
        : []);

    AccountHelper::productLine($invoice, AccountHelper::account('income'), qty: 2, priceUnit: 100);

    $invoice = AccountHelper::post($invoice);

    expect((float) $invoice->amount_residual)->toBe(200.0)
        ->and($invoice->paymentTermLines)->toHaveCount($installments ? 2 : 1);

    $component = Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->mountAction(PayAction::class);

    if ($amount !== null) {
        $component->set('mountedActions.0.data.amount', $amount);
    }

    $texts = [
        'This is the full amount.',
        'Consider paying in installments instead.',
        'Total for the installments before',
        'Consider paying the full amount.',
    ];

    if ($expectedText === null) {
        $component->assertMountedActionModalDontSee($texts);

        return;
    }

    $component->assertMountedActionModalSee($expectedText);
})->with([
    'single term, full'         => [null, null, null],
    'single term, partial'      => [null, 50, null],
    'single term, overpaid'     => [null, 250, null],
    'installments, default'     => [[[30, 0], [70, 60]], null, 'Total for the installments before'],
    'installments, full'        => [[[30, 0], [70, 60]], 200, 'This is the full amount.'],
    'installments, partial'     => [[[30, 0], [70, 60]], 50, null],
    'installments, overpaid'    => [[[30, 0], [70, 60]], 250, null],
]);

it('switches the amount to pay between the installment and the full amount', function () {
    FilamentHelper::actingAs(['view_any_account_invoice', 'update_account_invoice']);

    AccountHelper::bankJournal();

    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE, overrides: [
        'invoice_payment_term_id' => AccountHelper::paymentTerm([[30, 0], [70, 60]])->id,
    ]);

    AccountHelper::productLine($invoice, AccountHelper::account('income'), qty: 2, priceUnit: 100);

    $invoice = AccountHelper::post($invoice);

    $component = Livewire::test(EditInvoice::class, ['record' => $invoice->id])
        ->mountAction(PayAction::class);

    $toggle = TestAction::make('toggleInstallments')->schemaComponent('amount');

    expect((float) $component->get('mountedActions.0.data.amount'))->toBe(60.0);

    $component->callAction($toggle)
        ->assertMountedActionModalSee('This is the full amount.');

    expect((float) $component->get('mountedActions.0.data.amount'))->toBe(200.0);

    $component->callAction($toggle)
        ->assertMountedActionModalSee('Total for the installments before');

    expect((float) $component->get('mountedActions.0.data.amount'))->toBe(60.0);
});
