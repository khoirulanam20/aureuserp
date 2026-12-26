<?php

namespace Webkul\Sale\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderState: string implements HasColor, HasLabel
{
    case DRAFT = 'draft';

    case SENT = 'sent';

    case TO_APPROVE = 'to_approve';

    case SALE = 'sale';

    case CANCEL = 'cancel';

    public function getLabel(): string
    {
        return match ($this) {
            self::DRAFT      => __('sales::enums/order-state.draft'),
            self::SENT       => __('sales::enums/order-state.sent'),
            self::TO_APPROVE => __('sales::enums/order-state.to_approve'),
            self::SALE       => __('sales::enums/order-state.sale'),
            self::CANCEL     => __('sales::enums/order-state.cancel'),
        };
    }

    public static function options(): array
    {
        return [
            self::DRAFT->value      => __('sales::enums/order-state.draft'),
            self::SENT->value       => __('sales::enums/order-state.sent'),
            self::TO_APPROVE->value => __('sales::enums/order-state.to_approve'),
            self::SALE->value       => __('sales::enums/order-state.sale'),
            self::CANCEL->value     => __('sales::enums/order-state.cancel'),
        ];
    }

    public function getColor(): ?string
    {
        return match ($this) {
            self::DRAFT      => 'gray',
            self::SENT       => 'warning',
            self::TO_APPROVE => 'info',
            self::SALE       => 'success',
            self::CANCEL     => 'danger',
        };
    }
}
