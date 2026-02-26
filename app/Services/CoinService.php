<?php

namespace App\Services;

use App\Models\Store;
use App\Models\Order;
use App\Models\Plan;
use App\Models\CoinTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CoinService
{
    /**
     * خصم كوينز من المتجر عند إنشاء طلب
     *
     * @param Store $store
     * @param Order $order
     * @param int $coinsPerOrder
     * @return bool
     */
    public function deductCoinsForOrder(Store $store, Order $order, int $coinsPerOrder): bool
    {
        try {
            // التحقق من الرصيد
            if ($store->coins_balance < $coinsPerOrder) {
                Log::warning('Insufficient coins balance', [
                    'store_id' => $store->id,
                    'balance' => $store->coins_balance,
                    'required' => $coinsPerOrder
                ]);
                return false;
            }

            // خصم الكوينز
            $store->decrement('coins_balance', $coinsPerOrder);
            $store->increment('used_coins', $coinsPerOrder);

            // تحديث الطلب
            $order->update([
                'coins_used' => $coinsPerOrder,
            ]);

            // إنشاء معاملة
            CoinTransaction::create([
                'store_id' => $store->id,
                'order_id' => $order->id,
                'coins_amount' => $coinsPerOrder,
                'type' => 'debit',
                'description' => "خصم {$coinsPerOrder} كوينز لطلب #{$order->order_number}",
            ]);

            Log::info('Coins deducted successfully', [
                'store_id' => $store->id,
                'order_id' => $order->id,
                'coins' => $coinsPerOrder
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to deduct coins', [
                'store_id' => $store->id,
                'order_id' => $order->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }

    /**
     * إضافة كوينز للمتجر
     *
     * @param Store $store
     * @param int $amount
     * @param string $description
     * @param User|null $user
     * @return bool
     */
    public function addCoins(Store $store, int $amount, string $description, ?User $user = null): bool
    {
        try {
            DB::beginTransaction();

            // إضافة الكوينز
            $store->increment('coins_balance', $amount);
            $store->increment('total_coins', $amount);

            // إنشاء معاملة
            CoinTransaction::create([
                'store_id' => $store->id,
                'coins_amount' => $amount,
                'type' => 'credit',
                'description' => $description,
                'created_by' => $user?->id,
            ]);

            DB::commit();
            Log::info('Coins added successfully', [
                'store_id' => $store->id,
                'amount' => $amount,
                'description' => $description
            ]);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to add coins', [
                'store_id' => $store->id,
                'amount' => $amount,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * التحقق من رصيد الكوينز
     *
     * @param Store $store
     * @param int $requiredAmount
     * @return bool
     */
    public function hasEnoughCoins(Store $store, int $requiredAmount): bool
    {
        return $store->coins_balance >= $requiredAmount;
    }

    /**
     * الحصول على رصيد الكوينز
     *
     * @param Store $store
     * @return int
     */
    public function getBalance(Store $store): int
    {
        return $store->coins_balance ?? 0;
    }

    /**
     * تهيئة الكوينز للمتجر عند الإنشاء
     * يتم استدعاؤها فقط إذا كانت الخطة تستخدم نظام الكوينز
     *
     * @param Store $store
     * @param Plan $plan
     * @return bool
     */
    public function initializeStoreCoins(Store $store, Plan $plan): bool
    {
        // التحقق من أن الخطة تستخدم نظام الكوينز
        if (!$plan->usesCoinsSystem()) {
            Log::info('Plan does not use coins system, skipping initialization', [
                'store_id' => $store->id,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name
            ]);
            return false;
        }

        $initialCoins = $plan->getInitialCoins();
        
        if ($initialCoins <= 0) {
            Log::warning('Plan uses coins but coins_amount is 0', [
                'store_id' => $store->id,
                'plan_id' => $plan->id
            ]);
            return false;
        }

        return $this->addCoins(
            $store,
            $initialCoins,
            "تهيئة الكوينز عند إنشاء المتجر - خطة: {$plan->name} ({$initialCoins} كوينز)"
        );
    }

    /**
     * الحصول على سجل المعاملات
     *
     * @param Store $store
     * @param int $limit
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getTransactionHistory(Store $store, int $limit = 50)
    {
        return CoinTransaction::where('store_id', $store->id)
            ->with(['order', 'creator'])
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * الحصول على إحصائيات الكوينز
     *
     * @param Store $store
     * @return array
     */
    public function getStatistics(Store $store): array
    {
        $transactions = CoinTransaction::where('store_id', $store->id)->get();
        $heldCoins = $store->held_coins ?? 0;
        $availableBalance = ($store->coins_balance ?? 0) - $heldCoins;

        return [
            'balance' => $store->coins_balance,
            'available_balance' => max(0, $availableBalance), // Available balance (balance - held)
            'held_coins' => $heldCoins,
            'total_coins' => $store->total_coins,
            'used_coins' => $store->used_coins,
            'total_credits' => $transactions->where('type', 'credit')->sum('coins_amount'),
            'total_debits' => $transactions->where('type', 'debit')->sum('coins_amount'),
            'transactions_count' => $transactions->count(),
        ];
    }
}
