<?php

namespace Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Webkul\Manufacturing\Services\SaleOrderManufacturer;
use Webkul\PluginManager\Package;
use Webkul\Sale\Enums\OrderState;
use Webkul\Sale\Models\Order;

class CreateManufacturingOrdersAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'orders.sales.create-manufacturing-orders';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('sales::filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.title'))
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('sales::filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.modal.heading'))
            ->modalDescription(__('sales::filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.modal.description'))
            ->visible(fn (Order $record): bool => Package::isPluginInstalled('manufacturing') && $record->state === OrderState::SALE)
            ->action(function (Order $record): void {
                ['created' => $created, 'skipped' => $skipped] = app(SaleOrderManufacturer::class)->createFor($record);

                $notification = $created->isEmpty()
                    ? Notification::make()->warning()->title(__('sales::filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.notification.nothing-created.title'))
                    : Notification::make()->success()->title(__('sales::filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.notification.created.title', [
                        'count' => $created->count(),
                    ]));

                if ($skipped->isNotEmpty()) {
                    $notification->body(__('sales::filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.notification.skipped', [
                        'products' => $skipped->implode(', '),
                    ]));
                }

                $notification->send();
            });
    }
}
