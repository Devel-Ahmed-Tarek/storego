<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\Order;
use App\Models\DropshippingStoreProduct;
use App\Models\DropshippingOrder;
use App\Models\DropshippingPendingCoin;
use App\Models\User;
use App\Services\ExchangeRateService;
use App\Services\CoinService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DropshippingService
{
    /**
     * Enable dropshipping for a product
     */
    public function enableDropshipping(Product $product, array $data): bool
    {
        try {
            $user = auth()->user();

            // Check if user's plan supports dropshipping
            if (!$user->plan || !$user->plan->supportsDropshipping()) {
                throw new \Exception(__('Your plan does not support dropshipping. Please upgrade to a plan with coins system.'));
            }

            $product->update([
                'is_dropshipping_enabled' => true,
                'dropshipping_wholesale_price' => (float) $data['wholesale_price'],
                'dropshipping_commission_percentage' => (float) $data['commission_percentage'],
                'dropshipping_available_quantity' => isset($data['available_quantity']) && $data['available_quantity'] !== '' ? (int) $data['available_quantity'] : null,
                'dropshipping_category_id' => isset($data['dropshipping_category_id']) && $data['dropshipping_category_id'] !== '' ? (int) $data['dropshipping_category_id'] : null,
            ]);

            // Refresh the product to get updated data
            $product->refresh();

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to enable dropshipping', [
                'product_id' => $product->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Disable dropshipping for a product
     */
    public function disableDropshipping(Product $product): bool
    {
        try {
            $product->update([
                'is_dropshipping_enabled' => false,
            ]);

            // Update availability for all stores that have this product
            DropshippingStoreProduct::where('product_id', $product->id)
                ->update(['is_available' => false]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to disable dropshipping', [
                'product_id' => $product->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Add dropshipping product to reseller store
     * 
     * @param Product $product The dropshipping product to add
     * @param Store $store The reseller's store
     * @param float $sellingPrice The selling price in the reseller's store currency (not supplier's currency)
     * @param int|null $dropshippingFeeId The dropshipping fee ID (optional)
     * @param int|null $categoryId The category ID from reseller's store (optional)
     * @return DropshippingStoreProduct
     */
    public function addProductToStore(Product $product, Store $store, float $sellingPrice, ?int $dropshippingFeeId = null, ?int $categoryId = null): DropshippingStoreProduct
    {
        try {
            $user = auth()->user();

            // Check if user's plan supports dropshipping
            if (!$user->plan || !$user->plan->supportsDropshipping()) {
                throw new \Exception(__('Your plan does not support dropshipping. Please upgrade to a plan with coins system.'));
            }

            // Check if product is enabled for dropshipping
            if (!$product->is_dropshipping_enabled) {
                throw new \Exception(__('This product is not available for dropshipping.'));
            }

            // Check availability
            $availableQuantity = $product->dropshipping_available_quantity ?? 0;
            $isAvailable = $availableQuantity > 0;

            // Note: selling_price is saved in the reseller's store currency
            // When creating an order, it will be converted from resellerCurrency to USD for calculations
            $dropshippingProduct = DropshippingStoreProduct::updateOrCreate(
                [
                    'store_id' => $store->id,
                    'product_id' => $product->id,
                ],
                [
                    'selling_price' => $sellingPrice, // Price in reseller's store currency
                    'dropshipping_fee_id' => null, // No fee
                    'category_id' => $categoryId, // Category selected by reseller for their store
                    'is_active' => true,
                    'is_available' => $isAvailable,
                ]
            );

            return $dropshippingProduct;
        } catch (\Exception $e) {
            Log::error('Failed to add dropshipping product to store', [
                'product_id' => $product->id,
                'store_id' => $store->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Create dropshipping order
     */
    public function createDropshippingOrder(Order $order, DropshippingStoreProduct $dropshippingProduct): DropshippingOrder
    {
        try {
            return DB::transaction(function () use ($order, $dropshippingProduct) {
                $product = $dropshippingProduct->product;
                $supplierStore = $product->store;
                $resellerStore = $dropshippingProduct->store;

                // Get currencies
                $supplierCurrency = $this->getStoreCurrency($supplierStore);
                $resellerCurrency = $this->getStoreCurrency($resellerStore);

                // Get prices
                $supplierPrice = $product->dropshipping_wholesale_price ?? $product->price;
                $resellerPrice = $dropshippingProduct->selling_price;

                // Get exchange rates
                $supplierRate = ExchangeRateService::getRate($supplierCurrency, 'USD');
                $resellerRate = ExchangeRateService::getRate($resellerCurrency, 'USD');

                if ($supplierRate === null || $resellerRate === null) {
                    throw new \Exception(__('Failed to get exchange rates'));
                }

                // Convert to USD
                $supplierPriceUsd = $supplierPrice * $supplierRate;
                $resellerPriceUsd = $resellerPrice * $resellerRate;

                // Calculate profit and commission
                $profitAmountUsd = $resellerPriceUsd - $supplierPriceUsd;
                $commissionAmountUsd = $resellerPriceUsd * ($product->dropshipping_commission_percentage / 100);

                // Convert to coins (assuming 1 USD = 1 Coin, can be configured)
                $coinRate = 1; // TODO: Make this configurable
                // Profit coins = profit only (difference between reseller and supplier price)
                $profitCoins = (int) ($profitAmountUsd * $coinRate);
                // Commission coins = commission only
                $commissionCoins = (int) ($commissionAmountUsd * $coinRate);
                // Total profit coins = profit + commission (for display purposes)
                $totalProfitCoins = $profitCoins + $commissionCoins;

                // Create dropshipping order
                $dropshippingOrder = DropshippingOrder::create([
                    'order_id' => $order->id,
                    'supplier_product_id' => $product->id,
                    'supplier_store_id' => $supplierStore->id,
                    'reseller_store_id' => $resellerStore->id,
                    'supplier_price' => $supplierPrice,
                    'supplier_currency' => $supplierCurrency,
                    'reseller_price' => $resellerPrice,
                    'reseller_currency' => $resellerCurrency,
                    'supplier_price_usd' => $supplierPriceUsd,
                    'reseller_price_usd' => $resellerPriceUsd,
                    'profit_amount_usd' => $profitAmountUsd,
                    'commission_amount_usd' => $commissionAmountUsd,
                    'profit_coins' => $totalProfitCoins, // Total profit coins (profit + commission) for display
                    'commission_coins' => $commissionCoins,
                    'exchange_rate_supplier' => $supplierRate,
                    'exchange_rate_reseller' => $resellerRate,
                    'exchange_rate_timestamp' => now(),
                    'status' => 'pending_confirmation',
                ]);

                // Create pending coins
                // Create separate pending coin for profit (difference only)
                if ($profitCoins > 0) {
                    DropshippingPendingCoin::create([
                        'dropshipping_order_id' => $dropshippingOrder->id,
                        'reseller_store_id' => $resellerStore->id,
                        'coins_amount' => $profitCoins,
                        'type' => 'profit',
                        'status' => 'pending',
                    ]);
                }

                // Create separate pending coin for commission
                if ($commissionCoins > 0) {
                    DropshippingPendingCoin::create([
                        'dropshipping_order_id' => $dropshippingOrder->id,
                        'reseller_store_id' => $resellerStore->id,
                        'coins_amount' => $commissionCoins,
                        'type' => 'commission',
                        'status' => 'pending',
                    ]);
                }

                // Note: getTotalPendingCoins() will return profitCoins + commissionCoins = totalProfitCoins

                // Decrease available quantity
                if ($product->dropshipping_available_quantity !== null) {
                    $product->decrement('dropshipping_available_quantity');

                    // Update availability for all stores
                    DropshippingStoreProduct::where('product_id', $product->id)
                        ->get()
                        ->each(function ($dsp) {
                            $dsp->updateAvailability();
                        });
                }

                return $dropshippingOrder;
            });
        } catch (\Exception $e) {
            Log::error('Failed to create dropshipping order', [
                'order_id' => $order->id,
                'dropshipping_product_id' => $dropshippingProduct->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    /**
     * Confirm dropshipping order (supplier confirms)
     */
    public function confirmOrder(DropshippingOrder $dropshippingOrder): bool
    {
        return DB::transaction(function () use ($dropshippingOrder) {
            // Check if order can be confirmed (supplier needs coins to confirm)
            // This now checks for both coins_per_order AND profit coins
            if (!$dropshippingOrder->canBeConfirmed()) {
                $supplierStore = $dropshippingOrder->supplierStore;
                $plan = $supplierStore->user->plan;
                $coinsPerOrder = $plan->getCoinsPerOrder();
                $totalPendingCoins = $dropshippingOrder->getTotalPendingCoins();
                $totalRequired = $coinsPerOrder + $totalPendingCoins;

                $supplierBalance = $supplierStore->coins_balance ?? 0;
                $supplierHeld = $supplierStore->held_coins ?? 0;
                $availableBalance = $supplierBalance - $supplierHeld;

                // Create exception with translation data
                // Store the data so it can be retranslated in the controller with correct locale
                $exception = new \Exception('SUPPLIER_INSUFFICIENT_COINS');
                $exception->available = $availableBalance;
                $exception->required = $totalRequired;
                $exception->order = $coinsPerOrder;
                $exception->profit = $totalPendingCoins;
                throw $exception;
            }

            $supplierStore = $dropshippingOrder->supplierStore;
            $resellerStore = $dropshippingOrder->resellerStore;
            $plan = $supplierStore->user->plan;

            // Hold profit coins from supplier (س) - these are the reseller's (ص) profit
            // Profit coins are deducted from supplier's balance and held until delivery
            $totalPendingCoins = $dropshippingOrder->getTotalPendingCoins();
            if ($totalPendingCoins > 0) {
                // Deduct profit coins from supplier's balance and hold them
                // These will be transferred to reseller upon delivery
                $supplierStore->decrement('coins_balance', $totalPendingCoins);
                $supplierStore->increment('held_coins', $totalPendingCoins);

                // Update pending coins status to 'held'
                $dropshippingOrder->pendingCoins()
                    ->where('status', 'pending')
                    ->update(['status' => 'held']);

                // Create transaction record for deduction from supplier
                \App\Models\CoinTransaction::create([
                    'store_id' => $supplierStore->id,
                    'order_id' => $dropshippingOrder->order_id ?? null,
                    'coins_amount' => $totalPendingCoins,
                    'type' => 'debit',
                    'description' => "خصم كوينز ربحية معلقة للتاجر - طلب دروب شيبنج #{$dropshippingOrder->order_id}",
                ]);
            }

            // Deduct coins from supplier (for confirming the order)
            $coinService = new CoinService();
            $coinService->deductCoinsForOrder(
                $supplierStore,
                $dropshippingOrder->order,
                $plan->getCoinsPerOrder()
            );

            // Update order status
            $dropshippingOrder->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ]);

            return true;
        });
    }

    /**
     * Confirm delivery (release pending coins)
     * Can be called for 'shipped' orders (manual) or 'delivered' orders (automatic from SideUp)
     */
    public function confirmDelivery(DropshippingOrder $dropshippingOrder): bool
    {
        return DB::transaction(function () use ($dropshippingOrder) {
            // Allow both 'shipped' (manual confirmation) and 'delivered' (automatic from SideUp)
            if (!in_array($dropshippingOrder->status, ['shipped', 'delivered'])) {
                throw new \Exception(__('Order must be shipped before delivery confirmation'));
            }

            // Check if profits were already distributed (prevent double distribution)
            $pendingCoins = $dropshippingOrder->pendingCoins()
                ->whereIn('status', ['pending', 'held'])
                ->get();

            // If no pending coins, profits were already distributed
            if ($pendingCoins->isEmpty()) {
                Log::info('Profits already distributed for order', [
                    'order_id' => $dropshippingOrder->id,
                ]);
                return true;
            }

            // Release all pending/held coins
            foreach ($pendingCoins as $pendingCoin) {
                $pendingCoin->release();
            }

            // Update order status (if not already delivered)
            if ($dropshippingOrder->status !== 'delivered') {
                $dropshippingOrder->update([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                ]);
            } elseif (!$dropshippingOrder->delivered_at) {
                // Status is delivered but no timestamp
                $dropshippingOrder->update([
                    'delivered_at' => now(),
                ]);
            }

            return true;
        });
    }

    /**
     * Get store currency
     */
    public function getStoreCurrency(?Store $store): string
    {
        if (!$store || !$store->user_id) {
            return 'USD'; // Default currency if store is null or has no user
        }

        try {
            // Get currency from store settings or default to USD
            $settings = \App\Models\Setting::getUserSettings($store->user_id, $store->id);
            return $settings['defaultCurrency'] ?? 'USD';
        } catch (\Exception $e) {
            Log::warning('Failed to get store currency', [
                'store_id' => $store->id ?? null,
                'user_id' => $store->user_id ?? null,
                'error' => $e->getMessage()
            ]);
            return 'USD'; // Default currency on error
        }
    }
}
