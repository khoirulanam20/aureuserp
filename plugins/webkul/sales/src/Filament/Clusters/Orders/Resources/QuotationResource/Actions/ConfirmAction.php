<?php

namespace Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions;

use Closure;
use Exception;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentView;
use Livewire\Component;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Facades\SaleOrder;
use Webkul\Sale\Filament\Clusters\Orders\Resources\OrderResource;
use Webkul\Sale\Models\Order;

class ConfirmAction extends Action
{
    protected bool|Closure $hasDatabaseTransactions = true;

    public static function getDefaultName(): ?string
    {
        return 'orders.sales.confirm';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->color(fn (): string => $this->getRecord()->state === OrderState::DRAFT ? 'gray' : 'primary')
            ->label(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.title'))
            ->hidden(fn ($record) => in_array($record->state, [OrderState::SALE, OrderState::CANCEL]) || $record->isAwaitingApproval())
            ->action(function ($record, $livewire) {
                try {
                    $record = SaleOrder::confirmSaleOrder($record);
                } catch (Exception $e) {
                    Notification::make()
                        ->danger()
                        ->title(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.notification.error.title'))
                        ->body($e->getMessage())
                        ->send();

                    $this->halt(shouldRollBackDatabaseTransaction: true);

                    return;
                }

                $livewire->refreshFormData(['state']);

                if ($this->redirectWhenAwaitingApproval($record, $livewire)) {
                    return;
                }

                $livewire->redirect(OrderResource::getUrl('edit', ['record' => $record]), navigate: FilamentView::hasSpaMode());

                Notification::make()
                    ->success()
                    ->title(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.notification.confirmed.title'))
                    ->body(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.notification.confirmed.body'))
                    ->send();
            });
    }

    /**
     * A quotation sent for approval is read-only, so its edit page cannot be opened.
     */
    protected function redirectWhenAwaitingApproval(Order $record, Component $livewire): bool
    {
        if (! $record->isAwaitingApproval()) {
            return false;
        }

        $livewire->redirect($livewire::getResource()::getUrl('view', ['record' => $record]), navigate: FilamentView::hasSpaMode());

        Notification::make()
            ->success()
            ->title(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.notification.to-approve.title'))
            ->body(__('sales::filament/clusters/orders/resources/quotation/actions/confirm.notification.to-approve.body'))
            ->send();

        return true;
    }
}
