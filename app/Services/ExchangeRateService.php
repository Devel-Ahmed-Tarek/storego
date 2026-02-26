<?php

namespace App\Services;

use App\Models\CurrencyExchangeRate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ExchangeRateService
{
    /**
     * API endpoint for exchange rates
     * Using exchangerate-api.com free tier
     */
    private const API_URL = 'https://api.exchangerate-api.com/v4/latest/USD';
    
    /**
     * Get exchange rate from API or cache
     */
    public static function getRate(string $fromCurrency, string $toCurrency = 'USD'): ?float
    {
        // If same currency, return 1
        if ($fromCurrency === $toCurrency) {
            return 1.0;
        }
        
        // Check cache first
        $cacheKey = "exchange_rate_{$fromCurrency}_{$toCurrency}";
        $cachedRate = Cache::get($cacheKey);
        
        if ($cachedRate !== null) {
            return (float) $cachedRate;
        }
        
        // Get from database
        $dbRate = CurrencyExchangeRate::getRate($fromCurrency, $toCurrency);
        if ($dbRate !== null) {
            Cache::put($cacheKey, $dbRate, 3600); // Cache for 1 hour
            return $dbRate;
        }
        
        // Fetch from API
        try {
            $rate = self::fetchFromAPI($fromCurrency, $toCurrency);
            if ($rate !== null) {
                // Save to database
                CurrencyExchangeRate::updateRate($fromCurrency, $toCurrency, $rate);
                Cache::put($cacheKey, $rate, 3600);
                return $rate;
            }
        } catch (\Exception $e) {
            Log::error('Failed to fetch exchange rate from API', [
                'from' => $fromCurrency,
                'to' => $toCurrency,
                'error' => $e->getMessage()
            ]);
        }
        
        return null;
    }
    
    /**
     * Fetch exchange rate from API
     */
    private static function fetchFromAPI(string $fromCurrency, string $toCurrency): ?float
    {
        try {
            // For USD base, we can use the free API
            if ($fromCurrency === 'USD') {
                $response = Http::timeout(10)->get(self::API_URL);
                
                if ($response->successful()) {
                    $data = $response->json();
                    $rates = $data['rates'] ?? [];
                    
                    if (isset($rates[$toCurrency])) {
                        return (float) $rates[$toCurrency];
                    }
                }
            } else {
                // For other currencies, convert via USD
                $fromToUsd = self::fetchFromAPI('USD', $fromCurrency);
                $usdToTo = self::fetchFromAPI('USD', $toCurrency);
                
                if ($fromToUsd !== null && $usdToTo !== null) {
                    // Convert: 1 FROM = 1/USD_TO_FROM * USD_TO_TO
                    return (1 / $fromToUsd) * $usdToTo;
                }
            }
        } catch (\Exception $e) {
            Log::error('Exchange rate API error', [
                'from' => $fromCurrency,
                'to' => $toCurrency,
                'error' => $e->getMessage()
            ]);
        }
        
        return null;
    }
    
    /**
     * Convert amount from one currency to another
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
    
    /**
     * Update exchange rates for all currencies
     */
    public static function updateAllRates(): void
    {
        try {
            $response = Http::timeout(10)->get(self::API_URL);
            
            if ($response->successful()) {
                $data = $response->json();
                $rates = $data['rates'] ?? [];
                
                foreach ($rates as $currency => $rate) {
                    CurrencyExchangeRate::updateRate('USD', $currency, (float) $rate);
                    Cache::forget("exchange_rate_USD_{$currency}");
                }
                
                Log::info('Exchange rates updated successfully');
            }
        } catch (\Exception $e) {
            Log::error('Failed to update exchange rates', [
                'error' => $e->getMessage()
            ]);
        }
    }
}
