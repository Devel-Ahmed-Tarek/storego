<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\CartCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $storeId = $request->store_id;
        
        // Prepare shipping data if provided
        $shippingData = null;
        if ($request->has('country_code') && $request->country_code) {
            $shippingData = [
                'country_code' => strtoupper($request->country_code),
                'state_name' => $request->state_name,
                'city_name' => $request->city_name,
                'postal_code' => $request->postal_code,
                'from_zone' => $request->from_zone,
                'to_zone' => $request->to_zone,
                'drop_area_id' => $request->drop_area_id,
                'payment_method' => $request->payment_method ?? 'PREPAID',
                'cod' => $request->cod ?? 0,
                'selected_courier_id' => $request->selected_courier_id,
            ];
        }
        
        $calculation = CartCalculationService::calculateCartTotals(
            $storeId, 
            session()->getId(),
            $request->coupon_code,
            $request->shipping_id,
            $shippingData
        );
        
        // Get dropshipping products map for this store
        $dropshippingProductsMap = \App\Models\DropshippingStoreProduct::where('store_id', $storeId)
            ->where('is_active', true)
            ->get()
            ->keyBy('product_id');
        
        $formattedItems = $calculation['items']->map(function ($item) use ($dropshippingProductsMap) {
            // Check if this is a dropshipping product
            $dropshippingProduct = $dropshippingProductsMap->get($item->product_id);
            $isDropshipping = $dropshippingProduct && $item->product->is_dropshipping_enabled;
            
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
            
            // Calculate item total (price * quantity)
            $itemTotal = $displayPrice * $item->quantity;
            
            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'name' => $item->product->name,
                'price' => $displayPrice,
                'sale_price' => $displaySalePrice,
                'cover_image' => $item->product->cover_image,
                'quantity' => $item->quantity,
                'stock' => $displayStock,
                'is_active' => $isDropshipping ? ($dropshippingProduct->is_active ?? true) : $item->product->is_active,
                'is_dropshipping' => $isDropshipping,
                'variants' => $item->variants,
                'total' => $itemTotal,
                'category' => [
                    'id' => $item->product->category_id,
                    'name' => $item->product->category->name ?? 'Uncategorized'
                ]
            ];
        });
        
        return response()->json([
            'items' => $formattedItems,
            'count' => $calculation['items']->sum('quantity'),
            'subtotal' => $calculation['subtotal'],
            'discount' => $calculation['discount'],
            'shipping' => $calculation['shipping'],
            'tax' => $calculation['tax'],
            'total' => $calculation['total'],
            'shipping_options' => $calculation['shipping_options'] ?? []
        ]);
    }

    /**
     * Calculate shipping price with Sideup API
     */
    public function calculateShipping(Request $request)
    {
        $request->validate([
            'store_id' => 'required|exists:stores,id',
            'country_code' => 'required|string|max:3',
            'state_name' => 'nullable|string',
            'city_name' => 'required|string',
            'postal_code' => 'nullable|string',
            'from_zone' => 'nullable|integer', // For domestic
            'to_zone' => 'nullable|integer', // For domestic
            'drop_area_id' => 'nullable|integer', // For domestic
            'payment_method' => 'nullable|string|in:PREPAID,COD',
            'cod' => 'nullable|numeric|min:0',
        ]);

        try {
            // Get cart items to calculate weight
            $query = CartItem::where('store_id', $request->store_id)
                ->with(['product']);

            if (auth()->guard('customer')->check()) {
                $query->where('customer_id', auth()->guard('customer')->id());
            } else {
                $query->where('session_id', session()->getId())
                    ->whereNull('customer_id');
            }

            $cartItems = $query->get();

            // Allow shipping calculation even with empty cart (use default weight of 1 kg)
            // This helps customers see shipping rates before adding products
            $useDefaultWeight = $cartItems->isEmpty();

            // Prepare shipping data
            $countryCode = strtoupper($request->country_code);
            // SideUp is a Saudi company - Domestic = Saudi Arabia, International = everything else
            $isSaudiArabia = in_array($countryCode, ['SA', 'SAU']);

            $shippingData = [
                'country_code' => $countryCode,
                'state_name' => $request->state_name,
                'city_name' => $request->city_name,
                'postal_code' => $request->postal_code,
                'payment_method' => $request->payment_method ?? 'PREPAID',
                'cod' => $request->cod ?? 0,
            ];

            if ($isSaudiArabia) {
                // Domestic shipping (Saudi Arabia only)
                $shippingData['from_zone'] = $request->from_zone;
                $shippingData['to_zone'] = $request->to_zone;
                $shippingData['drop_area_id'] = $request->drop_area_id;
            }

            // Calculate shipping
            $result = CartCalculationService::calculateShippingWithSideup(
                $request->store_id,
                $cartItems,
                $shippingData,
                $useDefaultWeight // Use default weight of 1 kg if cart is empty
            );

            return response()->json($result);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'options' => []
            ], 500);
        }
    }

    public function add(Request $request)
    {
        $request->validate([
            'store_id' => 'required|exists:stores,id',
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'variants' => 'nullable|array'
        ]);
        $product = Product::findOrFail($request->product_id);
        // Fix variants structure
        $variants = $request->variants;
        if (isset($variants['variants'])) {
            $variants = $variants['variants'];
        }
        
        $whereConditions = [
            'store_id' => $request->store_id,
            'product_id' => $request->product_id,
            'variants' => json_encode($variants)
        ];
        
        if (Auth::guard('customer')->check()) {
            $whereConditions['customer_id'] = Auth::guard('customer')->id();
        } else {
            $whereConditions['session_id'] = session()->getId();
            $whereConditions['customer_id'] = null;
        }
        
        $existingItem = CartItem::where($whereConditions)->first();
        if ($existingItem) {
            $existingItem->increment('quantity', $request->quantity);
            $cartItem = $existingItem;
        } else {
            $cartItem = CartItem::create([
                'store_id' => $request->store_id,
                'customer_id' => Auth::guard('customer')->check() ? Auth::guard('customer')->id() : null,
                'session_id' => session()->getId(),
                'product_id' => $request->product_id,
                'quantity' => $request->quantity,
                'variants' => json_encode($variants),
                'price' => $product->sale_price ?? $product->price
            ]);
        }
        return response()->json(['message' => 'Added to cart', 'item' => $cartItem]);
    }

    public function update(Request $request, $id)
    {
        $request->validate(['quantity' => 'required|integer|min:1']);
        
        $cartItem = $this->getCartItems($request->store_id, $request)->findOrFail($id);
        $cartItem->update(['quantity' => $request->quantity]);
        
        return response()->json(['message' => 'Cart updated']);
    }

    public function remove($id, Request $request)
    {
        $cartItem = $this->getCartItems($request->store_id, $request)->findOrFail($id);
        $cartItem->delete();
        
        return response()->json(['message' => 'Item removed']);
    }

    public function sync(Request $request)
    {
        $request->validate([
            'store_id' => 'required|exists:stores,id',
            'items' => 'required|array'
        ]);

        foreach ($request->items as $item) {
            $product = Product::find($item['product_id']);
            if ($product) {
                CartItem::create([
                    'store_id' => $request->store_id,
                    'customer_id' => Auth::guard('customer')->check() ? Auth::guard('customer')->id() : null,
                    'session_id' => session()->getId(),
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'variants' => $item['variants'] ?? null,
                    'price' => $product->sale_price ?? $product->price
                ]);
            }
        }

        return response()->json(['message' => 'Cart synced']);
    }

    private function getCartItems($storeId, $request)
    {
        $query = CartItem::where('store_id', $storeId);
        
        if (Auth::guard('customer')->check()) {
            $query->where('customer_id', Auth::guard('customer')->id());
        } else {
            $query->where('session_id', session()->getId())
                  ->whereNull('customer_id');
        }
        
        return $query;
    }
}