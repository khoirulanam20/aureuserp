<?php

use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;
use Webkul\Purchase\Enums\OrderInvoiceStatus;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\OrderResource\Actions\ConfirmAction;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\OrderResource\Actions\CreateBillAction;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\EditPurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\QuotationResource;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\QuotationResource\Pages\EditQuotation;
use Webkul\Purchase\Models\Order;
use Webkul\Purchase\Models\ProductSupplier;
use Webkul\Purchase\Settings\OrderSettings;
use Webkul\Security\Enums\PermissionType;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Currency;

require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/FilamentHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/CompanyHelper.php';
require_once __DIR__.'/../../../../inventories/tests/Helpers/InventoryHelper.php';
require_once __DIR__.'/../../Helpers/PurchaseHelper.php';

beforeEach(function () {
    foreach (['inventories', 'purchases', 'accounts'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);

        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    URL::resolveMissingNamedRoutesUsing(fn () => '#');
});

function purchaseOrderRecord(?int $userId = null): Order
{
    $order = PurchaseHelper::order([
        'state'          => OrderState::PURCHASE,
        'invoice_status' => OrderInvoiceStatus::TO_INVOICED,
        'user_id'        => $userId,
    ]);

    return $order->refresh();
}

it('forbids listing purchase orders without permission', function () {
    FilamentHelper::actingAs([]);

    Livewire::test(ListPurchaseOrders::class)->assertForbidden();
});

it('lists purchase orders with their key columns for authorized users', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order']);

    $order = purchaseOrderRecord($user->id);

    Livewire::test(ListPurchaseOrders::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$order])
        ->assertCanRenderTableColumn('name')
        ->assertCanRenderTableColumn('partner.name')
        ->assertCanRenderTableColumn('state');
});

it('finds a purchase order by searching its number', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order']);

    $order = purchaseOrderRecord($user->id);

    Livewire::test(ListPurchaseOrders::class)
        ->searchTable($order->name)
        ->assertCanSeeTableRecords([$order]);
});

it('shows amounts and quantities in the Indonesian format', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'view_purchase_purchase::order']);

    $rupiah = Currency::findByCode('IDR');

    $order = purchaseOrderRecord($user->id);
    $order->update(['operation_type_id' => InventoryHelper::warehouse()->in_type_id]);

    $line = PurchaseHelper::line($order->refresh(), PurchaseHelper::product(), qty: 1500, priceUnit: 30000);

    $order->update(['currency_id' => $rupiah->id, 'untaxed_amount' => 45000000, 'total_amount' => 45000000]);
    $line->update(['currency_id' => $rupiah->id]);

    Livewire::test(ListPurchaseOrders::class)
        ->assertSee("Rp\u{00a0}45.000.000")
        ->assertDontSee('45,000,000');

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertSee("Rp\u{00a0}30.000")
        ->assertSee('1.500')
        ->assertDontSee('30,000.00')
        ->assertDontSee('1500.0000');
});

it('confirms a draft RFQ into a purchase order through the action', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'update_purchase_quotation']);

    $warehouse = InventoryHelper::warehouse();
    $product = PurchaseHelper::product();

    $order = PurchaseHelper::order([
        'state'             => OrderState::DRAFT,
        'operation_type_id' => $warehouse->in_type_id,
        'user_id'           => $user->id,
    ]);
    PurchaseHelper::line($order, $product, qty: 2, priceUnit: 100);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->assertOk()
        ->callAction(ConfirmAction::class);

    expect($order->refresh()->state)->toBe(OrderState::PURCHASE);
});

it('renders the purchase order create page', function () {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    Livewire::test(CreatePurchaseOrder::class)->assertOk();
});

it('creates a purchase order through the create form', function () {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $warehouse = InventoryHelper::warehouse();
    $partner = PurchaseHelper::partner();

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'partner_id'        => $partner->id,
            'ordered_at'        => now(),
            'operation_type_id' => $warehouse->in_type_id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Order::query()->where('partner_id', $partner->id)->exists())->toBeTrue();
});

it('exposes the create-bill action on a confirmed purchase order', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'view_purchase_purchase::order']);

    $order = purchaseOrderRecord($user->id);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertActionExists(CreateBillAction::class);
});

it('hides the create-bill action on a draft rfq', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'view_purchase_purchase::order']);

    $order = PurchaseHelper::order([
        'state'   => OrderState::DRAFT,
        'user_id' => $user->id,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertActionHidden(CreateBillAction::class);
});

it('shows the create-bill action once the purchase order is done', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'view_purchase_purchase::order']);

    $order = PurchaseHelper::order([
        'state'   => OrderState::DONE,
        'user_id' => $user->id,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertActionVisible(CreateBillAction::class);
});

it('requires a vendor to create a purchase order', function () {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $warehouse = InventoryHelper::warehouse();

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'partner_id'        => null,
            'ordered_at'        => now(),
            'operation_type_id' => $warehouse->in_type_id,
        ])
        ->call('create')
        ->assertHasFormErrors(['partner_id']);
});

it('lists the invoice status column of a purchase order', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order']);

    $order = purchaseOrderRecord($user->id);

    Livewire::test(ListPurchaseOrders::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$order])
        ->assertCanRenderTableColumn('total_amount')
        ->assertTableColumnExists('invoice_status');
});

it('lists a purchase order to a user of the owning company', function () {
    FilamentHelper::actingAsCompanyUser(PurchaseHelper::company(), ['view_any_purchase_purchase::order']);

    $order = purchaseOrderRecord();

    Livewire::test(ListPurchaseOrders::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$order]);
});

it('hides a purchase order owned by another company from the list', function () {
    FilamentHelper::actingAsCompanyUser(PurchaseHelper::company(), ['view_any_purchase_purchase::order']);

    $order = purchaseOrderRecord();

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), ['view_any_purchase_purchase::order']);

    Livewire::test(ListPurchaseOrders::class)
        ->assertOk()
        ->assertCanNotSeeTableRecords([$order]);
});

it('refuses to open a purchase order owned by another company', function () {
    FilamentHelper::actingAsCompanyUser(PurchaseHelper::company(), [
        'view_any_purchase_purchase::order',
    ]);

    $order = purchaseOrderRecord();

    FilamentHelper::actingAsCompanyUser(CompanyHelper::company(), [
        'view_any_purchase_purchase::order',
        'view_purchase_purchase::order',
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertNotFound();
});

it('prefills the create page from a Create Purchase link', function () {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $product = PurchaseHelper::product();
    $partner = PurchaseHelper::partner();

    ProductSupplier::create([
        'product_id'  => $product->id,
        'partner_id'  => $partner->id,
        'price'       => 25,
        'min_qty'     => 0,
        'delay'       => 3,
        'currency_id' => PurchaseHelper::currency()->id,
        'uom_id'      => $product->uom_id,
    ]);

    $data = Livewire::withQueryParams(['product_id' => $product->id, 'qty' => 7, 'origin' => 'MO/00009'])
        ->test(CreatePurchaseOrder::class)
        ->assertOk()
        ->get('data');

    $line = collect($data['products'])->sole();

    expect((int) $data['partner_id'])->toBe($partner->id)
        ->and($data['origin'])->toBe('MO/00009')
        ->and($data['state'])->toBe('draft')
        ->and((int) $line['product_id'])->toBe($product->id)
        ->and((float) $line['product_qty'])->toBe(7.0)
        ->and((float) $line['price_unit'])->toBe(25.0);
});

/**
 * The create page as opened from the Create Purchase link of MO/00009.
 */
function createPurchaseLink($product)
{
    return Livewire::withQueryParams(['product_id' => $product->id, 'qty' => 7, 'origin' => 'MO/00009'])
        ->test(CreatePurchaseOrder::class)
        ->assertOk()
        ->fillForm([
            'partner_id'        => PurchaseHelper::partner()->id,
            'operation_type_id' => InventoryHelper::warehouse()->in_type_id,
        ]);
}

function openPurchase($product, ?string $origin = 'MO/00009'): Order
{
    $order = PurchaseHelper::order(['origin' => $origin, 'user_id' => User::factory()->create()->id]);

    PurchaseHelper::line($order, $product, 7, 10);

    return $order;
}

it('warns when the linked order already has an open purchase, without blocking a second one', function () {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $product = PurchaseHelper::product();

    openPurchase($product);

    createPurchaseLink($product)
        ->assertNotified('Purchase already in progress for MO/00009')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Order::withoutGlobalScopes()->where('origin', 'MO/00009')->count())->toBe(2);
});

it('holds the first save when another purchase appeared after the page was opened', function () {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $product = PurchaseHelper::product();

    $page = createPurchaseLink($product)->assertNotNotified('Purchase already in progress for MO/00009');

    openPurchase($product);

    $page->call('create')->assertNotified('Purchase already in progress for MO/00009');

    expect(Order::withoutGlobalScopes()->where('origin', 'MO/00009')->count())->toBe(1);

    $page->call('create')->assertHasNoFormErrors();

    expect(Order::withoutGlobalScopes()->where('origin', 'MO/00009')->count())->toBe(2);
});

it('saves without a warning when the open purchase is for something else', function (?string $origin, bool $sameProduct) {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $product = PurchaseHelper::product();

    openPurchase($sameProduct ? $product : PurchaseHelper::product(), $origin);

    createPurchaseLink($product)
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotNotified('Purchase already in progress for MO/00009');

    expect(Order::withoutGlobalScopes()->where('origin', 'MO/00009')->count())->toBe($origin === 'MO/00009' ? 2 : 1);
})->with([
    'no origin'     => [null, true],
    'other origin'  => ['MO/00010', true],
    'other product' => ['MO/00009', false],
]);

it('shows the freight on the purchase order view page', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'view_purchase_purchase::order']);

    $order = PurchaseHelper::order(['state' => OrderState::DRAFT, 'user_id' => $user->id, 'freight_amount' => 1500]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertSee('1.500')
        ->assertDontSee('1,500.00');
});

function purchaserWithApprovalOn(bool $approvalEnabled = true): User
{
    $settings = settings(OrderSettings::class);
    $settings->enable_order_approval = $approvalEnabled;
    $settings->order_validation_amount = 40000000;
    $settings->save();

    $user = FilamentHelper::actingAs([
        'view_any_purchase_purchase::order', 'view_purchase_purchase::order', 'update_purchase_purchase::order',
        'view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation',
    ], global: false);

    $user->forceFill(['resource_permission' => PermissionType::INDIVIDUAL])->saveQuietly();

    return $user;
}

it('blocks a non-approver from editing an order that is waiting for approval or confirmed', function (OrderState $state) {
    $user = purchaserWithApprovalOn();

    $order = PurchaseHelper::order(['state' => $state, 'user_id' => $user->id]);

    foreach ([EditPurchaseOrder::class, EditQuotation::class] as $page) {
        Livewire::test($page, ['record' => $order->id])->assertForbidden();
    }

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->assertOk();

    $user->forceFill(['resource_permission' => PermissionType::GLOBAL])->saveQuietly();

    Livewire::test(EditPurchaseOrder::class, ['record' => $order->id])->assertOk();
})->with([OrderState::TO_APPROVE, OrderState::PURCHASE, OrderState::DONE]);

it('keeps drafts, and confirmed orders without order approval, editable for a purchaser', function (OrderState $state, bool $approvalEnabled) {
    $user = purchaserWithApprovalOn($approvalEnabled);

    $order = PurchaseHelper::order(['state' => $state, 'user_id' => $user->id]);

    Livewire::test(EditPurchaseOrder::class, ['record' => $order->id])->assertOk();
})->with([
    'draft with approval on'      => [OrderState::DRAFT, true],
    'confirmed with approval off' => [OrderState::PURCHASE, false],
]);

it('refuses a save from a tab opened before the order went to approval', function () {
    $user = purchaserWithApprovalOn();

    $order = PurchaseHelper::order(['user_id' => $user->id, 'partner_reference' => 'before']);

    $staleTab = Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set('data.partner_reference', 'after');

    $order->update(['state' => OrderState::TO_APPROVE]);

    $staleTab->call('save')->assertForbidden();

    expect($order->refresh()->partner_reference)->toBe('before');
});

it('sends a purchaser to the view page after confirming an order over the approval amount', function () {
    $user = purchaserWithApprovalOn();

    $order = PurchaseHelper::order(['user_id' => $user->id, 'operation_type_id' => InventoryHelper::warehouse()->in_type_id]);
    PurchaseHelper::line($order, PurchaseHelper::product(), qty: 1500, priceUnit: 30000);
    PurchaseHelper::compute($order);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->callAction(ConfirmAction::class)
        ->assertRedirect(QuotationResource::getUrl('view', ['record' => $order]));

    expect($order->refresh()->state)->toBe(OrderState::TO_APPROVE);
});

it('names the confirm button and its notification after what happens to the order', function (OrderState $from, bool $approver, string $label, string $title, OrderState $to) {
    $user = purchaserWithApprovalOn();

    if ($approver) {
        $user->forceFill(['resource_permission' => PermissionType::GLOBAL])->saveQuietly();
    }

    $order = PurchaseHelper::order(['state' => $from, 'user_id' => $user->id, 'operation_type_id' => InventoryHelper::warehouse()->in_type_id]);
    PurchaseHelper::line($order, PurchaseHelper::product(), qty: 1500, priceUnit: 30000);
    PurchaseHelper::compute($order);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertActionHasLabel(ConfirmAction::class, $label)
        ->callAction(ConfirmAction::class)
        ->assertNotified($title);

    expect($order->refresh()->state)->toBe($to);
})->with([
    'purchaser sends a draft for approval' => [OrderState::DRAFT, false, 'Confirm Order', 'Order sent for approval', OrderState::TO_APPROVE],
    'approver approves a waiting order'    => [OrderState::TO_APPROVE, true, 'Approve', 'Order approved', OrderState::PURCHASE],
    'approver confirms a draft'            => [OrderState::DRAFT, true, 'Confirm Order', 'Order confirmed', OrderState::PURCHASE],
]);

function draftToConfirm(User $user, array $lines, array $overrides = []): Order
{
    $order = PurchaseHelper::order(array_merge([
        'user_id'           => $user->id,
        'operation_type_id' => InventoryHelper::warehouse()->in_type_id,
    ], $overrides));

    foreach ($lines as [$name, $price, $discount]) {
        PurchaseHelper::line($order, PurchaseHelper::product(['name' => $name]), qty: 10, priceUnit: $price, discount: $discount);
    }

    return PurchaseHelper::compute($order);
}

it('refuses to confirm an order with a line that costs nothing', function (array $lines) {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $order = draftToConfirm($user, $lines);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->callAction(ConfirmAction::class)
        ->assertNotified(
            Notification::make()->danger()->body('Fill in and save a price before confirming. No price on: Hasil Giling')
        );

    expect($order->refresh()->state)->toBe(OrderState::DRAFT)
        ->and($order->operations()->count())->toBe(0);
})->with([
    'no price'             => [[['Hasil Giling', 0, 0]]],
    'next to a price'      => [[['Arang', 10500, 0], ['Hasil Giling', 0, 0]]],
    'fully discounted'     => [[['Hasil Giling', 10500, 100]]],
]);

it('confirms the order once the price is filled in', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $order = draftToConfirm($user, [['Hasil Giling', 0, 0]]);

    Livewire::test(EditQuotation::class, ['record' => $order->id])->callAction(ConfirmAction::class);

    expect($order->refresh()->state)->toBe(OrderState::DRAFT);

    $order->lines()->sole()->update(['price_unit' => 9000]);

    Livewire::test(EditQuotation::class, ['record' => $order->id])->callAction(ConfirmAction::class);

    expect($order->refresh()->state)->toBe(OrderState::PURCHASE);
});

it('refuses to approve an order with a line that costs nothing', function () {
    $user = purchaserWithApprovalOn();
    $user->forceFill(['resource_permission' => PermissionType::GLOBAL])->saveQuietly();

    $order = draftToConfirm($user, [['Hasil Giling', 0, 0]], ['state' => OrderState::TO_APPROVE]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->callAction(ConfirmAction::class);

    expect($order->refresh()->state)->toBe(OrderState::TO_APPROVE);
});

it('does not ask a price for sections and down payments', function (array $attributes) {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $order = draftToConfirm($user, [['Arang', 10500, 0], ['Catatan', 0, 0]]);
    $order->lines()->where('price_unit', 0)->sole()->update($attributes);

    expect(PurchaseHelper::confirm($order)->state)->toBe(OrderState::PURCHASE);
})->with([
    'section'      => [['display_type' => 'line_section']],
    'down payment' => [['is_downpayment' => true]],
]);

it('keeps a typed price when the quantity changes', function (OrderState $state) {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $order = PurchaseHelper::order([
        'state'             => $state,
        'user_id'           => $user->id,
        'operation_type_id' => InventoryHelper::warehouse()->in_type_id,
    ]);
    $line = PurchaseHelper::line($order, PurchaseHelper::product(['cost' => 5000]), qty: 50, priceUnit: 5000);

    $path = 'data.products.record-'.$line->id;

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set("$path.price_unit", 1234)
        ->set("$path.product_qty", 70)
        ->assertSet("$path.price_unit", 1234)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $line->refresh()->price_unit)->toBe(1234.0)
        ->and((float) $line->product_qty)->toBe(70.0)
        ->and((float) $line->price_subtotal)->toBe(86380.0);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set("$path.product_qty", 80)
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $line->refresh()->price_unit)->toBe(1234.0);
})->with(['draft' => OrderState::DRAFT, 'confirmed' => OrderState::PURCHASE]);

it('still follows the vendor quantity breaks while the price is untouched', function () {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $product = PurchaseHelper::product(['cost' => 100]);
    $order = PurchaseHelper::order(['user_id' => $user->id, 'operation_type_id' => InventoryHelper::warehouse()->in_type_id]);

    ProductSupplier::create([
        'product_id'  => $product->id,
        'partner_id'  => $order->partner_id,
        'price'       => 80,
        'min_qty'     => 10,
        'delay'       => 1,
        'currency_id' => $order->currency_id,
        'uom_id'      => $product->uom_id,
    ]);

    $path = 'data.products.record-'.PurchaseHelper::line($order, $product, qty: 2, priceUnit: 100)->id;

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->set("$path.product_qty", 10)
        ->assertSet("$path.price_unit", 80)
        ->set("$path.price_unit", 75)
        ->set("$path.product_qty", 5)
        ->assertSet("$path.price_unit", 75)
        ->set("$path.product_id", PurchaseHelper::product(['cost' => 40])->id)
        ->assertSet("$path.price_unit", 40);
});

it('refuses to save an order line without a quantity above zero', function (float $quantity) {
    FilamentHelper::actingAs(['view_any_purchase_purchase::order', 'create_purchase_purchase::order']);

    $partner = PurchaseHelper::partner();

    $test = Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'partner_id'        => $partner->id,
            'ordered_at'        => now(),
            'operation_type_id' => InventoryHelper::warehouse()->in_type_id,
            'products'          => [['product_id' => PurchaseHelper::product()->id, 'uom_id' => PurchaseHelper::unitsUom()->id, 'planned_at' => now(), 'product_qty' => $quantity, 'price_unit' => 100]],
        ]);

    $key = array_key_first($test->get('data.products'));

    $test->call('create')->assertHasFormErrors(["products.$key.product_qty"]);

    expect(Order::query()->where('partner_id', $partner->id)->exists())->toBeFalse();
})->with(['zero' => 0, 'negative' => -5]);

it('refuses to change the quantity of a saved order line to zero or less', function (OrderState $state, float $quantity) {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $order = draftToConfirm($user, [['Hasil Giling', 9000, 0]], ['state' => $state]);

    $test = Livewire::test(EditQuotation::class, ['record' => $order->id]);

    $key = array_key_first($test->get('data.products'));

    $test->set("data.products.$key.product_qty", $quantity)
        ->call('save')
        ->assertHasFormErrors(["products.$key.product_qty"]);

    expect((float) $order->lines()->sole()->product_qty)->toBe(10.0);
})->with([
    'draft, zero'         => [OrderState::DRAFT, 0],
    'draft, negative'     => [OrderState::DRAFT, -5],
    'confirmed, zero'     => [OrderState::PURCHASE, 0],
    'confirmed, negative' => [OrderState::PURCHASE, -5],
]);

it('refuses to confirm an order without a valid quantity', function (?float $quantity, string $message) {
    $user = FilamentHelper::actingAs(['view_any_purchase_quotation', 'view_purchase_quotation', 'update_purchase_quotation']);

    $order = draftToConfirm($user, $quantity === null ? [] : [['Hasil Giling', 9000, 0]]);
    $order->lines()->update(['product_qty' => $quantity ?? 0]);

    Livewire::test(EditQuotation::class, ['record' => $order->id])
        ->callAction(ConfirmAction::class)
        ->assertNotified(Notification::make()->danger()->body($message));

    expect($order->refresh()->state)->toBe(OrderState::DRAFT)
        ->and($order->operations()->count())->toBe(0);
})->with([
    'no products' => [null, 'Add at least one product before confirming.'],
    'zero'        => [0, 'Fill in and save a quantity above 0 before confirming. No valid quantity on: Hasil Giling'],
    'negative'    => [-5, 'Fill in and save a quantity above 0 before confirming. No valid quantity on: Hasil Giling'],
]);
