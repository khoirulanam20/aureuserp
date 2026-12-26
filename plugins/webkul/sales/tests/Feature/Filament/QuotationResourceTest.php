<?php

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\Account\Enums\InvoicePolicy;
use Webkul\Account\Models\PaymentTerm;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Product\Enums\PriceRuleType;
use Webkul\Product\Models\PriceList;
use Webkul\Product\Settings\ProductSettings;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\BackToQuotationAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\CancelQuotationAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\ConfirmAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions\LockAndUnlockAction;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\CreateQuotation;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\EditQuotation;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\ListQuotations;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\ViewQuotation;
use Webkul\Sale\Mail\SaleOrderCancelQuotation;
use Webkul\Sale\Models\Order;
use Webkul\Support\Filament\Forms\Components\Repeater;
use Webkul\Support\Filament\Forms\Components\Repeater\TableColumn;
use Webkul\Support\Models\Currency;
use Webkul\Support\Models\UOM;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/CompanyHelper.php';
require_once __DIR__.'/../../Helpers/SaleHelper.php';

beforeEach(function () {
    foreach (['inventories', 'sales', 'accounts'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);

        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');
});

function quotationRecord(?int $userId = null, OrderState $state = OrderState::DRAFT): Order
{
    $order = SaleHelper::order([
        'state'   => $state,
        'user_id' => $userId,
    ]);

    SaleHelper::line($order, SaleHelper::product(), qty: 2, priceUnit: 100);

    return $order->refresh();
}

it('forbids listing quotations without permission', function () {
    FilamentHelper::actingAs([]);

    Livewire::test(ListQuotations::class)->assertForbidden();
});

it('lists quotations with their key columns for authorized users', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation']);

    $quotation = quotationRecord($user->id);

    Livewire::test(ListQuotations::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$quotation])
        ->assertCanRenderTableColumn('name')
        ->assertCanRenderTableColumn('partner.name')
        ->assertCanRenderTableColumn('state');
});

it('finds a quotation by searching its number', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation']);

    $quotation = quotationRecord($user->id);

    Livewire::test(ListQuotations::class)
        ->searchTable($quotation->name)
        ->assertCanSeeTableRecords([$quotation]);
});

it('renders the quotation create page', function () {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    Livewire::test(CreateQuotation::class)->assertOk();
});

it('creates a quotation through the create form', function () {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    $partner = SaleHelper::partner();

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id'      => $partner->id,
            'date_order'      => now(),
            'validity_date'   => now()->addDays(30),
            'payment_term_id' => PaymentTerm::query()->value('id'),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Order::query()->where('partner_id', $partner->id)->exists())->toBeTrue();
});

it('compares the expiration with the quotation date when creating a quotation', function (int $days, bool $accepted) {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    $partner = SaleHelper::partner();

    $page = Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id'      => $partner->id,
            'date_order'      => now()->setTime(15, 0),
            'validity_date'   => now()->startOfDay()->addDays($days),
            'payment_term_id' => PaymentTerm::query()->value('id'),
        ])
        ->call('create');

    $accepted ? $page->assertHasNoFormErrors() : $page->assertHasFormErrors(['validity_date']);

    expect(Order::query()->where('partner_id', $partner->id)->exists())->toBe($accepted);
})->with([
    'ten days before' => [-10, false],
    'the day before'  => [-1, false],
    'the same day'    => [0, true],
    'the day after'   => [1, true],
]);

it('compares the expiration with the quotation date when editing a quotation', function (?string $expiration, string $quotationDate, bool $accepted) {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id);
    $quotation->update(['date_order' => '2026-12-01', 'validity_date' => $expiration, 'payment_term_id' => PaymentTerm::query()->value('id')]);

    $page = Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertFormFieldVisible('validity_date')
        ->fillForm(['date_order' => $quotationDate])
        ->call('save');

    $accepted ? $page->assertHasNoFormErrors() : $page->assertHasFormErrors(['validity_date']);

    expect($quotation->refresh()->date_order->toDateString())->toBe($accepted ? $quotationDate : '2026-12-01');
})->with([
    'moved past the expiration'     => ['2026-12-20', '2026-12-26', false],
    'moved within the expiration'   => ['2026-12-20', '2026-12-10', true],
    'quotation without expiration'  => [null, '2026-12-26', true],
]);

it('still saves a confirmed order whose expiration is before the order date', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $order = quotationRecord($user->id);
    SaleHelper::confirm($order);
    $order->refresh()->update(['date_order' => '2026-12-26', 'validity_date' => '2026-12-16', 'payment_term_id' => PaymentTerm::query()->value('id')]);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->assertFormFieldDisabled('validity_date')
        ->call('save')
        ->assertHasNoFormErrors();
});

it('requires a customer to create a quotation', function () {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id' => null,
            'date_order' => now(),
        ])
        ->call('create')
        ->assertHasFormErrors(['partner_id']);
});

it('renders the quotation edit page', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])->assertOk();
});

it('offers the confirm action on a draft quotation', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertOk()
        ->assertActionVisible(ConfirmAction::class)
        ->assertActionHidden(LockAndUnlockAction::class);
});

it('confirms a draft quotation into a sale order through the action', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertOk()
        ->callAction(ConfirmAction::class);

    expect($quotation->refresh()->state)->toBe(OrderState::SALE);
});

it('hides the confirm action and offers lock once the quotation is confirmed', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id, OrderState::SALE);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertOk()
        ->assertActionHidden(ConfirmAction::class)
        ->assertActionVisible(LockAndUnlockAction::class);
});

it('offers the cancel action on a draft quotation', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertOk()
        ->assertActionVisible(CancelQuotationAction::class)
        ->assertActionHidden(BackToQuotationAction::class);
});

it('shows why an invoiced order cannot be cancelled from either button', function (array $arguments) {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $order = SaleHelper::order(['user_id' => $user->id]);
    SaleHelper::line($order, SaleHelper::product(['invoice_policy' => 'order']), qty: 2, priceUnit: 100);
    SaleHelper::confirm($order);

    $invoice = SaleHelper::postInvoice(SaleHelper::createInvoice($order));

    Mail::fake();

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->callAction(TestAction::make(CancelQuotationAction::class)->arguments($arguments))
        ->assertNotified(Notification::make()->danger()->body(__('sales::system.order.cancel-invoiced', ['documents' => $invoice->name])));

    Mail::assertNotOutgoing(SaleOrderCancelQuotation::class);

    expect($order->refresh()->state)->toBe(OrderState::SALE)
        ->and($invoice->refresh()->state->value)->toBe('posted');
})->with(['cancel' => [['cancel' => true]], 'send and cancel' => [[]]]);

it('offers the back to quotation action only on a cancelled quotation', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id, OrderState::CANCEL);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertOk()
        ->assertActionVisible(BackToQuotationAction::class)
        ->assertActionHidden(CancelQuotationAction::class)
        ->assertActionHidden(ConfirmAction::class);
});

it('returns a cancelled quotation to draft through the back to quotation action', function () {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id, OrderState::CANCEL);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertOk()
        ->callAction(BackToQuotationAction::class);

    expect($quotation->refresh()->state)->toBe(OrderState::DRAFT);
});

it('lists a quotation to a user of the owning company', function () {
    FilamentHelper::actingAsCompanyUser(SaleHelper::company(), ['view_any_sale_quotation']);

    $quotation = quotationRecord();

    Livewire::test(ListQuotations::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$quotation]);
});

it('hides a quotation owned by another company from the list', function () {
    FilamentHelper::actingAsCompanyUser(SaleHelper::company(), ['view_any_sale_quotation']);

    $quotation = quotationRecord();

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), ['view_any_sale_quotation']);

    Livewire::test(ListQuotations::class)
        ->assertOk()
        ->assertCanNotSeeTableRecords([$quotation]);
});

it('refuses to open a quotation owned by another company', function () {
    FilamentHelper::actingAsCompanyUser(SaleHelper::company(), ['view_any_sale_quotation']);

    $quotation = quotationRecord();

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), [
        'view_any_sale_quotation',
        'update_sale_quotation',
    ]);

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertNotFound();
});

it('takes the order currency from the selected price list', function () {
    $settings = app(ProductSettings::class);
    $settings->enable_price_lists = true;
    $settings->save();

    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    $partner = SaleHelper::partner();

    $otherCurrency = Currency::query()->whereKeyNot(SaleHelper::currency()->id)->first();

    $priceList = PriceList::factory()->create(['currency_id' => $otherCurrency->id]);

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id'      => $partner->id,
            'date_order'      => now(),
            'validity_date'   => now()->addDays(30),
            'payment_term_id' => PaymentTerm::query()->value('id'),
            'price_list_id'   => $priceList->id,
        ])
        ->assertFormSet(['currency_id' => $otherCurrency->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Order::query()->where('partner_id', $partner->id)->value('currency_id'))->toBe($otherCurrency->id);
});

it('still saves a currency when no price list is chosen', function () {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    $partner = SaleHelper::partner();

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id'      => $partner->id,
            'date_order'      => now(),
            'validity_date'   => now()->addDays(30),
            'payment_term_id' => PaymentTerm::query()->value('id'),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Order::query()->where('partner_id', $partner->id)->value('currency_id'))->not->toBeNull();
});

it('fills the unit price per kilogram from the price per ton on a USD line', function () {
    $settings = app(ProductSettings::class);
    $settings->enable_price_lists = true;
    $settings->enable_uom = true;
    $settings->save();

    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    $usd = Currency::factory()->create(['name' => 'USD']);

    $priceList = PriceList::factory()->create(['currency_id' => $usd->id]);

    $kg = UOM::query()->where('name', 'kg')->firstOrFail();

    $product = SaleHelper::product(['uom_id' => $kg->id, 'uom_po_id' => $kg->id]);

    $test = Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id'      => SaleHelper::partner()->id,
            'date_order'      => now(),
            'validity_date'   => now()->addDays(30),
            'payment_term_id' => PaymentTerm::query()->value('id'),
            'price_list_id'   => $priceList->id,
            'products'        => [['product_id' => $product->id, 'product_uom_id' => $kg->id, 'product_qty' => 1000, 'price_unit' => 0]],
        ]);

    $key = array_key_first($test->get('data.products'));

    $test->set("data.products.$key.price_per_ton", 250)
        ->assertFormSet(["products.$key.price_unit" => 0.25]);
});

it('leaves room for a large quantity next to the stock warning', function (OrderState $state, string $width) {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'view_sale_quotation', 'update_sale_quotation']);

    $order = SaleHelper::order(['state' => $state]);
    SaleHelper::line($order, SaleHelper::product(), qty: 260000, priceUnit: 1);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->assertFormFieldExists('products', function (Repeater $repeater) use ($width): bool {
            $column = collect($repeater->getTableColumns())->first(fn (TableColumn $column): bool => $column->getName() === 'product_qty');

            return $column->getWidth() === $width;
        });
})->with([
    'draft, with the warning icon'        => [OrderState::DRAFT, '150px'],
    'confirmed, without the warning icon' => [OrderState::SALE, '110px'],
]);

it('keeps the cents of a price per ton in the order and its invoice', function (float $pricePerTon, float $kilograms, float $total) {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'view_sale_quotation', 'create_sale_quotation', 'update_sale_quotation']);

    $usd = Currency::factory()->create(['name' => 'USD']);
    $kg = UOM::query()->where('name', 'kg')->firstOrFail();
    $product = SaleHelper::product(['uom_id' => $kg->id, 'uom_po_id' => $kg->id, 'invoice_policy' => InvoicePolicy::ORDER]);

    $order = SaleHelper::order(['payment_term_id' => PaymentTerm::query()->value('id')]);
    $order->forceFill(['currency_id' => $usd->id])->saveQuietly();
    $line = SaleHelper::line($order, $product, qty: $kilograms, priceUnit: 0);
    $line->forceFill(['product_uom_id' => $kg->id])->saveQuietly();

    $path = 'data.products.record-'.$line->id;

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set("$path.price_per_ton", $pricePerTon)
        ->assertSet("$path.price_subtotal", $total)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $line->refresh()->price_subtotal)->toBe($total)
        ->and(round((float) $order->refresh()->amount_total, 2))->toBe(round($total, 2));

    SaleHelper::confirm($order);

    $invoice = SaleHelper::createInvoice($order->refresh());

    expect(round((float) $invoice->refresh()->amount_total, 2))->toBe(round($total, 2))
        ->and((float) $order->lines()->first()->untaxed_amount_to_invoice)->toEqualWithDelta($total, 0.0001);
})->with([
    'ERP-125, 26 tons at 412.37' => [412.37, 26000, 10721.62],
    'part of a ton'              => [412.37, 500, 206.185],
    'four decimals per ton'      => [412.3725, 26000, 10721.685],
]);

it('shows the stored currency rate on the quotation form and view page', function () {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'view_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord();

    $quotation->forceFill(['currency_rate' => 0.95])->saveQuietly();

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->assertFormSet(['currency_rate' => '0.95']);

    Livewire::test(ViewQuotation::class, ['record' => $quotation->id])
        ->assertSee('0.95');
});

it('hides the currency rate when the quotation is in the company currency', function () {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'view_sale_quotation']);

    Livewire::test(ViewQuotation::class, ['record' => quotationRecord()->id])
        ->assertDontSee('Currency Rate');
});

it('keeps a typed price when the quantity changes', function (OrderState $state) {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'view_sale_quotation', 'update_sale_quotation']);

    $order = SaleHelper::order(['state' => $state, 'payment_term_id' => PaymentTerm::query()->value('id')]);
    $line = SaleHelper::line($order, SaleHelper::product(['price' => 0]), qty: 50, priceUnit: 0);

    $page = Livewire::test(EditQuotation::class, ['record' => $order->id]);

    $path = 'data.products.record-'.$line->id;

    $page->set("$path.price_unit", 1000)
        ->set("$path.product_qty", 70)
        ->assertSet("$path.price_unit", 1000)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $line->refresh()->price_unit)->toBe(1000.0)
        ->and((float) $line->product_qty)->toBe(70.0)
        ->and((float) $line->price_subtotal)->toBe(70000.0);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set("$path.product_qty", 80)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $line->refresh()->price_unit)->toBe(1000.0);
})->with(['draft' => OrderState::DRAFT, 'confirmed' => OrderState::SALE]);

it('still follows the price list quantity breaks while the price is untouched', function () {
    $settings = app(ProductSettings::class);
    $settings->enable_price_lists = true;
    $settings->save();

    FilamentHelper::actingAs(['view_any_sale_quotation', 'view_sale_quotation', 'update_sale_quotation']);

    $priceList = PriceList::factory()->create(['currency_id' => SaleHelper::currency()->id]);
    $priceList->items()->create(['type' => PriceRuleType::FIXED, 'fixed_price' => 70, 'min_quantity' => 10]);

    $order = SaleHelper::order(['price_list_id' => $priceList->id]);
    $line = SaleHelper::line($order, SaleHelper::product(['price' => 100]), qty: 2, priceUnit: 100);

    $path = 'data.products.record-'.$line->id;

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set("$path.product_qty", 10)
        ->assertSet("$path.price_unit", 70)
        ->set("$path.product_qty", 5)
        ->assertSet("$path.price_unit", 100)
        ->set("$path.price_unit", 95)
        ->set("$path.product_qty", 20)
        ->assertSet("$path.price_unit", 95)
        ->set("$path.product_id", SaleHelper::product(['price' => 40])->id)
        ->assertSet("$path.price_unit", 70);
});

it('refuses to save a quotation line without a quantity above zero', function (float $quantity) {
    FilamentHelper::actingAs(['view_any_sale_quotation', 'create_sale_quotation']);

    $partner = SaleHelper::partner();

    $test = Livewire::test(CreateQuotation::class)
        ->fillForm([
            'partner_id'      => $partner->id,
            'date_order'      => now(),
            'validity_date'   => now()->addDays(30),
            'payment_term_id' => PaymentTerm::query()->value('id'),
            'products'        => [['product_id' => SaleHelper::product()->id, 'product_uom_id' => SaleHelper::unitsUom()->id, 'product_qty' => $quantity, 'price_unit' => 100]],
        ]);

    $key = array_key_first($test->get('data.products'));

    $test->call('create')->assertHasFormErrors(["products.$key.product_qty"]);

    expect(Order::query()->where('partner_id', $partner->id)->exists())->toBeFalse();
})->with(['zero' => 0, 'negative' => -5]);

it('refuses to change the quantity of a saved line to zero or less', function (OrderState $state, float $quantity) {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = quotationRecord($user->id, $state);
    $quotation->update(['payment_term_id' => PaymentTerm::query()->value('id')]);

    $test = Livewire::test(EditQuotation::class, ['record' => $quotation->id]);

    $key = array_key_first($test->get('data.products'));

    $test->set("data.products.$key.product_qty", $quantity)
        ->call('save')
        ->assertHasFormErrors(["products.$key.product_qty"]);

    expect((float) $quotation->lines()->sole()->product_qty)->toBe(2.0);
})->with([
    'draft, zero'         => [OrderState::DRAFT, 0],
    'draft, negative'     => [OrderState::DRAFT, -5],
    'confirmed, zero'     => [OrderState::SALE, 0],
    'confirmed, negative' => [OrderState::SALE, -5],
]);

it('refuses to confirm a quotation without a valid quantity', function (?float $quantity, string $message) {
    $user = FilamentHelper::actingAs(['view_any_sale_quotation', 'update_sale_quotation']);

    $quotation = SaleHelper::order(['user_id' => $user->id]);

    if ($quantity !== null) {
        SaleHelper::line($quotation, SaleHelper::product(['name' => 'Briket']), qty: $quantity, priceUnit: 100);
    }

    Livewire::test(EditQuotation::class, ['record' => $quotation->id])
        ->callAction(ConfirmAction::class)
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.notification.error.title'))
                ->body($message)
        );

    expect($quotation->refresh()->state)->toBe(OrderState::DRAFT)
        ->and($quotation->operations()->count())->toBe(0);
})->with([
    'no products' => [null, 'Add at least one product before confirming.'],
    'zero'        => [0, 'Fill in and save a quantity above 0 before confirming. No valid quantity on: Briket'],
    'negative'    => [-5, 'Fill in and save a quantity above 0 before confirming. No valid quantity on: Briket'],
]);
