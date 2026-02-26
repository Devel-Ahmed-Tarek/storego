<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class CurrencyExchangeRate extends Model
{
    public $timestamps = false;
    
    protected $fillable = [
        'from_currency',
        'to_currency',
        'rate',
        'updated_at',
    ];
    
    protected $casts = [
        'rate' => 'decimal:6',
        'updated_at' => 'datetime',
    ];
    
    /**
     * Get exchange rate for currency pair.
     */
    public static function getRate(string $fromCurrency, string $toCurrency = 'USD'): ?float
    {
        $cacheKey = "exchange_rate_{$fromCurrency}_{$toCurrency}";
        
        return Cache::remember($cacheKey, 3600, function () use ($fromCurrency, $toCurrency) {
            $rate = self::where('from_currency', $fromCurrency)
                ->where('to_currency', $toCurrency)
                ->first();
            
            return $rate ? (float) $rate->rate : null;
        });
    }
    
    /**
     * Update or create exchange rate.
     */
    public static function updateRate(string $fromCurrency, string $toCurrency, float $rate): self
    {
        $cacheKey = "exchange_rate_{$fromCurrency}_{$toCurrency}";
        Cache::forget($cacheKey);
        
        return self::updateOrCreate(
            [
                'from_currency' => $fromCurrency,
                'to_currency' => $toCurrency,
            ],
            [
                'rate' => $rate,
                'updated_at' => now(),
            ]
        );
    }
    
    /**
     * Convert amount from one currency to another.
     */
    public static function convert(float $amount, string $fromCurrency, string $toCurrency = 'USD'): ?float
    {
        if ($fromCurrency === $toCurrency) {
            return $amount;
        }
        
        $rate = self::getRate($fromCurrency, $toCurrency);
        if ($rate === null) {
            return null;
        }
        
        return $amount * $rate;
    }
}
