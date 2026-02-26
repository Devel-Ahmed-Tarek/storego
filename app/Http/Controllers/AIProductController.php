<?php

namespace App\Http\Controllers;

use App\Services\AIProductService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\Store;
use App\Models\Product;
use App\Models\Category;

class AIProductController extends Controller
{
    protected $aiProductService;

    public function __construct(AIProductService $aiProductService)
    {
        $this->aiProductService = $aiProductService;
    }

    /**
     * Show the AI Product Creator page
     */
    public function create()
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return redirect()->route('dashboard')->with('error', __('No store selected.'));
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        // Check if plan supports AI Product Creator
        if (!$plan || !$plan->enable_ai_product_creator) {
            return redirect()->route('products.index')
                ->with('error', __('Your plan does not support AI Product Creator. Please upgrade your plan.'));
        }

        // Get categories for the store
        $categories = Category::where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return \Inertia\Inertia::render('products/create-with-ai', [
            'store' => $store,
            'plan' => $plan,
            'categories' => $categories,
        ]);
    }

    /**
     * Generate product content using AI
     */
    public function generate(Request $request): JsonResponse
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return response()->json([
                'success' => false,
                'message' => __('No store selected.')
            ], 400);
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        // Check if plan supports AI Product Creator
        if (!$plan || !$plan->enable_ai_product_creator) {
            return response()->json([
                'success' => false,
                'message' => __('Your plan does not support AI Product Creator. Please upgrade your plan.')
            ], 403);
        }

        $request->validate([
            'name' => 'nullable|string|max:255',
            'category_id' => 'nullable|exists:categories,id',
            'price' => 'nullable|numeric|min:0',
            'simple_description' => 'nullable|string|max:1000',
            'language' => 'nullable|string|in:ar,en',
            'cover_image' => 'nullable|string',
        ]);

        try {
            // Increase execution time for AI generation (may take up to 2 minutes)
            set_time_limit(120); // 2 minutes
            
            $data = [
                'name' => $request->name,
                'category' => $request->category_id ? Category::find($request->category_id)->name : null,
                'price' => $request->price,
                'simple_description' => $request->simple_description,
                'language' => $request->language ?? 'ar',
                'cover_image' => $request->cover_image,
            ];

            $result = $this->aiProductService->generateProductContent($data);

            // Initialize empty images array
            $result['generated_images'] = [];

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error('AI Product Generation Controller Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Check if it's a timeout error
            $errorMessage = $e->getMessage();
            $statusCode = 500;
            
            if (str_contains(strtolower($errorMessage), 'timeout') || 
                str_contains(strtolower($errorMessage), 'execution time')) {
                $statusCode = 504; // Gateway Timeout
                $errorMessage = __('انتهت مهلة الطلب. الرجاء المحاولة مرة أخرى. قد يستغرق توليد المحتوى بعض الوقت.');
            }
            
            return response()->json([
                'success' => false,
                'message' => __('حدث خطأ أثناء توليد المحتوى: :error', ['error' => $errorMessage])
            ], $statusCode);
        }
    }

    /**
     * Store the AI-generated product
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return redirect()->back()->with('error', __('No store selected.'));
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        // Check if plan supports AI Product Creator
        if (!$plan || !$plan->enable_ai_product_creator) {
            return redirect()->back()
                ->with('error', __('Your plan does not support AI Product Creator. Please upgrade your plan.'));
        }

        // Check if user can add more products
        $productCheck = $user->canAddProductToStore($storeId);
        if (!$productCheck['allowed']) {
            return redirect()->back()->with('error', $productCheck['message']);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'details' => 'nullable|string',
            'specifications' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'cover_image' => 'nullable|string',
            'images' => 'nullable|string', // Comma-separated image paths
            'category_id' => 'nullable|exists:categories,id',
            'tax_id' => 'nullable|exists:taxes,id',
            'is_active' => 'nullable|boolean',
            'features' => 'nullable|array',
            'seo_description' => 'nullable|string',
        ]);

        $product = new Product();
        $product->name = $request->name;
        $product->description = $request->description;
        $product->details = $request->details;
        $product->specifications = $request->specifications;
        $product->price = $request->price;
        $product->sale_price = $request->sale_price;
        $product->stock = $request->stock;
        $product->cover_image = $request->cover_image;
        $product->images = $request->images;
        $product->category_id = $request->category_id;
        $product->tax_id = $request->tax_id;
        $product->store_id = $storeId;
        $product->is_active = $request->has('is_active') ? $request->is_active : true;

        // Store features as custom_fields
        if ($request->has('features') && is_array($request->features)) {
            $product->custom_fields = [
                'features' => $request->features,
                'seo_description' => $request->seo_description ?? '',
            ];
        }

        $product->save();

        return redirect()->route('products.index')
            ->with('success', __('Product created successfully using AI!'));
    }

    /**
     * Generate image variations from uploaded image
     */
    public function generateImages(Request $request): JsonResponse
    {
        $user = Auth::user();
        $storeId = getCurrentStoreId($user);

        if (!$storeId) {
            return response()->json([
                'success' => false,
                'message' => __('No store selected.')
            ], 400);
        }

        $store = Store::findOrFail($storeId);
        $plan = $store->user->plan;

        // Check if plan supports AI Product Creator
        if (!$plan || !$plan->enable_ai_product_creator) {
            return response()->json([
                'success' => false,
                'message' => __('Your plan does not support AI Product Creator. Please upgrade your plan.')
            ], 403);
        }

        $request->validate([
            'cover_image' => 'required|string',
        ]);

        try {
            // Get OpenAI API key (required for image generation with DALL-E)
            $apiKey = \App\Models\Setting::getSetting('chatgptKey', $user->id ?? null, $storeId);
            if (!$apiKey && $user) {
                $superadmin = \App\Models\User::where('type', 'superadmin')->first();
                if ($superadmin) {
                    $apiKey = \App\Models\Setting::getSetting('chatgptKey', $superadmin->id, null);
                }
            }
            if (!$apiKey) {
                $apiKey = env('OPENAI_API_KEY');
            }

            if (!$apiKey) {
                return response()->json([
                    'success' => false,
                    'message' => __('Please configure OpenAI API key to generate images.')
                ], 400);
            }

            // Increase execution time for image generation
            set_time_limit(180); // 3 minutes

            // Generate images using DALL-E only
            // Note: Reduced to 2 images to avoid timeout (DALL-E is slow)
            $generatedImages = $this->aiProductService->generateImageVariations(
                $request->cover_image,
                $apiKey,
                2, // Generate 2 variations (reduced from 3 to avoid timeout)
                'dalle' // Use DALL-E only
            );

            if (empty($generatedImages)) {
                return response()->json([
                    'success' => false,
                    'message' => __('Failed to generate images. This may be due to rate limits or unsupported image format. Please try again in a few minutes or use a different image format (PNG, JPEG, or GIF).'),
                    'generated_images' => []
                ], 429); // 429 = Too Many Requests
            }

            return response()->json([
                'success' => true,
                'generated_images' => $generatedImages,
                'message' => __('Successfully generated :count image(s)', ['count' => count($generatedImages)])
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to generate image variations', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $errorMessage = $e->getMessage();
            $statusCode = 500;

            // Check if it's a timeout error
            if (str_contains(strtolower($errorMessage), 'timeout') ||
                str_contains(strtolower($errorMessage), 'execution time') ||
                str_contains(strtolower($errorMessage), 'maximum execution time')) {
                $statusCode = 504; // Gateway Timeout
                $errorMessage = __('انتهت مهلة الطلب. توليد الصور يستغرق وقتاً طويلاً. الرجاء المحاولة مرة أخرى أو تقليل عدد الصور المطلوبة.');
            }
            // Check if it's a rate limit error
            else if (str_contains(strtolower($errorMessage), 'rate limit') ||
                str_contains(strtolower($errorMessage), 'quota') ||
                str_contains(strtolower($errorMessage), '429') ||
                str_contains($errorMessage, 'تم تجاوز الحد المسموح')) {
                $statusCode = 429;
                $errorMessage = __('تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.');
            }

            return response()->json([
                'success' => false,
                'message' => $errorMessage
            ], $statusCode);
        }
    }
}
