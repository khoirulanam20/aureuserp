<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Webkul\Account\Enums\DisplayType;
use Webkul\Account\Enums\InvoicePolicy;
use Webkul\Account\Enums\MoveState;
use Webkul\Account\Enums\MoveType;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Sale\Enums\InvoiceStatus;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Facades\SaleOrder;
use Webkul\Sale\Models\Order;
use Webkul\Sale\Models\OrderLine;
use Webkul\Sale\Settings\InvoiceSettings;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/SaleHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');
    TestBootstrapHelper::ensurePluginInstalled('sales');
    TestBootstrapHelper::ensurePluginInstalled('accounts');

    foreach (['inventories', 'sales', 'accounts'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    SaleHelper::actingAsAdmin();

    $this->product = SaleHelper::product(['invoice_policy' => InvoicePolicy::ORDER->value]);
});

it('marks a confirmed sale order as to invoice', function () {
    $order = SaleHelper::order();
    SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);

    SaleHelper::confirm($order);

    expect($order->refresh()->invoice_status)->toBe(InvoiceStatus::TO_INVOICE);
});

it('marks the order invoiced once an invoice is created for the full ordered quantity', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);

    SaleHelper::createInvoice($order);

    expect($order->refresh()->invoice_status)->toBe(InvoiceStatus::INVOICED)
        ->and((float) $line->refresh()->qty_invoiced)->toBe(5.0)
        ->and((float) $line->qty_to_invoice)->toBe(0.0);
});

it('returns the order to invoice when its invoice is cancelled', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);
    $invoice = SaleHelper::createInvoice($order);
    SaleHelper::postInvoice($invoice);

    SaleHelper::cancelInvoice($invoice);

    expect($invoice->refresh()->state)->toBe(MoveState::CANCEL)
        ->and((float) $line->refresh()->qty_invoiced)->toBe(0.0)
        ->and($order->refresh()->invoice_status)->toBe(InvoiceStatus::TO_INVOICE);
});

it('re-invoices the order when a cancelled invoice is reset to draft', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);
    $invoice = SaleHelper::createInvoice($order);
    SaleHelper::postInvoice($invoice);
    SaleHelper::cancelInvoice($invoice);

    SaleHelper::resetInvoiceToDraft($invoice);

    expect((float) $line->refresh()->qty_invoiced)->toBe(5.0)
        ->and($order->refresh()->invoice_status)->toBe(InvoiceStatus::INVOICED);
});

it('nets the invoiced quantity down when the invoice is reversed into a credit note', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);
    $invoice = SaleHelper::createInvoice($order);
    SaleHelper::postInvoice($invoice);

    $creditNote = SaleHelper::reverseInvoice($invoice);
    SaleHelper::postInvoice($creditNote);

    expect($creditNote->refresh()->move_type)->toBe(MoveType::OUT_REFUND)
        ->and((float) $line->refresh()->qty_invoiced)->toBe(0.0)
        ->and($order->refresh()->invoice_status)->toBe(InvoiceStatus::TO_INVOICE);
});

it('assigns an invoice number when creating an invoice from a sale order', function () {
    $order = SaleHelper::order();
    SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);

    $invoice = SaleHelper::createInvoice($order);

    expect($invoice->refresh()->name)->not->toBeNull()
        ->and($invoice->name)->not->toBe('');
});

/**
 * Quantities on the invoices of an order, oldest first.
 */
function invoicedQuantities(Order $order): array
{
    return $order->refresh()->accountMoves->sortBy('id')
        ->map(fn ($move) => $move->lines->where('display_type', DisplayType::PRODUCT)->sortBy('id')->map(fn ($line) => (float) $line->quantity)->values()->all())
        ->values()
        ->all();
}

function changeQuantity(Order $order, OrderLine $line, float $quantity): void
{
    SaleHelper::setLineQty($line->refresh(), $quantity);
    SaleHelper::compute($order);
}

it('invoices only the quantity added after the first invoice', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 50, priceUnit: 1000);
    SaleHelper::confirm($order);

    SaleHelper::postInvoice(SaleHelper::createInvoice($order));

    foreach ([70, 100] as $quantity) {
        changeQuantity($order, $line, $quantity);

        SaleHelper::postInvoice(SaleHelper::createInvoice($order));

        expect((float) $line->refresh()->qty_invoiced)->toBe((float) $quantity)
            ->and((float) $line->qty_to_invoice)->toBe(0.0)
            ->and((float) $line->untaxed_amount_invoiced)->toBe($quantity * 1000.0)
            ->and((float) $line->untaxed_amount_to_invoice)->toBe(0.0)
            ->and($order->refresh()->invoice_status)->toBe(InvoiceStatus::INVOICED);
    }

    expect(invoicedQuantities($order))->toBe([[50.0], [20.0], [30.0]])
        ->and((float) $order->accountMoves->sum('amount_untaxed'))->toBe((float) $order->amount_untaxed);

    expect(fn () => SaleHelper::createInvoice($order))->toThrow(Exception::class, 'There is no invoiceable line')
        ->and($order->refresh()->accountMoves)->toHaveCount(3);
});

it('leaves out lines that are invoiced in full', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::line($order, SaleHelper::product(['invoice_policy' => InvoicePolicy::ORDER->value]), qty: 3, priceUnit: 100);
    SaleHelper::confirm($order);
    SaleHelper::createInvoice($order);

    changeQuantity($order, $line, 8);
    SaleHelper::createInvoice($order);

    expect(invoicedQuantities($order))->toBe([[5.0, 3.0], [3.0]]);
});

it('deducts a lowered line from the next invoice', function () {
    $order = SaleHelper::order();
    $raised = SaleHelper::line($order, $this->product, qty: 50, priceUnit: 1000);
    $lowered = SaleHelper::line($order, SaleHelper::product(['invoice_policy' => InvoicePolicy::ORDER->value]), qty: 50, priceUnit: 600);
    SaleHelper::confirm($order);
    SaleHelper::createInvoice($order);

    SaleHelper::setLineQty($raised->refresh(), 70);
    changeQuantity($order, $lowered, 30);

    expect($order->refresh()->hasLinesToInvoice())->toBeTrue();

    SaleHelper::createInvoice($order);

    expect(invoicedQuantities($order))->toBe([[50.0, 50.0], [20.0, -20.0]])
        ->and((float) $order->accountMoves->sum('amount_untaxed'))->toBe((float) $order->amount_untaxed);
});

it('invoices the quantity of a cancelled invoice again, without the ones still standing', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 50, priceUnit: 1000);
    SaleHelper::confirm($order);
    SaleHelper::postInvoice(SaleHelper::createInvoice($order));

    changeQuantity($order, $line, 70);
    $second = SaleHelper::postInvoice(SaleHelper::createInvoice($order));
    SaleHelper::cancelInvoice($second);

    expect((float) $line->refresh()->qty_to_invoice)->toBe(20.0);

    SaleHelper::createInvoice($order);

    expect(invoicedQuantities($order))->toBe([[50.0], [20.0], [20.0]])
        ->and((float) $line->refresh()->qty_invoiced)->toBe(70.0);
});

it('invoices again what a credit note gave back', function () {
    $order = SaleHelper::order();
    $line = SaleHelper::line($order, $this->product, qty: 50, priceUnit: 1000);
    SaleHelper::confirm($order);
    $first = SaleHelper::postInvoice(SaleHelper::createInvoice($order));

    changeQuantity($order, $line, 70);
    SaleHelper::postInvoice(SaleHelper::createInvoice($order));
    SaleHelper::postInvoice(SaleHelper::reverseInvoice($first));

    expect((float) $line->refresh()->qty_to_invoice)->toBe(50.0);

    SaleHelper::createInvoice($order);

    expect((float) $line->refresh()->qty_invoiced)->toBe(70.0)
        ->and($order->refresh()->invoice_status)->toBe(InvoiceStatus::INVOICED);
});

it('invoices each partial delivery once under the delivered policy', function () {
    $product = SaleHelper::product(['invoice_policy' => InvoicePolicy::DELIVERY->value]);
    $order = SaleHelper::confirmedOrder(InventoryHelper::warehouse(), $product, 10);

    SaleHelper::partialDeliver($order, 4);
    SaleHelper::createInvoice($order);
    SaleHelper::deliverChain($order->refresh());
    SaleHelper::createInvoice($order);

    expect(invoicedQuantities($order))->toBe([[4.0], [6.0]])
        ->and((float) $order->lines->first()->qty_invoiced)->toBe(10.0);
});

it('invoices an order in tonnes for a product kept in kilograms', function () {
    $kg = UOM::query()->where('name', 'kg')->firstOrFail();
    $ton = UOM::query()->where('category_id', $kg->category_id)->where('name', 't')->firstOrFail();

    $order = SaleHelper::order();
    $line = SaleHelper::line($order, SaleHelper::product(['invoice_policy' => InvoicePolicy::ORDER->value, 'uom_id' => $kg->id, 'uom_po_id' => $kg->id]), qty: 2, priceUnit: 5000);
    $line->update(['product_uom_id' => $ton->id, 'product_uom_qty' => 2000]);
    SaleHelper::confirm($order);

    $invoice = SaleHelper::createInvoice($order);

    expect(invoicedQuantities($order))->toBe([[2.0]])
        ->and((float) $invoice->amount_untaxed)->toBe(10000.0)
        ->and($order->refresh()->invoice_status)->toBe(InvoiceStatus::INVOICED);
});

it('refuses to cancel an order whose posted invoice is not fully credited', function () {
    $order = SaleHelper::order();
    SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);

    $invoice = SaleHelper::postInvoice(SaleHelper::createInvoice($order));
    $cancel = fn () => SaleOrder::cancelSaleOrder($order->refresh());

    expect($cancel)->toThrow(ValidationException::class, $invoice->name);

    $creditNote = SaleHelper::reverseInvoice($invoice);

    expect($cancel)->toThrow(ValidationException::class, $invoice->name);

    $creditNote->lines()->where('display_type', DisplayType::PRODUCT)->first()->update(['quantity' => 2]);
    SaleHelper::postInvoice($creditNote);

    expect((float) $creditNote->refresh()->amount_total)->toBeLessThan((float) $invoice->refresh()->amount_total)
        ->and($cancel)->toThrow(ValidationException::class, $invoice->name)
        ->and($order->refresh()->state)->toBe(OrderState::SALE)
        ->and($invoice->refresh()->state)->toBe(MoveState::POSTED);
});

it('cancels an order whose invoice was fully credited', function () {
    $order = SaleHelper::order();
    SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);

    SaleHelper::postInvoice(SaleHelper::reverseInvoice(SaleHelper::postInvoice(SaleHelper::createInvoice($order))));

    SaleOrder::cancelSaleOrder($order->refresh());

    expect($order->refresh()->state)->toBe(OrderState::CANCEL);
});

it('cancels the draft invoice together with the order', function () {
    $order = SaleHelper::order();
    SaleHelper::line($order, $this->product, qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);

    $invoice = SaleHelper::createInvoice($order);

    SaleOrder::cancelSaleOrder($order->refresh());

    expect($invoice->refresh()->state)->toBe(MoveState::CANCEL)
        ->and($order->refresh()->state)->toBe(OrderState::CANCEL)
        ->and($order->invoice_status)->toBe(InvoiceStatus::NO);
});

it('follows the global invoice policy for a product without its own', function (InvoicePolicy $policy, ?InvoicePolicy $own, float $toInvoice) {
    settings(InvoiceSettings::class)->fill(['invoice_policy' => $policy])->save();

    $order = SaleHelper::order();
    $line = SaleHelper::line($order, SaleHelper::product(['invoice_policy' => $own?->value]), qty: 5, priceUnit: 100);
    SaleHelper::confirm($order);

    expect((float) $line->refresh()->qty_to_invoice)->toBe($toInvoice)
        ->and((float) $line->untaxed_amount_to_invoice)->toBe($toInvoice * 100);

    if ($toInvoice === 0.0) {
        expect(fn () => SaleHelper::createInvoice($order))->toThrow(Exception::class);
    }
})->with([
    'delivered'                       => [InvoicePolicy::DELIVERY, null, 0.0],
    'ordered'                         => [InvoicePolicy::ORDER, null, 5.0],
    'the policy of the product wins'  => [InvoicePolicy::DELIVERY, InvoicePolicy::ORDER, 5.0],
]);
