<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Store;
use App\Services\CoinService;

class CheckCoinsBalance
{
    protected $coinService;

    public function __construct(CoinService $coinService)
    {
        $this->coinService = $coinService;
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // التحقق من وجود store_id في الطلب
        $storeId = $request->input('store_id') ?? $request->route('storeId');
        
        if (!$storeId) {
            return response()->json([
                'error' => __('Store ID is required')
            ], 400);
        }

        $store = Store::find($storeId);
        
        if (!$store) {
            return response()->json([
                'error' => __('Store not found')
            ], 404);
        }

        // التحقق من وجود خطة مفعلة للكوينز
        $plan = $store->user->plan;
        
        if (!$plan || !$plan->enable_coins) {
            // إذا لم تكن الخطة تدعم الكوينز، اترك الطلب يمر
            return $next($request);
        }

        // التحقق من رصيد الكوينز
        $coinsPerOrder = $plan->coins_per_order ?? 1;
        
        if (!$this->coinService->hasEnoughCoins($store, $coinsPerOrder)) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'error' => __('Insufficient coins balance. Please purchase additional coins.'),
                    'balance' => $store->coins_balance,
                    'required' => $coinsPerOrder
                ], 402); // 402 Payment Required
            }

            return redirect()->back()->with('error', __('Insufficient coins balance. Please purchase additional coins.'));
        }

        return $next($request);
    }
}
