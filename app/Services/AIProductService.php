<?php

namespace App\Services;

use App\Models\Setting;
use OpenAI;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;

class AIProductService
{
    /**
     * Generate complete product content using OpenAI/ChatGPT
     */
    public function generateProductContent(array $data): array
    {
        try {
            // Get settings from the current user's context
            $user = Auth::user();
            $storeId = $user && $user->type === 'company' ? getCurrentStoreId($user) : null;

            // Get OpenAI API key
            $apiKey = Setting::getSetting('chatgptKey', $user->id ?? null, $storeId);
            if (!$apiKey && $user) {
                $superadmin = \App\Models\User::where('type', 'superadmin')->first();
                if ($superadmin) {
                    $apiKey = Setting::getSetting('chatgptKey', $superadmin->id, null);
                }
            }

            if (!$apiKey) {
                $apiKey = env('OPENAI_API_KEY');
            }

            $model = Setting::getSetting('chatgptModel', $user->id ?? null, $storeId);
            if (!$model && $user) {
                $superadmin = \App\Models\User::where('type', 'superadmin')->first();
                if ($superadmin) {
                    $model = Setting::getSetting('chatgptModel', $superadmin->id, null);
                }
            }

            if (!$model) {
                $model = env('OPENAI_MODEL', 'gpt-4o-mini');
            }

            if (!$apiKey) {
                throw new \Exception(__('Please configure OpenAI API key to generate content.'));
            }

            return $this->generateProductContentWithOpenAI($data, $apiKey, $model);
        } catch (\Exception $e) {
            Log::error('AI Product Generation Error', [
                'error' => $e->getMessage(),
                'data' => $data,
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Generate product content using Gemini
     */
    private function generateProductContentWithGemini(array $data, string $apiKey): array
    {
        try {
            // Build prompt for product generation
            $prompt = $this->buildProductPrompt($data);

            // Try multiple Gemini models in order of preference
            $models = [
                'gemini-2.0-flash-exp',
                'gemini-1.5-flash',
                'gemini-1.5-pro',
                'gemini-pro'
            ];

            $lastError = null;
            $rateLimitError = null;

            foreach ($models as $index => $model) {
                try {
                    // Add delay between model attempts (except for first model)
                    if ($index > 0) {
                        sleep(1); // 1 second delay between model attempts
                    }

                    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey;

                    $requestData = [
                        "contents" => [
                            [
                                "parts" => [
                                    [
                                        "text" => "You are an expert e-commerce product description writer. Generate professional, compelling product content in JSON format.\n\n" . $prompt
                                    ]
                                ]
                            ]
                        ],
                        "generationConfig" => [
                            "temperature" => 0.7,
                            "maxOutputTokens" => 2000,
                            "responseMimeType" => "application/json"
                        ]
                    ];

                    // Retry logic with exponential backoff for rate limits
                    $maxRetries = 3;
                    $response = null;
                    $lastRetryError = null;

                    for ($retry = 0; $retry < $maxRetries; $retry++) {
                        try {
                            if ($retry > 0) {
                                // Exponential backoff: 2^retry seconds
                                $delay = pow(2, $retry);
                                sleep($delay);
                            }

                            $response = Http::timeout(60)->post($url, $requestData);

                            if ($response->successful()) {
                                break; // Success, exit retry loop
                            }

                            $statusCode = $response->status();
                            $errorData = $response->json();
                            $errorMessage = $errorData['error']['message'] ?? __('Failed to generate content with Gemini');

                            // Check for rate limiting (429) or quota exceeded (403)
                            if ($statusCode === 429 || $statusCode === 403 || 
                                str_contains(strtolower($errorMessage), 'rate limit') ||
                                str_contains(strtolower($errorMessage), 'quota') ||
                                str_contains(strtolower($errorMessage), 'resource exhausted')) {
                                
                                $rateLimitError = new \Exception(__('تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.'));
                                
                                // If it's the last retry, throw the error
                                if ($retry === $maxRetries - 1) {
                                    throw $rateLimitError;
                                }
                                
                                // Otherwise, continue to retry
                                $lastRetryError = $rateLimitError;
                                continue;
                            }

                            // For other errors, throw immediately
                            throw new \Exception($errorMessage);
                        } catch (\Exception $retryError) {
                            $lastRetryError = $retryError;
                            
                            // If it's a rate limit error and we have retries left, continue
                            if (($retryError->getMessage() === __('تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.')) && 
                                $retry < $maxRetries - 1) {
                                continue;
                            }
                            
                            // For other errors or last retry, break and handle below
                            break;
                        }
                    }

                    // If we still don't have a successful response, handle the error
                    if (!$response || !$response->successful()) {
                        $errorData = $response ? $response->json() : [];
                        $errorMessage = $lastRetryError ? $lastRetryError->getMessage() : 
                                        ($errorData['error']['message'] ?? __('Failed to generate content with Gemini'));
                        
                        // If it's a model not found error, try next model
                        if (str_contains($errorMessage, 'not found') || str_contains($errorMessage, '404')) {
                            $lastError = new \Exception($errorMessage);
                            continue; // Try next model
                        }
                        
                        // If it's a rate limit error, throw it immediately (don't try other models)
                        if ($rateLimitError) {
                            throw $rateLimitError;
                        }
                        
                        throw new \Exception($errorMessage);
                    }

                    $responseData = $response->json();

                    if (!isset($responseData['candidates'][0]['content']['parts'][0]['text'])) {
                        // Check if there's an error in the response
                        if (isset($responseData['error'])) {
                            $errorMessage = $responseData['error']['message'] ?? __('Failed to generate content');
                            if (str_contains($errorMessage, 'not found') || str_contains($errorMessage, '404')) {
                                $lastError = new \Exception($errorMessage);
                                continue; // Try next model
                            }
                            throw new \Exception($errorMessage);
                        }
                        throw new \Exception(__('Failed to generate content'));
                    }

                    $content = $responseData['candidates'][0]['content']['parts'][0]['text'];

                    // Parse JSON response
                    $parsedContent = $this->parseAIResponse($content);

                    return [
                        'success' => true,
                        'data' => $parsedContent
                    ];
                } catch (\Exception $e) {
                    $lastError = $e;
                    
                    // If it's a rate limit error, throw immediately (don't try other models)
                    if (str_contains($e->getMessage(), 'تم تجاوز الحد المسموح') || 
                        str_contains($e->getMessage(), 'rate limit') ||
                        str_contains($e->getMessage(), 'quota')) {
                        throw $e;
                    }
                    
                    // If it's not a model-related error, throw immediately
                    if (!str_contains($e->getMessage(), 'not found') && !str_contains($e->getMessage(), '404')) {
                        throw $e;
                    }
                    // Otherwise, continue to next model
                }
            }

            // If all models failed, throw the last error
            if ($lastError) {
                throw $lastError;
            }

            throw new \Exception(__('Failed to generate content with Gemini'));
        } catch (\Exception $e) {
            Log::error('Gemini Product Generation Error', [
                'error' => $e->getMessage(),
                'data' => $data,
                'trace' => $e->getTraceAsString()
            ]);

            throw $e; // Re-throw to allow fallback
        }
    }

    /**
     * Generate product content using OpenAI (fallback)
     */
    private function generateProductContentWithOpenAI(array $data, string $apiKey, string $model): array
    {
        try {
            // Initialize OpenAI client
            // Note: Timeout is handled by set_time_limit in controller
            $client = \OpenAI::client($apiKey);

            // Build prompt for product generation
            $prompt = $this->buildProductPrompt($data);

            // Retry logic with exponential backoff for rate limits
            $maxRetries = 3;
            $lastError = null;

            for ($retry = 0; $retry < $maxRetries; $retry++) {
                try {
                    if ($retry > 0) {
                        // Exponential backoff: 2^retry seconds
                        $delay = pow(2, $retry);
                        sleep($delay);
                    }

                    // Generate content
                    $response = $client->chat()->create([
                        'model' => $model,
                        'messages' => [
                            [
                                'role' => 'system',
                                'content' => 'You are an expert e-commerce product description writer. Generate professional, compelling product content in JSON format.'
                            ],
                            [
                                'role' => 'user',
                                'content' => $prompt
                            ]
                        ],
                        'max_tokens' => 2000,
                        'temperature' => 0.7,
                    ]);

                    if (!isset($response->choices[0]->message->content)) {
                        throw new \Exception(__('Failed to generate content'));
                    }

                    $content = $response->choices[0]->message->content;

                    // Parse JSON response
                    $parsedContent = $this->parseAIResponse($content);

                    return [
                        'success' => true,
                        'data' => $parsedContent
                    ];
                } catch (\Exception $e) {
                    $lastError = $e;
                    $errorMessage = strtolower($e->getMessage());

                    // Check for rate limiting errors
                    if (str_contains($errorMessage, 'rate limit') ||
                        str_contains($errorMessage, 'quota') ||
                        str_contains($errorMessage, 'resource exhausted') ||
                        str_contains($errorMessage, '429')) {
                        
                        // If it's the last retry, throw rate limit error
                        if ($retry === $maxRetries - 1) {
                            throw new \Exception(__('تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.'));
                        }
                        
                        // Otherwise, continue to retry
                        continue;
                    }

                    // For other errors, throw immediately
                    throw $e;
                }
            }

            // If we get here, all retries failed
            if ($lastError) {
                throw $lastError;
            }

            throw new \Exception(__('Failed to generate content with OpenAI'));
        } catch (\Exception $e) {
            Log::error('OpenAI Product Generation Error', [
                'error' => $e->getMessage(),
                'data' => $data,
                'trace' => $e->getTraceAsString()
            ]);

            throw $e;
        }
    }

    /**
     * Build prompt for product generation
     */
    private function buildProductPrompt(array $data): string
    {
        $language = $data['language'] ?? 'ar';
        $langText = $language === 'ar' ? 'باللغة العربية' : 'in English';

        $prompt = "Generate a complete e-commerce product description {$langText}.\n\n";

        if (!empty($data['name'])) {
            $prompt .= "Product Name: {$data['name']}\n";
        }

        if (!empty($data['category'])) {
            $prompt .= "Category: {$data['category']}\n";
        }

        if (!empty($data['price'])) {
            $prompt .= "Price: {$data['price']}\n";
        }

        if (!empty($data['simple_description'])) {
            $prompt .= "Simple Description or Idea: {$data['simple_description']}\n";
        }

        $prompt .= "\nPlease generate the following in JSON format ONLY (no additional text before or after):\n";
        $prompt .= "{\n";
        $prompt .= '  "title": "Professional, attractive product title (max 100 characters)",' . "\n";
        $prompt .= '  "description": "Long, compelling product description for sales (300-500 words)",' . "\n";
        $prompt .= '  "details": "Detailed product information and additional details (200-400 words)",' . "\n";
        $prompt .= '  "features": ["Feature 1", "Feature 2", "Feature 3", "Feature 4", "Feature 5"],' . "\n";
        $prompt .= '  "seo_description": "SEO-friendly meta description (150-160 characters)",' . "\n";
        $prompt .= '  "specifications": "Technical specifications and technical details"' . "\n";
        $prompt .= "}\n\n";
        $prompt .= "IMPORTANT: Return ONLY valid JSON, no markdown, no code blocks, no explanations. Just the JSON object.";

        return $prompt;
    }

    /**
     * Parse AI response and extract JSON
     */
    private function parseAIResponse(string $content): array
    {
        // Remove markdown code blocks if present
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*/', '', $content);
        $content = trim($content);

        // Try to parse as JSON directly first
        $parsed = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
            return $parsed;
        }

        // Try to extract JSON from response
        $jsonMatch = [];
        if (preg_match('/\{[\s\S]*\}/', $content, $jsonMatch)) {
            $jsonContent = $jsonMatch[0];
            $parsed = json_decode($jsonContent, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
                return $parsed;
            }
        }

        // Log the parsing error for debugging
        Log::warning('Failed to parse AI response as JSON', [
            'content' => substr($content, 0, 500), // Log first 500 chars
            'json_error' => json_last_error_msg()
        ]);

        // Fallback: parse manually if JSON extraction fails
        return $this->parseFallback($content);
    }

    /**
     * Fallback parsing if JSON extraction fails
     */
    private function parseFallback(string $content): array
    {
        $result = [
            'title' => '',
            'description' => '',
            'details' => '',
            'features' => [],
            'seo_description' => '',
            'specifications' => ''
        ];

        // Try to extract title (first line or after "title:")
        if (preg_match('/title["\']?\s*:\s*["\']?([^"\']+)["\']?/i', $content, $matches)) {
            $result['title'] = trim($matches[1]);
        }

        // Try to extract description
        if (preg_match('/description["\']?\s*:\s*["\']?([^"\']+)["\']?/i', $content, $matches)) {
            $result['description'] = trim($matches[1]);
        }

        // Try to extract details
        if (preg_match('/details["\']?\s*:\s*["\']?([^"\']+)["\']?/i', $content, $matches)) {
            $result['details'] = trim($matches[1]);
        }

        // Try to extract features
        if (preg_match('/features["\']?\s*:\s*\[(.*?)\]/s', $content, $matches)) {
            $featuresStr = $matches[1];
            preg_match_all('/["\']([^"\']+)["\']/', $featuresStr, $featureMatches);
            $result['features'] = $featureMatches[1] ?? [];
        }

        // Try to extract SEO description
        if (preg_match('/seo_description["\']?\s*:\s*["\']?([^"\']+)["\']?/i', $content, $matches)) {
            $result['seo_description'] = trim($matches[1]);
        }

        // Try to extract specifications
        if (preg_match('/specifications["\']?\s*:\s*["\']?([^"\']+)["\']?/i', $content, $matches)) {
            $result['specifications'] = trim($matches[1]);
        }

        return $result;
    }

    /**
     * Generate image variations using DALL-E (OpenAI)
     */
    public function generateImageVariations(string $imagePath, string $apiKey, int $count = 3, string $provider = 'dalle'): array
    {
        // Only DALL-E is supported for image generation
        if ($provider !== 'dalle') {
            throw new \Exception(__('Only DALL-E (OpenAI) is supported for image generation. Please use OpenAI API key.'));
        }
        
        return $this->generateImageVariationsWithDalle($imagePath, $apiKey, $count);
    }

    /**
     * Generate image variations using Gemini
     */
    private function generateImageVariationsWithGemini(string $imagePath, string $apiKey, int $count = 3): array
    {
        try {
            // Get full path to the image
            $fullImagePath = $this->getImageFullPath($imagePath);

            if (!file_exists($fullImagePath)) {
                Log::warning('Image file not found for Gemini generation', ['path' => $fullImagePath]);
                throw new \Exception(__('Image file not found. Please check the image path and try again.'));
            }

            if (!is_readable($fullImagePath)) {
                Log::warning('Image file is not readable', ['path' => $fullImagePath]);
                throw new \Exception(__('Image file is not readable. Please check file permissions.'));
            }

            // Read image and convert to base64
            $imageContent = @file_get_contents($fullImagePath);
            if ($imageContent === false) {
                Log::warning('Failed to read image file', ['path' => $fullImagePath]);
                throw new \Exception(__('Failed to read image file. Please check the file and try again.'));
            }
            
            $imageBase64 = base64_encode($imageContent);
            $mimeType = mime_content_type($fullImagePath);
            
            // Validate mime type
            $supportedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
            if (!in_array($mimeType, $supportedTypes)) {
                Log::warning('Unsupported image format for Gemini', [
                    'mime_type' => $mimeType,
                    'path' => $fullImagePath
                ]);
                throw new \Exception(__('Unsupported image format. Please use PNG, JPEG, GIF, or WebP.'));
            }

            $generatedImages = [];

            // Gemini can generate multiple images in parallel, but we'll do them sequentially for reliability
            for ($i = 0; $i < min($count, 5); $i++) {
                try {
                    // Use Gemini API for image generation
                    // Try gemini-2.0-flash-exp first, fallback to other models if needed
                    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent?key=" . $apiKey;

                    // Create prompt for image variation
                    $prompt = "Create a professional product image variation. Maintain the same product but show it from a different angle, with different lighting, or in a different setting. Make it suitable for e-commerce.";

                    $data = [
                        "contents" => [
                            [
                                "parts" => [
                                    [
                                        "inline_data" => [
                                            "mime_type" => $mimeType,
                                            "data" => $imageBase64
                                        ]
                                    ],
                                    [
                                        "text" => $prompt
                                    ]
                                ]
                            ]
                        ],
                        "generationConfig" => [
                            "responseModalities" => ["IMAGE"],
                            "imageConfig" => [
                                "aspectRatio" => "1:1",
                                "imageSize" => "1024"
                            ]
                        ]
                    ];

                    $response = Http::timeout(60)->post($url, $data);

                    if ($response->successful()) {
                        $responseData = $response->json();

                        // Extract image from response
                        if (isset($responseData['candidates'][0]['content']['parts'][0]['inline_data']['data'])) {
                            $generatedImageBase64 = $responseData['candidates'][0]['content']['parts'][0]['inline_data']['data'];
                            $generatedImageData = base64_decode($generatedImageBase64);

                            // Save the image to storage
                            $filename = 'ai-generated-gemini-' . uniqid() . '-' . time() . '.png';
                            $savePath = 'products/ai-generated/' . $filename;

                            // Ensure directory exists
                            $directory = dirname(storage_path('app/public/' . $savePath));
                            if (!is_dir($directory)) {
                                mkdir($directory, 0755, true);
                            }

                            Storage::disk('public')->put($savePath, $generatedImageData);

                            $generatedImages[] = $savePath;
                        } else {
                            Log::warning('Gemini API response format unexpected', [
                                'response' => $responseData,
                                'attempt' => $i + 1
                            ]);
                        }
                    } else {
                        $errorData = $response->json();
                        Log::warning('Gemini API error', [
                            'status' => $response->status(),
                            'error' => $errorData ?? $response->body(),
                            'attempt' => $i + 1
                        ]);

                        // If rate limit or quota exceeded, stop
                        if ($response->status() === 429 || $response->status() === 403) {
                            break;
                        }
                    }

                    // Small delay between requests
                    if ($i < min($count, 5) - 1) {
                        usleep(500000); // 0.5 second delay
                    }
                } catch (\Exception $e) {
                    Log::warning('Gemini image generation error for image ' . ($i + 1), [
                        'error' => $e->getMessage(),
                        'generated_so_far' => count($generatedImages)
                    ]);
                    // Continue with next image
                }
            }

            return $generatedImages;
        } catch (\Exception $e) {
            Log::error('Gemini image variation generation error', [
                'error' => $e->getMessage(),
                'image_path' => $imagePath,
                'trace' => $e->getTraceAsString()
            ]);
            
            // If no images were generated at all, throw the error
            // Otherwise, return what we have
            if (empty($generatedImages)) {
                throw $e;
            }
            
            return $generatedImages;
        }
    }

    /**
     * Generate image variations using DALL-E (fallback)
     */
    private function generateImageVariationsWithDalle(string $imagePath, string $apiKey, int $count = 3): array
    {
        try {
            // Get full path to the image
            $fullImagePath = $this->getImageFullPath($imagePath);

            if (!file_exists($fullImagePath)) {
                Log::warning('Image file not found for variation generation', ['path' => $fullImagePath]);
                throw new \Exception(__('Image file not found. Please check the image path and try again.'));
            }
            
            if (!is_readable($fullImagePath)) {
                Log::warning('Image file is not readable for DALL-E', ['path' => $fullImagePath]);
                throw new \Exception(__('Image file is not readable. Please check file permissions.'));
            }

            // Prepare image for DALL-E (must be square PNG, max 4MB)
            $preparedImagePath = $this->prepareImageForDalle($fullImagePath);

            if (!$preparedImagePath || !file_exists($preparedImagePath)) {
                Log::warning('Failed to prepare image for DALL-E', [
                    'path' => $fullImagePath,
                    'exists' => file_exists($fullImagePath),
                    'readable' => is_readable($fullImagePath)
                ]);
                
                // If image preparation fails, throw error with helpful message
                $mimeType = mime_content_type($fullImagePath) ?? 'unknown';
                throw new \Exception(__('Failed to prepare image for processing. Image format: :format. Please try a different image format (PNG, JPEG, GIF, or WebP).', ['format' => $mimeType]));
            }

            // Check file size (must be < 4MB)
            $fileSize = filesize($preparedImagePath);
            if ($fileSize > 4 * 1024 * 1024) {
                Log::warning('Image file too large for DALL-E variations', [
                    'size' => $fileSize,
                    'max' => 4 * 1024 * 1024
                ]);
                // Try to resize
                $preparedImagePath = $this->resizeImageForDalle($preparedImagePath);
                if (!$preparedImagePath) {
                    return [];
                }
            }

            // Initialize OpenAI client for DALL-E
            // Note: Timeout is handled by set_time_limit in controller
            $client = \OpenAI::client($apiKey);
            
            $generatedImages = [];

            // Generate variations (DALL-E can generate multiple in one call)
            // Note: DALL-E has rate limits (5 images per minute), so we'll generate one at a time with delay
            try {
                // Generate images one by one to avoid rate limits
                // Reduced delay to avoid timeout issues
                for ($i = 0; $i < min($count, 2); $i++) {
                    try {
                        // Add delay between requests to avoid rate limits (except for first request)
                        if ($i > 0) {
                            sleep(10); // Wait 10 seconds between requests (reduced from 15 to avoid timeout)
                        }

                        $response = $client->images()->variation([
                            'image' => fopen($preparedImagePath, 'rb'),
                            'n' => 1, // Generate one at a time to avoid rate limits
                            'size' => '1024x1024',
                            'response_format' => 'url',
                        ]);

                        if (isset($response->data) && is_array($response->data) && count($response->data) > 0) {
                            $imageData = $response->data[0];
                            if (isset($imageData->url)) {
                                // Download the generated image
                                $imageUrl = $imageData->url;
                                $downloadedImage = Http::timeout(30)->get($imageUrl)->body();

                                // Save the image to storage
                                $filename = 'ai-generated-dalle-' . uniqid() . '-' . time() . '.png';
                                $savePath = 'products/ai-generated/' . $filename;

                                // Ensure directory exists
                                $directory = dirname(storage_path('app/public/' . $savePath));
                                if (!is_dir($directory)) {
                                    mkdir($directory, 0755, true);
                                }

                                Storage::disk('public')->put($savePath, $downloadedImage);

                                $generatedImages[] = $savePath;
                            }
                        }
                    } catch (\Exception $e) {
                        $errorMessage = $e->getMessage();

                        // Check if it's a rate limit error
                        if (str_contains($errorMessage, 'Rate limit exceeded')) {
                            Log::warning('DALL-E rate limit hit, stopping generation', [
                                'generated_so_far' => count($generatedImages),
                                'attempt' => $i + 1
                            ]);
                            // Stop generating more images if rate limit is hit
                            break;
                        }

                        Log::warning('DALL-E variation API error for image ' . ($i + 1), [
                            'error' => $errorMessage,
                            'generated_so_far' => count($generatedImages)
                        ]);
                        // Continue with next image if one fails
                    }
                }
            } catch (\Exception $e) {
                Log::error('DALL-E variation API error', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                // Don't throw, return what we have
            }

            // Clean up temporary prepared image
            if (isset($preparedImagePath) && $preparedImagePath !== $fullImagePath && file_exists($preparedImagePath)) {
                @unlink($preparedImagePath);
            }

            // If no images were generated, throw an error
            if (empty($generatedImages)) {
                throw new \Exception(__('Failed to generate any images. This may be due to rate limits, unsupported image format, or API errors. Please try again later or use a different image.'));
            }

            return $generatedImages;
        } catch (\Exception $e) {
            Log::error('Image variation generation error', [
                'error' => $e->getMessage(),
                'image_path' => $imagePath,
                'trace' => $e->getTraceAsString()
            ]);
            
            // Re-throw the exception so the controller can handle it
            throw $e;
        }
    }

    /**
     * Prepare image for DALL-E (convert to square PNG if needed)
     */
    private function prepareImageForDalle(string $imagePath): ?string
    {
        try {
            $imageInfo = @getimagesize($imagePath);
            if (!$imageInfo) {
                return null;
            }

            $width = $imageInfo[0];
            $height = $imageInfo[1];
            $mimeType = $imageInfo['mime'];

            // Check if already square PNG (and file size is reasonable)
            if ($mimeType === 'image/png' && $width === $height) {
                $fileSize = filesize($imagePath);
                // If file is already square PNG and under 4MB, return as-is
                if ($fileSize < 4 * 1024 * 1024) {
                    return $imagePath;
                }
            }

            // Create square version
            $size = max($width, $height); // Use larger dimension for square
            $outputPath = sys_get_temp_dir() . '/dalle-prep-' . uniqid() . '.png';

            // Create image resource
            $sourceImage = null;
            switch ($mimeType) {
                case 'image/jpeg':
                case 'image/jpg':
                    $sourceImage = @imagecreatefromjpeg($imagePath);
                    break;
                case 'image/png':
                    $sourceImage = @imagecreatefrompng($imagePath);
                    break;
                case 'image/gif':
                    $sourceImage = @imagecreatefromgif($imagePath);
                    break;
                case 'image/webp':
                    // Check if WebP support is available
                    if (function_exists('imagecreatefromwebp')) {
                        $sourceImage = @imagecreatefromwebp($imagePath);
                    } else {
                        Log::warning('WebP support not available in PHP', ['path' => $imagePath]);
                        // Try to convert using GD if available, or return null
                        return null;
                    }
                    break;
                default:
                    Log::warning('Unsupported image format for DALL-E', [
                        'mime_type' => $mimeType,
                        'path' => $imagePath
                    ]);
                    return null;
            }

            if (!$sourceImage) {
                Log::warning('Failed to create image resource', [
                    'mime_type' => $mimeType,
                    'path' => $imagePath,
                    'error' => error_get_last()
                ]);
                return null;
            }

            // Create square canvas
            $squareImage = imagecreatetruecolor($size, $size);

            // Fill with white background
            $white = imagecolorallocate($squareImage, 255, 255, 255);
            imagefill($squareImage, 0, 0, $white);

            // Calculate position to center the image
            $x = (int)(($size - $width) / 2);
            $y = (int)(($size - $height) / 2);

            // Copy the image to center of square canvas
            imagecopy($squareImage, $sourceImage, $x, $y, 0, 0, $width, $height);

            // Save as PNG
            imagepng($squareImage, $outputPath, 9); // 9 = highest compression

            // Clean up
            imagedestroy($sourceImage);
            imagedestroy($squareImage);

            return $outputPath;
        } catch (\Exception $e) {
            Log::error('Failed to prepare image for DALL-E', [
                'error' => $e->getMessage(),
                'path' => $imagePath
            ]);
            return null;
        }
    }

    /**
     * Resize image if too large
     */
    private function resizeImageForDalle(string $imagePath): ?string
    {
        try {
            $imageInfo = @getimagesize($imagePath);
            if (!$imageInfo) {
                return null;
            }

            $maxSize = 1024; // DALL-E works best with 1024x1024
            $width = $imageInfo[0];
            $height = $imageInfo[1];

            if ($width <= $maxSize && $height <= $maxSize) {
                return $imagePath;
            }

            $mimeType = $imageInfo['mime'];
            
            // Create image resource based on mime type
            $sourceImage = null;
            switch ($mimeType) {
                case 'image/jpeg':
                case 'image/jpg':
                    $sourceImage = @imagecreatefromjpeg($imagePath);
                    break;
                case 'image/png':
                    $sourceImage = @imagecreatefrompng($imagePath);
                    break;
                case 'image/gif':
                    $sourceImage = @imagecreatefromgif($imagePath);
                    break;
                case 'image/webp':
                    if (function_exists('imagecreatefromwebp')) {
                        $sourceImage = @imagecreatefromwebp($imagePath);
                    } else {
                        return null;
                    }
                    break;
                default:
                    return null;
            }
            
            if (!$sourceImage) {
                return null;
            }

            // Calculate new dimensions maintaining aspect ratio
            $ratio = min($maxSize / $width, $maxSize / $height);
            $newWidth = (int)($width * $ratio);
            $newHeight = (int)($height * $ratio);

            // Create square canvas
            $resizedImage = imagecreatetruecolor($maxSize, $maxSize);
            $white = imagecolorallocate($resizedImage, 255, 255, 255);
            imagefill($resizedImage, 0, 0, $white);

            // Center the resized image
            $x = (int)(($maxSize - $newWidth) / 2);
            $y = (int)(($maxSize - $newHeight) / 2);

            imagecopyresampled(
                $resizedImage,
                $sourceImage,
                $x,
                $y,
                0,
                0,
                $newWidth,
                $newHeight,
                $width,
                $height
            );

            $outputPath = sys_get_temp_dir() . '/dalle-resized-' . uniqid() . '.png';
            imagepng($resizedImage, $outputPath, 9);

            imagedestroy($sourceImage);
            imagedestroy($resizedImage);

            return $outputPath;
        } catch (\Exception $e) {
            Log::error('Failed to resize image for DALL-E', [
                'error' => $e->getMessage(),
                'path' => $imagePath
            ]);
            return null;
        }
    }

    /**
     * Get full path to image file
     */
    private function getImageFullPath(string $imagePath): string
    {
        // Handle different path formats
        if (str_starts_with($imagePath, '/storage/')) {
            $relativePath = str_replace('/storage/', '', $imagePath);
            return storage_path('app/public/' . $relativePath);
        }

        if (str_starts_with($imagePath, 'storage/')) {
            return storage_path('app/public/' . str_replace('storage/', '', $imagePath));
        }

        if (str_starts_with($imagePath, 'products/') || str_starts_with($imagePath, 'media/')) {
            return storage_path('app/public/' . $imagePath);
        }

        // Assume it's already a full path or relative to public
        if (file_exists($imagePath)) {
            return $imagePath;
        }

        // Try public path
        $publicPath = public_path($imagePath);
        if (file_exists($publicPath)) {
            return $publicPath;
        }

        // Try storage path
        $storagePath = storage_path('app/public/' . $imagePath);
        if (file_exists($storagePath)) {
            return $storagePath;
        }

        return $imagePath;
    }
}
