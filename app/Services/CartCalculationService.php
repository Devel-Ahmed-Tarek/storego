<?php

namespace App\Services;

use App\Models\CartItem;
use App\Models\StoreCoupon;
use App\Models\Shipping;
use App\Models\Tax;
use App\Models\Country;
use App\Services\ExchangeRateService;
use Illuminate\Support\Facades\Log;

class CartCalculationService
{
    public static function calculateCartTotals($storeId, $sessionId, $couponCode = null, $shippingId = null, $shippingData = null)
    {
        // Get cart items with product and tax relationships
        $query = CartItem::where('store_id', $storeId)
            ->with(['product', 'product.tax']);

        // Check if customer is authenticated
        if (auth()->guard('customer')->check()) {
            $query->where('customer_id', auth()->guard('customer')->id());
        } else {
            $query->where('session_id', $sessionId)
                ->whereNull('customer_id');
        }

        $cartItems = $query->get();

        if ($cartItems->isEmpty()) {
            return [
                'subtotal' => 0,
                'discount' => 0,
                'shipping' => 0,
                'tax' => 0,
                'total' => 0,
                'items' => collect([])
            ];
        }

        // Get dropshipping products map for this store
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $storeId)
            ->where('is_active', true)
            ->get()
            ->keyBy('product_id');

        // Calculate subtotal
        $subtotal = 0;
        foreach ($cartItems as $item) {
            // Check if this is a dropshipping product
            $dropshippingProduct = $dropshippingProductsMap->get($item->product_id);
            $isDropshipping = $dropshippingProduct && $item->product->is_dropshipping_enabled;

            // Use dropshipping selling_price if available (already in current store's currency)
            // For regular products, use product price
            if ($isDropshipping && $dropshippingProduct) {
                $itemPrice = (float) $dropshippingProduct->selling_price;
            } else {
                $itemPrice = $item->product->sale_price ?? $item->product->price;
            }

            $subtotal += $itemPrice * $item->quantity;
        }

        // Calculate discount
        $discount = 0;
        $coupon = null;
        if ($couponCode) {
            $coupon = \App\Models\StoreCoupon::where('store_id', $storeId)
                ->where('code', $couponCode)
                ->where('status', true)
                ->where('start_date', '<=', now())
                ->where('expiry_date', '>=', now())
                ->first();

            if ($coupon && $subtotal >= ($coupon->minimum_spend ?? 0)) {
                // Check usage limits
                if ($coupon->use_limit_per_coupon && $coupon->used_count >= $coupon->use_limit_per_coupon) {
                    $coupon = null; // Coupon usage limit exceeded
                } else {
                    if ($coupon->type === 'percentage') {
                        $discount = ($subtotal * $coupon->discount_amount) / 100;
                    } else {
                        $discount = $coupon->discount_amount;
                    }

                    // Apply maximum discount limit if set
                    if ($coupon->maximum_spend && $discount > $coupon->maximum_spend) {
                        $discount = $coupon->maximum_spend;
                    }

                    // Ensure discount doesn't exceed subtotal
                    if ($discount > $subtotal) {
                        $discount = $subtotal;
                    }
                }
            }
        }

        // Calculate shipping
        $shipping = 0;
        $shippingOptions = [];

        // Check if store has Sideup shipping enabled
        $store = \App\Models\Store::find($storeId);
        $isSideupEnabled = $store && $store->enable_sideup_shipping;

        // If shippingData is provided and store has Sideup enabled, try to use Sideup API
        if ($isSideupEnabled && $shippingData && !empty($shippingData['country_code'])) {
            $shippingResult = self::calculateShippingWithSideup($storeId, $cartItems, $shippingData);

            if ($shippingResult['success'] && !empty($shippingResult['options'])) {
                $shippingOptions = $shippingResult['options'] ?? [];
                // Use first option price or selected courier price
                if (!empty($shippingData['selected_courier_id']) && !empty($shippingOptions)) {
                    $selectedCourier = collect($shippingOptions)->firstWhere('courier_id', $shippingData['selected_courier_id']);
                    if ($selectedCourier) {
                        $shipping = (float) ($selectedCourier['price'] ?? $selectedCourier['cost'] ?? 0);
                    }
                } elseif (!empty($shippingOptions)) {
                    // Use cheapest option
                    $cheapest = collect($shippingOptions)->sortBy('price')->first();
                    $shipping = (float) ($cheapest['price'] ?? $cheapest['cost'] ?? 0);
                }
            }
        }

        // Fallback to traditional shipping method if Sideup failed or not used
        if ($shipping === 0 && $shippingId) {
            $shippingMethod = Shipping::where('store_id', $storeId)
                ->where('id', $shippingId)
                ->where('is_active', true)
                ->first();

            if ($shippingMethod) {
                // Check if order meets minimum amount for free shipping
                if ($subtotal >= ($shippingMethod->min_order_amount ?? 0)) {
                    $shipping = $shippingMethod->cost + ($shippingMethod->handling_fee ?? 0);
                } else {
                    $shipping = $shippingMethod->cost + ($shippingMethod->handling_fee ?? 0);
                }
            }
        }

        // Calculate tax per product (on original price before discount)
        $tax = 0;
        foreach ($cartItems as $item) {
            if ($item->product->tax && $item->product->tax->is_active) {
                // Check if this is a dropshipping product
                $dropshippingProduct = $dropshippingProductsMap->get($item->product_id);
                $isDropshipping = $dropshippingProduct && $item->product->is_dropshipping_enabled;

                // Use dropshipping selling_price if available (already in current store's currency)
                // For regular products, use product price
                if ($isDropshipping && $dropshippingProduct) {
                    $itemPrice = (float) $dropshippingProduct->selling_price;
                } else {
                    $itemPrice = $item->product->sale_price ?? $item->product->price;
                }

                $itemSubtotal = $itemPrice * $item->quantity;

                // Calculate tax based on type (percentage or fixed) - on original price
                if ($item->product->tax->type === 'percentage') {
                    $tax += ($itemSubtotal * $item->product->tax->rate) / 100;
                } else {
                    // Fixed tax amount per item
                    $tax += $item->product->tax->rate * $item->quantity;
                }
            }
        }

        // Calculate final total
        $total = $subtotal - $discount + $shipping + $tax;

        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'shipping' => round($shipping, 2),
            'tax' => round($tax, 2),
            'total' => round($total, 2),
            'coupon' => $coupon,
            'items' => $cartItems,
            'shipping_options' => $shippingOptions // Sideup shipping options if available
        ];
    }

    /**
     * Calculate shipping using Sideup API
     */
    public static function calculateShippingWithSideup($storeId, $cartItems, $shippingData, $useDefaultWeight = false): array
    {
        try {
            $sideupService = new SideupService();

            // Calculate total weight
            $totalWeight = 0;
            
            if ($useDefaultWeight || $cartItems->isEmpty()) {
                // Use default weight of 1 kg for empty cart
                $totalWeight = 1;
            } else {
                foreach ($cartItems as $item) {
                    $productWeight = (float) ($item->product->weight ?? 0.5); // Default 0.5kg if not set
                    $totalWeight += $productWeight * $item->quantity;
                }
                // Minimum weight is 0.1kg
                $totalWeight = max(0.1, $totalWeight);
            }

            $countryCode = strtoupper($shippingData['country_code'] ?? '');
            // SideUp is a Saudi company - Domestic = Saudi Arabia, International = everything else
            $isSaudiArabia = in_array($countryCode, ['SA', 'SAU']);

            // Determine if international or domestic
            if ($isSaudiArabia) {
                // Domestic shipping (Saudi Arabia only)
                $domesticData = [
                    'from_zone' => $shippingData['from_zone'] ?? null,
                    'to_zone' => $shippingData['to_zone'] ?? null,
                    'drop_area_id' => $shippingData['drop_area_id'] ?? null,
                    'weight' => $totalWeight,
                    'cod' => $shippingData['cod'] ?? 0,
                    'payment_method' => $shippingData['payment_method'] ?? 'PREPAID',
                    'include_blocked_couriers' => 1,
                ];

                $result = $sideupService->calculateDomesticPrice($domesticData);

                if ($result['success']) {
                    $prices = $result['data']['data'] ?? $result['data'] ?? [];

                    // Format options
                    $options = [];
                    if (is_array($prices)) {
                        foreach ($prices as $price) {
                            $options[] = [
                                'courier_id' => $price['courier_id'] ?? $price['id'] ?? null,
                                'courier_name' => $price['courier_name'] ?? $price['name'] ?? 'Unknown',
                                'price' => $price['price'] ?? $price['cost'] ?? 0,
                                'estimated_days' => $price['estimated_days'] ?? $price['delivery_time'] ?? null,
                                'type' => 'domestic'
                            ];
                        }
                    }

                    return [
                        'success' => true,
                        'options' => $options
                    ];
                }
            } else {
                // International shipping
                $internationalData = [
                    'weight' => $totalWeight,
                    'country_code' => $countryCode,
                    'state_name' => $shippingData['state_name'] ?? null,
                    'city_name' => $shippingData['city_name'] ?? '',
                    'postal_code' => $shippingData['postal_code'] ?? null,
                ];

                $result = $sideupService->calculateInternationalPrice($internationalData);
                
                // Log the raw response for debugging
                Log::info('SideUp international price response', [
                    'result' => $result,
                    'data' => $result['data'] ?? null
                ]);

                if ($result['success']) {
                    // SideUp API returns: { status: {...}, data: [...] }
                    // makeRequest wraps it as: { success: true, data: { status: {...}, data: [...] } }
                    $apiResponse = $result['data'] ?? [];
                    $prices = $apiResponse['data'] ?? $apiResponse ?? [];

                    // Get store settings
                    $store = \App\Models\Store::find($storeId);
                    $storeCurrency = 'USD'; // Default
                    $allowedCouriers = []; // Empty = all allowed
                    
                    if ($store) {
                        // Get allowed couriers (empty array means all allowed)
                        $allowedCouriers = $store->sideup_allowed_couriers ?? [];
                        
                        // Get currency
                        if ($store->user) {
                            $settings = \App\Models\Setting::getUserSettings($store->user->id, $storeId);
                            $storeCurrency = $settings['currency'] ?? 'USD';
                        }
                    }

                    // Format options - SideUp returns:
                    // { courier: "Aramex", service_type: "Express", price: 69, delivery_duration: "4", logo: "..." }
                    $options = [];
                    if (is_array($prices)) {
                        foreach ($prices as $index => $price) {
                            // Get courier name (SideUp uses "courier" field)
                            $courierName = $price['courier'] 
                                ?? $price['courier_name'] 
                                ?? $price['name'] 
                                ?? null;
                            
                            // Filter by allowed couriers (if specified)
                            if (!empty($allowedCouriers) && $courierName) {
                                $courierIdLower = strtolower($courierName);
                                $isAllowed = false;
                                foreach ($allowedCouriers as $allowed) {
                                    if (strtolower($allowed) === $courierIdLower || 
                                        str_contains($courierIdLower, strtolower($allowed))) {
                                        $isAllowed = true;
                                        break;
                                    }
                                }
                                if (!$isAllowed) {
                                    continue; // Skip this courier
                                }
                            }
                            
                            // Get service type
                            $serviceType = $price['service_type'] ?? $price['service_name'] ?? null;
                            
                            // Build display name: "Aramex (Express)"
                            $displayName = $courierName;
                            if ($courierName && $serviceType) {
                                $displayName = $courierName . ' (' . $serviceType . ')';
                            } elseif (!$displayName) {
                                $displayName = 'Shipping Option ' . ($index + 1);
                            }
                            
                            // Get delivery duration (SideUp uses "delivery_duration")
                            $deliveryTime = $price['delivery_duration'] 
                                ?? $price['delivery_time'] 
                                ?? $price['estimated_days'] 
                                ?? null;
                            
                            // SideUp prices are in EGP - convert to store currency
                            $priceEGP = (float) ($price['price'] ?? $price['cost'] ?? 0);
                            $priceInStoreCurrency = $priceEGP;
                            
                            // Convert from EGP to store currency
                            if ($storeCurrency !== 'EGP' && $priceEGP > 0) {
                                $convertedPrice = ExchangeRateService::convert($priceEGP, 'EGP', $storeCurrency);
                                if ($convertedPrice !== null) {
                                    $priceInStoreCurrency = round($convertedPrice, 2);
                                }
                            }
                            
                            $options[] = [
                                'courier_id' => $price['courier_id'] ?? $price['id'] ?? $index,
                                'courier_name' => $displayName,
                                'courier' => $courierName, // Original courier name for API calls
                                'service_type' => $serviceType,
                                'price' => $priceInStoreCurrency, // Converted to store currency
                                'price_original' => $priceEGP, // Original EGP price
                                'estimated_days' => $deliveryTime,
                                'logo' => $price['logo'] ?? null,
                                'currency' => $storeCurrency, // Store's currency
                                'currency_original' => 'EGP', // SideUp's currency
                                'type' => 'international'
                            ];
                        }
                    }

                    return [
                        'success' => true,
                        'options' => $options,
                        'currency' => $storeCurrency
                    ];
                }
            }

            return [
                'success' => false,
                'message' => 'Failed to calculate shipping price',
                'options' => []
            ];
        } catch (\Exception $e) {
            Log::error('Sideup shipping calculation error', [
                'error' => $e->getMessage(),
                'shipping_data' => $shippingData
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'options' => []
            ];
        }
    }
}
