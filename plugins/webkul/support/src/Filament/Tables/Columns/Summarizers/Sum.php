<?php

namespace Webkul\Support\Filament\Tables\Columns\Summarizers;

use BackedEnum;
use Closure;
use Filament\Tables\Columns\Summarizers\Sum as Base;
use Filament\Tables\Columns\Summarizers\Summarizer;

/**
 * Bound over the Filament summarizer so every money() call shares the decimals rule of the money() helper.
 */
class Sum extends Base
{
    public function money(string|BackedEnum|Closure|null $currency = null, int $divideBy = 0, string|BackedEnum|Closure|null $locale = null, int|Closure|null $decimalPlaces = null): static
    {
        if ($decimalPlaces !== null) {
            return parent::money($currency, $divideBy, $locale, $decimalPlaces);
        }

        return $this->formatStateUsing(static function ($state, Summarizer $summarizer) use ($currency, $divideBy, $locale): ?string {
            if (blank($state)) {
                return null;
            }

            if (! is_numeric($state)) {
                return $state;
            }

            $code = $summarizer->evaluate($currency) ?? $summarizer->getTable()->getDefaultCurrency();

            $code = $code instanceof BackedEnum ? (string) $code->value : $code;

            $numberLocale = $summarizer->evaluate($locale) ?? $summarizer->getTable()->getDefaultNumberLocale() ?? number_locale();

            $numberLocale = $numberLocale instanceof BackedEnum ? (string) $numberLocale->value : $numberLocale;

            return money((float) $state, $code, $divideBy, $numberLocale);
        });
    }
}
