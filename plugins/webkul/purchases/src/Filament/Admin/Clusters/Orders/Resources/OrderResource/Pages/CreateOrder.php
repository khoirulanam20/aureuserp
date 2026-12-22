<?php

namespace Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\OrderResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Webkul\Purchase\Facades\PurchaseOrder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\OrderResource;
use Webkul\Purchase\Models\Product;
use Webkul\Purchase\Services\ProcurementPurchaser;
use Webkul\Support\Filament\Concerns\HandlesCrossCompanyException;
use Webkul\Support\Filament\Concerns\HasRepeaterColumnManager;

class CreateOrder extends CreateRecord
{
    use HandlesCrossCompanyException;
    use HasRepeaterColumnManager;

    protected ?bool $hasDatabaseTransactions = true;

    protected static string $resource = OrderResource::class;

    public function getSubNavigation(): array
    {
        if (filled($cluster = static::getCluster())) {
            return $this->generateNavigationItems($cluster::getClusteredComponents());
        }

        return [];
    }

    /**
     * Prefill the new order from a "Create Purchase" link (product_id, qty and origin query parameters).
     */
    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $this->form->fill();

        $product = request()->integer('product_id') ? Product::query()->find(request()->integer('product_id')) : null;

        if ($product) {
            $defaults = app(ProcurementPurchaser::class)->formDefaults(
                $product,
                max((float) request()->input('qty', 1), 0.0001),
                request()->string('origin')->toString() ?: null,
            );

            $lines = Arr::pull($defaults, 'products');

            $this->form->fill(array_merge($this->form->getRawState(), array_filter($defaults, fn (mixed $value): bool => filled($value))));

            $this->data['products'] = collect($lines)->keyBy(fn (): string => (string) Str::uuid())->all();
        }

        $this->callHook('afterFill');
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotification(): Notification
    {
        return Notification::make()
            ->success()
            ->title(__('purchases::filament/admin/clusters/orders/resources/order/pages/create-order.notification.title'))
            ->body(__('purchases::filament/admin/clusters/orders/resources/order/pages/create-order.notification.body'));
    }

    protected function afterCreate(): void
    {
        try {
            PurchaseOrder::computePurchaseOrder($this->getRecord());
        } catch (\Exception $e) {
            Notification::make()
                ->danger()
                ->body($e->getMessage())
                ->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }
    }
}
