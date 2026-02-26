<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class CategoryController extends BaseController
{
    /**
     * Display a listing of the categories.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        // For superadmin, if no store_id, get all categories or first store
        if (!$currentStoreId && $user->isSuperAdmin()) {
            // Get first store for superadmin
            $firstStore = \App\Models\Store::first();
            if ($firstStore) {
                $currentStoreId = $firstStore->id;
            }
        }
        
        // Build query
        $query = Category::with('parent')
                        ->withCount('products');
        
        if ($currentStoreId) {
            $query->where('store_id', $currentStoreId);
        } else {
            // If still no store_id, return empty result
            return Inertia::render('categories/index', [
                'categories' => [],
                'stats' => [
                    'total' => 0,
                    'active' => 0,
                    'parent' => 0,
                    'sub' => 0
                ],
                'isDropshippingFilter' => $request->has('dropshipping') && $request->dropshipping == '1',
            ]);
        }
        
        // Filter by dropshipping categories if requested
        if ($request->has('dropshipping') && $request->dropshipping == '1') {
            $query->where('is_dropshipping_category', true);
        }
        
        $categories = $query->get();
        
        // Get statistics
        $totalCategories = $categories->count();
        $activeCategories = $categories->where('is_active', true)->count();
        $parentCategories = $categories->whereNull('parent_id')->count();
        $subCategories = $categories->whereNotNull('parent_id')->count();
        
        return Inertia::render('categories/index', [
            'categories' => $categories,
            'stats' => [
                'total' => $totalCategories,
                'active' => $activeCategories,
                'parent' => $parentCategories,
                'sub' => $subCategories
            ],
            'isDropshippingFilter' => $request->has('dropshipping') && $request->dropshipping == '1',
        ]);
    }

    /**
     * Show the form for creating a new category.
     */
    public function create()
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        // For superadmin, if no store_id, get the first store
        if (!$currentStoreId && $user->isSuperAdmin()) {
            $firstStore = \App\Models\Store::first();
            if ($firstStore) {
                $currentStoreId = $firstStore->id;
            }
        }
        
        // Get all categories for dropdown (for parent selection)
        $parentCategories = [];
        if ($currentStoreId) {
            $parentCategories = Category::where('store_id', $currentStoreId)
                                      ->where('is_active', true)
                                      ->get();
        }
        
        return Inertia::render('categories/create', [
            'parentCategories' => $parentCategories
        ]);
    }

    /**
     * Store a newly created category in storage.
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        // For superadmin, if no store_id, get the first store or require store_id in request
        if (!$currentStoreId && $user->isSuperAdmin()) {
            // Try to get store_id from request if provided
            if ($request->has('store_id') && $request->store_id) {
                $currentStoreId = $request->store_id;
            } else {
                // Get first store for superadmin
                $firstStore = \App\Models\Store::first();
                if ($firstStore) {
                    $currentStoreId = $firstStore->id;
                } else {
                    return redirect()->back()->withErrors(['store_id' => __('Please select a store first.')])->withInput();
                }
            }
        }
        
        if (!$currentStoreId) {
            return redirect()->back()->withErrors(['store_id' => __('Store ID is required.')])->withInput();
        }
        
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|string',
            'parent_id' => 'nullable|exists:categories,id',
            'sort_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'is_dropshipping_category' => 'nullable|boolean'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // Generate a unique slug for this store
        $slug = Category::generateUniqueSlug($request->name, $currentStoreId);
        
        $category = new Category();
        $category->name = $request->name;
        $category->slug = $slug;
        $category->description = $request->description;
        $category->image = $request->image;
        $category->parent_id = $request->parent_id === 'none' ? null : $request->parent_id;
        $category->store_id = $currentStoreId;
        $category->sort_order = $request->sort_order ?? 0;
        $category->is_active = $request->has('is_active') ? $request->is_active : true;
        $category->is_dropshipping_category = $request->has('is_dropshipping_category') ? $request->is_dropshipping_category : false;
        $category->save();

        return redirect()->route('categories.index')->with('success', __('Category created successfully'));
    }

    /**
     * Display the specified category.
     */
    public function show(string $id)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        // For superadmin, allow viewing any category
        if ($user->isSuperAdmin()) {
            $category = Category::with('parent')->findOrFail($id);
        } else {
            $category = Category::with('parent')
                              ->where('store_id', $currentStoreId)
                              ->findOrFail($id);
        }
        
        // Get subcategories with product counts
        $subcategories = Category::where('parent_id', $category->id)
                               ->where('store_id', $currentStoreId)
                               ->withCount('products')
                               ->get();
        
        // Get product count for this category (regular products)
        $productCount = \App\Models\Product::where('category_id', $category->id)
                                          ->where('store_id', $currentStoreId)
                                          ->count();
        
        // Get dropshipping products count for this category
        $dropshippingProductsCount = 0;
        if ($currentStoreId) {
            $dropshippingProductsCount = \App\Models\DropshippingStoreProduct::where('category_id', $category->id)
                                                                             ->where('store_id', $currentStoreId)
                                                                             ->count();
        }
        
        // Calculate total revenue from products in this category
        $categoryProducts = \App\Models\Product::where('category_id', $category->id)
                                              ->where('store_id', $currentStoreId)
                                              ->pluck('id');
        
        $totalRevenue = \App\Models\OrderItem::whereIn('product_id', $categoryProducts)
                                            ->sum('total_price');
        
        $stats = [
            'total_products' => $productCount,
            'subcategories_count' => $subcategories->count(),
            'total_revenue' => $totalRevenue,
            'active_products' => \App\Models\Product::where('category_id', $category->id)
                                                   ->where('store_id', $currentStoreId)
                                                   ->where('is_active', true)
                                                   ->count(),
            'dropshipping_products_count' => $dropshippingProductsCount,
        ];
        
        // Format revenue for display
        $stats['formatted_revenue'] = formatStoreCurrency($totalRevenue, $user->id, $currentStoreId);
        
        return Inertia::render('categories/show', [
            'category' => $category,
            'subcategories' => $subcategories,
            'productCount' => $productCount,
            'stats' => $stats
        ]);
    }

    /**
     * Show the form for editing the specified category.
     */
    public function edit(string $id)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        // For superadmin, allow editing any category
        if ($user->isSuperAdmin()) {
            $category = Category::findOrFail($id);
            $currentStoreId = $category->store_id;
        } else {
            $category = Category::where('store_id', $currentStoreId)->findOrFail($id);
        }
        
        // Get parent categories for dropdown (excluding this category and its children)
        $parentCategories = [];
        if ($currentStoreId) {
            $parentCategories = Category::where('store_id', $currentStoreId)
                                      ->where('id', '!=', $id)
                                      ->where('is_active', true)
                                      ->get();
        }
        
        return Inertia::render('categories/edit', [
            'category' => $category,
            'parentCategories' => $parentCategories
        ]);
    }

    /**
     * Update the specified category in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        $category = Category::where('store_id', $currentStoreId)->findOrFail($id);
        
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|string',
            'parent_id' => 'nullable|exists:categories,id',
            'sort_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'is_dropshipping_category' => 'nullable|boolean'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }
        
        // Check if name changed, if so, update slug
        if ($category->name !== $request->name) {
            $category->slug = Category::generateUniqueSlug($request->name, $currentStoreId);
        }
        
        $category->name = $request->name;
        $category->description = $request->description;
        $category->image = $request->image;
        $category->parent_id = $request->parent_id === 'none' ? null : $request->parent_id;
        $category->sort_order = $request->sort_order ?? $category->sort_order;
        $category->is_active = $request->has('is_active') ? $request->is_active : $category->is_active;
        $category->is_dropshipping_category = $request->has('is_dropshipping_category') ? $request->is_dropshipping_category : $category->is_dropshipping_category;
        $category->save();

        return redirect()->route('categories.index')->with('success', __('Category updated successfully'));
    }

    /**
     * Remove the specified category from storage.
     */
    public function destroy(string $id)
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        // For superadmin, allow deleting any category
        if ($user->isSuperAdmin()) {
            $category = Category::findOrFail($id);
        } else {
            $category = Category::where('store_id', $currentStoreId)->findOrFail($id);
        }
        
        // Check if category has subcategories
        $hasSubcategories = Category::where('parent_id', $id)->exists();
        
        if ($hasSubcategories) {
            return redirect()->back()->with('error', __('Cannot delete category with subcategories'));
        }
        
        // Check if category has products (if the relationship exists)
        if (method_exists($category, 'products') && $category->products()->count() > 0) {
            return redirect()->back()->with('error', __('Cannot delete category with products'));
        }
        
        $category->delete();

        return redirect()->route('categories.index')->with('success', __('Category deleted successfully'));
    }
    
    /**
     * Export categories data as CSV.
     */
    public function export()
    {
        $user = Auth::user();
        $currentStoreId = getCurrentStoreId($user);
        
        $categories = Category::with('parent')
                            ->where('store_id', $currentStoreId)
                            ->get();
        
        $csvData = [];
        $csvData[] = ['Category Name', 'Slug', 'Parent Category', 'Description', 'Sort Order', 'Status', 'Created Date'];
        
        foreach ($categories as $category) {
            $csvData[] = [
                $category->name,
                $category->slug,
                $category->parent ? $category->parent->name : 'Root Category',
                $category->description ?: 'No description',
                $category->sort_order,
                $category->is_active ? 'Active' : 'Inactive',
                $category->created_at->format('Y-m-d H:i:s')
            ];
        }
        
        $filename = 'categories-export-' . now()->format('Y-m-d') . '.csv';
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];
        
        $callback = function() use ($csvData) {
            $file = fopen('php://output', 'w');
            foreach ($csvData as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };
        
        return response()->stream($callback, 200, $headers);
    }
}
