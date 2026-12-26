<?php

namespace Webkul\Purchase\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Account\Models\Partner;
use Webkul\Purchase\Enums as PurchaseEnums;
use Webkul\Purchase\Events\OrderCanceled;
use Webkul\Purchase\Events\OrderConfirmed;
use Webkul\Purchase\Events\OrderDrafted;
use Webkul\Purchase\Events\OrderLocked;
use Webkul\Purchase\Events\OrderUnlocked;
use Webkul\Purchase\Mail\VendorPurchaseOrderMail;
use Webkul\Purchase\Models\Order;
use Webkul\Purchase\Models\OrderLine;
use Webkul\Purchase\Settings\OrderSettings;
use Webkul\Security\Enums\PermissionType;

class OrderWorkflow
{
    public function __construct(
        protected OrderCalculator $calculator,
        protected ReceiptPlanner $receipts,
        protected DocumentGenerator $documents,
    ) {}

    public function sendRequestForQuotation(Order $record, array $data): Order
    {
        $pdfPath = $this->documents->requestForQuotationPdf($record);

        if (! $this->mailVendors($data, $pdfPath)) {
            return $record;
        }

        $record->update(['state' => PurchaseEnums\OrderState::SENT]);

        $record = $this->calculator->recompute($record);

        $this->attachToChatter($record, $data, $pdfPath);

        return $record;
    }

    public function sendOrder(Order $record, array $data): Order
    {
        $pdfPath = $this->documents->purchaseOrderPdf($record);

        if ($this->mailVendors($data, $pdfPath)) {
            $this->attachToChatter($record, $data, $pdfPath);
        }

        return $record;
    }

    public function countVendorsWithoutEmail(array $vendorIds): int
    {
        return Partner::whereIn('id', $vendorIds)
            ->where(fn ($query) => $query->whereNull('email')->orWhere('email', ''))
            ->count();
    }

    protected function mailVendors(array $data, string $pdfPath): int
    {
        $vendors = Partner::whereIn('id', $data['vendors'])
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get();

        foreach ($vendors as $vendor) {
            Mail::to($vendor->email)->send(new VendorPurchaseOrderMail($data['subject'], $data['message'], $pdfPath));
        }

        return $vendors->count();
    }

    protected function attachToChatter(Order $record, array $data, string $pdfPath): void
    {
        $message = $record->addMessage([
            'body' => Str::markdown($data['message']),
            'type' => 'comment',
        ]);

        $record->addAttachments([$pdfPath], ['message_id' => $message->id]);
    }

    public function confirm(Order $record): Order
    {
        $this->assertHasQuantities($record);

        $this->assertLinesArePriced($record);

        $settings = settings(OrderSettings::class);

        if ($record->isAwaitingApproval()) {
            throw ValidationException::withMessages(['state' => __('support::approval.still-waiting')]);
        }

        if ($record->usesApprovalLevels()) {
            $record = $this->calculator->recompute($record);

            return $record->submitForApproval()
                ? $this->waitForApproval($record)
                : $this->approve($record, $settings);
        }

        $record->clearApproval();

        $needsApproval = $settings->enable_order_approval
            && $record->total_amount >= $settings->order_validation_amount;

        if (! $needsApproval || $this->canApprove(Auth::user())) {
            return $this->approve($record, $settings);
        }

        return $this->waitForApproval($record);
    }

    /**
     * Confirms an order whose last approval level has just approved.
     */
    public function confirmApproved(Order $record): Order
    {
        return $this->approve($record, settings(OrderSettings::class));
    }

    protected function waitForApproval(Order $record): Order
    {
        $record->update(['state' => PurchaseEnums\OrderState::TO_APPROVE]);

        return $this->calculator->recompute($record);
    }

    /**
     * An order needs at least one product, and every product a quantity above zero: a negative one would move goods the wrong way.
     */
    protected function assertHasQuantities(Order $record): void
    {
        $lines = $record->lines()
            ->with('product')
            ->get()
            ->filter(fn (OrderLine $line) => ! $line->display_type && ! $line->is_downpayment);

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('purchases::system.order.no-products')]);
        }

        $withoutQuantity = $lines->filter(fn (OrderLine $line) => (float) $line->product_qty <= 0);

        if ($withoutQuantity->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'lines' => __('purchases::system.order.invalid-quantities', [
                'products' => $withoutQuantity
                    ->map(fn (OrderLine $line) => $line->product?->name ?? $line->name)
                    ->unique()
                    ->implode(', '),
            ]),
        ]);
    }

    /**
     * A line that costs nothing, by its price or a full discount, is a missing price: goods would enter stock without value.
     */
    protected function assertLinesArePriced(Order $record): void
    {
        $unpriced = $record->lines()
            ->with('product')
            ->get()
            ->filter(fn (OrderLine $line) => ! $line->display_type
                && ! $line->is_downpayment
                && (float) $line->product_qty > 0
                && ((float) $line->price_unit <= 0 || (float) $line->discount >= 100));

        if ($unpriced->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'lines' => __('purchases::system.order.unpriced-lines', [
                'products' => $unpriced
                    ->map(fn (OrderLine $line) => $line->product?->name ?? $line->name)
                    ->unique()
                    ->implode(', '),
            ]),
        ]);
    }

    protected function approve(Order $record, OrderSettings $settings): Order
    {
        $record->update([
            'state' => $settings->enable_lock_confirmed_orders
                ? PurchaseEnums\OrderState::DONE
                : PurchaseEnums\OrderState::PURCHASE,
            'approved_at' => now(),
        ]);

        $record = $this->calculator->recompute($record);

        $this->receipts->planForOrder($record);

        $this->calculator->refreshReceiptStatus($record->refresh())->save();

        $record = $record->refresh();

        OrderConfirmed::dispatch($record);

        return $record;
    }

    public function canApprove($user): bool
    {
        return (bool) $user
            && in_array($user->resource_permission, [PermissionType::GLOBAL, PermissionType::GROUP]);
    }

    /**
     * With order approval on, an order sent for approval or already confirmed can only be changed by an approver,
     * so its total cannot drop below (or rise above) the approval amount without a new approval.
     * While it waits at an approval level nobody can change it: it has to be rejected first.
     */
    public function isLockedFor(Order $record, $user): bool
    {
        if ($record->isAwaitingApproval()) {
            return true;
        }

        return settings(OrderSettings::class)->enable_order_approval
            && in_array($record->state, [
                PurchaseEnums\OrderState::TO_APPROVE,
                PurchaseEnums\OrderState::PURCHASE,
                PurchaseEnums\OrderState::DONE,
            ], true)
            && ! $this->canApprove($user);
    }

    public function cancel(Order $record): Order
    {
        $record->clearApproval();

        $record->update([
            'state'                   => PurchaseEnums\OrderState::CANCELED,
            'mail_reminder_confirmed' => false,
        ]);

        $record = $this->calculator->recompute($record);

        $this->receipts->cancelOperations($record);

        OrderCanceled::dispatch($record);

        return $record;
    }

    public function backToDraft(Order $record): Order
    {
        return $this->transitionTo($record, PurchaseEnums\OrderState::DRAFT, OrderDrafted::class);
    }

    public function lock(Order $record): Order
    {
        return $this->transitionTo($record, PurchaseEnums\OrderState::DONE, OrderLocked::class);
    }

    public function unlock(Order $record): Order
    {
        return $this->transitionTo($record, PurchaseEnums\OrderState::PURCHASE, OrderUnlocked::class);
    }

    protected function transitionTo(Order $record, $state, string $event): Order
    {
        $record->update(['state' => $state]);

        $record = $this->calculator->recompute($record);

        $event::dispatch($record);

        return $record;
    }
}
