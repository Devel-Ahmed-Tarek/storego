<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use App\Services\CartCalculationService;
use App\Services\WhatsAppService;
use App\Services\CoinService;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class OrderController extends Controller
{
    protected $orderService;
    protected $coinService;

    public function __construct(OrderService $orderService, CoinService $coinService)
    {
        $this->orderService = $orderService;
        $this->coinService = $coinService;
    }

    public function placeOrder(Request $request, $storeSlug)
    {
        \Log::info('=== ORDER PLACEMENT STARTED ===', [
            'store_slug' => $storeSlug, 
            'payment_method' => $request->payment_method,
        ]);
        
        // ============================================
        // DEBUG: Log SideUp shipping fields from request
        // ============================================
        \Log::info('=== SIDEUP REQUEST DATA (RAW) ===', [
            'selected_courier_id' => $request->input('selected_courier_id'),
            'selected_courier_name' => $request->input('selected_courier_name'),
            'selected_shipping_price' => $request->input('selected_shipping_price'),
            'has_selected_courier_id' => $request->has('selected_courier_id'),
            'has_selected_courier_name' => $request->has('selected_courier_name'),
            'has_selected_shipping_price' => $request->has('selected_shipping_price'),
        ]);
        
        \Log::info('=== FULL REQUEST DATA ===', $request->all());

        $validationRules = [
            'store_id' => 'required|exists:stores,id',
            'customer_first_name' => 'required|string|max:255',
            'customer_last_name' => 'required|string|max:255',
            'customer_email' => 'required|email|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'shipping_address' => 'required|string|max:255',
            'shipping_city' => 'required|string|max:100',
            'shipping_state' => 'nullable|string|max:100', // Made nullable for SideUp (some countries have no states)
            'shipping_postal_code' => 'nullable|string|max:20', // Made nullable for SideUp
            'shipping_country' => 'required|string|max:100',
            'billing_address' => 'required|string|max:255',
            'billing_city' => 'required|string|max:100',
            'billing_state' => 'nullable|string|max:100', // Made nullable for SideUp
            'billing_postal_code' => 'nullable|string|max:20', // Made nullable for SideUp
            'billing_country' => 'required|string|max:100',
            'payment_method' => 'required|string',
            'shipping_method_id' => 'nullable|exists:shippings,id',
            'notes' => 'nullable|string',
            'coupon_code' => 'nullable|string',
            'whatsapp_number' => 'nullable|string|max:20',
            // SideUp shipping fields
            'selected_courier_id' => 'nullable',
            'selected_courier_name' => 'nullable|string|max:255',
            'selected_shipping_price' => 'nullable|numeric',
        ];

        // Add WhatsApp number validation if payment method is WhatsApp
        if ($request->payment_method === 'whatsapp') {
            $validationRules['whatsapp_number'] = 'required|string|regex:/^[+]?[0-9]{10,15}$/|max:20';
        }

        try {
            $request->validate($validationRules);
            \Log::info('Validation passed successfully');
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Log::error('=== VALIDATION FAILED ===', [
                'errors' => $e->errors(),
                'request_data' => $request->all()
            ]);
            throw $e;
        }

        try {
            \Log::info('Validation passed, calculating cart totals');

            // Prepare shipping data for Sideup if provided
            $shippingData = null;
            if ($request->has('shipping_country') && $request->shipping_country) {
                // Get country code from country ID
                $country = \App\Models\Country::find($request->shipping_country);
                if ($country) {
                    $shippingData = [
                        'country_code' => strtoupper($country->code),
                        'state_name' => $request->shipping_state ? (\App\Models\State::find($request->shipping_state)?->name ?? null) : null,
                        'city_name' => $request->shipping_city ? (\App\Models\City::find($request->shipping_city)?->name ?? $request->shipping_city) : null,
                        'postal_code' => $request->shipping_postal_code,
                        'from_zone' => $request->from_zone,
                        'to_zone' => $request->to_zone,
                        'drop_area_id' => $request->drop_area_id,
                        'payment_method' => $request->payment_method === 'cod' ? 'COD' : 'PREPAID',
                        'selected_courier_id' => $request->selected_courier_id,
                    ];
                }
            }
            
            // Get cart calculation (first pass to get total for COD calculation)
            $tempCalculation = CartCalculationService::calculateCartTotals(
                $request->store_id,
                session()->getId(),
                $request->coupon_code,
                $request->shipping_method_id
            );
            
            // Update shipping data with COD amount if needed
            if ($shippingData && $request->payment_method === 'cod') {
                $shippingData['cod'] = $tempCalculation['total'] ?? 0;
            }
            
            // Final calculation with shipping data
            $calculation = CartCalculationService::calculateCartTotals(
                $request->store_id,
                session()->getId(),
                $request->coupon_code,
                $request->shipping_method_id,
                $shippingData
            );

            if ($calculation['items']->isEmpty()) {
                \Log::error('Cart is empty');
                return back()->withErrors(['cart' => 'Your cart is empty']);
            }

            \Log::info('Cart calculation completed', ['items_count' => $calculation['items']->count(), 'total' => $calculation['total']]);

            // Use SideUp shipping price if courier is selected, otherwise use calculated shipping
            $shippingAmount = $request->selected_shipping_price ?? $calculation['shipping'];
            
            // Recalculate total if using SideUp shipping
            $totalAmount = $calculation['subtotal'] - $calculation['discount'] + $shippingAmount + $calculation['tax'];

            // Prepare order data
            $orderData = [
                'store_id' => $request->store_id,
                'customer_first_name' => $request->customer_first_name,
                'customer_last_name' => $request->customer_last_name,
                'customer_email' => $request->customer_email,
                'customer_phone' => $request->customer_phone,
                'shipping_address' => $request->shipping_address,
                'shipping_city' => $request->shipping_city,
                'shipping_state' => $request->shipping_state ?? '',
                'shipping_postal_code' => $request->shipping_postal_code ?? '',
                'shipping_country' => $request->shipping_country,
                'billing_address' => $request->billing_address,
                'billing_city' => $request->billing_city,
                'billing_state' => $request->billing_state ?? '',
                'billing_postal_code' => $request->billing_postal_code ?? '',
                'billing_country' => $request->billing_country,
                'subtotal' => $calculation['subtotal'],
                'tax_amount' => $calculation['tax'],
                'shipping_amount' => $shippingAmount,
                'discount_amount' => $calculation['discount'],
                'total_amount' => $totalAmount,
                'payment_method' => $request->payment_method,
                'shipping_method_id' => $request->shipping_method_id,
                'notes' => $request->notes,
                'coupon_code' => $request->coupon_code,
                'coupon_discount' => $calculation['discount'],
                'whatsapp_number' => $request->whatsapp_number,
                // SideUp shipping info
                'selected_courier_id' => $request->selected_courier_id,
                'selected_courier_name' => $request->selected_courier_name,
                'selected_shipping_price' => $request->selected_shipping_price,
            ];
            
            \Log::info('=== ORDER CREATION - SideUp Shipping Debug ===');
            \Log::info('Request SideUp fields:', [
                'selected_courier_id' => $request->selected_courier_id,
                'selected_courier_name' => $request->selected_courier_name,
                'selected_shipping_price' => $request->selected_shipping_price,
            ]);
            \Log::info('Order data SideUp fields:', [
                'selected_courier_id' => $orderData['selected_courier_id'],
                'selected_courier_name' => $orderData['selected_courier_name'],
                'selected_shipping_price' => $orderData['selected_shipping_price'],
                'shipping_amount' => $shippingAmount,
                'total_amount' => $totalAmount,
            ]);

            // Prepare cart items
            $cartItems = $calculation['items']->map(function ($item) {
                return [
                    'product_id' => $item->product_id,
                    'name' => $item->product->name,
                    'sku' => $item->product->sku,
                    'price' => $item->product->price,
                    'sale_price' => $item->product->sale_price,
                    'quantity' => $item->quantity,
                    'variants' => $item->variants,
                ];
            })->toArray();

            // Create order
            \Log::info('Creating order', ['payment_method' => $request->payment_method]);
            $order = $this->orderService->createOrder($orderData, $cartItems);
            \Log::info('Order created successfully', ['order_id' => $order->id, 'order_number' => $order->order_number]);
            
            // Verify SideUp fields were saved
            \Log::info('=== ORDER SAVED - Verifying SideUp fields in DB ===', [
                'order_id' => $order->id,
                'saved_selected_courier_id' => $order->selected_courier_id,
                'saved_selected_courier_name' => $order->selected_courier_name,
                'saved_selected_shipping_price' => $order->selected_shipping_price,
            ]);

            // Check if order has dropshipping products
            $hasDropshipping = $this->orderService->hasDropshippingProducts($cartItems, $request->store_id);
            \Log::info('Dropshipping check', ['has_dropshipping' => $hasDropshipping, 'order_id' => $order->id]);

            // Update coupon usage if coupon was used
            if ($request->coupon_code && $calculation['coupon']) {
                $calculation['coupon']->increment('used_count');
            }

            // Check and deduct coins if plan uses coins system
            // ============================================================
            // ملاحظة مهمة: في حالة dropshipping، لا نخصم من التاجر (Reseller)
            // نخصم فقط من المورد (Supplier) في confirmOrder
            // ============================================================
            // في حالة الطلبات العادية (غير dropshipping): نخصم من التاجر
            // في حالة dropshipping: لا نخصم من التاجر، نخصم فقط من المورد في confirmOrder
            // ============================================================
            if (!$hasDropshipping) {
                // فقط في حالة الطلبات العادية (غير dropshipping)
                \Log::info('Checking store for coins system (regular order)', ['store_id' => $request->store_id]);
                $store = Store::find($request->store_id); // التاجر (Reseller Store)
                \Log::info('Store found', ['store_id' => $store->id ?? null, 'store_name' => $store->name ?? null]);

                // التحقق من نوع الخطة: هل تستخدم نظام الكوينز؟
                $shouldCancelOrder = false;
                $cancelReason = null;

                try {
                    if ($store && $store->usesCoinsSystem()) {
                        \Log::info('Store uses coins system', ['store_id' => $store->id]);
                        // ✅ خطة كوينز → خصم الكوينز من التاجر (في الطلبات العادية فقط)
                        try {
                            $coinsPerOrder = $store->getCoinsPerOrder(); // السعر الذي حدده الادمن في الخطة
                            \Log::info('Coins per order retrieved', ['coins' => $coinsPerOrder, 'store_id' => $store->id]);
                        } catch (\Exception $e) {
                            \Log::error('Error getting coins per order', [
                                'store_id' => $store->id,
                                'error' => $e->getMessage(),
                                'trace' => $e->getTraceAsString()
                            ]);
                            throw $e;
                        }

                        // التحقق من رصيد الكوينز للتاجر (Reseller) - فقط في الطلبات العادية
                        try {
                            $hasEnough = $this->coinService->hasEnoughCoins($store, $coinsPerOrder);
                            \Log::info('Coins balance check', [
                                'store_id' => $store->id,
                                'has_enough' => $hasEnough,
                                'balance' => $store->coins_balance ?? 0,
                                'required' => $coinsPerOrder
                            ]);
                            if (!$hasEnough) {
                                // إلغاء الطلب إذا لم يكن هناك كوينز كافية
                                $shouldCancelOrder = true;
                                $cancelReason = __('Insufficient coins balance. Please purchase additional coins.');
                                \Log::warning('Order will be cancelled due to insufficient coins', [
                                    'order_id' => $order->id,
                                    'store_id' => $store->id,
                                    'balance' => $store->coins_balance ?? 0,
                                    'required' => $coinsPerOrder
                                ]);
                            }
                        } catch (\Exception $e) {
                            \Log::error('Error checking coins balance', [
                                'store_id' => $store->id,
                                'error' => $e->getMessage(),
                                'trace' => $e->getTraceAsString()
                            ]);
                            throw $e;
                        }

                        // خصم الكوينز من التاجر (Reseller) - فقط في الطلبات العادية
                        if (!$shouldCancelOrder) {
                            try {
                                $deducted = $this->coinService->deductCoinsForOrder($store, $order, $coinsPerOrder);
                                \Log::info('Coins deduction result', [
                                    'order_id' => $order->id,
                                    'coins' => $coinsPerOrder,
                                    'store_id' => $store->id,
                                    'deducted' => $deducted,
                                    'plan_id' => $store->user->plan->id ?? null,
                                    'plan_name' => $store->user->plan->name ?? null
                                ]);
                                if (!$deducted) {
                                    \Log::error('Failed to deduct coins', [
                                        'order_id' => $order->id,
                                        'store_id' => $store->id,
                                        'coins' => $coinsPerOrder
                                    ]);
                                    // Continue anyway - don't block order
                                }
                            } catch (\Exception $e) {
                                \Log::error('Error deducting coins', [
                                    'store_id' => $store->id,
                                    'order_id' => $order->id,
                                    'error' => $e->getMessage(),
                                    'trace' => $e->getTraceAsString()
                                ]);
                                // Continue anyway - don't block order
                            }
                        }
                    } else {
                        // ❌ خطة عادية → لا شيء، الطلب يعمل بشكل طبيعي
                        \Log::info('Order created without coins (regular plan)', [
                            'order_id' => $order->id,
                            'store_id' => $store->id ?? null,
                            'plan_uses_coins' => $store?->usesCoinsSystem() ?? false
                        ]);
                    }
                } catch (\Exception $coinsException) {
                    \Log::error('Error processing coins for order', [
                        'order_id' => $order->id,
                        'store_id' => $store->id ?? null,
                        'error' => $coinsException->getMessage(),
                        'trace' => $coinsException->getTraceAsString()
                    ]);
                    // Continue with order even if coins processing fails
                }

                // إذا كان يجب إلغاء الطلب، قم بذلك الآن قبل معالجة الدفع
                if ($shouldCancelOrder) {
                    $this->orderService->cancelOrder($order);
                    return back()->withErrors([
                        'coins' => $cancelReason
                    ]);
                }
            } else {
                // في حالة dropshipping: لا نخصم من التاجر
                // سيتم خصم الكوينز من المورد (Supplier) فقط في confirmOrder
                \Log::info('Dropshipping order - skipping reseller coins deduction', [
                    'order_id' => $order->id,
                    'note' => 'Coins will be deducted from supplier only in confirmOrder'
                ]);
            }

            // Process payment
            \Log::info('Processing payment', ['payment_method' => $request->payment_method, 'order_id' => $order->id]);
            $paymentResult = $this->orderService->processPayment($order, $storeSlug);
            \Log::info('Payment processing result', ['success' => $paymentResult['success'], 'message' => $paymentResult['message'] ?? 'No message']);

            if ($paymentResult['success']) {
                // For Stripe, PayPal, PayFast, and MercadoPago, redirect to checkout URL
                if (in_array($request->payment_method, ['stripe', 'paypal', 'payfast', 'mercadopago']) && isset($paymentResult['checkout_url'])) {
                    // When frontend uses fetch, return JSON so it can redirect; otherwise browser follow redirect
                    if ($request->expectsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                        return response()->json([
                            'success' => true,
                            'redirect_url' => $paymentResult['checkout_url'],
                            'order_number' => $order->order_number,
                        ]);
                    }
                    return redirect($paymentResult['checkout_url']);
                }

                // For Cashfree, return payment session data for frontend processing
                if ($request->payment_method === 'cashfree') {
                    return response()->json([
                        'success' => true,
                        'payment_method' => 'cashfree',
                        'payment_session_id' => $paymentResult['payment_session_id'],
                        'cashfree_order_id' => $paymentResult['cashfree_order_id'],
                        'mode' => $paymentResult['mode'],
                        'public_key' => $paymentResult['public_key'],
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'return_url' => route('store.order-confirmation', [
                            'storeSlug' => $storeSlug,
                            'orderNumber' => $order->order_number
                        ])
                    ]);
                }

                // For Razorpay, return payment data for frontend processing
                if ($request->payment_method === 'razorpay') {
                    return response()->json([
                        'success' => true,
                        'payment_method' => 'razorpay',
                        'payment_data' => [
                            'razorpay_order_id' => $paymentResult['razorpay_order_id'],
                            'amount' => $paymentResult['amount'],
                            'currency' => $paymentResult['currency'],
                            'key_id' => $paymentResult['key_id'],
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                        ]
                    ]);
                }

                // For PayFast, create auto-submit form
                if ($request->payment_method === 'payfast' && isset($paymentResult['payfast_data'])) {
                    $htmlForm = '';
                    foreach ($paymentResult['payfast_data'] as $name => $value) {
                        $htmlForm .= '<input name="' . $name . '" type="hidden" value="' . $value . '" />';
                    }

                    $autoSubmitForm = '<html><body><form id="payfast-form" method="POST" action="' . $paymentResult['payfast_endpoint'] . '">' .
                        $htmlForm .
                        '</form><script>document.getElementById("payfast-form").submit();</script></body></html>';

                    return response($autoSubmitForm);
                }

                // For WhatsApp payment, redirect to confirmation page
                if ($request->payment_method === 'whatsapp') {
                    return redirect()->route('store.order-confirmation', [
                        'storeSlug' => $storeSlug,
                        'orderNumber' => $order->order_number
                    ])->with('success', $paymentResult['message']);
                }

                // For Telegram payment, redirect to confirmation page
                if ($request->payment_method === 'telegram') {
                    return redirect()->route('store.order-confirmation', [
                        'storeSlug' => $storeSlug,
                        'orderNumber' => $order->order_number
                    ])->with('success', $paymentResult['message']);
                }

                \Log::info('Redirecting to order confirmation', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'store_slug' => $storeSlug
                ]);

                return redirect()->route('store.order-confirmation', [
                    'storeSlug' => $storeSlug,
                    'orderNumber' => $order->order_number
                ])->with('success', $paymentResult['message']);
            } else {
                // If payment failed, cancel the order and restore inventory
                if (isset($order)) {
                    $this->orderService->cancelOrder($order);
                }

                // Return JSON response for AJAX/fetch requests (Stripe, Cashfree, etc.)
                if ($request->expectsJson() || $request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                    return response()->json([
                        'success' => false,
                        'error' => $paymentResult['message'],
                        'message' => $paymentResult['message'],
                    ], 400);
                }

                return back()->withErrors(['payment' => $paymentResult['message']]);
            }
        } catch (\Exception $e) {
            \Log::error('=== ORDER PLACEMENT FAILED ===', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'store_slug' => $storeSlug,
                'payment_method' => $request->payment_method,
                'request_data' => $request->all()
            ]);

            // If order was created but payment failed, cancel it
            if (isset($order)) {
                try {
                    $this->orderService->cancelOrder($order);
                } catch (\Exception $cancelException) {
                    // Log the cancellation error but don't show it to user
                    \Log::error('Failed to cancel order after payment error', [
                        'order_id' => $order->id,
                        'error' => $cancelException->getMessage()
                    ]);
                }
            }

            // Return JSON response for AJAX requests (like Cashfree)
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'error' => 'Failed to place order: ' . $e->getMessage(),
                    'details' => [
                        'file' => $e->getFile(),
                        'line' => $e->getLine()
                    ]
                ], 500);
            }

            return back()->withErrors(['error' => 'Failed to place order: ' . $e->getMessage()]);
        }
    }
}
