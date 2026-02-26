<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use App\Models\DropshippingStoreProduct;
use App\Models\DropshippingOrder;
use App\Services\DropshippingService;
use App\Services\SideupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class DropshippingController extends BaseController
{
    protected $dropshippingService;

    public function __construct(DropshippingService $dropshippingService)
    {
        $this->dropshippingService = $dropshippingService;
    }

    /**
     * Enable dropshipping for a product
     */
    public function enableDropshipping(Request $request, Product $product)
    {
        $user = Auth::user();

        // Check if user owns the product
        if ($product->store->user_id !== $user->id) {
            return redirect()->back()->with('error', __('You do not have permission to modify this product.'));
        }

        // Check if plan supports dropshipping
        if (!$user->plan || !$user->plan->supportsDropshipping()) {
            return redirect()->back()->with('error', __('Your plan does not support dropshipping. Please upgrade to a plan with coins system.'));
        }

        $validated = $request->validate([
            'wholesale_price' => 'required|numeric|min:0',
            'commission_percentage' => 'required|numeric|min:0|max:100',
            'available_quantity' => 'nullable|integer|min:0',
            'dropshipping_category_id' => 'nullable|exists:categories,id',
        ]);

        try {
            $this->dropshippingService->enableDropshipping($product, [
                'wholesale_price' => (float) $validated['wholesale_price'],
                'commission_percentage' => (float) $validated['commission_percentage'],
                'available_quantity' => isset($validated['available_quantity']) && $validated['available_quantity'] !== '' ? (int) $validated['available_quantity'] : null,
                'dropshipping_category_id' => isset($validated['dropshipping_category_id']) && $validated['dropshipping_category_id'] !== '' ? (int) $validated['dropshipping_category_id'] : null,
            ]);

            // Return with success message
            return redirect()->back()->with('success', __('Dropshipping enabled successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Disable dropshipping for a product
     */
    public function disableDropshipping(Product $product)
    {
        $user = Auth::user();

        // Check if user owns the product
        if ($product->store->user_id !== $user->id) {
            return redirect()->back()->with('error', __('You do not have permission to modify this product.'));
        }

        try {
            $this->dropshippingService->disableDropshipping($product);

            return redirect()->back()->with('success', __('Dropshipping disabled successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Get available dropshipping products
     */
    public function index()
    {
        $user = Auth::user();

        // Check if plan supports dropshipping
        if (!$user->plan || !$user->plan->supportsDropshipping()) {
            return redirect()->route('plans.index')->with('error', __('Your plan does not support dropshipping. Please upgrade to a plan with coins system.'));
        }

        // Get current store and its currency
        $currentStoreId = getCurrentStoreId($user);
        $currentStore = Store::find($currentStoreId);

        if (!$currentStore) {
            return redirect()->back()->with('error', __('No store found. Please create a store first.'));
        }

        $currentStoreCurrency = $this->dropshippingService->getStoreCurrency($currentStore);

        // Get all dropshipping categories for filter
        $dropshippingCategories = \App\Models\Category::where('is_dropshipping_category', true)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                ];
            });

        // Get products that are already added to current store
        $alreadyAddedProductIds = DropshippingStoreProduct::where('store_id', $currentStoreId)
            ->pluck('product_id')
            ->toArray();

        // Get all products enabled for dropshipping (excluding current user's products and already added products)
        $products = Product::with(['store.user', 'category', 'dropshippingCategory'])
            ->where('is_dropshipping_enabled', true)
            ->whereHas('store', function ($query) use ($user) {
                $query->where('user_id', '!=', $user->id);
            })
            ->whereNotIn('id', $alreadyAddedProductIds)
            ->latest()
            ->get()
            ->map(function ($product) use ($currentStoreCurrency, $currentStore) {
                $availableQuantity = $product->dropshipping_available_quantity ?? 0;

                // Get supplier store currency
                $supplierStore = $product->store;
                $supplierCurrency = $this->dropshippingService->getStoreCurrency($supplierStore);

                // Get wholesale price in supplier's currency
                $wholesalePriceOriginal = $product->dropshipping_wholesale_price;

                // Convert to current store's currency if different
                $wholesalePriceConverted = $wholesalePriceOriginal;
                if ($supplierCurrency !== $currentStoreCurrency) {
                    try {
                        $exchangeRate = \App\Services\ExchangeRateService::getRate($supplierCurrency, $currentStoreCurrency);
                        if ($exchangeRate !== null) {
                            $wholesalePriceConverted = $wholesalePriceOriginal * $exchangeRate;
                        }
                    } catch (\Exception $e) {
                        // If conversion fails, use original price
                        Log::warning('Failed to convert dropshipping price', [
                            'from' => $supplierCurrency,
                            'to' => $currentStoreCurrency,
                            'error' => $e->getMessage()
                        ]);
                    }
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'cover_image' => $product->cover_image,
                    'wholesale_price' => $wholesalePriceConverted,
                    'wholesale_price_original' => $wholesalePriceOriginal,
                    'wholesale_price_currency' => $currentStoreCurrency,
                    'supplier_currency' => $supplierCurrency,
                    'commission_percentage' => $product->dropshipping_commission_percentage,
                    'available_quantity' => $availableQuantity,
                    'is_available' => $availableQuantity > 0,
                    'store' => [
                        'id' => $product->store->id,
                        'name' => $product->store->name,
                    ],
                    'category' => $product->category ? [
                        'id' => $product->category->id,
                        'name' => $product->category->name,
                    ] : null,
                    'dropshipping_category' => $product->dropshippingCategory ? [
                        'id' => $product->dropshippingCategory->id,
                        'name' => $product->dropshippingCategory->name,
                    ] : null,
                ];
            });

        // Get current store categories for product assignment
        $storeCategories = [];
        if ($currentStoreId) {
            $storeCategories = \App\Models\Category::where('store_id', $currentStoreId)
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(function ($category) {
                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                    ];
                })->toArray();
        }

        return Inertia::render('dropshipping/index', [
            'products' => $products,
            'dropshippingCategories' => $dropshippingCategories,
            'storeCategories' => $storeCategories,
        ]);
    }

    /**
     * Add dropshipping product to store
     */
    public function addToStore(Request $request)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);

        // Check if plan supports dropshipping
        if (!$user->plan || !$user->plan->supportsDropshipping()) {
            return redirect()->back()->with('error', __('Your plan does not support dropshipping.'));
        }

        $request->validate([
            'product_id' => 'required|exists:products,id',
            'selling_price' => 'required|numeric|min:0',
            'category_id' => 'nullable|exists:categories,id',
        ]);

        $product = Product::findOrFail($request->product_id);
        $store = Store::findOrFail($currentStoreId);

        // Validate category belongs to current store
        if ($request->category_id) {
            $category = \App\Models\Category::where('id', $request->category_id)
                ->where('store_id', $currentStoreId)
                ->first();
            if (!$category) {
                return redirect()->back()->with('error', __('Invalid category selected.'));
            }
        }

        // Note: selling_price is in the current store's currency (reseller's currency)
        // It will be saved as-is and converted to USD when creating orders
        try {
            $dropshippingProduct = $this->dropshippingService->addProductToStore(
                $product,
                $store,
                $request->selling_price, // Price in reseller's store currency
                null, // No fee
                $request->category_id // Category selected by reseller for their store
            );

            return redirect()->back()->with('success', __('Product added to your store successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Get dropshipping products in my store
     */
    public function myStoreProducts()
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);

        if (!$currentStoreId) {
            return redirect()->route('dashboard')->with('error', __('No store selected.'));
        }

        // Get current store currency
        $currentStore = Store::with('user')->find($currentStoreId);
        
        if (!$currentStore) {
            return redirect()->route('dashboard')->with('error', __('Store not found.'));
        }
        
        $currentStoreCurrency = $this->dropshippingService->getStoreCurrency($currentStore);

        $products = DropshippingStoreProduct::with(['product.store.user', 'product.category'])
            ->where('store_id', $currentStoreId)
            ->latest()
            ->get()
            ->map(function ($dsp) use ($currentStoreCurrency) {
                $product = $dsp->product;
                $availableQuantity = $product->dropshipping_available_quantity ?? 0;

                // Get supplier store currency
                $supplierStore = $product->store;
                $supplierCurrency = $this->dropshippingService->getStoreCurrency($supplierStore);

                // selling_price is already in the current store's currency (reseller's currency)
                // It was entered by the reseller in their store currency, so no conversion needed
                $sellingPrice = (float) $dsp->selling_price;

                // Get wholesale price in supplier's currency
                $wholesalePriceOriginal = (float) $product->dropshipping_wholesale_price;

                // Convert wholesale price to current store's currency if different
                $wholesalePriceConverted = $wholesalePriceOriginal;
                if ($supplierCurrency !== $currentStoreCurrency) {
                    try {
                        $exchangeRate = \App\Services\ExchangeRateService::getRate($supplierCurrency, $currentStoreCurrency);
                        if ($exchangeRate !== null) {
                            $wholesalePriceConverted = $wholesalePriceOriginal * $exchangeRate;
                        }
                    } catch (\Exception $e) {
                        Log::warning('Failed to convert wholesale price in my-store-products', [
                            'from' => $supplierCurrency,
                            'to' => $currentStoreCurrency,
                            'error' => $e->getMessage()
                        ]);
                    }
                }

                return [
                    'id' => $dsp->id,
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'cover_image' => $product->cover_image,
                    'selling_price' => $sellingPrice, // Already in current store's currency, no conversion needed
                    'selling_price_currency' => $currentStoreCurrency,
                    'wholesale_price' => $wholesalePriceConverted,
                    'wholesale_price_original' => $wholesalePriceOriginal,
                    'wholesale_price_currency' => $currentStoreCurrency,
                    'supplier_currency' => $supplierCurrency,
                    'commission_percentage' => $product->dropshipping_commission_percentage,
                    'available_quantity' => $availableQuantity,
                    'is_available' => $dsp->is_available && $availableQuantity > 0,
                    'is_active' => $dsp->is_active,
                    'is_featured' => $dsp->is_featured ?? false,
                    'is_trending' => $dsp->is_trending ?? false,
                    'supplier' => [
                        'id' => $product->store->id,
                        'name' => $product->store->name,
                    ],
                    'category' => $product->category ? [
                        'id' => $product->category->id,
                        'name' => $product->category->name,
                    ] : null,
                    'store_category' => $dsp->category ? [
                        'id' => $dsp->category->id,
                        'name' => $dsp->category->name,
                    ] : null,
                ];
            });

        // Get current store categories for filter and editing
        $storeCategories = \App\Models\Category::where('store_id', $currentStoreId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                ];
            })->toArray();

        return Inertia::render('dropshipping/my-store-products', [
            'products' => $products,
            'storeCategories' => $storeCategories,
        ]);
    }

    /**
     * Update dropshipping store product (category only, local to reseller)
     */
    public function updateStoreProduct(Request $request, DropshippingStoreProduct $dropshippingStoreProduct)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);

        // Check if user owns the store product
        if ($dropshippingStoreProduct->store_id !== $currentStoreId) {
            return redirect()->back()->with('error', __('You do not have permission to modify this product.'));
        }

        $request->validate([
            'category_id' => 'nullable|exists:categories,id',
        ]);

        // Validate category belongs to current store
        if ($request->category_id) {
            $category = \App\Models\Category::where('id', $request->category_id)
                ->where('store_id', $currentStoreId)
                ->first();
            if (!$category) {
                return redirect()->back()->with('error', __('Invalid category selected.'));
            }
        }

        try {
            if ($request->has('category_id')) {
                $dropshippingStoreProduct->category_id = $request->category_id;
            }
            if ($request->has('selling_price')) {
                $dropshippingStoreProduct->selling_price = $request->selling_price;
            }
            if ($request->has('is_active')) {
                $dropshippingStoreProduct->is_active = $request->is_active;
            }
            if ($request->has('is_featured')) {
                $dropshippingStoreProduct->is_featured = $request->is_featured;
            }
            if ($request->has('is_trending')) {
                $dropshippingStoreProduct->is_trending = $request->is_trending;
            }
            $dropshippingStoreProduct->save();

            return redirect()->back()->with('success', __('Product updated successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Soft delete dropshipping store product
     */
    public function deleteStoreProduct(DropshippingStoreProduct $dropshippingStoreProduct)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);

        // Check if user owns the store product
        if ($dropshippingStoreProduct->store_id !== $currentStoreId) {
            return redirect()->back()->with('error', __('You do not have permission to delete this product.'));
        }

        try {
            $dropshippingStoreProduct->delete(); // Soft delete

            return redirect()->back()->with('success', __('Product deleted successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Get dropshipping orders (for supplier)
     */
    public function supplierOrders()
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);

        $orders = DropshippingOrder::with(['order', 'order.items', 'order.customer', 'supplierProduct', 'resellerStore.user'])
            ->where('supplier_store_id', $currentStoreId)
            ->latest()
            ->get()
            ->map(function ($order) {
                // Get quantity from order items
                $orderItem = $order->order->items->firstWhere('product_id', $order->supplier_product_id);
                $quantity = $orderItem ? $orderItem->quantity : 1;

                return [
                    'id' => $order->id,
                    'order_number' => $order->order->order_number ?? '',
                    'order_id' => $order->order_id,
                    'product' => [
                        'id' => $order->supplierProduct->id ?? null,
                        'name' => $order->supplierProduct->name ?? '',
                        'image' => $order->supplierProduct->cover_image ?? '',
                    ],
                    'reseller' => [
                        'store_name' => $order->resellerStore->name ?? '',
                        'user_name' => $order->resellerStore->user->name ?? '',
                    ],
                    'customer' => [
                        'name' => $order->order->customer_name ?? '',
                        'phone' => $order->order->customer_phone ?? '',
                        'address' => $order->order->shipping_address ?? '',
                    ],
                    'quantity' => $quantity,
                    'supplier_price' => $order->supplier_price,
                    'supplier_currency' => $order->supplier_currency,
                    'reseller_price' => $order->reseller_price,
                    'reseller_currency' => $order->reseller_currency,
                    'profit_coins' => $order->profit_coins,
                    'status' => $order->status,
                    'tracking_number' => $order->tracking_number,
                    'rejection_reason' => $order->rejection_reason,
                    'confirmed_at' => $order->confirmed_at?->format('Y-m-d H:i:s'),
                    'rejected_at' => $order->rejected_at?->format('Y-m-d H:i:s'),
                    'shipped_at' => $order->shipped_at?->format('Y-m-d H:i:s'),
                    'shipping_managed_at' => $order->shipping_managed_at?->format('Y-m-d H:i:s'),
                    'delivered_at' => $order->delivered_at?->format('Y-m-d H:i:s'),
                    'created_at' => $order->created_at->format('Y-m-d H:i:s'),
                    // SideUp Integration
                    'sideup' => [
                        'isSynced' => $order->isSyncedWithSideup(),
                        'canSync' => $order->canSyncWithSideup(),
                        'canCancel' => $order->canCancelSideupOrder(),
                        'orderId' => $order->sideup_order_id,
                        'shipmentCode' => $order->sideup_shipment_code,
                        'trackingCode' => $order->sideup_tracking_code,
                        'status' => $order->sideup_status,
                        'statusLabel' => $order->sideup_status_label,
                        'courier' => $order->sideup_courier,
                        'isInternational' => $order->is_international_shipping,
                        'syncedAt' => $order->sideup_synced_at?->format('Y-m-d H:i:s'),
                    ],
                    // Customer delivery address
                    'delivery_address' => [
                        'name' => trim(($order->order->customer_first_name ?? '') . ' ' . ($order->order->customer_last_name ?? '')),
                        'phone' => $order->order->customer_phone ?? $order->order->whatsapp_number ?? '',
                        'address' => $order->order->shipping_address ?? '',
                        'city' => $order->order->shipping_city ?? '',
                        'state' => $order->order->shipping_state ?? '',
                        'postal_code' => $order->order->shipping_postal_code ?? '',
                        'country' => $order->order->shipping_country ?? '',
                        'country_code' => $this->getCountryCode($order->order->shipping_country ?? ''),
                    ],
                    // Pre-selected courier from customer checkout
                    'selected_courier_name' => $order->order->selected_courier_name ?? null,
                    'selected_shipping_price' => $order->order->selected_shipping_price ?? null,
                ];
            });

        // Check if SideUp is configured for the supplier's store
        $currentStore = Store::find($currentStoreId);
        $sideupEnabled = $currentStore->enable_sideup_shipping ?? false;

        return Inertia::render('dropshipping/supplier-orders', [
            'orders' => $orders,
            'sideupEnabled' => $sideupEnabled,
        ]);
    }

    /**
     * Get dropshipping orders (for reseller)
     */
    public function resellerOrders()
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);

        // Get all orders from this reseller store that contain dropshipping products
        $orders = DropshippingOrder::with(['order', 'order.items', 'order.customer', 'supplierProduct', 'supplierStore.user'])
            ->where('reseller_store_id', $currentStoreId)
            ->latest()
            ->get()
            ->groupBy('order_id')
            ->map(function ($dropshippingOrders, $orderId) {
                $firstOrder = $dropshippingOrders->first();
                $order = $firstOrder->order;

                return [
                    'order_id' => $orderId,
                    'order_number' => $order->order_number ?? '',
                    'customer' => [
                        'name' => $order->customer_name ?? '',
                        'phone' => $order->customer_phone ?? '',
                        'address' => $order->shipping_address ?? '',
                    ],
                    'total_amount' => $order->total_amount ?? 0,
                    'status' => $order->status ?? 'pending',
                    'created_at' => $order->created_at->format('Y-m-d H:i:s'),
                    'dropshipping_items' => $dropshippingOrders->map(function ($dropshippingOrder) {
                        // Get quantity from order items
                        $orderItem = $dropshippingOrder->order->items->firstWhere('product_id', $dropshippingOrder->supplier_product_id);
                        $quantity = $orderItem ? $orderItem->quantity : 1;

                        return [
                            'id' => $dropshippingOrder->id,
                            'product' => [
                                'id' => $dropshippingOrder->supplierProduct->id ?? null,
                                'name' => $dropshippingOrder->supplierProduct->name ?? '',
                                'image' => $dropshippingOrder->supplierProduct->cover_image ?? '',
                            ],
                            'supplier' => [
                                'store_name' => $dropshippingOrder->supplierStore->name ?? '',
                                'user_name' => $dropshippingOrder->supplierStore->user->name ?? '',
                            ],
                            'quantity' => $quantity,
                            'reseller_price' => $dropshippingOrder->reseller_price,
                            'reseller_currency' => $dropshippingOrder->reseller_currency,
                            'profit_coins' => $dropshippingOrder->profit_coins,
                            'status' => $dropshippingOrder->status,
                            'tracking_number' => $dropshippingOrder->tracking_number,
                            'rejection_reason' => $dropshippingOrder->rejection_reason,
                            'confirmed_at' => $dropshippingOrder->confirmed_at?->format('Y-m-d H:i:s'),
                            'rejected_at' => $dropshippingOrder->rejected_at?->format('Y-m-d H:i:s'),
                            'shipped_at' => $dropshippingOrder->shipped_at?->format('Y-m-d H:i:s'),
                            'shipping_managed_at' => $dropshippingOrder->shipping_managed_at?->format('Y-m-d H:i:s'),
                            'delivered_at' => $dropshippingOrder->delivered_at?->format('Y-m-d H:i:s'),
                            'created_at' => $dropshippingOrder->created_at->format('Y-m-d H:i:s'),
                        ];
                    })->values(),
                ];
            })
            ->values();

        return Inertia::render('dropshipping/reseller-orders', [
            'orders' => $orders,
        ]);
    }

    /**
     * Confirm dropshipping order
     */
    public function confirmOrder(DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Set locale based on user's language preference
        if ($user && $user->lang) {
            app()->setLocale($user->lang);
        }

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return redirect()->back()->with('error', __('You do not have permission to confirm this order.'));
        }

        try {
            $this->dropshippingService->confirmOrder($dropshippingOrder);

            return redirect()->back()->with('success', __('Order confirmed successfully.'));
        } catch (\Exception $e) {
            // Get error message - retranslate it to ensure it's in the correct language
            $errorMessage = $e->getMessage();

            // If exception has translation data, retranslate it with correct locale
            if (isset($e->available) && isset($e->required) && isset($e->order) && isset($e->profit)) {
                $errorMessage = __('Supplier does not have enough coins. Available: :available, Required: :required (Order: :order, Profit: :profit)', [
                    'available' => $e->available,
                    'required' => $e->required,
                    'order' => $e->order,
                    'profit' => $e->profit,
                ]);
            } elseif ($errorMessage === 'SUPPLIER_INSUFFICIENT_COINS' && isset($e->available) && isset($e->required) && isset($e->order) && isset($e->profit)) {
                // Fallback if message is placeholder
                $errorMessage = __('Supplier does not have enough coins. Available: :available, Required: :required (Order: :order, Profit: :profit)', [
                    'available' => $e->available,
                    'required' => $e->required,
                    'order' => $e->order,
                    'profit' => $e->profit,
                ]);
            }

            return redirect()->back()->with('error', $errorMessage);
        }
    }

    /**
     * Reject dropshipping order
     */
    public function rejectOrder(Request $request, DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return redirect()->back()->with('error', __('You do not have permission to reject this order.'));
        }

        // Check if order can be rejected (only pending_confirmation)
        if ($dropshippingOrder->status !== 'pending_confirmation') {
            return redirect()->back()->with('error', __('Only pending orders can be rejected.'));
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        try {
            $dropshippingOrder->status = 'rejected';
            $dropshippingOrder->rejected_at = now();
            $dropshippingOrder->rejection_reason = $request->rejection_reason;
            $dropshippingOrder->save();

            // Restore available quantity
            if ($dropshippingOrder->supplierProduct) {
                $dropshippingOrder->supplierProduct->increment('dropshipping_available_quantity');

                // Update availability for all stores
                DropshippingStoreProduct::where('product_id', $dropshippingOrder->supplier_product_id)
                    ->get()
                    ->each(function ($dsp) {
                        $dsp->updateAvailability();
                    });
            }

            return redirect()->back()->with('success', __('Order rejected successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Manage shipping (add tracking number) - MANUAL SHIPPING
     * NOTE: If SideUp is enabled for the supplier's store, manual shipping is BLOCKED
     * Supplier MUST use SideUp shipping to ensure proper tracking and automatic status updates
     */
    public function manageShipping(Request $request, DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return redirect()->back()->with('error', __('You do not have permission to manage shipping for this order.'));
        }

        // BLOCK manual shipping if SideUp is enabled for this supplier's store
        // This ensures all orders go through the shipping company for proper tracking
        $supplierStore = $dropshippingOrder->supplierStore;
        if ($supplierStore && $supplierStore->enable_sideup_shipping) {
            return redirect()->back()->with('error', __('Manual shipping is disabled. Please use SideUp shipping to create a shipment with proper tracking.'));
        }

        // Check if order is confirmed
        if ($dropshippingOrder->status !== 'confirmed') {
            return redirect()->back()->with('error', __('Order must be confirmed before managing shipping.'));
        }

        $request->validate([
            'tracking_number' => 'required|string|max:255',
        ]);

        try {
            $dropshippingOrder->tracking_number = $request->tracking_number;
            $dropshippingOrder->shipping_managed_at = now();
            $dropshippingOrder->status = 'shipped';
            $dropshippingOrder->shipped_at = now();
            $dropshippingOrder->save();

            return redirect()->back()->with('success', __('Shipping managed successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Confirm delivery
     * NOTE: Manual delivery confirmation is BLOCKED if order is synced with SideUp
     * Delivery must be confirmed automatically by SideUp to prevent fraud
     */
    public function confirmDelivery(DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return redirect()->back()->with('error', __('You do not have permission to confirm delivery.'));
        }

        // BLOCK manual delivery confirmation if synced with SideUp
        // This prevents suppliers from fraudulently confirming delivery to get profits
        if ($dropshippingOrder->isSyncedWithSideup()) {
            return redirect()->back()->with('error', __('Delivery confirmation is handled automatically by the shipping company. Please wait for the shipment to be delivered.'));
        }

        try {
            $this->dropshippingService->confirmDelivery($dropshippingOrder);

            return redirect()->back()->with('success', __('Delivery confirmed successfully.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    // ==========================================
    // SIDEUP INTEGRATION METHODS FOR DROPSHIPPING
    // ==========================================

    /**
     * Create SideUp shipment for dropshipping order (supplier ships to customer)
     */
    public function createSideupShipment(Request $request, DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => __('You do not have permission to create shipment for this order.'),
            ], 403);
        }

        // Check if order is confirmed
        if ($dropshippingOrder->status !== 'confirmed') {
            return response()->json([
                'success' => false,
                'message' => __('Order must be confirmed before creating shipment.'),
            ], 400);
        }

        // Check if already synced
        if ($dropshippingOrder->isSyncedWithSideup()) {
            return response()->json([
                'success' => false,
                'message' => __('Order already has a SideUp shipment.'),
            ], 400);
        }

        // Validate request - supports both domestic and international
        $validated = $request->validate([
            // Domestic fields
            'zone_id' => 'required_without:country_code|integer',
            'area_id' => 'required_without:country_code|integer',
            'courier_id' => 'required_without:courier|integer',
            // International fields
            'country_code' => 'nullable|string|max:3',
            'country_id' => 'nullable|integer',
            'state_id' => 'nullable|integer',
            'city_name' => 'nullable|string',
            'city_id' => 'nullable|integer',
            'postal_code' => 'nullable|string',
            'courier' => 'nullable|string',
            'service_type' => 'nullable|string',
            'weight' => 'nullable|numeric|min:0.1',
        ]);

        try {
            $sideupService = app(SideupService::class);
            $mainOrder = $dropshippingOrder->order;
            $product = $dropshippingOrder->supplierProduct;

            // Determine if domestic or international
            $isInternational = !empty($validated['country_code']) || !empty($validated['country_id']);

            // Get quantity from order items
            $orderItem = $mainOrder->items->firstWhere('product_id', $dropshippingOrder->supplier_product_id);
            $quantity = $orderItem ? $orderItem->quantity : 1;

            // Prepare item description
            $itemDescription = $product->name . ' x ' . $quantity;

            // Calculate COD amount (supplier price)
            $codAmount = $dropshippingOrder->supplier_price;

            if ($isInternational) {
                // International shipment - uses different API endpoint
                // NOTE: Many countries don't support COD for international shipping
                // We'll send item_cost as 0 for international (PREPAID)
                $countryCode = $validated['country_code'] ?? $this->getCountryCode($validated['country_id'] ?? '');
                
                // Countries that support COD for international shipping (Saudi Arabia domestic is handled separately)
                $codSupportedCountries = ['SA', 'SAU', 'AE', 'UAE', 'KW', 'KWT', 'BH', 'BHR', 'OM', 'OMN', 'QA', 'QAT'];
                $supportsCOD = in_array(strtoupper($countryCode), $codSupportedCountries);
                
                $shipmentData = [
                    'name' => trim($mainOrder->customer_first_name . ' ' . $mainOrder->customer_last_name),
                    'phone' => $mainOrder->customer_phone ?? $mainOrder->whatsapp_number,
                    'address' => $mainOrder->shipping_address,
                    'country_code' => $countryCode,
                    'state_name' => $validated['state_id'] ?? null,
                    'city_name' => $validated['city_name'] ?? ($validated['city_id'] ?? $mainOrder->shipping_city),
                    'postal_code' => $validated['postal_code'] ?? $mainOrder->shipping_postal_code ?? '',
                    'courier' => $validated['courier'] ?? $this->mapCourierIdToName($validated['courier_id'] ?? 1),
                    'service_type' => $validated['service_type'] ?? 'express',
                    'weight' => $validated['weight'] ?? 1,
                    'item_description' => $itemDescription,
                    'item_cost' => $supportsCOD ? $codAmount : 0, // Only send COD for supported countries
                    'notes' => 'DS-' . $dropshippingOrder->id,
                ];
                
                Log::info('Creating international shipment', [
                    'dropshipping_order_id' => $dropshippingOrder->id,
                    'country_code' => $countryCode,
                    'supports_cod' => $supportsCOD,
                    'item_cost' => $shipmentData['item_cost'],
                ]);

                $result = $sideupService->createInternationalOrder($shipmentData);
            } else {
                // Domestic shipment - uses SideUp domestic API
                $shipmentData = [
                    'receiver_name' => trim($mainOrder->customer_first_name . ' ' . $mainOrder->customer_last_name),
                    'receiver_phone' => $mainOrder->customer_phone ?? $mainOrder->whatsapp_number,
                    'receiver_address' => $mainOrder->shipping_address,
                    'drop' => [
                        'zone' => $validated['zone_id'],
                        'area' => $validated['area_id'],
                    ],
                    'courier_id' => $validated['courier_id'],
                    'description' => $itemDescription,
                    'item_cost' => $codAmount,
                    'notes' => 'DS-' . $dropshippingOrder->id,
                ];

                $result = $sideupService->createDomesticOrder($shipmentData);
            }

            if ($result['success']) {
                // Check if we got actual shipment data (not just a warning)
                $shipmentCode = $result['data']['shipment_code'] ?? null;
                $orderId = $result['data']['id'] ?? null;
                
                // If no shipment code, check for error/warning in the response
                if (!$shipmentCode && !$orderId) {
                    // Extract any warning/error message from the response
                    $warningMessage = $result['data']['country'] ?? $result['data']['status']['message'] ?? null;
                    
                    Log::warning('SideUp shipment created but no shipment code returned', [
                        'dropshipping_order_id' => $dropshippingOrder->id,
                        'result' => $result,
                    ]);
                    
                    return response()->json([
                        'success' => false,
                        'message' => $warningMessage ?: __('Shipment created but no tracking data received. Please try again or contact support.'),
                    ], 400);
                }
                
                // Update dropshipping order with SideUp data
                $dropshippingOrder->update([
                    'sideup_order_id' => $orderId,
                    'sideup_shipment_code' => $shipmentCode,
                    'sideup_tracking_code' => $result['data']['tracking_code'] ?? $shipmentCode,
                    'sideup_status' => is_string($result['data']['status']) ? $result['data']['status'] : 'to_be_assigned',
                    'sideup_courier' => $result['data']['courier']['name'] ?? null,
                    'is_international_shipping' => $isInternational,
                    'sideup_synced_at' => now(),
                    // Also update legacy tracking number
                    'tracking_number' => $result['data']['tracking_code'] ?? $shipmentCode,
                    'shipping_managed_at' => now(),
                    'status' => 'shipped',
                    'shipped_at' => now(),
                ]);

                return response()->json([
                    'success' => true,
                    'message' => __('SideUp shipment created successfully.'),
                    'data' => [
                        'shipmentCode' => $shipmentCode,
                        'trackingCode' => $result['data']['tracking_code'] ?? $shipmentCode,
                        'status' => is_string($result['data']['status']) ? $result['data']['status'] : 'to_be_assigned',
                    ],
                ]);
            } else {
                // Extract error message from SideUp response
                $errorMessage = $this->extractSideupErrorMessage($result['error'] ?? null);
                
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage ?: __('Failed to create SideUp shipment.'),
                ], 400);
            }
        } catch (\Exception $e) {
            Log::error('Failed to create SideUp shipment for dropshipping order', [
                'dropshipping_order_id' => $dropshippingOrder->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('Failed to create shipment: ') . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Refresh SideUp status for dropshipping order
     */
    public function refreshSideupStatus(DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => __('You do not have permission to view this order.'),
            ], 403);
        }

        if (!$dropshippingOrder->isSyncedWithSideup()) {
            return response()->json([
                'success' => false,
                'message' => __('Order is not synced with SideUp.'),
            ], 400);
        }

        try {
            $sideupService = app(SideupService::class);
            $result = $sideupService->getOrderByShipmentCode($dropshippingOrder->sideup_shipment_code);

            if ($result['success']) {
                $newStatus = $result['data']['status'] ?? $dropshippingOrder->sideup_status;

                // Update status if changed
                if ($newStatus !== $dropshippingOrder->sideup_status) {
                    $dropshippingOrder->update([
                        'sideup_status' => $newStatus,
                    ]);

                    // If delivered via SideUp, update local status too
                    if ($newStatus === 'delivered' && $dropshippingOrder->status !== 'delivered') {
                        $dropshippingOrder->update([
                            'status' => 'delivered',
                            'delivered_at' => now(),
                        ]);
                    }
                }

                return response()->json([
                    'success' => true,
                    'data' => [
                        'status' => $newStatus,
                        'statusLabel' => $dropshippingOrder->fresh()->sideup_status_label,
                    ],
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? __('Failed to fetch status.'),
                ], 400);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get AWB (Air Waybill) for dropshipping order
     */
    public function getSideupAwb(DropshippingOrder $dropshippingOrder)
    {
        $user = Auth::user();

        // Check if user owns the supplier store
        if ($dropshippingOrder->supplierStore->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => __('You do not have permission to view this order.'),
            ], 403);
        }

        if (!$dropshippingOrder->sideup_order_id) {
            return response()->json([
                'success' => false,
                'message' => __('Order is not synced with SideUp.'),
            ], 400);
        }

        try {
            $sideupService = app(SideupService::class);
            $result = $sideupService->getOrderAwb($dropshippingOrder->sideup_order_id);

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'awbHtml' => $result['data']['awb'] ?? '',
                    ],
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? __('Failed to fetch AWB.'),
                ], 400);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Map courier ID to courier name
     */
    private function mapCourierIdToName(int $courierId): string
    {
        // This mapping should match your SideUp courier IDs
        $couriers = [
            1 => 'aramex',
            2 => 'fedex',
            3 => 'jt',
            4 => 'mailers',
            5 => 'pdc',
        ];

        return $couriers[$courierId] ?? 'aramex';
    }
    
    /**
     * Extract error message from SideUp API response
     * SideUp returns errors in various formats:
     * - { status: { message: "..." }, data: ["error1", "error2"] }
     * - { message: "..." }
     * - String message
     */
    private function extractSideupErrorMessage($error): string
    {
        if (empty($error)) {
            return '';
        }
        
        // If it's already a string, return it
        if (is_string($error)) {
            return $error;
        }
        
        // If it's an array/object
        if (is_array($error)) {
            // Check for data array (validation errors)
            if (!empty($error['data']) && is_array($error['data'])) {
                // Filter to get only string error messages
                $messages = array_filter($error['data'], 'is_string');
                if (!empty($messages)) {
                    return implode(', ', $messages);
                }
            }
            
            // Check for status.message
            if (!empty($error['status']['message'])) {
                return $error['status']['message'];
            }
            
            // Check for direct message
            if (!empty($error['message'])) {
                return $error['message'];
            }
            
            // Check for error field
            if (!empty($error['error']) && is_string($error['error'])) {
                return $error['error'];
            }
        }
        
        return '';
    }
    
    /**
     * Get country code from ID or value
     */
    private function getCountryCode($countryValue): string
    {
        if (empty($countryValue)) {
            return '';
        }
        
        // If it's already a 2-3 letter code, return it
        if (!is_numeric($countryValue) && strlen($countryValue) <= 3) {
            return strtoupper($countryValue);
        }
        
        // If numeric, search by ID
        if (is_numeric($countryValue)) {
            $country = \App\Models\Country::find($countryValue);
            return $country->code ?? '';
        }
        
        // Otherwise search by name or code
        $country = \App\Models\Country::where('code', strtoupper($countryValue))
            ->orWhere('name', $countryValue)
            ->first();
        return $country->code ?? '';
    }
}
