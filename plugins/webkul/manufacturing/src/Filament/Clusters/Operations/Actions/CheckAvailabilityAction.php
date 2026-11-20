<?php

namespace Webkul\Manufacturing\Filament\Clusters\Operations\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Component;
use Webkul\Inventory\Enums\MoveState;
use Webkul\Manufacturing\Enums\ManufacturingOrderState;
use Webkul\Manufacturing\Facades\Manufacturing as ManufacturingFacade;
use Webkul\Manufacturing\Models\Order;

class CheckAvailabilityAction extends Action
{
    protected bool|Closure $hasDatabaseTransactions = true;

    public static function getDefaultName(): ?string
    {
        return 'manufacturing.order.check_availability';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('manufacturing::filament/clusters/operations/actions/check-availability.label'))
            ->action(function (Order $record, Component $livewire): void {
                ManufacturingFacade::checkAvailabilityManufacturingOrder($record);

                $record->refresh();

                $livewire->updateForm();

                Notification::make()
                    ->success()
                    ->title(__('manufacturing::filament/clusters/operations/actions/check-availability.notification.success.title'))
                    ->body(__('manufacturing::filament/clusters/operations/actions/check-availability.notification.success.body'))
                    ->send();
            })
            ->hidden(function () {
                if (! in_array($this->getRecord()->state, [ManufacturingOrderState::CONFIRMED, ManufacturingOrderState::PROGRESS])) {
                    return true;
                }

                return ! $this->getRecord()->rawMaterialMoves->contains(fn ($move) => in_array($move->state, [
                    MoveState::WAITING,
                    MoveState::CONFIRMED,
                    MoveState::PARTIALLY_ASSIGNED,
                ]));
            });
    }
}
