<?php

namespace Webkul\Sale\Services;

use Illuminate\Validation\ValidationException;
use Webkul\Sale\Enums\InvoiceStatus;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Events\OrderCanceled;
use Webkul\Sale\Events\OrderConfirmed;
use Webkul\Sale\Events\OrderDrafted;
use Webkul\Sale\Events\OrderLocked;
use Webkul\Sale\Events\OrderUnlocked;
use Webkul\Sale\Models\Order;
use Webkul\Sale\Models\OrderLine;
use Webkul\Sale\Settings\QuotationAndOrderSettings;

class OrderWorkflow
{
    public function __construct(protected QuotationAndOrderSettings $settings) {}

    public function sendByEmail(Order $record, array $data = []): array
    {
        $result = app(OrderMailer::class)->sendQuotation($record, $data);

        if (! empty($result['sent'])) {
            app(OrderCalculator::class)->recompute($record);
        }

        return $result;
    }

    public function toggleLock(Order $record): Order
    {
        $record->update(['locked' => ! $record->locked]);

        $record = app(OrderCalculator::class)->recompute($record);

        $record->locked
            ? OrderLocked::dispatch($record)
            : OrderUnlocked::dispatch($record);

        return $record;
    }

    public function confirm(Order $record): Order
    {
        $this->assertHasQuantities($record);

        $record->update([
            'state'          => OrderState::SALE,
            'invoice_status' => InvoiceStatus::TO_INVOICE,
        ]);

        app(ProcurementRequester::class)->requestForLines($record->lines);

        $record->update(['locked' => $this->settings->enable_lock_confirm_sales]);

        $record = app(OrderCalculator::class)->recompute($record);

        OrderConfirmed::dispatch($record);

        return $record;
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
            throw ValidationException::withMessages(['lines' => __('sales::system.order.no-products')]);
        }

        $withoutQuantity = $lines->filter(fn (OrderLine $line) => (float) $line->product_qty <= 0);

        if ($withoutQuantity->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'lines' => __('sales::system.order.invalid-quantities', [
                'products' => $withoutQuantity
                    ->map(fn (OrderLine $line) => $line->product?->name ?? $line->name)
                    ->unique()
                    ->implode(', '),
            ]),
        ]);
    }

    public function backToQuotation(Order $record): Order
    {
        $record->update([
            'state'          => OrderState::DRAFT,
            'invoice_status' => InvoiceStatus::NO,
        ]);

        $record = app(OrderCalculator::class)->recompute($record);

        OrderDrafted::dispatch($record);

        return $record;
    }

    public function cancel(Order $record, array $data = []): Order
    {
        $record->update([
            'state'          => OrderState::CANCEL,
            'invoice_status' => InvoiceStatus::NO,
        ]);

        if ($data !== []) {
            app(OrderMailer::class)->sendCancellation($record, $data);
        }

        $record = app(OrderCalculator::class)->recompute($record);

        app(ProcurementRequester::class)->cancelOperations($record);

        OrderCanceled::dispatch($record);

        return $record;
    }
}
