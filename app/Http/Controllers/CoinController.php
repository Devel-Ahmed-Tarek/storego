<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\Plan;
use App\Models\CoinTransaction;
use App\Models\CoinPurchase;
use App\Models\DropshippingPendingCoin;
use App\Models\User;
use App\Services\CoinService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class CoinController extends Controller
{
    protected $coinService;

    public function __construct(CoinService $coinService)
    {
        $this->coinService = $coinService;
    }

    /**
     * عرض صفحة إدارة الكوينز
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return redirect()->route('stores.index')
                ->with('error', __('Please select a store first'));
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        // التحقق من تفعيل نظام الكوينز
        if (!$plan || !$plan->enable_coins) {
            return redirect()->route('dashboard')
                ->with('error', __('Coins system is not enabled for your plan'));
        }

        $statistics = $this->coinService->getStatistics($store);

        // Pagination للـ transactions
        $transactionsPerPage = $request->get('transactions_per_page', 10);
        $transactionsPage = $request->get('transactions_page', 1);

        $transactionsQuery = CoinTransaction::where('store_id', $store->id)
            ->with('order')
            ->orderBy('created_at', 'desc');

        $transactions = $transactionsQuery->paginate($transactionsPerPage, ['*'], 'transactions_page')
            ->withQueryString();

        // Format transactions for frontend
        $transactions->getCollection()->transform(function ($transaction) {
            return [
                'id' => $transaction->id,
                'coins_amount' => $transaction->coins_amount,
                'type' => $transaction->type,
                'description' => $transaction->description,
                'created_at' => $transaction->created_at->toDateTimeString(),
                'order' => $transaction->order ? [
                    'id' => $transaction->order->id,
                    'order_number' => $transaction->order->order_number,
                ] : null,
            ];
        });

        // Pagination لطلبات شراء الكوينز
        $purchasesPerPage = $request->get('purchases_per_page', 10);
        $purchasesPage = $request->get('purchases_page', 1);

        $coinPurchases = CoinPurchase::where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate($purchasesPerPage, ['*'], 'purchases_page')
            ->withQueryString();

        // Format coin purchases for frontend
        $coinPurchases->getCollection()->transform(function ($purchase) {
            return [
                'id' => $purchase->id,
                'coins_amount' => $purchase->coins_amount,
                'amount' => $purchase->amount,
                'currency' => $purchase->currency,
                'payment_method' => $purchase->payment_method,
                'status' => $purchase->status,
                'receipt_number' => $purchase->receipt_number,
                'receipt_notes' => $purchase->receipt_notes,
                'rejection_reason' => $purchase->rejection_reason,
                'created_at' => $purchase->created_at->toDateTimeString(),
                'approved_at' => $purchase->approved_at?->toDateTimeString(),
                'rejected_at' => $purchase->rejected_at?->toDateTimeString(),
            ];
        });

        // Get held coins from dropshipping orders
        $heldCoins = DropshippingPendingCoin::where('reseller_store_id', $store->id)
            ->whereIn('status', ['pending', 'held'])
            ->with(['dropshippingOrder.order', 'dropshippingOrder.supplierProduct', 'dropshippingOrder.supplierStore'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($pendingCoin) {
                $order = $pendingCoin->dropshippingOrder;
                return [
                    'id' => $pendingCoin->id,
                    'coins_amount' => $pendingCoin->coins_amount,
                    'type' => $pendingCoin->type, // 'profit' or 'commission'
                    'status' => $pendingCoin->status, // 'pending' or 'held'
                    'created_at' => $pendingCoin->created_at->toDateTimeString(),
                    'order' => $order->order ? [
                        'id' => $order->order->id,
                        'order_number' => $order->order->order_number,
                    ] : null,
                    'dropshipping_order' => [
                        'id' => $order->id,
                        'status' => $order->status,
                        'product_name' => $order->supplierProduct->name ?? 'N/A',
                        'supplier_store' => $order->supplierStore->name ?? 'N/A',
                    ],
                ];
            });

        return Inertia::render('coins/index', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'coins_balance' => $store->coins_balance,
                'total_coins' => $store->total_coins,
                'used_coins' => $store->used_coins,
                'held_coins' => $store->held_coins ?? 0,
            ],
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'coins_per_order' => $plan->coins_per_order,
                'enable_coins' => $plan->enable_coins,
            ],
            'statistics' => $statistics,
            'transactions' => $transactions,
            'coinPurchases' => $coinPurchases,
            'heldCoins' => $heldCoins,
            'filters' => $request->only(['transactions_page', 'transactions_per_page', 'purchases_page', 'purchases_per_page']),
        ]);
    }

    /**
     * عرض صفحة شراء الكوينز
     */
    public function showPurchase(Request $request)
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return redirect()->route('stores.index')
                ->with('error', __('Please select a store first'));
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        // التحقق من تفعيل نظام الكوينز
        if (!$plan || !$plan->enable_coins) {
            return redirect()->route('dashboard')
                ->with('error', __('Coins system is not enabled for your plan'));
        }

        // الحصول على إعدادات الدفع
        // للكوينز، نستخدم إعدادات SuperAdmin لأنها تابعة للنظام وليست للمتجر
        $superAdmin = User::where('type', 'superadmin')->orWhere('type', 'super admin')->first();
        $superAdminId = $superAdmin ? $superAdmin->id : null;

        $paymentSettings = getPaymentSettings($superAdminId);

        // الحصول على سعر الكوينز (افتراضي: 1$ = 10 كوينز)
        // يمكن جعله قابل للتعديل من إعدادات Admin لاحقاً
        $coinsPrice = 10; // 10 كوينز لكل دولار

        // الحصول على العملة الافتراضية
        $settings = settings($superAdminId);
        $currency = $settings['defaultCurrency'] ?? 'USD';

        // الحصول على جميع طرق الدفع المتاحة من النظام
        $enabledPaymentMethods = getEnabledPaymentMethods($superAdminId);

        // بناء قائمة طرق الدفع مع الأسماء المناسبة
        $paymentMethods = [];

        // إضافة طريقة الدفع اليدوي دائماً (للاختبار والإدارة)
        $paymentMethods[] = [
            'id' => 'manual',
            'name' => 'دفع يدوي',
            'label' => 'دفع يدوي (إضافة مباشرة)',
            'enabled' => true,
            'description' => 'إضافة الكوينز مباشرة بدون دفع حقيقي',
            'icon' => 'CreditCard'
        ];

        // إضافة طرق الدفع المتاحة من النظام
        $paymentMethodLabels = [
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            'razorpay' => 'Razorpay',
            'mercadopago' => 'Mercado Pago',
            'paystack' => 'Paystack',
            'flutterwave' => 'Flutterwave',
            'bank' => 'تحويل بنكي',
            'paytabs' => 'PayTabs',
            'skrill' => 'Skrill',
            'coingate' => 'CoinGate',
            'payfast' => 'PayFast',
            'tap' => 'Tap Payments',
            'xendit' => 'Xendit',
            'paytr' => 'PayTR',
            'mollie' => 'Mollie',
            'toyyibpay' => 'ToyyibPay',
            'cashfree' => 'Cashfree',
            'iyzipay' => 'Iyzipay',
            'benefit' => 'Benefit',
            'ozow' => 'Ozow',
            'easebuzz' => 'Easebuzz',
            'khalti' => 'Khalti',
            'authorizenet' => 'Authorize.Net',
            'fedapay' => 'FedaPay',
            'payhere' => 'PayHere',
            'cinetpay' => 'CinetPay',
            'paymentwall' => 'PaymentWall',
            'whatsapp' => 'WhatsApp',
            'telegram' => 'Telegram',
        ];

        foreach ($enabledPaymentMethods as $method => $config) {
            if ($config['enabled']) {
                $paymentMethods[] = [
                    'id' => $method,
                    'name' => $paymentMethodLabels[$method] ?? ucfirst(str_replace('_', ' ', $method)),
                    'label' => $paymentMethodLabels[$method] ?? ucfirst(str_replace('_', ' ', $method)),
                    'enabled' => true,
                    'description' => $method === 'bank' ? 'سيتم إضافة الكوينز بعد تأكيد التحويل' : 'دفع آمن عبر ' . ($paymentMethodLabels[$method] ?? $method),
                    'config' => $config,
                    'icon' => $method === 'bank' ? 'Banknote' : 'CreditCard'
                ];
            }
        }

        return Inertia::render('coins/purchase', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'coins_balance' => $store->coins_balance,
            ],
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'coins_per_order' => $plan->coins_per_order,
            ],
            'coinsPrice' => $coinsPrice, // عدد الكوينز لكل وحدة عملة
            'currency' => $currency,
            'paymentMethods' => array_values($paymentMethods),
        ]);
    }

    /**
     * شراء كوينز إضافية
     */
    public function purchase(Request $request)
    {
        $validated = $request->validate([
            'store_id' => 'required|exists:stores,id',
            'amount' => 'required|integer|min:1',
            'payment_method' => 'required|string',
            'payment_method_id' => 'required_if:payment_method,stripe|string',
            'cardholder_name' => 'required_if:payment_method,stripe|string',
            'receipt_number' => 'nullable|string|max:255',
            'receipt_notes' => 'nullable|string|max:1000',
        ]);

        $user = Auth::user();
        $store = Store::findOrFail($request->store_id);

        // التحقق من الملكية
        if ($store->user_id !== $user->id) {
            return back()->withErrors(['error' => __('Unauthorized')]);
        }

        $plan = $store->user->plan;
        if (!$plan || !$plan->enable_coins) {
            return back()->withErrors(['error' => __('Coins system is not enabled')]);
        }

        // التحقق من الصلاحيات - يتم التحقق عبر Middleware بالفعل

        // الحصول على إعدادات الدفع
        $paymentSettings = getPaymentSettings($user->id, $store->id);
        $coinsPrice = $paymentSettings['coins_price'] ?? 10; // 10 كوينز لكل دولار
        $currency = $paymentSettings['defaultCurrency'] ?? 'USD';

        // حساب المبلغ المطلوب
        $amountToPay = $request->amount / $coinsPrice;

        // إنشاء سجل شراء
        $coinPurchase = CoinPurchase::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'coins_amount' => $validated['amount'],
            'amount' => $amountToPay,
            'currency' => $currency,
            'payment_method' => $validated['payment_method'],
            'status' => 'pending',
            'receipt_number' => $validated['receipt_number'] ?? null,
            'receipt_notes' => $validated['receipt_notes'] ?? null,
        ]);

        // معالجة الدفع حسب الطريقة
        // ملاحظة: manual و bank كلاهما يحتاج إلى موافقة الادمن
        // معالجة الدفع من بوابات الدفع المختلفة
        return $this->processPaymentGateway($request, $coinPurchase, $store, $user, $amountToPay, $currency);
    }

    /**
     * معالجة الدفع من بوابات الدفع المختلفة
     */
    private function processPaymentGateway(Request $request, CoinPurchase $coinPurchase, Store $store, User $user, float $amount, string $currency)
    {
        $paymentMethod = $request->payment_method;

        try {
            Log::info('Processing coin purchase payment', [
                'coin_purchase_id' => $coinPurchase->id,
                'payment_method' => $paymentMethod,
                'amount' => $amount,
                'currency' => $currency,
            ]);

            switch ($paymentMethod) {
                case 'stripe':
                    return $this->processStripePayment($request, $coinPurchase, $store, $user, $amount, $currency);

                case 'paypal':
                    return $this->processPayPalPayment($request, $coinPurchase, $store, $user, $amount, $currency);

                case 'razorpay':
                    return $this->processRazorpayPayment($request, $coinPurchase, $store, $user, $amount, $currency);

                case 'paystack':
                    return $this->processPaystackPayment($request, $coinPurchase, $store, $user, $amount, $currency);

                case 'bank':
                case 'manual':
                    return $this->processBankPayment($request, $coinPurchase, $store, $user, $amount, $currency);

                default:
                    Log::warning('Unsupported payment method for coins', [
                        'coin_purchase_id' => $coinPurchase->id,
                        'payment_method' => $paymentMethod,
                    ]);

                    $coinPurchase->update([
                        'status' => 'failed',
                        'notes' => 'Payment method not supported: ' . $paymentMethod
                    ]);
                    return back()->withErrors(['error' => __('Payment method :method not supported yet', ['method' => $paymentMethod])]);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error in coin purchase payment', [
                'coin_purchase_id' => $coinPurchase->id,
                'payment_method' => $paymentMethod,
                'errors' => $e->errors(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Validation error: ' . json_encode($e->errors())
            ]);

            return back()->withErrors($e->errors());
        } catch (\Exception $e) {
            Log::error('Coin purchase payment failed', [
                'coin_purchase_id' => $coinPurchase->id,
                'payment_method' => $paymentMethod,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Payment processing error: ' . $e->getMessage()
            ]);

            return back()->withErrors([
                'error' => __('Payment processing failed: :error', ['error' => $e->getMessage()])
            ]);
        }
    }

    /**
     * معالجة الدفع عبر Stripe
     */
    private function processStripePayment(Request $request, CoinPurchase $coinPurchase, Store $store, User $user, float $amount, string $currency)
    {
        $request->validate([
            'payment_method_id' => 'required|string',
            'cardholder_name' => 'nullable|string',
        ]);

        // الحصول على إعدادات Stripe من SuperAdmin
        $superAdmin = User::where('type', 'superadmin')->orWhere('type', 'super admin')->first();
        if (!$superAdmin) {
            $coinPurchase->update(['status' => 'failed', 'notes' => 'SuperAdmin not found']);
            return back()->withErrors(['error' => __('System configuration error')]);
        }

        $paymentSettings = getPaymentSettings($superAdmin->id);
        $stripeSecret = $paymentSettings['stripe_secret'] ?? null;
        $stripeKey = $paymentSettings['stripe_key'] ?? null;

        if (!$stripeSecret || !$stripeKey) {
            Log::error('Stripe not configured for coins purchase', [
                'coin_purchase_id' => $coinPurchase->id,
                'superadmin_id' => $superAdmin->id,
                'has_secret' => !empty($stripeSecret),
                'has_key' => !empty($stripeKey),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Stripe not configured - missing keys'
            ]);
            return back()->withErrors(['error' => __('Stripe not configured. Please contact administrator.')]);
        }

        if (!str_starts_with($stripeSecret, 'sk_')) {
            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Invalid Stripe secret key format'
            ]);
            return back()->withErrors(['error' => __('Invalid Stripe secret key format')]);
        }

        try {
            \Stripe\Stripe::setApiKey($stripeSecret);

            // إنشاء return URL للعودة بعد إكمال الدفع
            $returnUrl = url(route('coins.index'));

            $paymentIntent = \Stripe\PaymentIntent::create([
                'amount' => (int)($amount * 100), // Convert to cents
                'currency' => strtolower($currency),
                'payment_method' => $request->payment_method_id,
                'confirmation_method' => 'manual',
                'confirm' => true,
                'return_url' => $returnUrl, // مطلوب عند confirmation
                'description' => "Purchase {$coinPurchase->coins_amount} coins for store: {$store->name}",
                'metadata' => [
                    'coin_purchase_id' => $coinPurchase->id,
                    'store_id' => $store->id,
                    'user_id' => $user->id,
                ],
            ]);

            // التحقق من حالة PaymentIntent
            if ($paymentIntent->status === 'succeeded') {
                // إضافة الكوينز
                $success = $this->coinService->addCoins(
                    $store,
                    $coinPurchase->coins_amount,
                    "شراء {$coinPurchase->coins_amount} كوينز إضافية - طريقة الدفع: Stripe",
                    $user
                );

                if ($success) {
                    $coinPurchase->update([
                        'status' => 'completed',
                        'payment_id' => $paymentIntent->id,
                        'transaction_id' => $paymentIntent->charges->data[0]->id ?? $paymentIntent->id,
                        'payment_data' => json_encode($paymentIntent->toArray()),
                    ]);

                    Log::info('Coins purchased successfully via Stripe', [
                        'coin_purchase_id' => $coinPurchase->id,
                        'payment_intent_id' => $paymentIntent->id,
                        'coins_amount' => $coinPurchase->coins_amount,
                        'store_id' => $store->id,
                    ]);

                    return redirect()->route('coins.index')
                        ->with('success', __('Coins purchased successfully via Stripe. Your new balance is :balance', [
                            'balance' => $store->fresh()->coins_balance
                        ]));
                } else {
                    Log::error('Failed to add coins after successful payment', [
                        'coin_purchase_id' => $coinPurchase->id,
                        'payment_intent_id' => $paymentIntent->id,
                    ]);
                }
            } elseif ($paymentIntent->status === 'requires_action' || $paymentIntent->status === 'requires_source_action') {
                // إذا كان يحتاج إجراء إضافي (مثل 3D Secure)
                Log::info('PaymentIntent requires additional action', [
                    'coin_purchase_id' => $coinPurchase->id,
                    'payment_intent_id' => $paymentIntent->id,
                    'status' => $paymentIntent->status,
                    'next_action' => $paymentIntent->next_action->type ?? null,
                ]);

                // حفظ client_secret للاستخدام في Frontend
                $coinPurchase->update([
                    'status' => 'pending',
                    'payment_id' => $paymentIntent->id,
                    'notes' => 'Requires additional action: ' . ($paymentIntent->next_action->type ?? $paymentIntent->status),
                    'payment_data' => json_encode([
                        'client_secret' => $paymentIntent->client_secret,
                        'status' => $paymentIntent->status,
                        'next_action' => $paymentIntent->next_action ?? null,
                    ]),
                ]);

                // إرجاع client_secret للـ Frontend للتعامل مع 3D Secure
                return back()->with([
                    'requires_action' => true,
                    'client_secret' => $paymentIntent->client_secret,
                    'payment_intent_id' => $paymentIntent->id,
                ])->withInput();
            }

            // إذا لم تنجح ولم تتطلب إجراء إضافي
            $coinPurchase->update([
                'status' => 'failed',
                'payment_id' => $paymentIntent->id,
                'notes' => 'Payment intent status: ' . $paymentIntent->status
            ]);

            Log::warning('Stripe payment intent not succeeded', [
                'coin_purchase_id' => $coinPurchase->id,
                'payment_intent_id' => $paymentIntent->id,
                'status' => $paymentIntent->status,
            ]);

            return back()->withErrors(['error' => __('Payment failed. Status: :status', ['status' => $paymentIntent->status])]);
        } catch (\Stripe\Exception\CardException $e) {
            Log::error('Stripe card error for coins purchase', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
                'error_code' => $e->getStripeCode(),
                'decline_code' => $e->getDeclineCode(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'payment_id' => $e->getStripeCode() ?? 'card_error',
                'notes' => 'Stripe card error: ' . $e->getMessage()
            ]);

            $errorMessage = $e->getError()?->message ?? $e->getMessage() ?? __('Payment failed. Please check your card details.');
            return back()->withErrors(['error' => $errorMessage]);
        } catch (\Stripe\Exception\RateLimitException $e) {
            Log::error('Stripe rate limit error', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Stripe rate limit error: ' . $e->getMessage()
            ]);
            return back()->withErrors(['error' => __('Too many requests. Please try again later.')]);
        } catch (\Stripe\Exception\InvalidRequestException $e) {
            Log::error('Stripe invalid request error', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Stripe invalid request: ' . $e->getMessage()
            ]);
            return back()->withErrors(['error' => __('Invalid payment request. Please try again.')]);
        } catch (\Stripe\Exception\AuthenticationException $e) {
            Log::error('Stripe authentication error', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Stripe authentication error: ' . $e->getMessage()
            ]);
            return back()->withErrors(['error' => __('Payment gateway authentication failed. Please contact administrator.')]);
        } catch (\Stripe\Exception\ApiConnectionException $e) {
            Log::error('Stripe API connection error', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Stripe API connection error: ' . $e->getMessage()
            ]);
            return back()->withErrors(['error' => __('Network error. Please check your connection and try again.')]);
        } catch (\Stripe\Exception\ApiErrorException $e) {
            Log::error('Stripe API error', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'Stripe API error: ' . $e->getMessage()
            ]);
            return back()->withErrors(['error' => __('Payment gateway error. Please try again later.')]);
        } catch (\Exception $e) {
            Log::error('General error in Stripe coins payment', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $coinPurchase->update([
                'status' => 'failed',
                'notes' => 'General error: ' . $e->getMessage()
            ]);
            return back()->withErrors(['error' => __('Payment processing failed. Error: :error', ['error' => $e->getMessage()])]);
        }
    }

    /**
     * معالجة الدفع عبر PayPal
     */
    private function processPayPalPayment(Request $request, CoinPurchase $coinPurchase, Store $store, User $user, float $amount, string $currency)
    {
        // TODO: تنفيذ معالجة PayPal
        $coinPurchase->update(['status' => 'failed', 'notes' => 'PayPal payment not implemented yet']);
        return back()->withErrors(['error' => __('PayPal payment not implemented yet')]);
    }

    /**
     * معالجة الدفع عبر Razorpay
     */
    private function processRazorpayPayment(Request $request, CoinPurchase $coinPurchase, Store $store, User $user, float $amount, string $currency)
    {
        // TODO: تنفيذ معالجة Razorpay
        $coinPurchase->update(['status' => 'failed', 'notes' => 'Razorpay payment not implemented yet']);
        return back()->withErrors(['error' => __('Razorpay payment not implemented yet')]);
    }

    /**
     * معالجة الدفع عبر Paystack
     */
    private function processPaystackPayment(Request $request, CoinPurchase $coinPurchase, Store $store, User $user, float $amount, string $currency)
    {
        // TODO: تنفيذ معالجة Paystack
        $coinPurchase->update(['status' => 'failed', 'notes' => 'Paystack payment not implemented yet']);
        return back()->withErrors(['error' => __('Paystack payment not implemented yet')]);
    }

    /**
     * معالجة الدفع عبر Bank Transfer / Manual Payment
     */
    private function processBankPayment(Request $request, CoinPurchase $coinPurchase, Store $store, User $user, float $amount, string $currency)
    {
        // للدفع البنكي أو اليدوي، نحتاج إلى انتظار الموافقة من الادمن
        // حفظ معلومات الإيصال إن وجدت
        $receiptNumber = $request->input('receipt_number');
        $receiptNotes = $request->input('receipt_notes');

        $paymentMethod = $coinPurchase->payment_method;
        $paymentMethodLabel = $paymentMethod === 'bank' ? 'Bank transfer' : 'Manual payment';

        $coinPurchase->update([
            'status' => 'pending',
            'notes' => ucfirst($paymentMethodLabel) . ' payment - awaiting admin approval',
            'receipt_number' => $receiptNumber,
            'receipt_notes' => $receiptNotes,
        ]);

        Log::info('Manual coin purchase request created', [
            'coin_purchase_id' => $coinPurchase->id,
            'store_id' => $store->id,
            'user_id' => $user->id,
            'coins_amount' => $coinPurchase->coins_amount,
            'amount' => $amount,
            'payment_method' => $paymentMethod,
            'receipt_number' => $receiptNumber,
        ]);

        return redirect()->route('coins.index')
            ->with('success', __('Your coin purchase request has been submitted. Coins will be added after admin approval.'));
    }

    /**
     * API: الحصول على رصيد الكوينز
     */
    public function getBalance(Request $request)
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return response()->json(['error' => __('Store not selected')], 400);
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        return response()->json([
            'balance' => $store->coins_balance,
            'total_coins' => $store->total_coins,
            'used_coins' => $store->used_coins,
            'coins_per_order' => $plan?->coins_per_order ?? 0,
            'enable_coins' => $plan?->enable_coins ?? false,
        ]);
    }

    /**
     * عرض طلبات شراء الكوينز المعلقة للادمن
     */
    public function pendingRequests(Request $request)
    {
        $user = Auth::user();

        // فقط SuperAdmin يمكنه رؤية جميع الطلبات المعلقة
        if ($user->type !== 'superadmin' && $user->type !== 'super admin') {
            abort(403, __('Unauthorized'));
        }

        // جلب جميع الطلبات المعلقة (pending) بغض النظر عن طريقة الدفع
        // لكن نركز على الطلبات اليدوية (bank/manual) لأنها تحتاج موافقة
        $query = CoinPurchase::with(['store', 'user'])
            ->where('status', 'pending')
            ->whereIn('payment_method', ['bank', 'manual']);

        // البحث
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })
                    ->orWhereHas('store', function ($storeQuery) use ($search) {
                        $storeQuery->where('name', 'like', "%{$search}%");
                    })
                    ->orWhere('receipt_number', 'like', "%{$search}%");
            });
        }

        $perPage = $request->get('per_page', 15);
        $pendingRequests = $query->latest()->paginate($perPage);

        return Inertia::render('coins/pending-requests', [
            'pendingRequests' => $pendingRequests,
            'filters' => $request->only(['search', 'per_page']),
        ]);
    }

    /**
     * الموافقة على طلب شراء كوينز يدوي
     */
    public function approveRequest(Request $request, CoinPurchase $coinPurchase)
    {
        $user = Auth::user();

        // فقط SuperAdmin يمكنه الموافقة
        if ($user->type !== 'superadmin' && $user->type !== 'super admin') {
            abort(403, __('Unauthorized'));
        }

        // التحقق من أن الطلب في حالة pending
        if ($coinPurchase->status !== 'pending') {
            return back()->withErrors(['error' => __('This request is not pending approval')]);
        }

        if (!in_array($coinPurchase->payment_method, ['bank', 'manual'])) {
            return back()->withErrors(['error' => __('This is not a manual payment request')]);
        }

        try {
            DB::beginTransaction();

            // إضافة الكوينز
            $success = $this->coinService->addCoins(
                $coinPurchase->store,
                $coinPurchase->coins_amount,
                "شراء {$coinPurchase->coins_amount} كوينز إضافية - طريقة الدفع: Bank Transfer (موافق عليه من قبل الادمن)",
                $coinPurchase->user
            );

            if (!$success) {
                throw new \Exception(__('Failed to add coins'));
            }

            // تحديث حالة الطلب
            $coinPurchase->update([
                'status' => 'completed',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            DB::commit();

            Log::info('Coin purchase request approved', [
                'coin_purchase_id' => $coinPurchase->id,
                'approved_by' => $user->id,
                'coins_amount' => $coinPurchase->coins_amount,
                'store_id' => $coinPurchase->store_id,
            ]);

            return back()->with('success', __('Coin purchase request approved successfully. Coins have been added to the store.'));
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to approve coin purchase request', [
                'coin_purchase_id' => $coinPurchase->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors(['error' => __('Failed to approve request: :error', ['error' => $e->getMessage()])]);
        }
    }

    /**
     * رفض طلب شراء كوينز يدوي
     */
    public function rejectRequest(Request $request, CoinPurchase $coinPurchase)
    {
        $user = Auth::user();

        // فقط SuperAdmin يمكنه الرفض
        if ($user->type !== 'superadmin' && $user->type !== 'super admin') {
            abort(403, __('Unauthorized'));
        }

        // التحقق من أن الطلب في حالة pending
        if ($coinPurchase->status !== 'pending') {
            return back()->withErrors(['error' => __('This request is not pending approval')]);
        }

        $validated = $request->validate([
            'rejection_reason' => 'nullable|string|max:1000',
        ]);

        $coinPurchase->update([
            'status' => 'cancelled',
            'rejected_by' => $user->id,
            'rejected_at' => now(),
            'rejection_reason' => $validated['rejection_reason'] ?? null,
        ]);

        Log::info('Coin purchase request rejected', [
            'coin_purchase_id' => $coinPurchase->id,
            'rejected_by' => $user->id,
            'rejection_reason' => $validated['rejection_reason'] ?? null,
        ]);

        return back()->with('success', __('Coin purchase request has been rejected.'));
    }

    /**
     * API: الحصول على سجل المعاملات
     */
    public function getTransactions(Request $request)
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return response()->json(['error' => __('Store not selected')], 400);
        }

        $store = Store::findOrFail($storeId);
        $limit = $request->input('limit', 50);

        $transactions = $this->coinService->getTransactionHistory($store, $limit);

        return response()->json([
            'transactions' => $transactions
        ]);
    }

    /**
     * إحصائيات الكوينز للـ Admin
     */
    public function adminStats()
    {
        $user = Auth::user();

        // التحقق من صلاحيات Admin
        if (!$user || ($user->type !== 'superadmin' && $user->type !== 'super admin')) {
            abort(403, 'Unauthorized');
        }

        // إحصائيات عامة
        $totalStoresWithCoins = Store::whereHas('user.plan', function ($query) {
            $query->where('enable_coins', true);
        })->count();

        $totalCoinsDistributed = Store::sum('total_coins');
        $totalCoinsUsed = Store::sum('used_coins');
        $totalCoinsBalance = Store::sum('coins_balance');
        $totalTransactions = CoinTransaction::count();

        // إحصائيات حسب الخطة
        $plansStats = Plan::where('enable_coins', true)
            ->withCount(['users' => function ($query) {
                $query->whereHas('stores');
            }])
            ->get()
            ->map(function ($plan) {
                $stores = Store::whereHas('user', function ($query) use ($plan) {
                    $query->where('plan_id', $plan->id);
                })->get();

                return [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'coins_amount' => $plan->coins_amount,
                    'coins_per_order' => $plan->coins_per_order,
                    'stores_count' => $stores->count(),
                    'total_coins_distributed' => $stores->sum('total_coins'),
                    'total_coins_used' => $stores->sum('used_coins'),
                    'total_coins_balance' => $stores->sum('coins_balance'),
                    'total_orders' => \App\Models\Order::whereIn('store_id', $stores->pluck('id'))
                        ->whereNotNull('coins_used')
                        ->count(),
                ];
            })
            ->sortByDesc('total_coins_used')
            ->values();

        // أكثر المتاجر استهلاكاً
        $topStoresByUsage = Store::whereHas('user.plan', function ($query) {
            $query->where('enable_coins', true);
        })
            ->with(['user.plan'])
            ->orderBy('used_coins', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($store) {
                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'user_name' => $store->user->name ?? 'N/A',
                    'plan_name' => $store->user->plan->name ?? 'N/A',
                    'coins_balance' => $store->coins_balance,
                    'total_coins' => $store->total_coins,
                    'used_coins' => $store->used_coins,
                    'usage_percentage' => $store->total_coins > 0
                        ? round(($store->used_coins / $store->total_coins) * 100, 2)
                        : 0,
                    'orders_count' => \App\Models\Order::where('store_id', $store->id)
                        ->whereNotNull('coins_used')
                        ->count(),
                ];
            });

        // إحصائيات المعاملات
        $transactionsStats = [
            'total_credits' => CoinTransaction::where('type', 'credit')->sum('coins_amount'),
            'total_debits' => CoinTransaction::where('type', 'debit')->sum('coins_amount'),
            'credits_count' => CoinTransaction::where('type', 'credit')->count(),
            'debits_count' => CoinTransaction::where('type', 'debit')->count(),
        ];

        // إحصائيات شهرية (آخر 6 أشهر)
        $monthlyStats = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();

            $monthlyStats[] = [
                'month' => $date->format('Y-m'),
                'month_name' => $date->format('M Y'),
                'credits' => CoinTransaction::where('type', 'credit')
                    ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                    ->sum('coins_amount'),
                'debits' => CoinTransaction::where('type', 'debit')
                    ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                    ->sum('coins_amount'),
                'transactions_count' => CoinTransaction::whereBetween('created_at', [$startOfMonth, $endOfMonth])
                    ->count(),
            ];
        }

        // جميع المتاجر مع إحصائيات الكوينز
        $allStores = Store::whereHas('user.plan', function ($query) {
            $query->where('enable_coins', true);
        })
            ->with(['user.plan'])
            ->get()
            ->map(function ($store) {
                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'user_name' => $store->user->name ?? 'N/A',
                    'user_email' => $store->user->email ?? 'N/A',
                    'plan_name' => $store->user->plan->name ?? 'N/A',
                    'plan_id' => $store->user->plan->id ?? null,
                    'coins_balance' => $store->coins_balance,
                    'total_coins' => $store->total_coins,
                    'used_coins' => $store->used_coins,
                    'coins_per_order' => $store->user->plan->coins_per_order ?? 0,
                    'usage_percentage' => $store->total_coins > 0
                        ? round(($store->used_coins / $store->total_coins) * 100, 2)
                        : 0,
                    'remaining_orders' => $store->user->plan->coins_per_order > 0
                        ? floor($store->coins_balance / ($store->user->plan->coins_per_order ?? 1))
                        : 0,
                    'orders_count' => \App\Models\Order::where('store_id', $store->id)
                        ->whereNotNull('coins_used')
                        ->count(),
                    'created_at' => $store->created_at->toDateTimeString(),
                ];
            });

        return Inertia::render('coins/admin-stats', [
            'overview' => [
                'total_stores_with_coins' => $totalStoresWithCoins,
                'total_coins_distributed' => $totalCoinsDistributed,
                'total_coins_used' => $totalCoinsUsed,
                'total_coins_balance' => $totalCoinsBalance,
                'total_transactions' => $totalTransactions,
                'average_usage_percentage' => $totalCoinsDistributed > 0
                    ? round(($totalCoinsUsed / $totalCoinsDistributed) * 100, 2)
                    : 0,
            ],
            'plansStats' => $plansStats,
            'topStoresByUsage' => $topStoresByUsage,
            'transactionsStats' => $transactionsStats,
            'monthlyStats' => $monthlyStats,
            'allStores' => $allStores,
        ]);
    }
}
