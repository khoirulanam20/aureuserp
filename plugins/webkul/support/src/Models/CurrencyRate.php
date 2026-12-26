<?php

namespace Webkul\Support\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Webkul\Security\Models\User;
use Webkul\Support\Database\Factories\CurrencyRateFactory;

class CurrencyRate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'rate',
        'currency_id',
        'creator_id',
        'company_id',
        'created_at',
    ];

    protected $casts = [
        'name' => 'date',
        'rate' => 'decimal:15',
    ];

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function getInverseRateAttribute()
    {
        if ($this->rate == 0) {
            return null;
        }

        return 1 / $this->rate;
    }

    /**
     * The same rate seen from the other currency (16000 becomes 0.0000625), written out without an exponent. A rate is
     * stored with 15 digits; reading it back uses 9, so 16350 does not return as 16350.0000001.
     */
    public static function invert(float $value, int $digits = 9): string
    {
        $inverse = 1 / $value;

        $decimals = max(0, min(15, $digits - 1 - (int) floor(log10($inverse))));

        return static::trimZeros(number_format($inverse, $decimals, '.', ''));
    }

    public static function trimZeros(string $rate): string
    {
        return str_contains($rate, '.') ? rtrim(rtrim($rate, '0'), '.') : $rate;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($currencyRate) {
            $currencyRate->creator_id ??= Auth::id();
        });
    }

    protected static function newFactory(): CurrencyRateFactory
    {
        return CurrencyRateFactory::new();
    }
}
