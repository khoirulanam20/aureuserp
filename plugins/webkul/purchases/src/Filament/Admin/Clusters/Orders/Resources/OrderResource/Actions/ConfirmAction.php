<?php

namespace Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\OrderResource\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;
use Webkul\Purchase\Enums\OrderState;
use Webkul\Purchase\Facades\PurchaseOrder;
use Webkul\Purchase\Models\Order;

class ConfirmAction extends Action
{
    protected bool|Closure $hasDatabaseTransactions = true;

    public static function getDefaultName(): ?string
    {
        return 'purchases.orders.confirm';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(fn (): string => $this->getRecord()->state === OrderState::TO_APPROVE && PurchaseOrder::getOrderSettings()->enable_order_approval
                ? __('purchases::filament/admin/clusters/orders/resources/order/actions/confirm.approve-label')
                : __('purchases::filament/admin/clusters/orders/resources/order/actions/confirm.label'))
            ->requiresConfirmation()
            ->color(fn (): string => $this->getRecord()->state === OrderState::DRAFT ? 'gray' : 'primary')
            ->action(function (Order $record, Component $livewire): void {
                try {
                    $wasWaitingForApproval = $record->state === OrderState::TO_APPROVE;

                    $record = PurchaseOrder::confirmPurchaseOrder($record);

                    $result = match (true) {
                        $record->state === OrderState::TO_APPROVE => 'to-approve',
                        $wasWaitingForApproval                    => 'approved',
                        default                                   => 'success',
                    };

                    $livewire->updateForm();

                    Notification::make()
                        ->title(__("purchases::filament/admin/clusters/orders/resources/order/actions/confirm.action.notification.{$result}.title"))
                        ->body(__("purchases::filament/admin/clusters/orders/resources/order/actions/confirm.action.notification.{$result}.body"))
                        ->success()
                        ->send();

                    if ($livewire instanceof EditRecord && ! $livewire::getResource()::canEdit($livewire->getRecord())) {
                        $livewire->redirect($livewire::getResource()::getUrl('view', ['record' => $livewire->getRecord()]));
                    }
                } catch (Throwable $e) {
                    Notification::make()
                        ->danger()
                        ->body($e->getMessage())
                        ->send();

                    $this->halt(shouldRollBackDatabaseTransaction: true);
                }
            })
            ->visible(function () {
                $record = $this->getRecord();

                $user = Auth::user();

                if (in_array($record->state, [
                    OrderState::PURCHASE,
                    OrderState::DONE,
                    OrderState::CANCELED,
                ])) {
                    return false;
                }

                if ($record->isAwaitingApproval()) {
                    return false;
                }

                if ($record->usesApprovalLevels()) {
                    return true;
                }

                if ($record->state === OrderState::TO_APPROVE && ! PurchaseOrder::getOrderSettings()->enable_order_approval) {
                    return true;
                }

                if (PurchaseOrder::canUserApprove($user)) {
                    return true;
                }

                return $record->state === OrderState::DRAFT;
            });
    }
}
