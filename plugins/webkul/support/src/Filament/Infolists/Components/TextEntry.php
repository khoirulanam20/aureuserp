<?php

namespace Webkul\Support\Filament\Infolists\Components;

use BackedEnum;
use Closure;
use Filament\Infolists\Components\TextEntry as Base;
use Illuminate\Database\Eloquent\Model;

/**
 * Bound over the Filament component so every money() call shares the decimals rule of the money() helper.
 */
class TextEntry extends Base
{
    public function money(string|BackedEnum|Closure|null $currency = null, int|Closure $divideBy = 0, string|BackedEnum|Closure|null $locale = null, int|Closure|null $decimalPlaces = null): static
    {
        $decimalPlaces ??= static function (Base $component, $state, ?Model $relatedRecord) use ($currency, $divideBy): ?int {
            $parameters = ['state' => $state, 'relatedRecord' => $relatedRecord];

            $code = $component->evaluate($currency, $parameters) ?? $component->getContainer()->getDefaultCurrency();

            $divisor = $component->evaluate($divideBy, $parameters) ?: 1;

            return money_decimals($state / $divisor, $code instanceof BackedEnum ? (string) $code->value : $code);
        };

        return parent::money($currency, $divideBy, $locale, $decimalPlaces);
    }
}
