<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\CustomPage;
use App\Models\Store;
use App\Models\User;
use App\Models\CartItem;
use App\Models\Shipping;
use App\Models\Order;
use App\Models\StoreSetting;
use App\Models\StoreConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use App\Services\CartCalculationService;

class ThemeController extends Controller
{
    /**
     * Get the store based on slug or resolved from domain
     */
    protected function getStore($storeSlug, Request $request = null)
    {
        // Check if store was resolved by domain middleware
        if ($request && $request->attributes->has('resolved_store')) {
            $store = $request->attributes->get('resolved_store');
            $configuration = StoreConfiguration::getConfiguration($store->id);
            $logo = $configuration['logo'] ?: '/storage/media/logo.png';
            $favicon = $configuration['favicon'] ?: '';

            // Load user relationship safely
            $store->load('user.plan');

            return [
                'id' => $store->id,
                'name' => $store->name,
                'logo' => $logo,
                'favicon' => $favicon,
                'description' => $store->description,
                'theme' => $store->theme,
                'slug' => $store->slug,
                'enable_sideup_shipping' => $store->enable_sideup_shipping ?? false,
                'pwa' => [
                    'enabled' => $store->enable_pwa && ($store->user && $store->user->plan && $store->user->plan->pwa_business === 'on'),
                    'name' => $store->pwa_name ?: $store->name,
                    'short_name' => $store->pwa_short_name ?: substr($store->name, 0, 12),
                    'description' => $store->pwa_description ?: $store->description,
                    'theme_color' => $store->pwa_theme_color ?: '#3B82F6',
                    'background_color' => $store->pwa_background_color ?: '#ffffff',
                    'icon' => $store->pwa_icon ?: $logo,
                    'display' => $store->pwa_display ?: 'standalone',
                    'orientation' => $store->pwa_orientation ?: 'portrait',
                    'manifest_url' => route('store.pwa.manifest', $store->slug),
                    'sw_url' => route('store.pwa.sw', $store->slug)
                ]
            ];
        }

        // Try to find the store in the database by slug
        $store = Store::where('slug', $storeSlug)->first();

        if (!$store) {
            abort(404, 'Store not found');
        }

        if (!$store->is_active) {
            abort(503, 'Store is not active');
        }

        $configuration = StoreConfiguration::getConfiguration($store->id);
        $logo = $configuration['logo'] ?? '/storage/media/logo.png';
        $favicon = $configuration['favicon'] ?? '';

        // Load user relationship safely
        $store->load('user.plan');

        return [
            'id' => $store->id,
            'name' => $store->name,
            'logo' => $logo,
            'favicon' => $favicon,
            'description' => $store->description,
            'theme' => $store->theme ?? 'default',
            'slug' => $store->slug,
            'pwa' => [
                'enabled' => $store->enable_pwa && ($store->user && $store->user->plan && $store->user->plan->pwa_business === 'on'),
                'name' => $store->pwa_name ?: $store->name,
                'short_name' => $store->pwa_short_name ?: substr($store->name, 0, 12),
                'description' => $store->pwa_description ?: $store->description,
                'theme_color' => $store->pwa_theme_color ?: '#3B82F6',
                'background_color' => $store->pwa_background_color ?: '#ffffff',
                'icon' => $store->pwa_icon ?: $logo,
                'display' => $store->pwa_display ?: 'standalone',
                'orientation' => $store->pwa_orientation ?: 'portrait',
                'manifest_url' => route('store.pwa.manifest', $store->slug),
                'sw_url' => route('store.pwa.sw', $store->slug)
            ]
        ];
    }

    /**
     * Get custom pages for navigation
     */
    protected function getCustomPages($storeId, $storeSlug)
    {
        try {
            return CustomPage::where('store_id', $storeId)
                ->where('status', 'published')
                ->where('show_in_navigation', true)
                ->orderBy('order')
                ->select('id', 'title', 'slug')
                ->get()
                ->map(function ($page) use ($storeSlug) {
                    return [
                        'id' => $page->id,
                        'name' => $page->title ?? '',
                        'href' => route('store.page', ['storeSlug' => $storeSlug, 'slug' => $page->slug ?? ''])
                    ];
                })
                ->values()
                ->toArray();
        } catch (\Exception $e) {
            Log::warning('Failed to get custom pages', ['store_id' => $storeId, 'error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Get common data for all store pages
     */
    protected function getCommonData()
    {
        return [
            'isLoggedIn' => Auth::guard('customer')->check(),
            'customer' => Auth::guard('customer')->user(),
        ];
    }

    /**
     * Display the store homepage.
     */
    public function home($storeSlug, Request $request = null)
    {
        try {
            $store = $this->getStore($storeSlug, $request);
        } catch (\Exception $e) {
            Log::error('Store not found in home method', [
                'slug' => $storeSlug,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            abort(404, 'Store not found');
        }

        // Log store data for debugging
        Log::info('Store home method called', [
            'store_id' => $store['id'] ?? null,
            'store_slug' => $storeSlug,
            'store_name' => $store['name'] ?? null,
            'store_theme' => $store['theme'] ?? null
        ]);

        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get dynamic content from database or fallback to static
        try {
            $storeContent = StoreSetting::getSettings($store['id'], $store['theme'] ?? 'default');
        } catch (\Exception $e) {
            Log::warning('Failed to get store content', ['store_id' => $store['id'], 'error' => $e->getMessage()]);
            $storeContent = [];
        }

        // Get store-specific currency settings
        $storeModel = Store::with('user')->find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Get categories for the store
        $categories = Category::where('store_id', $store['id'])
            ->where('is_active', true)
            ->whereNull('parent_id') // Only get parent categories
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->latest()
            ->take(4)
            ->get()
            ->map(function ($category) use ($storeSlug) {
                return [
                    'id' => $category->id,
                    'name' => $category->name ?? '',
                    'slug' => $category->slug ?? '',
                    'description' => $category->description ?? '',
                    'image' => $category->image ?? '',
                    'products_count' => $category->products_count ?? 0,
                    'href' => route('store.products', ['storeSlug' => $storeSlug]) . '?category=' . $category->id
                ];
            })
            ->toArray();

        // Get featured products for the store - include both regular and featured dropshipping products
        // Get featured dropshipping products added to this store
        $featuredDropshippingProductIds = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_featured', true)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->pluck('product_id')
            ->toArray();

        // Get regular featured products (store_id products)
        $regularFeaturedProducts = Product::where('store_id', $store['id'])
            ->where('is_active', true)
            ->with('category')
            ->latest()
            ->take(12)
            ->get();

        // Get featured dropshipping products
        $featuredDropshippingProducts = [];
        if (!empty($featuredDropshippingProductIds)) {
            $featuredDropshippingProducts = Product::whereIn('id', $featuredDropshippingProductIds)
                ->where('is_active', true)
                ->where('is_dropshipping_enabled', true)
                ->with('category')
                ->latest()
                ->take(12)
                ->get();
        }

        // Merge and take up to 12 products
        $featuredProducts = $regularFeaturedProducts->merge($featuredDropshippingProducts)
            ->unique('id')
            ->take(12);

        // Get dropshipping products mapping for featured (filter by is_featured)
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_featured', true)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereIn('product_id', $featuredProducts->pluck('id'))
            ->get()
            ->keyBy('product_id');

        // Get current store currency
        $currentStoreCurrency = 'USD'; // Default
        $storeModelForCurrency = Store::with('user')->find($store['id']);
        if ($storeModelForCurrency && $storeModelForCurrency->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModelForCurrency->user->id, $store['id']);
            $currentStoreCurrency = $storeSettings['defaultCurrency'] ?? 'USD';
        }

        // Get dropshipping service for currency conversion
        $dropshippingService = app(\App\Services\DropshippingService::class);

        $featuredProducts = $featuredProducts->map(function ($product) use ($dropshippingProductsMap, $currentStoreCurrency, $dropshippingService) {
            $dropshippingProduct = $dropshippingProductsMap->get($product->id);
            $isDropshipping = $dropshippingProduct !== null;

            // Use dropshipping selling price if available
            // Note: selling_price is already in the current store's currency (reseller's currency)
            // It was entered by the reseller in their store currency, so no conversion needed
            if ($isDropshipping && $dropshippingProduct && $dropshippingProduct->selling_price) {
                $displayPrice = (float) $dropshippingProduct->selling_price;
            } else {
                $displayPrice = (float) ($product->price ?? 0);
            }

            $displaySalePrice = $isDropshipping ? null : ($product->sale_price ?? null);

            // For dropshipping products, use available quantity
            $displayStock = $isDropshipping
                ? ((int) ($product->dropshipping_available_quantity ?? 0))
                : (int) ($product->stock ?? 0);

            return [
                'id' => $product->id,
                'name' => $product->name ?? '',
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => $product->cover_image ?? '',
                'stock' => $displayStock,
                'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : ($product->is_active ?? true),
                'variants' => is_array($product->variants) ? $product->variants : [],
                'is_dropshipping' => $isDropshipping,
                'category' => [
                    'id' => $product->category->id ?? null,
                    'name' => $product->category->name ?? 'Uncategorized',
                ],
            ];
        })
            ->toArray();

        // Get trending dropshipping products added to this store
        $trendingDropshippingProductIds = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->where('is_trending', true)
            ->whereNull('deleted_at')
            ->pluck('product_id')
            ->toArray();

        // Get regular trending products (store_id products)
        $regularTrendingProducts = Product::where('store_id', $store['id'])
            ->where('is_active', true)
            ->with('category')
            ->orderBy('created_at', 'desc')
            ->take(12)
            ->get();

        // Get trending dropshipping products
        $trendingDropshippingProducts = [];
        if (!empty($trendingDropshippingProductIds)) {
            $trendingDropshippingProducts = Product::whereIn('id', $trendingDropshippingProductIds)
                ->where('is_active', true)
                ->where('is_dropshipping_enabled', true)
                ->with('category')
                ->orderBy('created_at', 'desc')
                ->take(12)
                ->get();
        }

        // Merge and take up to 12 products
        $trendingProducts = $regularTrendingProducts->merge($trendingDropshippingProducts)
            ->unique('id')
            ->take(12);

        // Get dropshipping products mapping for trending (filter by is_trending)
        $trendingDropshippingMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_trending', true)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereIn('product_id', $trendingProducts->pluck('id'))
            ->get()
            ->keyBy('product_id');

        $trendingProducts = $trendingProducts->map(function ($product) use ($trendingDropshippingMap, $currentStoreCurrency, $dropshippingService) {
            $dropshippingProduct = $trendingDropshippingMap->get($product->id);
            $isDropshipping = $dropshippingProduct !== null;

            // Use dropshipping selling price if available
            // Note: selling_price is already in the current store's currency (reseller's currency)
            // It was entered by the reseller in their store currency, so no conversion needed
            if ($isDropshipping && $dropshippingProduct && $dropshippingProduct->selling_price) {
                $displayPrice = (float) $dropshippingProduct->selling_price;
            } else {
                $displayPrice = (float) ($product->price ?? 0);
            }

            $displaySalePrice = $isDropshipping ? null : ($product->sale_price ?? null);

            // For dropshipping products, use available quantity
            $displayStock = $isDropshipping
                ? ((int) ($product->dropshipping_available_quantity ?? 0))
                : (int) ($product->stock ?? 0);

            return [
                'id' => $product->id,
                'name' => $product->name ?? '',
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => $product->cover_image ?? '',
                'stock' => $displayStock,
                'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : ($product->is_active ?? true),
                'variants' => is_array($product->variants) ? $product->variants : [],
                'is_dropshipping' => $isDropshipping,
                'category' => [
                    'id' => $product->category->id ?? null,
                    'name' => $product->category->name ?? 'Uncategorized',
                ],
            ];
        })
            ->toArray();

        // Get latest blog posts for the store
        try {
            $blogPosts = Blog::where('store_id', $store['id'])
                ->where('status', 'published')
                ->where('published_at', '<=', now())
                ->with(['author', 'category'])
                ->latest('published_at')
                ->take(3)
                ->get()
                ->map(function ($post) {
                    $publishedAt = null;
                    if ($post->published_at) {
                        if ($post->published_at instanceof \Carbon\Carbon) {
                            $publishedAt = $post->published_at->toDateTimeString();
                        } elseif (is_string($post->published_at)) {
                            $publishedAt = $post->published_at;
                        } else {
                            $publishedAt = (string) $post->published_at;
                        }
                    }

                    return [
                        'id' => $post->id,
                        'title' => $post->title ?? '',
                        'slug' => $post->slug ?? '',
                        'excerpt' => $post->excerpt ?? '',
                        'featured_image' => $post->featured_image ?? '',
                        'published_at' => $publishedAt,
                        'author' => [
                            'id' => $post->author->id ?? null,
                            'name' => $post->author->name ?? 'Unknown',
                        ],
                        'category' => [
                            'id' => $post->category->id ?? null,
                            'name' => $post->category->name ?? null,
                        ],
                    ];
                })
                ->toArray();
        } catch (\Exception $e) {
            Log::warning('Failed to get blog posts', ['store_id' => $store['id'], 'error' => $e->getMessage()]);
            $blogPosts = [];
        }

        // Ensure all data is properly serialized
        $responseData = array_merge([
            'store' => $store,
            'storeContent' => is_array($storeContent) ? $storeContent : [],
            'storeSettings' => is_array($storeSettings) ? $storeSettings : [],
            'currencies' => is_array($currencies) ? $currencies : [],
            'themeConfig' => true,
            'theme' => $store['theme'] ?? 'default',
            'featuredProducts' => is_array($featuredProducts) ? $featuredProducts : [],
            'trendingProducts' => is_array($trendingProducts) ? $trendingProducts : [],
            'categories' => is_array($categories) ? $categories : [],
            'blogPosts' => is_array($blogPosts) ? $blogPosts : [],
            'customPages' => is_array($customPages) ? $customPages : [],
            'cartCount' => 0,
            'wishlistCount' => 0,
            'baseUrl' => config('app.url'),
        ], $this->getCommonData());

        // Final check - ensure all values are serializable
        $responseData = $this->ensureSerializable($responseData);

        // Validate that we can serialize the data
        // Try with different JSON flags to handle UTF-8 issues
        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_IGNORE')) {
            $jsonFlags |= JSON_INVALID_UTF8_IGNORE;
        } elseif (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }

        $jsonTest = json_encode($responseData, $jsonFlags);
        if ($jsonTest === false) {
            $jsonError = json_last_error_msg();
            Log::error('Failed to serialize Inertia data', [
                'error' => $jsonError,
                'json_error_code' => json_last_error(),
                'store_id' => $store['id'] ?? null
            ]);

            // Return minimal data if serialization fails
            $responseData = [
                'store' => $store,
                'storeContent' => [],
                'storeSettings' => [],
                'currencies' => [],
                'themeConfig' => true,
                'theme' => $store['theme'] ?? 'default',
                'featuredProducts' => [],
                'trendingProducts' => [],
                'categories' => [],
                'blogPosts' => [],
                'customPages' => [],
                'cartCount' => 0,
                'wishlistCount' => 0,
                'baseUrl' => config('app.url'),
                'isLoggedIn' => false,
                'customer' => null,
            ];
        }

        try {
            Log::info('Rendering Inertia store/index', [
                'store_id' => $store['id'] ?? null,
                'data_keys' => array_keys($responseData)
            ]);

            // Final UTF-8 cleanup before sending to Inertia
            $responseData = $this->deepCleanUtf8($responseData);

            return Inertia::render('store/index', $responseData);
        } catch (\Exception $e) {
            Log::error('Inertia render failed', [
                'error' => $e->getMessage(),
                'store_id' => $store['id'] ?? null,
                'store_slug' => $storeSlug,
                'trace' => $e->getTraceAsString()
            ]);

            // Return minimal response
            return Inertia::render('store/index', [
                'store' => $store,
                'storeContent' => [],
                'storeSettings' => [],
                'currencies' => [],
                'themeConfig' => true,
                'theme' => $store['theme'] ?? 'default',
                'featuredProducts' => [],
                'trendingProducts' => [],
                'categories' => [],
                'blogPosts' => [],
                'customPages' => [],
                'cartCount' => 0,
                'wishlistCount' => 0,
                'baseUrl' => config('app.url'),
                'isLoggedIn' => false,
                'customer' => null,
            ]);
        }
    }

    /**
     * Ensure all data in the array is JSON serializable
     */
    private function ensureSerializable($data)
    {
        if (is_array($data)) {
            $result = [];
            foreach ($data as $key => $value) {
                try {
                    $cleanKey = is_string($key) ? $this->cleanUtf8($key) : $key;
                    $result[$cleanKey] = $this->ensureSerializable($value);
                } catch (\Exception $e) {
                    Log::warning('Error cleaning array key', [
                        'key' => is_string($key) ? substr($key, 0, 50) : gettype($key),
                        'error' => $e->getMessage()
                    ]);
                    // Skip problematic keys
                    continue;
                }
            }
            return $result;
        } elseif (is_object($data)) {
            // Convert objects to arrays if they're not already serializable
            try {
                if (method_exists($data, 'toArray')) {
                    return $this->ensureSerializable($data->toArray());
                } elseif ($data instanceof \JsonSerializable) {
                    return $this->ensureSerializable($data->jsonSerialize());
                } elseif ($data instanceof \DateTime || $data instanceof \Carbon\Carbon) {
                    return $data->toDateTimeString();
                } else {
                    // Try to convert to array
                    return $this->ensureSerializable((array) $data);
                }
            } catch (\Exception $e) {
                Log::warning('Error serializing object', [
                    'class' => get_class($data),
                    'error' => $e->getMessage()
                ]);
                return null;
            }
        } elseif (is_resource($data)) {
            return null; // Resources cannot be serialized
        } elseif (is_string($data)) {
            return $this->cleanUtf8($data);
        } else {
            return $data;
        }
    }

    /**
     * Clean UTF-8 string to ensure it's valid for JSON encoding
     */
    private function cleanUtf8($string)
    {
        if (!is_string($string)) {
            return $string;
        }

        // First, try to fix encoding issues
        if (!mb_check_encoding($string, 'UTF-8')) {
            // Try to detect and convert from other encodings
            // Only use encodings that are supported by mb_detect_encoding
            $supportedEncodings = ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'];
            $detected = @mb_detect_encoding($string, $supportedEncodings, true);
            if ($detected && $detected !== 'UTF-8') {
                $string = @mb_convert_encoding($string, 'UTF-8', $detected);
            } else {
                // If detection fails, try to fix UTF-8
                $string = @mb_convert_encoding($string, 'UTF-8', 'UTF-8');
            }
        }

        // Remove null bytes and other problematic control characters (but keep valid UTF-8)
        $string = str_replace(["\0", "\x00"], '', $string);

        // Remove invalid UTF-8 sequences using iconv with IGNORE flag
        $cleaned = @iconv('UTF-8', 'UTF-8//IGNORE', $string);

        // If iconv fails or returns false, use mb_convert_encoding as fallback
        if ($cleaned === false || $cleaned === '') {
            // Try mb_convert_encoding with error handling
            $cleaned = mb_convert_encoding($string, 'UTF-8', 'UTF-8');
            // Remove any remaining invalid sequences
            $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $cleaned);
        }

        $string = $cleaned;

        // Final validation and cleanup
        if (!mb_check_encoding($string, 'UTF-8')) {
            // Last resort: remove any remaining invalid bytes
            $string = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $string);
        }

        return $string;
    }

    /**
     * Deep clean UTF-8 for all data recursively
     */
    private function deepCleanUtf8($data)
    {
        if (is_array($data)) {
            $cleaned = [];
            foreach ($data as $key => $value) {
                $cleanKey = is_string($key) ? $this->cleanUtf8($key) : $key;
                $cleaned[$cleanKey] = $this->deepCleanUtf8($value);
            }
            return $cleaned;
        } elseif (is_object($data)) {
            // Convert to array and clean
            if (method_exists($data, 'toArray')) {
                return $this->deepCleanUtf8($data->toArray());
            } else {
                return $this->deepCleanUtf8((array) $data);
            }
        } elseif (is_string($data)) {
            return $this->cleanUtf8($data);
        } else {
            return $data;
        }
    }

    /**
     * Clean store data to ensure UTF-8 validity
     */
    private function cleanStoreData($store)
    {
        if (!is_array($store)) {
            return $store;
        }

        $cleaned = [];
        foreach ($store as $key => $value) {
            if (is_string($value)) {
                $cleaned[$key] = $this->cleanUtf8($value);
            } elseif (is_array($value)) {
                $cleaned[$key] = $this->cleanStoreData($value);
            } else {
                $cleaned[$key] = $value;
            }
        }
        return $cleaned;
    }

    /**
     * Display the cart page.
     */
    public function cart($storeSlug)
    {
        $store = $this->getStore($storeSlug);

        // Get actual cart items from database with UTF-8 cleaning
        $cleanUtf8Fn = [$this, 'cleanUtf8'];

        // Get dropshipping products map for this store
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->with('product')
            ->get()
            ->keyBy('product_id');

        $cartItems = CartItem::where('store_id', $store['id'])
            ->where('session_id', session()->getId())
            ->with(['product', 'product.category', 'product.store'])
            ->get()
            ->map(function ($item) use ($cleanUtf8Fn, $dropshippingProductsMap) {
                // Check if this is a dropshipping product
                // This must match CartCalculationService logic exactly
                $dropshippingProduct = $dropshippingProductsMap->get($item->product_id);
                // Match CartCalculationService: $dropshippingProduct && $item->product->is_dropshipping_enabled
                $isDropshipping = $dropshippingProduct && $item->product && $item->product->is_dropshipping_enabled;

                // Use dropshipping selling_price if available (already in current store's currency)
                // For regular products, use sale_price if available, otherwise use price
                // This must match the logic in CartCalculationService exactly
                if ($isDropshipping && $dropshippingProduct) {
                    // For dropshipping products, use selling_price from dropshipping_store_products
                    // This price is already in the current store's currency
                    $displayPrice = (float) $dropshippingProduct->selling_price;
                    $displaySalePrice = null;
                } else {
                    // For regular products, use sale_price if available, otherwise use price
                    // This matches CartCalculationService logic: $item->product->sale_price ?? $item->product->price
                    $displayPrice = (float) ($item->product->sale_price ?? $item->product->price);
                    $displaySalePrice = $item->product->sale_price ? (float) $item->product->sale_price : null;
                }

                // For dropshipping products, use available quantity from original product
                $displayStock = $isDropshipping
                    ? ((int) ($item->product->dropshipping_available_quantity ?? 0))
                    : (int) $item->product->stock;

                // Calculate item total (price * quantity)
                $itemTotal = $displayPrice * $item->quantity;

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => call_user_func($cleanUtf8Fn, $item->product->name ?? ''),
                    'price' => $displayPrice,
                    'sale_price' => $displaySalePrice,
                    'cover_image' => call_user_func($cleanUtf8Fn, $item->product->cover_image ?? ''),
                    'quantity' => $item->quantity,
                    'stock' => $displayStock,
                    'total' => $itemTotal, // Total for this item (price * quantity)
                    'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : $item->product->is_active,
                    'is_dropshipping' => $isDropshipping,
                    'category' => [
                        'id' => $item->product->category_id,
                        'name' => call_user_func($cleanUtf8Fn, $item->product->category->name ?? 'Uncategorized')
                    ]
                ];
            })
            ->toArray();

        // Get available shipping methods for the store
        $shippingMethods = Shipping::where('store_id', $store['id'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        // Calculate cart totals using service (without shipping initially)
        $calculation = CartCalculationService::calculateCartTotals(
            $store['id'],
            session()->getId()
        );

        $subtotal = $calculation['subtotal'];
        $discount = $calculation['discount'];
        $shipping = $calculation['shipping'];
        $tax = $calculation['tax'];
        $total = $calculation['total'];

        // Get custom pages for navigation with UTF-8 cleaning
        $customPages = CustomPage::where('store_id', $store['id'])
            ->where('status', 'published')
            ->where('show_in_navigation', true)
            ->orderBy('order')
            ->select('id', 'title', 'slug')
            ->get()
            ->map(function ($page) use ($storeSlug, $cleanUtf8Fn) {
                return [
                    'id' => $page->id,
                    'name' => call_user_func($cleanUtf8Fn, $page->title ?? ''),
                    'href' => route('store.page', ['storeSlug' => $storeSlug, 'slug' => $page->slug])
                ];
            })
            ->toArray();

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Use theme-specific cart page
        $cartPage = 'store/cart'; // default and home-accessories
        if ($store['theme'] === 'fashion') $cartPage = 'store/fashion/FashionCart';
        if ($store['theme'] === 'electronics') $cartPage = 'store/electronics/ElectronicsCart';
        if ($store['theme'] === 'beauty-cosmetics') $cartPage = 'store/beauty-cosmetics/BeautyCart';
        if ($store['theme'] === 'jewelry') $cartPage = 'store/jewelry/JewelryCart';
        if ($store['theme'] === 'cars-automotive') $cartPage = 'store/cars-automotive/CarsCart';
        if ($store['theme'] === 'baby-kids') $cartPage = 'store/baby-kids/BabyKidsCart';

        // Prepare response data
        $responseData = array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'cartItems' => $cartItems,
            'cartSummary' => [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'shipping' => $shipping,
                'tax' => $tax,
                'total' => $total,
            ],
            'customPages' => $customPages,
            'cartCount' => 0,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 before sending to Inertia
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning cart data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($cartPage, $responseData);
    }

    /**
     * Display the my profile page.
     */
    public function myProfile($storeSlug)
    {
        // Check if customer is authenticated, redirect to login if not
        if (!Auth::guard('customer')->check()) {
            return redirect()->route('store.login', ['storeSlug' => $storeSlug])
                ->with('message', 'Please log in to view your profile.');
        }

        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);
        $customer = Auth::guard('customer')->user();
        $address = $customer->addresses()->where('type', 'billing')->where('is_default', true)->first();

        $cleanUtf8Fn = [$this, 'cleanUtf8'];

        $user = [
            'id' => $customer->id,
            'first_name' => call_user_func($cleanUtf8Fn, $customer->first_name ?? ''),
            'last_name' => call_user_func($cleanUtf8Fn, $customer->last_name ?? ''),
            'email' => $customer->email,
            'phone' => call_user_func($cleanUtf8Fn, $customer->phone ?? ''),
            'date_of_birth' => $customer->date_of_birth?->format('Y-m-d') ?? '',
            'gender' => call_user_func($cleanUtf8Fn, $customer->gender ?? ''),
            'address' => $address ? [
                'address' => call_user_func($cleanUtf8Fn, $address->address ?? ''),
                'city' => call_user_func($cleanUtf8Fn, $address->city ?? ''),
                'state' => call_user_func($cleanUtf8Fn, $address->state ?? ''),
                'postal_code' => call_user_func($cleanUtf8Fn, $address->postal_code ?? ''),
                'country' => call_user_func($cleanUtf8Fn, $address->country ?? ''),
            ] : [
                'address' => '',
                'city' => '',
                'state' => '',
                'postal_code' => '',
                'country' => 'United States',
            ],
        ];

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Use theme-specific profile page
        $profilePage = 'store/account/profile'; // default and home-accessories
        if ($store['theme'] === 'fashion') $profilePage = 'store/fashion/FashionProfile';
        if ($store['theme'] === 'electronics') $profilePage = 'store/electronics/ElectronicsProfile';
        if ($store['theme'] === 'beauty-cosmetics') $profilePage = 'store/beauty-cosmetics/BeautyProfile';
        if ($store['theme'] === 'jewelry') $profilePage = 'store/jewelry/JewelryProfile';
        if ($store['theme'] === 'furniture-interior') $profilePage = 'store/furniture-interior/FurnitureProfile';
        if ($store['theme'] === 'cars-automotive') $profilePage = 'store/cars-automotive/CarsProfile';
        if ($store['theme'] === 'baby-kids') $profilePage = 'store/baby-kids/BabyKidsProfile';

        $responseData = array_merge([
            'user' => $user,
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 and ensure serializable
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning profile data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($profilePage, $responseData);
    }

    /**
     * Display the my orders page.
     */
    public function myOrders($storeSlug)
    {
        // Check if customer is authenticated, redirect to login if not
        if (!Auth::guard('customer')->check()) {
            return redirect()->route('store.login', ['storeSlug' => $storeSlug])
                ->with('message', 'Please log in to view your orders.');
        }

        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get orders for logged in customer
        $customerOrders = Order::where('store_id', $store['id'])
            ->where('customer_id', Auth::guard('customer')->id())
            ->with(['items.product'])
            ->orderBy('created_at', 'desc')
            ->get();

        $orders = $customerOrders->map(function ($order) {
            return [
                'id' => $order->order_number,
                'date' => $order->created_at->toISOString(),
                'status' => ucfirst($order->status),
                'total' => (float) $order->total_amount,
                'items' => $order->items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->product_name,
                        'price' => (float) $item->unit_price,
                        'quantity' => $item->quantity,
                        'image' => $item->product->cover_image ?? '/placeholder.jpg',
                    ];
                })->toArray(),
            ];
        })->toArray();

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Use theme-specific orders page
        $ordersPage = 'store/account/orders'; // default and home-accessories
        if ($store['theme'] === 'fashion') $ordersPage = 'store/fashion/FashionOrders';
        if ($store['theme'] === 'electronics') $ordersPage = 'store/electronics/ElectronicsOrders';
        if ($store['theme'] === 'beauty-cosmetics') $ordersPage = 'store/beauty-cosmetics/BeautyOrders';
        if ($store['theme'] === 'jewelry') $ordersPage = 'store/jewelry/JewelryOrders';
        if ($store['theme'] === 'watches') $ordersPage = 'store/watches/WatchesOrders';
        if ($store['theme'] === 'furniture-interior') $ordersPage = 'store/furniture-interior/FurnitureOrders';
        if ($store['theme'] === 'cars-automotive') $ordersPage = 'store/cars-automotive/CarsOrders';
        if ($store['theme'] === 'baby-kids') $ordersPage = 'store/baby-kids/BabyKidsOrders';

        $responseData = array_merge([
            'orders' => $orders,
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 and ensure serializable
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning orders data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($ordersPage, $responseData);
    }

    /**
     * Display the product detail page.
     */
    public function product($storeSlug, $id)
    {
        $store = $this->getStore($storeSlug);

        // Check if this is a dropshipping product for this store
        $dropshippingProduct = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('product_id', $id)
            ->where('is_active', true)
            ->with('product.store.user', 'product.category')
            ->first();

        if ($dropshippingProduct) {
            // This is a dropshipping product - get the original product from supplier's store
            $product = $dropshippingProduct->product;

            // Verify the product is enabled for dropshipping and active
            if (!$product || !$product->is_dropshipping_enabled || !$product->is_active) {
                abort(404);
            }
        } else {
            // Regular product - get from current store
            $product = Product::where('store_id', $store['id'])
                ->where('id', $id)
                ->where('is_active', true)
                ->with('category')
                ->firstOrFail();
        }

        // Get product reviews with UTF-8 cleaning
        $cleanUtf8Fn = [$this, 'cleanUtf8'];
        $reviews = \App\Models\ProductReview::where('product_id', $id)
            ->where('is_approved', true)
            ->with('customer:id,first_name,last_name')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($review) use ($cleanUtf8Fn) {
                return [
                    'id' => $review->id,
                    'rating' => $review->rating,
                    'title' => call_user_func($cleanUtf8Fn, $review->title ?? ''),
                    'content' => call_user_func($cleanUtf8Fn, $review->content ?? ''),
                    'customer_name' => call_user_func($cleanUtf8Fn, ($review->customer->first_name ?? '') . ' ' . substr($review->customer->last_name ?? '', 0, 1) . '.'),
                    'created_at' => $review->created_at->diffForHumans(),
                    'store_response' => call_user_func($cleanUtf8Fn, $review->store_response ?? ''),
                ];
            });

        $averageRating = $reviews->avg('rating') ?: 0;
        $totalReviews = $reviews->count();

        // Check if this is a dropshipping product
        $isDropshipping = $dropshippingProduct !== null;

        // Get store model for currency
        $storeModel = Store::find($store['id']);

        // Get current store currency for price display
        $currentStoreCurrency = null;
        if ($storeModel) {
            $dropshippingService = app(\App\Services\DropshippingService::class);
            $currentStoreCurrency = $dropshippingService->getStoreCurrency($storeModel);
        }

        // For dropshipping products, use selling_price (already in current store's currency)
        // For regular products, use product price
        $displayPrice = $isDropshipping && $dropshippingProduct
            ? (float) $dropshippingProduct->selling_price
            : (float) $product->price;

        $displaySalePrice = $isDropshipping ? null : ($product->sale_price ? (float) $product->sale_price : null);

        // For dropshipping products, use available quantity from original product
        $displayStock = $isDropshipping
            ? ((int) ($product->dropshipping_available_quantity ?? 0))
            : (int) $product->stock;

        // Build product data with UTF-8 cleaning
        $productData = [
            'id' => $product->id,
            'name' => $this->cleanUtf8($product->name ?? ''),
            'sku' => $this->cleanUtf8($product->sku ?? ''),
            'description' => $this->cleanUtf8($product->description ?? ''),
            'specifications' => $this->cleanUtf8($product->specifications ?? ''),
            'details' => $this->cleanUtf8($product->details ?? ''),
            'price' => $displayPrice,
            'sale_price' => $displaySalePrice,
            'stock' => $displayStock,
            'cover_image' => $this->cleanUtf8($product->cover_image ?? ''),
            'images' => $this->cleanUtf8($product->images ?? ''),
            'category' => $isDropshipping && $dropshippingProduct && $dropshippingProduct->category
                ? [
                    'id' => $dropshippingProduct->category->id,
                    'name' => $this->cleanUtf8($dropshippingProduct->category->name ?? '')
                ]
                : ($product->category ? [
                    'id' => $product->category->id,
                    'name' => $this->cleanUtf8($product->category->name ?? '')
                ] : null),
            'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : $product->is_active,
            'variants' => is_array($product->variants) ? $this->deepCleanUtf8($product->variants) : [],
            'custom_fields' => is_array($product->custom_fields) ? $this->deepCleanUtf8($product->custom_fields) : [],
            'reviews' => $this->deepCleanUtf8($reviews),
            'average_rating' => round($averageRating, 1),
            'total_reviews' => $totalReviews,
            'is_dropshipping' => $isDropshipping,
        ];

        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings (storeModel already defined above)
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Get dropshipping product IDs for this store
        $dropshippingProductIds = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->pluck('product_id')
            ->toArray();

        // Get related products from same category (including dropshipping products)
        $relatedProductsQuery = Product::where(function ($q) use ($store, $dropshippingProductIds) {
            $q->where('store_id', $store['id'])
                ->orWhereIn('id', $dropshippingProductIds);
        })
            ->where('is_active', true)
            ->where('id', '!=', $id)
            ->when($product->category_id, function ($query) use ($product) {
                return $query->where('category_id', $product->category_id);
            })
            ->with('category')
            ->take(8)
            ->get();

        // Get dropshipping products map for price conversion
        $relatedDropshippingMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->whereIn('product_id', $relatedProductsQuery->pluck('id'))
            ->get()
            ->keyBy('product_id');

        $cleanUtf8Fn = [$this, 'cleanUtf8'];
        $relatedProducts = $relatedProductsQuery->map(function ($relatedProduct) use ($relatedDropshippingMap, $currentStoreCurrency, $cleanUtf8Fn) {
            $isDropshippingRelated = $relatedDropshippingMap->has($relatedProduct->id);
            $dropshippingProductRelated = $relatedDropshippingMap->get($relatedProduct->id);

            // Use dropshipping selling_price if available (already in current store's currency)
            $displayPrice = $isDropshippingRelated && $dropshippingProductRelated
                ? (float) $dropshippingProductRelated->selling_price
                : (float) $relatedProduct->price;

            $displaySalePrice = $isDropshippingRelated ? null : ($relatedProduct->sale_price ? (float) $relatedProduct->sale_price : null);

            $displayStock = $isDropshippingRelated
                ? ((int) ($relatedProduct->dropshipping_available_quantity ?? 0))
                : (int) $relatedProduct->stock;

            return [
                'id' => $relatedProduct->id,
                'name' => call_user_func($cleanUtf8Fn, $relatedProduct->name ?? ''),
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => call_user_func($cleanUtf8Fn, $relatedProduct->cover_image ?? ''),
                'stock' => $displayStock,
                'is_active' => $isDropshippingRelated ? ($dropshippingProductRelated->is_active ?? true) : $relatedProduct->is_active,
                'variants' => is_array($relatedProduct->variants) ? $relatedProduct->variants : [],
                'category' => [
                    'id' => $relatedProduct->category->id ?? null,
                    'name' => call_user_func($cleanUtf8Fn, $relatedProduct->category->name ?? 'Uncategorized'),
                ],
                'is_dropshipping' => $isDropshippingRelated,
            ];
        });

        // If no related products in same category, get random products from store (including dropshipping)
        if ($relatedProducts->isEmpty()) {
            $randomProductsQuery = Product::where(function ($q) use ($store, $dropshippingProductIds) {
                $q->where('store_id', $store['id'])
                    ->orWhereIn('id', $dropshippingProductIds);
            })
                ->where('is_active', true)
                ->where('id', '!=', $id)
                ->with('category')
                ->inRandomOrder()
                ->take(8)
                ->get();

            $randomDropshippingMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                ->whereIn('product_id', $randomProductsQuery->pluck('id'))
                ->get()
                ->keyBy('product_id');

            $cleanUtf8Fn = [$this, 'cleanUtf8'];
            $relatedProducts = $randomProductsQuery->map(function ($relatedProduct) use ($randomDropshippingMap, $currentStoreCurrency, $cleanUtf8Fn) {
                $isDropshippingRelated = $randomDropshippingMap->has($relatedProduct->id);
                $dropshippingProductRelated = $randomDropshippingMap->get($relatedProduct->id);

                // Use dropshipping selling_price if available (already in current store's currency)
                $displayPrice = $isDropshippingRelated && $dropshippingProductRelated
                    ? (float) $dropshippingProductRelated->selling_price
                    : (float) $relatedProduct->price;

                $displaySalePrice = $isDropshippingRelated ? null : ($relatedProduct->sale_price ? (float) $relatedProduct->sale_price : null);

                $displayStock = $isDropshippingRelated
                    ? ((int) ($relatedProduct->dropshipping_available_quantity ?? 0))
                    : (int) $relatedProduct->stock;

                return [
                    'id' => $relatedProduct->id,
                    'name' => call_user_func($cleanUtf8Fn, $relatedProduct->name ?? ''),
                    'price' => $displayPrice,
                    'sale_price' => $displaySalePrice,
                    'cover_image' => call_user_func($cleanUtf8Fn, $relatedProduct->cover_image ?? ''),
                    'stock' => $displayStock,
                    'is_active' => $isDropshippingRelated ? ($dropshippingProductRelated->is_active ?? true) : $relatedProduct->is_active,
                    'variants' => is_array($relatedProduct->variants) ? $relatedProduct->variants : [],
                    'category' => [
                        'id' => $relatedProduct->category->id ?? null,
                        'name' => call_user_func($cleanUtf8Fn, $relatedProduct->category->name ?? 'Uncategorized'),
                    ],
                    'is_dropshipping' => $isDropshippingRelated,
                ];
            });
        }

        // Use theme-specific product page
        $productPage = 'store/product'; // default and home-accessories
        if ($store['theme'] === 'home-accessories') $productPage = 'store/product'; // Use default with custom fields support
        if ($store['theme'] === 'fashion') $productPage = 'store/fashion/FashionProductDetail';
        if ($store['theme'] === 'electronics') $productPage = 'store/electronics/ElectronicsProductDetail';
        if ($store['theme'] === 'beauty-cosmetics') $productPage = 'store/beauty-cosmetics/BeautyProduct';
        if ($store['theme'] === 'jewelry') $productPage = 'store/jewelry/JewelryProductDetail';
        if ($store['theme'] === 'watches') $productPage = 'store/watches/WatchesProductDetail';
        if ($store['theme'] === 'cars-automotive') $productPage = 'store/cars-automotive/CarsProductDetail';
        if ($store['theme'] === 'baby-kids') $productPage = 'store/baby-kids/BabyKidsProductDetail';

        // Prepare response data
        $responseData = array_merge([
            'product' => $productData,
            'relatedProducts' => $relatedProducts,
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 before sending to Inertia
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning product data for Inertia', [
                'error' => $e->getMessage(),
                'product_id' => $id
            ]);
        }

        return Inertia::render($productPage, $responseData);
    }

    /**
     * Display the wishlist page.
     */
    public function wishlist($storeSlug)
    {
        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get wishlist items with UTF-8 cleaning
        $cleanUtf8Fn = [$this, 'cleanUtf8'];

        // Get dropshipping products map for this store
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->with('product')
            ->get()
            ->keyBy('product_id');

        $query = \App\Models\WishlistItem::where('store_id', $store['id'])
            ->with(['product.category']);

        if (auth()->guard('customer')->check()) {
            $query->where('customer_id', auth()->guard('customer')->id());
        } else {
            $query->where('session_id', session()->getId())
                ->whereNull('customer_id');
        }

        $wishlistItems = $query->get()->map(function ($item) use ($cleanUtf8Fn, $dropshippingProductsMap) {
            // Check if this is a dropshipping product
            $dropshippingProduct = $dropshippingProductsMap->get($item->product_id);
            $isDropshipping = $dropshippingProduct !== null;

            // Use dropshipping selling_price if available
            if ($isDropshipping && $dropshippingProduct && $dropshippingProduct->selling_price) {
                $displayPrice = (float) $dropshippingProduct->selling_price;
                $displaySalePrice = null;
            } else {
                $displayPrice = (float) ($item->product->sale_price ?? $item->product->price);
                $displaySalePrice = $item->product->sale_price ? (float) $item->product->sale_price : null;
            }

            // For dropshipping products, use available quantity
            $displayStock = $isDropshipping
                ? ((int) ($item->product->dropshipping_available_quantity ?? 0))
                : (int) $item->product->stock;

            return [
                'id' => $item->product->id,
                'product_id' => $item->product->id,
                'name' => call_user_func($cleanUtf8Fn, $item->product->name ?? ''),
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => call_user_func($cleanUtf8Fn, $item->product->cover_image ?? ''),
                'stock' => $displayStock,
                'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : ($item->product->is_active ?? true),
                'variants' => is_string($item->product->variants) ? $this->deepCleanUtf8(json_decode($item->product->variants, true)) : ($this->deepCleanUtf8($item->product->variants ?? [])),
                'is_dropshipping' => $isDropshipping,
                'category' => [
                    'id' => $item->product->category_id,
                    'name' => call_user_func($cleanUtf8Fn, $item->product->category->name ?? 'Uncategorized')
                ]
            ];
        });

        // Get related products (random products from same categories or all products) with UTF-8 cleaning
        $relatedProducts = \App\Models\Product::where('store_id', $store['id'])
            ->where('is_active', true)
            ->with('category')
            ->inRandomOrder()
            ->take(4)
            ->get()
            ->map(function ($product) use ($cleanUtf8Fn) {
                return [
                    'id' => $product->id,
                    'name' => call_user_func($cleanUtf8Fn, $product->name ?? ''),
                    'price' => (float) $product->price,
                    'sale_price' => $product->sale_price ? (float) $product->sale_price : null,
                    'cover_image' => call_user_func($cleanUtf8Fn, $product->cover_image ?? ''),
                    'stock' => (int) $product->stock,
                    'is_active' => $product->is_active,
                    'category' => [
                        'id' => $product->category_id,
                        'name' => call_user_func($cleanUtf8Fn, $product->category->name ?? 'Uncategorized')
                    ]
                ];
            });

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) use ($cleanUtf8Fn) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => call_user_func($cleanUtf8Fn, $currency->name ?? '')
                ];
            })->toArray();
        }

        // Use theme-specific wishlist page
        $wishlistPage = 'store/wishlist'; // default and home-accessories
        if ($store['theme'] === 'fashion') $wishlistPage = 'store/fashion/FashionWishlist';
        if ($store['theme'] === 'electronics') $wishlistPage = 'store/electronics/ElectronicsWishlist';
        if ($store['theme'] === 'beauty-cosmetics') $wishlistPage = 'store/beauty-cosmetics/BeautyWishlist';
        if ($store['theme'] === 'jewelry') $wishlistPage = 'store/jewelry/JewelryWishlist';
        if ($store['theme'] === 'cars-automotive') $wishlistPage = 'store/cars-automotive/CarsWishlist';
        if ($store['theme'] === 'baby-kids') $wishlistPage = 'store/baby-kids/BabyKidsWishlist';

        // Prepare response data
        $responseData = array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'customPages' => $customPages,
            'wishlistItems' => $wishlistItems,
            'relatedProducts' => $relatedProducts,
            'cartCount' => 3,
            'wishlistCount' => $wishlistItems->count(),
        ], $this->getCommonData());

        // Clean UTF-8 before sending to Inertia
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning wishlist data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($wishlistPage, $responseData);
    }

    /**
     * Display a listing of blog posts.
     */
    public function blog($storeSlug)
    {
        $store = $this->getStore($storeSlug);

        $posts = Blog::with(['category', 'author'])
            ->where('store_id', $store['id'])
            ->where('status', 'published')
            ->latest('published_at')
            ->take(6)
            ->get();

        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Use theme-specific blog page
        $blogPage = 'store/blog/index'; // default and home-accessories
        if ($store['theme'] === 'fashion') $blogPage = 'store/fashion/FashionBlog';
        if ($store['theme'] === 'electronics') $blogPage = 'store/electronics/ElectronicsBlog';
        if ($store['theme'] === 'beauty-cosmetics') $blogPage = 'store/beauty-cosmetics/BeautyBlog';
        if ($store['theme'] === 'jewelry') $blogPage = 'store/jewelry/JewelryBlog';
        if ($store['theme'] === 'cars-automotive') $blogPage = 'store/cars-automotive/CarsBlog';
        if ($store['theme'] === 'baby-kids') $blogPage = 'store/baby-kids/BabyKidsBlog';

        return Inertia::render($blogPage, array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'posts' => $posts,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData()));
    }

    /**
     * Display the specified blog post.
     */
    public function blogPost($storeSlug, $slug)
    {
        $store = $this->getStore($storeSlug);

        $post = Blog::with(['category', 'author'])
            ->where('store_id', $store['id'])
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Use theme-specific blog post page
        $blogPostPage = 'store/blog/show'; // default and home-accessories
        if ($store['theme'] === 'fashion') $blogPostPage = 'store/fashion/FashionBlogPost';
        if ($store['theme'] === 'electronics') $blogPostPage = 'store/electronics/ElectronicsBlogPost';
        if ($store['theme'] === 'beauty-cosmetics') $blogPostPage = 'store/beauty-cosmetics/BeautyBlogPost';
        if ($store['theme'] === 'jewelry') $blogPostPage = 'store/jewelry/JewelryBlogPost';
        if ($store['theme'] === 'cars-automotive') $blogPostPage = 'store/cars-automotive/CarsBlogPost';
        if ($store['theme'] === 'baby-kids') $blogPostPage = 'store/baby-kids/BabyKidsBlogPost';

        return Inertia::render($blogPostPage, array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'post' => $post,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData()));
    }

    /**
     * Display all products with filtering, sorting, and pagination.
     */
    public function products($storeSlug, Request $request)
    {
        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get all categories for filters with UTF-8 cleaning
        $cleanUtf8Fn = [$this, 'cleanUtf8'];
        $categories = Category::where('store_id', $store['id'])
            ->where('is_active', true)
            ->withCount('products')
            ->orderBy('name')
            ->get()
            ->map(function ($category) use ($cleanUtf8Fn, $store) {
                // Count dropshipping products assigned to this category
                $dropshippingProductsCount = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                    ->where('category_id', $category->id)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->count();

                return [
                    'id' => $category->id,
                    'name' => call_user_func($cleanUtf8Fn, $category->name ?? ''),
                    'products_count' => $category->products_count + $dropshippingProductsCount,
                ];
            });

        // Build query for products - include both regular products and dropshipping products
        $regularProductsQuery = Product::where('store_id', $store['id'])
            ->where('is_active', true)
            ->with(['category', 'reviews']);

        // Get dropshipping products added to this store
        $dropshippingProductIds = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->pluck('product_id')
            ->toArray();

        // Combine regular products with dropshipping products
        if (!empty($dropshippingProductIds)) {
            $query = Product::where(function ($q) use ($store, $dropshippingProductIds) {
                $q->where('store_id', $store['id'])
                    ->orWhereIn('id', $dropshippingProductIds);
            })
                ->where('is_active', true)
                ->with(['category', 'reviews']);
        } else {
            $query = $regularProductsQuery;
        }

        // Apply filters
        if ($request->filled('search')) {
            // Search in both regular products and dropshipping products
            // The search already works because we're querying Product table which includes dropshipping products
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('category')) {
            // Get dropshipping products that are assigned to this category
            $dropshippingProductIdsForCategory = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                ->where('category_id', $request->category)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->pluck('product_id')
                ->toArray();

            // Filter: either regular products with this category_id OR dropshipping products assigned to this category
            $query->where(function ($q) use ($request, $dropshippingProductIdsForCategory) {
                $q->where('category_id', $request->category);

                // Also include dropshipping products assigned to this category
                if (!empty($dropshippingProductIdsForCategory)) {
                    $q->orWhereIn('id', $dropshippingProductIdsForCategory);
                }
            });
        }

        if ($request->filled('min_price')) {
            // For dropshipping products, check both regular price and selling_price
            $dropshippingIdsWithMinPrice = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                ->where('selling_price', '>=', $request->min_price)
                ->pluck('product_id')
                ->toArray();

            $query->where(function ($q) use ($request, $dropshippingIdsWithMinPrice) {
                $q->where('price', '>=', $request->min_price);
                if (!empty($dropshippingIdsWithMinPrice)) {
                    $q->orWhereIn('id', $dropshippingIdsWithMinPrice);
                }
            });
        }

        if ($request->filled('max_price')) {
            // For dropshipping products, check both regular price and selling_price
            $dropshippingIdsWithMaxPrice = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                ->where('selling_price', '<=', $request->max_price)
                ->pluck('product_id')
                ->toArray();

            $query->where(function ($q) use ($request, $dropshippingIdsWithMaxPrice) {
                $q->where('price', '<=', $request->max_price);
                if (!empty($dropshippingIdsWithMaxPrice)) {
                    $q->orWhereIn('id', $dropshippingIdsWithMaxPrice);
                }
            });
        }

        if ($request->filled('availability')) {
            if ($request->availability === 'in_stock') {
                // For dropshipping products, check dropshipping_available_quantity
                $dropshippingInStockIds = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->whereHas('product', function ($q) {
                        $q->where('dropshipping_available_quantity', '>', 0);
                    })
                    ->pluck('product_id')
                    ->toArray();

                $query->where(function ($q) use ($dropshippingInStockIds) {
                    $q->where('stock', '>', 0);
                    if (!empty($dropshippingInStockIds)) {
                        $q->orWhereIn('id', $dropshippingInStockIds);
                    }
                });
            } elseif ($request->availability === 'out_of_stock') {
                // For dropshipping products, check dropshipping_available_quantity
                $dropshippingOutOfStockIds = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->whereHas('product', function ($q) {
                        $q->where(function ($q2) {
                            $q2->where('dropshipping_available_quantity', '<=', 0)
                                ->orWhereNull('dropshipping_available_quantity');
                        });
                    })
                    ->pluck('product_id')
                    ->toArray();

                $query->where(function ($q) use ($dropshippingOutOfStockIds) {
                    $q->where('stock', '<=', 0);
                    if (!empty($dropshippingOutOfStockIds)) {
                        $q->orWhereIn('id', $dropshippingOutOfStockIds);
                    }
                });
            }
        }

        if ($request->filled('rating')) {
            $query->whereIn('id', function ($q) use ($request) {
                $q->select('product_id')
                    ->from('product_reviews')
                    ->where('is_approved', true)
                    ->groupBy('product_id')
                    ->havingRaw('AVG(rating) >= ?', [$request->rating]);
            });
        }

        // Apply sorting
        // Note: For dropshipping products, we need to consider selling_price instead of price
        // However, Laravel doesn't easily allow conditional sorting in a single query
        // So we'll sort by created_at for now, and handle price sorting in the frontend if needed
        // Or we can do a more complex query that joins with dropshipping_store_products

        // Get all dropshipping products with their selling prices before sorting
        $allDropshippingProducts = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->pluck('selling_price', 'product_id');

        $sortType = $request->get('sort', 'popularity');

        switch ($sortType) {
            case 'newest':
                $query->orderBy('created_at', 'desc');
                break;
            case 'price_low_high':
                // For price sorting, we need to consider dropshipping selling_price
                // Use left join to include dropshipping prices in sorting
                $query->leftJoin('dropshipping_store_products', function ($join) use ($store) {
                    $join->on('products.id', '=', 'dropshipping_store_products.product_id')
                        ->where('dropshipping_store_products.store_id', '=', $store['id'])
                        ->where('dropshipping_store_products.is_active', '=', true)
                        ->whereNull('dropshipping_store_products.deleted_at');
                })
                    ->select('products.*')
                    ->orderByRaw('COALESCE(dropshipping_store_products.selling_price, products.price) ASC');
                break;
            case 'price_high_low':
                // Similar to price_low_high but descending
                $query->leftJoin('dropshipping_store_products', function ($join) use ($store) {
                    $join->on('products.id', '=', 'dropshipping_store_products.product_id')
                        ->where('dropshipping_store_products.store_id', '=', $store['id'])
                        ->where('dropshipping_store_products.is_active', '=', true)
                        ->whereNull('dropshipping_store_products.deleted_at');
                })
                    ->select('products.*')
                    ->orderByRaw('COALESCE(dropshipping_store_products.selling_price, products.price) DESC');
                break;
            case 'rating':
                $query->withAvg('reviews', 'rating')->orderBy('reviews_avg_rating', 'desc');
                break;
            default: // popularity
                $query->orderBy('created_at', 'desc');
                break;
        }

        // Pagination
        $perPage = $request->get('per_page', 12);

        // For price sorting, we need to sort manually to consider dropshipping selling_price
        if (in_array($sortType, ['price_low_high', 'price_high_low'])) {
            // Get all products matching the filters
            $allProducts = $query->with(['category', 'reviews'])->get();

            // Get dropshipping prices
            $dropshippingPricesForSort = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->whereIn('product_id', $allProducts->pluck('id'))
                ->pluck('selling_price', 'product_id')
                ->toArray();

            // Sort products by price (considering dropshipping selling_price)
            $allProducts = $allProducts->sortBy(function ($product) use ($dropshippingPricesForSort) {
                $price = $dropshippingPricesForSort[$product->id] ?? $product->price;
                return (float) $price;
            });

            if ($sortType === 'price_high_low') {
                $allProducts = $allProducts->reverse();
            }

            // Manual pagination
            $page = $request->get('page', 1);
            $offset = ($page - 1) * $perPage;
            $items = $allProducts->slice($offset, $perPage)->values();
            $total = $allProducts->count();

            $products = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $products = $query->paginate($perPage);
        }

        // Get dropshipping products mapping for this store (exclude deleted)
        // Eager load category relationship for dropshipping products
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->whereNull('deleted_at')
            ->whereIn('product_id', $products->pluck('id'))
            ->with('category')
            ->get()
            ->keyBy('product_id');

        // Get current store currency for products page
        $currentStoreCurrencyProducts = 'USD'; // Default
        $storeModelForProducts = Store::with('user')->find($store['id']);
        if ($storeModelForProducts && $storeModelForProducts->user) {
            $storeSettingsProducts = \App\Models\Setting::getUserSettings($storeModelForProducts->user->id, $store['id']);
            $currentStoreCurrencyProducts = $storeSettingsProducts['defaultCurrency'] ?? 'USD';
        }

        // Get dropshipping service for currency conversion
        $dropshippingServiceProducts = app(\App\Services\DropshippingService::class);

        // Transform products data with UTF-8 cleaning
        $productsData = $products->getCollection()->map(function ($product) use ($store, $dropshippingProductsMap, $currentStoreCurrencyProducts, $dropshippingServiceProducts, $cleanUtf8Fn) {
            // Check if this is a dropshipping product
            $dropshippingProduct = $dropshippingProductsMap->get($product->id);
            $isDropshipping = $dropshippingProduct !== null;

            // Use dropshipping selling price if available
            // Note: selling_price is already in the current store's currency (reseller's currency)
            // It was entered by the reseller in their store currency, so no conversion needed
            if ($isDropshipping && $dropshippingProduct && $dropshippingProduct->selling_price) {
                $displayPrice = (float) $dropshippingProduct->selling_price;
            } else {
                $displayPrice = (float) $product->price;
            }

            $displaySalePrice = $isDropshipping ? null : ($product->sale_price ? (float) $product->sale_price : null);

            // For dropshipping products, use available quantity from the original product
            $displayStock = $isDropshipping
                ? ((int) ($product->dropshipping_available_quantity ?? 0))
                : (int) $product->stock;

            return [
                'id' => $product->id,
                'name' => call_user_func($cleanUtf8Fn, $product->name ?? ''),
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => call_user_func($cleanUtf8Fn, $product->cover_image ?? ''),
                'stock' => $displayStock,
                'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : $product->is_active,
                'variants' => is_array($product->variants) ? $this->deepCleanUtf8($product->variants) : [],
                'is_dropshipping' => $isDropshipping,
                'category' => [
                    'id' => $product->category->id ?? null,
                    'name' => call_user_func($cleanUtf8Fn, $product->category->name ?? 'Uncategorized'),
                ],
                'average_rating' => $product->reviews()->avg('rating') ?: 0,
                'total_reviews' => $product->reviews()->count()
            ];
        });

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Use theme-specific products page
        $productsPage = 'store/products'; // default and home-accessories
        if ($store['theme'] === 'fashion') $productsPage = 'store/fashion/FashionProducts';
        if ($store['theme'] === 'electronics') $productsPage = 'store/electronics/ElectronicsProducts';
        if ($store['theme'] === 'beauty-cosmetics') $productsPage = 'store/beauty-cosmetics/BeautyProducts';
        if ($store['theme'] === 'jewelry') $productsPage = 'store/jewelry/JewelryProducts';
        if ($store['theme'] === 'watches') $productsPage = 'store/watches/WatchesProducts';
        if ($store['theme'] === 'furniture-interior') $productsPage = 'store/furniture-interior/FurnitureProducts';
        if ($store['theme'] === 'cars-automotive') $productsPage = 'store/cars-automotive/CarsProducts';
        if ($store['theme'] === 'baby-kids') $productsPage = 'store/baby-kids/BabyKidsProducts';
        if ($store['theme'] === 'perfume-fragrances') $productsPage = 'store/perfume-fragrances/PerfumeProducts';

        // Prepare response data
        // If we manually paginated, ensure products data matches paginator
        if (in_array($sortType, ['price_low_high', 'price_high_low'])) {
            $products->setCollection($productsData);
            $productsData = $products;
        }

        $responseData = array_merge([
            'products' => $productsData,
            'categories' => $categories,
            'brands' => [], // Add brands if needed
            'store' => $store,
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'customPages' => $customPages,
            'filters' => [
                'search' => $request->search,
                'category' => $request->category,
                'min_price' => $request->min_price,
                'max_price' => $request->max_price,
                'rating' => $request->rating,
                'availability' => $request->availability,
                'sort' => $request->sort,
                'per_page' => $perPage,
            ],
            'pagination' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'from' => $products->firstItem() ?: 0,
                'to' => $products->lastItem() ?: 0,
            ],
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 before sending to Inertia
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning products data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($productsPage, $responseData);
    }

    /**
     * Display products for a specific category.
     */
    public function category($storeSlug, $slug)
    {
        $store = $this->getStore($storeSlug);

        $category = Category::where('store_id', $store['id'])
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $products = Product::where('store_id', $store['id'])
            ->where('category_id', $category->id)
            ->where('is_active', true)
            ->with('category')
            ->latest()
            ->take(12)
            ->get();

        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        return Inertia::render('store/category', array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
            ],
            'products' => $products,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData()));
    }

    /**
     * Display a custom page.
     */
    public function customPage($storeSlug, $slug)
    {
        $store = $this->getStore($storeSlug);

        $page = CustomPage::where('store_id', $store['id'])
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Use theme-specific custom page
        $customPageComponent = 'store/custom-page'; // default and home-accessories
        if ($store['theme'] === 'fashion') $customPageComponent = 'store/fashion/FashionCustomPage';
        if ($store['theme'] === 'electronics') $customPageComponent = 'store/electronics/ElectronicsCustomPage';
        if ($store['theme'] === 'beauty-cosmetics') $customPageComponent = 'store/beauty-cosmetics/BeautyCustomPage';
        if ($store['theme'] === 'jewelry') $customPageComponent = 'store/jewelry/JewelryCustomPage';
        if ($store['theme'] === 'cars-automotive') $customPageComponent = 'store/cars-automotive/CarsCustomPage';
        if ($store['theme'] === 'baby-kids') $customPageComponent = 'store/baby-kids/BabyKidsCustomPage';

        return Inertia::render($customPageComponent, array_merge([
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'content' => $page->content,
                'slug' => $page->slug,
            ],
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'customPages' => $customPages,
            'cartCount' => 3,
            'wishlistCount' => 5,
        ], $this->getCommonData()));
    }

    /**
     * Display the order detail page.
     */
    public function orderDetail($storeSlug, $orderNumber)
    {
        // Check if customer is authenticated, redirect to login if not
        if (!Auth::guard('customer')->check()) {
            return redirect()->route('store.login', ['storeSlug' => $storeSlug])
                ->with('message', 'Please log in to view your order details.');
        }

        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get order for logged in customer
        $orderData = Order::where('order_number', $orderNumber)
            ->where('store_id', $store['id'])
            ->where('customer_id', Auth::guard('customer')->id())
            ->with(['items.product', 'shippingMethod'])
            ->first();

        $cleanUtf8Fn = [$this, 'cleanUtf8'];

        if ($orderData) {
            $shippingCity = null;
            $shippingState = null;
            $shippingCountry = null;

            try {
                if ($orderData->shipping_city) {
                    $cityModel = \App\Models\City::find($orderData->shipping_city);
                    $shippingCity = $cityModel ? $cityModel->name : $orderData->shipping_city;
                }
            } catch (\Exception $e) {
                $shippingCity = $orderData->shipping_city;
            }

            try {
                if ($orderData->shipping_state) {
                    $stateModel = \App\Models\State::find($orderData->shipping_state);
                    $shippingState = $stateModel ? $stateModel->name : $orderData->shipping_state;
                }
            } catch (\Exception $e) {
                $shippingState = $orderData->shipping_state;
            }

            try {
                if ($orderData->shipping_country) {
                    $countryModel = \App\Models\Country::find($orderData->shipping_country);
                    $shippingCountry = $countryModel ? $countryModel->name : $orderData->shipping_country;
                }
            } catch (\Exception $e) {
                $shippingCountry = $orderData->shipping_country;
            }

            $order = [
                'id' => $orderData->order_number,
                'date' => $orderData->created_at->toISOString(),
                'status' => ucfirst($orderData->status),
                'total' => (float) $orderData->total_amount,
                'subtotal' => (float) $orderData->subtotal,
                'discount' => (float) $orderData->discount_amount,
                'shipping' => (float) $orderData->shipping_amount,
                'tax' => (float) $orderData->tax_amount,
                'items' => $orderData->items->map(function ($item) use ($cleanUtf8Fn) {
                    return [
                        'id' => $item->id,
                        'name' => call_user_func($cleanUtf8Fn, $item->product_name ?? ''),
                        'price' => (float) $item->unit_price,
                        'quantity' => $item->quantity,
                        'image' => $item->product->cover_image ?? '/placeholder.jpg',
                    ];
                })->toArray(),
                'shipping_address' => [
                    'name' => call_user_func($cleanUtf8Fn, ($orderData->customer_first_name ?? '') . ' ' . ($orderData->customer_last_name ?? '')),
                    'street' => call_user_func($cleanUtf8Fn, $orderData->shipping_address ?? ''),
                    'city' => call_user_func($cleanUtf8Fn, $shippingCity ?? ''),
                    'state' => call_user_func($cleanUtf8Fn, $shippingState ?? ''),
                    'zip' => call_user_func($cleanUtf8Fn, $orderData->shipping_postal_code ?? ''),
                    'country' => call_user_func($cleanUtf8Fn, $shippingCountry ?? ''),
                ],
                'payment_method' => $orderData->payment_method === 'cod' ? 'Cash on Delivery' : ($orderData->payment_method === 'whatsapp' ? 'WhatsApp' : ($orderData->payment_method === 'telegram' ? 'Telegram' : ucfirst(str_replace('_', ' ', $orderData->payment_method)))),
                'shipping_method' => call_user_func($cleanUtf8Fn, $orderData->shippingMethod->name ?? ''),
            ];
        } else {
            abort(404, 'Order not found.');
        }

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Use theme-specific order detail page
        $orderDetailPage = 'store/order-detail'; // default and home-accessories
        if ($store['theme'] === 'fashion') $orderDetailPage = 'store/fashion/FashionOrderDetail';
        if ($store['theme'] === 'electronics') $orderDetailPage = 'store/electronics/ElectronicsOrderDetail';
        if ($store['theme'] === 'beauty-cosmetics') $orderDetailPage = 'store/beauty-cosmetics/BeautyOrderDetail';
        if ($store['theme'] === 'jewelry') $orderDetailPage = 'store/jewelry/JewelryOrderDetail';
        if ($store['theme'] === 'watches') $orderDetailPage = 'store/watches/WatchesOrderDetail';
        if ($store['theme'] === 'furniture-interior') $orderDetailPage = 'store/furniture-interior/FurnitureOrderDetail';
        if ($store['theme'] === 'cars-automotive') $orderDetailPage = 'store/cars-automotive/CarsOrderDetail';
        if ($store['theme'] === 'baby-kids') $orderDetailPage = 'store/baby-kids/BabyKidsOrderDetail';

        $responseData = array_merge([
            'order' => $order,
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'customPages' => $customPages,
            'cartCount' => 0,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 and ensure serializable
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning order detail data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($orderDetailPage, $responseData);
    }

    /**
     * Display the order confirmation page.
     */
    public function orderConfirmation($storeSlug, $orderNumber = null)
    {
        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        $order = null;
        if ($orderNumber) {
            $orderData = Order::where('order_number', $orderNumber)
                ->with(['items.product', 'shippingMethod'])
                ->first();

            if ($orderData) {
                $order = [
                    'id' => $orderData->order_number,
                    'date' => $orderData->created_at->toISOString(),
                    'status' => ucfirst($orderData->status),
                    'total' => $orderData->total_amount,
                    'subtotal' => $orderData->subtotal,
                    'discount' => $orderData->discount_amount,
                    'shipping' => $orderData->shipping_amount,
                    'tax' => $orderData->tax_amount,
                    'items' => $orderData->items->map(function ($item) use ($store) {
                        $cleanUtf8Fn = [$this, 'cleanUtf8'];
                        return [
                            'id' => $item->id,
                            'name' => call_user_func($cleanUtf8Fn, $item->product_name ?? ''),
                            'price' => $item->unit_price,
                            'quantity' => $item->quantity,
                            'image' => $item->product->cover_image ?? '/placeholder.jpg',
                        ];
                    })->toArray(),
                    'shipping_address' => $this->deepCleanUtf8([
                        'name' => ($orderData->customer_first_name ?? '') . ' ' . ($orderData->customer_last_name ?? ''),
                        'street' => $orderData->shipping_address ?? '',
                        'city' => \App\Models\City::find($orderData->shipping_city)->name ?? ($orderData->shipping_city ?? ''),
                        'state' => \App\Models\State::find($orderData->shipping_state)->name ?? ($orderData->shipping_state ?? ''),
                        'zip' => $orderData->shipping_postal_code ?? '',
                        'country' => \App\Models\Country::find($orderData->shipping_country)->name ?? ($orderData->shipping_country ?? ''),
                    ]),
                    'billing_address' => $this->deepCleanUtf8([
                        'name' => ($orderData->customer_first_name ?? '') . ' ' . ($orderData->customer_last_name ?? ''),
                        'street' => $orderData->billing_address ?? '',
                        'city' => \App\Models\City::find($orderData->billing_city)->name ?? ($orderData->billing_city ?? ''),
                        'state' => \App\Models\State::find($orderData->billing_state)->name ?? ($orderData->billing_state ?? ''),
                        'zip' => $orderData->billing_postal_code ?? '',
                        'country' => \App\Models\Country::find($orderData->billing_country)->name ?? ($orderData->billing_country ?? ''),
                    ]),
                    'payment_method' => $orderData->payment_method === 'cod' ? 'Cash on Delivery' : ($orderData->payment_method === 'whatsapp' ? 'WhatsApp' : ($orderData->payment_method === 'telegram' ? 'Telegram' : ucfirst(str_replace('_', ' ', $orderData->payment_method)))),
                    'shipping_method' => $this->cleanUtf8($orderData->shippingMethod->name ?? ''),
                    'coupon_code' => $orderData->coupon_code,
                ];
            }
        }

        // Debug: Always show order data if available
        if (!$order && $orderNumber) {
            $orderData = Order::where('order_number', $orderNumber)->first();
            if ($orderData) {
                $order = [
                    'id' => $orderData->order_number,
                    'date' => $orderData->created_at->toISOString(),
                    'status' => ucfirst($orderData->status),
                    'total' => $orderData->total_amount,
                    'payment_method' => $orderData->payment_method === 'cod' ? 'Cash on Delivery' : ($orderData->payment_method === 'whatsapp' ? 'WhatsApp' : ($orderData->payment_method === 'telegram' ? 'Telegram' : ucfirst(str_replace('_', ' ', $orderData->payment_method)))),
                    'shipping_address' => $this->deepCleanUtf8([
                        'name' => ($orderData->customer_first_name ?? '') . ' ' . ($orderData->customer_last_name ?? ''),
                        'street' => $orderData->shipping_address ?? '',
                        'city' => \App\Models\City::find($orderData->shipping_city)->name ?? ($orderData->shipping_city ?? ''),
                        'state' => \App\Models\State::find($orderData->shipping_state)->name ?? ($orderData->shipping_state ?? ''),
                        'zip' => $orderData->shipping_postal_code ?? '',
                        'country' => \App\Models\Country::find($orderData->shipping_country)->name ?? ($orderData->shipping_country ?? ''),
                    ]),
                ];
            }
        }

        // Get WhatsApp redirect URL from session if available
        $whatsappRedirectUrl = session('whatsapp_redirect_url');
        // Don't clear session here - let React handle it

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Use theme-specific order confirmation page
        $orderConfirmationPage = 'store/order-confirmation'; // default and home-accessories
        if ($store['theme'] === 'fashion') $orderConfirmationPage = 'store/fashion/FashionOrderConfirmation';
        if ($store['theme'] === 'electronics') $orderConfirmationPage = 'store/electronics/ElectronicsOrderConfirmation';
        if ($store['theme'] === 'beauty-cosmetics') $orderConfirmationPage = 'store/beauty-cosmetics/BeautyOrderConfirmation';
        if ($store['theme'] === 'jewelry') $orderConfirmationPage = 'store/jewelry/JewelryOrderConfirmation';
        if ($store['theme'] === 'watches') $orderConfirmationPage = 'store/watches/WatchesOrderConfirmation';
        if ($store['theme'] === 'furniture-interior') $orderConfirmationPage = 'store/furniture-interior/FurnitureOrderConfirmation';
        if ($store['theme'] === 'cars-automotive') $orderConfirmationPage = 'store/cars-automotive/CarsOrderConfirmation';
        if ($store['theme'] === 'baby-kids') $orderConfirmationPage = 'store/baby-kids/BabyKidsOrderConfirmation';
        if ($store['theme'] === 'perfume-fragrances') $orderConfirmationPage = 'store/perfume-fragrances/PerfumeOrderConfirmation';

        // Prepare response data
        $responseData = array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'order' => $order,
            'whatsappRedirectUrl' => $whatsappRedirectUrl,
            'customPages' => $customPages,
            'cartCount' => 0,
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 before sending to Inertia
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning order confirmation data for Inertia', [
                'error' => $e->getMessage(),
                'order_number' => $orderNumber
            ]);
        }

        return Inertia::render($orderConfirmationPage, $responseData);
    }

    /**
     * Display the checkout page.
     */
    public function checkout($storeSlug)
    {
        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get cart items and calculate totals
        $calculation = CartCalculationService::calculateCartTotals(
            $store['id'],
            session()->getId()
        );

        // Get dropshipping products map for this store
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $store['id'])
            ->where('is_active', true)
            ->get()
            ->keyBy('product_id');

        // Check for dropshipping products with UTF-8 cleaning
        $hasDropshipping = false;
        $cleanUtf8Fn = [$this, 'cleanUtf8'];
        $cartItems = $calculation['items']->map(function ($item) use ($store, &$hasDropshipping, $dropshippingProductsMap, $cleanUtf8Fn) {
            // Check if this is a dropshipping product
            $dropshippingProduct = $dropshippingProductsMap->get($item->product_id);
            $isDropshipping = $dropshippingProduct && $item->product->is_dropshipping_enabled;

            if ($isDropshipping) {
                $hasDropshipping = true;
            }

            // Use dropshipping selling_price if available (already in current store's currency)
            // For regular products, use sale_price if available, otherwise use price
            // This must match the logic in CartCalculationService exactly
            if ($isDropshipping && $dropshippingProduct) {
                $displayPrice = (float) $dropshippingProduct->selling_price;
                $displaySalePrice = null;
                $displayStock = (int) ($item->product->dropshipping_available_quantity ?? 0);
            } else {
                $displayPrice = (float) ($item->product->sale_price ?? $item->product->price);
                $displaySalePrice = $item->product->sale_price ? (float) $item->product->sale_price : null;
                $displayStock = (int) $item->product->stock;
            }

            // Calculate item total
            $itemTotal = $displayPrice * $item->quantity;

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'name' => call_user_func($cleanUtf8Fn, $item->product->name ?? ''),
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => call_user_func($cleanUtf8Fn, $item->product->cover_image ?? ''),
                'quantity' => $item->quantity,
                'stock' => $displayStock,
                'total' => $itemTotal,
                'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : $item->product->is_active,
                'is_dropshipping' => $isDropshipping,
                'category' => [
                    'id' => $item->product->category_id,
                    'name' => call_user_func($cleanUtf8Fn, $item->product->category->name ?? 'Uncategorized')
                ]
            ];
        })->toArray();

        // Get available shipping methods for the store
        $shippingMethods = Shipping::where('store_id', $store['id'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        // Get enabled payment methods: platform (superadmin) as base, then store-specific so Stripe shows when enabled in /settings
        $storeModel = \App\Models\Store::with('user')->find($store['id']);
        $enabledPaymentMethods = [];
        $superAdmin = \App\Models\User::where('type', 'superadmin')->first();
        if ($superAdmin) {
            $enabledPaymentMethods = getEnabledPaymentMethods($superAdmin->id, null);
        }
        if ($storeModel && $storeModel->user && (int) $storeModel->user->id !== ($superAdmin ? (int) $superAdmin->id : 0)) {
            $storeMethods = getEnabledPaymentMethods($storeModel->user->id, (int) $store['id']);
            $enabledPaymentMethods = array_merge($enabledPaymentMethods, $storeMethods);
        }
        // For dropshipping: only COD when domestic; when international, keep online methods (COD not available internationally)
        if ($hasDropshipping) {
            $enabledPaymentMethods = array_filter($enabledPaymentMethods, function ($key) {
                return $key === 'cod';
            }, ARRAY_FILTER_USE_KEY);
            // If international, COD was filtered out and we'd have none – restore online methods so checkout can proceed
            if (empty($enabledPaymentMethods)) {
                $enabledPaymentMethods = $superAdmin ? getEnabledPaymentMethods($superAdmin->id, null) : [];
                if ($storeModel && $storeModel->user && $superAdmin && (int) $storeModel->user->id !== (int) $superAdmin->id) {
                    $enabledPaymentMethods = array_merge($enabledPaymentMethods, getEnabledPaymentMethods($storeModel->user->id, (int) $store['id']));
                }
                $enabledPaymentMethods = array_filter($enabledPaymentMethods, function ($key) {
                    return !in_array($key, ['cod', 'whatsapp', 'telegram'], true);
                }, ARRAY_FILTER_USE_KEY);
            }
        }

        // Get countries for dynamic location dropdowns with UTF-8 cleaning
        // Filter out countries blocked for shipping by superadmin
        $countries = \App\Models\Country::active()
            ->where('blocked_for_shipping', false)
            ->orderBy('name')
            ->get()
            ->map(function ($country) use ($cleanUtf8Fn) {
                return [
                    'id' => $country->id,
                    'name' => call_user_func($cleanUtf8Fn, $country->name ?? ''),
                    'code' => $country->code ?? '',
                    'phone_code' => $country->phone_code ?? '',
                ];
            });

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Get store-specific currency settings
        $storeModel = Store::find($store['id']);
        $storeSettings = [];
        $currencies = [];

        if ($storeModel && $storeModel->user) {
            $storeSettings = \App\Models\Setting::getUserSettings($storeModel->user->id, $store['id']);
            $currencies = \App\Models\Currency::all()->map(function ($currency) {
                return [
                    'code' => $currency->code,
                    'symbol' => $currency->symbol,
                    'name' => $currency->name
                ];
            })->toArray();
        }

        // Use theme-specific checkout page
        $checkoutPage = 'store/checkout'; // default and home-accessories
        if ($store['theme'] === 'fashion') $checkoutPage = 'store/fashion/FashionCheckout';
        if ($store['theme'] === 'electronics') $checkoutPage = 'store/electronics/ElectronicsCheckout';
        if ($store['theme'] === 'beauty-cosmetics') $checkoutPage = 'store/beauty-cosmetics/BeautyCheckout';
        if ($store['theme'] === 'jewelry') $checkoutPage = 'store/jewelry/JewelryCheckout';
        if ($store['theme'] === 'watches') $checkoutPage = 'store/watches/WatchesCheckout';
        if ($store['theme'] === 'furniture-interior') $checkoutPage = 'store/furniture-interior/FurnitureCheckout';
        if ($store['theme'] === 'cars-automotive') $checkoutPage = 'store/cars-automotive/CarsCheckout';
        if ($store['theme'] === 'baby-kids') $checkoutPage = 'store/baby-kids/BabyKidsCheckout';
        if ($store['theme'] === 'perfume-fragrances') $checkoutPage = 'store/perfume-fragrances/PerfumeCheckout';

        // Ensure enable_sideup_shipping is included in store data
        if (!isset($store['enable_sideup_shipping'])) {
            $storeModel = Store::find($store['id']);
            $store['enable_sideup_shipping'] = $storeModel ? ($storeModel->enable_sideup_shipping ?? false) : false;
        }

        // Prepare response data
        $responseData = array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'storeSettings' => $storeSettings,
            'currencies' => $currencies,
            'cartItems' => $cartItems,
            'cartSummary' => [
                'subtotal' => $calculation['subtotal'],
                'discount' => $calculation['discount'],
                'shipping' => 0, // No shipping selected initially
                'tax' => $calculation['tax'],
                'total' => $calculation['subtotal'] - $calculation['discount'] + $calculation['tax'], // Without shipping
            ],
            'shippingMethods' => $shippingMethods->map(function ($method) use ($cleanUtf8Fn) {
                return [
                    'id' => $method->id,
                    'name' => call_user_func($cleanUtf8Fn, $method->name ?? ''),
                    'description' => call_user_func($cleanUtf8Fn, $method->description ?? ''),
                    'cost' => $method->cost,
                    'delivery_time' => call_user_func($cleanUtf8Fn, $method->delivery_time ?? ''),
                    'type' => $method->type,
                    'zone_type' => $method->zone_type,
                    'countries' => is_array($method->countries) ? $this->deepCleanUtf8($method->countries) : $method->countries,
                    'min_order_amount' => $method->min_order_amount,
                    'handling_fee' => $method->handling_fee,
                ];
            }),
            'enabledPaymentMethods' => $enabledPaymentMethods,
            'hasDropshippingProducts' => $hasDropshipping,
            'countries' => $countries,
            'customPages' => $customPages,
            'cartCount' => $calculation['items']->sum('quantity'),
            'wishlistCount' => 5,
        ], $this->getCommonData());

        // Clean UTF-8 before sending to Inertia
        try {
            $responseData = $this->deepCleanUtf8($responseData);
            $responseData = $this->ensureSerializable($responseData);
        } catch (\Exception $e) {
            Log::warning('Error cleaning checkout data for Inertia', [
                'error' => $e->getMessage(),
                'store_id' => $store['id']
            ]);
        }

        return Inertia::render($checkoutPage, $responseData);
    }

    /**
     * Display the forgot password page.
     */
    public function forgotPassword($storeSlug)
    {
        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        // Get dynamic content from database
        $storeContent = StoreSetting::getSettings($store['id'], $store['theme']);

        // Use theme-specific forgot password page
        $forgotPasswordPage = 'store/auth/forgot-password'; // default and home-accessories
        if ($store['theme'] === 'fashion') $forgotPasswordPage = 'store/fashion/FashionForgotPassword';
        if ($store['theme'] === 'electronics') $forgotPasswordPage = 'store/electronics/ElectronicsForgotPassword';
        if ($store['theme'] === 'beauty-cosmetics') $forgotPasswordPage = 'store/beauty-cosmetics/BeautyForgotPassword';
        if ($store['theme'] === 'jewelry') $forgotPasswordPage = 'store/jewelry/JewelryForgotPassword';
        if ($store['theme'] === 'watches') $forgotPasswordPage = 'store/watches/WatchesForgotPassword';
        if ($store['theme'] === 'cars-automotive') $forgotPasswordPage = 'store/cars-automotive/CarsForgotPassword';
        if ($store['theme'] === 'baby-kids') $forgotPasswordPage = 'store/baby-kids/BabyKidsForgotPassword';

        return Inertia::render($forgotPasswordPage, array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'storeContent' => $storeContent,
            'customPages' => $customPages,
            'cartCount' => 0,
            'wishlistCount' => 0,
        ], $this->getCommonData()));
    }

    /**
     * Display the reset password page.
     */
    public function resetPassword($storeSlug, $token)
    {
        $store = $this->getStore($storeSlug);
        $customPages = $this->getCustomPages($store['id'], $storeSlug);

        return Inertia::render('store/auth/reset-password', array_merge([
            'store' => $store,
            'theme' => $store['theme'],
            'token' => $token,
            'customPages' => $customPages,
            'cartCount' => 0,
            'wishlistCount' => 0,
        ], $this->getCommonData()));
    }

    /**
     * Debug: see what payment settings exist and what getEnabledPaymentMethods returns for a store.
     * Only available when APP_DEBUG=true. Open: /debug-payment-methods/test-company-store
     */
    public function debugPaymentMethods($storeSlug)
    {
        if (!config('app.debug')) {
            abort(404);
        }
        $store = \App\Models\Store::with('user')->where('slug', $storeSlug)->first();
        if (!$store) {
            return response()->json(['error' => 'Store not found', 'slug' => $storeSlug], 404);
        }
        $superAdmin = \App\Models\User::where('type', 'superadmin')->first();
        $storeOwnerId = $store->user ? (int) $store->user->id : null;
        $storeId = (int) $store->id;

        $dbSuperadminRows = $superAdmin
            ? \App\Models\PaymentSetting::where('user_id', $superAdmin->id)->whereNull('store_id')->get(['key', 'value'])
            : collect();
        $dbStoreRows = $storeOwnerId
            ? \App\Models\PaymentSetting::where('user_id', $storeOwnerId)->where('store_id', $storeId)->get(['key', 'value'])
            : collect();

        $platformSettings = $superAdmin ? getPaymentSettings($superAdmin->id, null) : [];
        $storeSettings = $storeOwnerId ? getPaymentSettings($storeOwnerId, $storeId) : [];
        $platformMethods = $superAdmin ? getEnabledPaymentMethods($superAdmin->id, null) : [];
        $storeMethods = $storeOwnerId ? getEnabledPaymentMethods($storeOwnerId, $storeId) : [];

        $finalMerged = [];
        if ($superAdmin) {
            $finalMerged = getEnabledPaymentMethods($superAdmin->id, null);
        }
        if ($store->user && (!$superAdmin || (int) $store->user->id !== (int) $superAdmin->id)) {
            $storeMethodsForMerge = getEnabledPaymentMethods($store->user->id, $storeId);
            $finalMerged = array_merge($finalMerged, $storeMethodsForMerge);
        }

        return response()->json([
            'store_slug' => $storeSlug,
            'store_id' => $storeId,
            'store_owner_user_id' => $storeOwnerId,
            'superadmin_id' => $superAdmin ? $superAdmin->id : null,
            'db_superadmin_rows' => $dbSuperadminRows->pluck('value', 'key')->toArray(),
            'db_superadmin_keys' => $dbSuperadminRows->pluck('key')->toArray(),
            'db_store_rows' => $dbStoreRows->pluck('value', 'key')->toArray(),
            'db_store_keys' => $dbStoreRows->pluck('key')->toArray(),
            'is_stripe_enabled_platform' => $platformSettings['is_stripe_enabled'] ?? null,
            'getEnabledPaymentMethods_platform_keys' => array_keys($platformMethods),
            'getEnabledPaymentMethods_store_keys' => array_keys($storeMethods),
            'final_merged_keys' => array_keys($finalMerged),
            'final_merged_count' => count($finalMerged),
        ], 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
