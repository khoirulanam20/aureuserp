<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../Helpers/SaleHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('inventories');

    TestBootstrapHelper::ensurePluginInstalled('sales');

    DB::table('plugins')->updateOrInsert(
        ['name' => 'sales'],
        ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
    );

    Package::$plugins = Plugin::all()->keyBy('name');

    SaleHelper::actingAsAdmin();

    $this->product = SaleHelper::product(['name' => 'Document Product']);
});

function renderQuotationDocument($order): string
{
    return view('sales::sales.quotation', [
        'record' => $order->refresh()->load('lines.product', 'optionalLines', 'currency', 'company', 'partner'),
        'isRtl'  => false,
    ])->render();
}

it('renders the amount of every order line', function () {
    $order = SaleHelper::order();

    SaleHelper::line($order, $this->product, qty: 3, priceUnit: 250);

    $order = SaleHelper::compute($order);

    $html = renderQuotationDocument($order);

    expect((float) $order->lines->first()->price_subtotal)->toBe(750.0)
        ->and($html)->toContain('750.00');
});

it('renders the discount percentage of a discounted line', function () {
    $order = SaleHelper::order();

    SaleHelper::line($order, $this->product, qty: 2, priceUnit: 100, discount: 25);

    $order = SaleHelper::compute($order);

    $html = renderQuotationDocument($order);

    expect($html)->toContain('25%');
});

it('keeps the discount on the line and out of the totals block', function () {
    $order = SaleHelper::order();

    SaleHelper::line($order, $this->product, qty: 2, priceUnit: 100, discount: 25);

    $order = SaleHelper::compute($order);

    $html = renderQuotationDocument($order);

    $summary = Str::between($html, '<div class="summary">', '</div>');

    expect($html)->toContain('25%')
        ->and($summary)->toContain(__('sales::app.documents.subtotal'))
        ->and($summary)->not->toContain('-$');
});

it('renders the terms and conditions of the order', function () {
    $order = SaleHelper::order(['note' => '<p>Payment due within 15 days.</p>']);

    SaleHelper::line($order, $this->product, qty: 1, priceUnit: 100);

    $order = SaleHelper::compute($order);

    expect(renderQuotationDocument($order))->toContain('Payment due within 15 days.');
});

it('omits the terms and conditions block when the note is empty markup', function () {
    $order = SaleHelper::order(['note' => '<p></p>']);

    SaleHelper::line($order, $this->product, qty: 1, priceUnit: 100);

    $order = SaleHelper::compute($order);

    expect(renderQuotationDocument($order))->not->toContain(__('sales::app.documents.terms-and-conditions'));
});

it('does not leak bare element styles into the surrounding panel', function () {
    $order = SaleHelper::order();

    SaleHelper::line($order, $this->product, qty: 1, priceUnit: 100);

    $html = renderQuotationDocument(SaleHelper::compute($order));

    expect($html)->not->toMatch('/^\s*body\s*\{/m');
});

it('keeps the preview modal light in dark mode', function () {
    $order = SaleHelper::order();

    SaleHelper::line($order, $this->product, qty: 1, priceUnit: 100);

    $html = renderQuotationDocument(SaleHelper::compute($order));

    foreach (['', ' .fi-modal-heading', ' .fi-modal-header', ' .fi-modal-footer', ' .fi-modal-close-btn'] as $part) {
        expect($html)->toContain(':is(.dark .fi-modal-window:has(.quotation-document)'.$part.')');
    }
});

it('shows readable dates and the quantity with the unit of the line', function () {
    $order = SaleHelper::order(['date_order' => '2026-12-26', 'validity_date' => '2027-01-05']);

    $line = SaleHelper::line($order, $this->product, qty: 26000.5, priceUnit: 1);
    $line->forceFill(['product_uom_id' => UOM::query()->where('name', 'kg')->value('id')])->saveQuietly();

    expect(renderQuotationDocument($order))
        ->toContain('26 December 2026')
        ->toContain('05 January 2027')
        ->toContain('<td>26,000.5 kg</td>')
        ->not->toContain('00:00:00');
});

it('leaves out the empty parts of an address', function () {
    $order = SaleHelper::order();

    SaleHelper::line($order, $this->product, qty: 1, priceUnit: 100);

    $address = fn (array $values): array => [...array_fill_keys(['street1', 'street2', 'city', 'zip', 'state_id'], null), ...$values];

    $order->company->forceFill($address(['zip' => '50211', 'street1' => 'Jl. Arang 1', 'street2' => 'Blok B']))->saveQuietly();

    $html = renderQuotationDocument($order);

    expect($html)->toContain('<div>50211</div>')
        ->toContain('<div>Jl. Arang 1, Blok B</div>')
        ->not->toMatch('/>\s*,|,\s*</');
});
