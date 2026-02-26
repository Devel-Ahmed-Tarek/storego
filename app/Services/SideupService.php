<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use App\Models\Setting;

class SideupService
{
    protected $baseUrl;
    protected $pricingServiceUrl;
    protected $tenant;
    protected $token;
    protected $username;
    protected $password;

    public function __construct()
    {
        // Get settings from database or .env
        $user = auth()->user();
        $storeId = $user && $user->type === 'company' ? getCurrentStoreId($user) : null;

        $this->baseUrl = Setting::getSetting('sideupBaseUrl', $user->id ?? null, $storeId) 
            ?: env('SIDEUP_BASE_URL', 'https://portal.beta.sa.sideup.co/api');
        
        $this->pricingServiceUrl = Setting::getSetting('sideupPricingServiceUrl', $user->id ?? null, $storeId)
            ?: env('SIDEUP_PRICING_SERVICE_URL', 'https://pricing-service.sideup.co/api');
        
        $this->tenant = Setting::getSetting('sideupTenant', $user->id ?? null, $storeId)
            ?: env('SIDEUP_TENANT', 'eg');
        
        $this->username = Setting::getSetting('sideupUsername', $user->id ?? null, $storeId)
            ?: env('SIDEUP_USERNAME');
        
        $this->password = Setting::getSetting('sideupPassword', $user->id ?? null, $storeId)
            ?: env('SIDEUP_PASSWORD');
    }

    /**
     * Get JWT token (with caching)
     */
    protected function getToken(): ?string
    {
        $cacheKey = 'sideup_token_' . ($this->username ?? 'default');
        
        return Cache::remember($cacheKey, 3600, function () {
            if (!$this->username || !$this->password) {
                Log::warning('Sideup credentials not configured');
                return null;
            }

            try {
                // Ensure baseUrl ends with /api or add it
                $loginUrl = $this->baseUrl;
                if (!str_ends_with($loginUrl, '/api')) {
                    $loginUrl = rtrim($loginUrl, '/') . '/api';
                }
                $loginUrl .= '/merchants/login';
                
                $response = Http::timeout(10)->post($loginUrl, [
                    'email' => $this->username,
                    'password' => $this->password,
                ]);

                if ($response->successful()) {
                    $data = $response->json();
                    // Handle different response formats
                    if (isset($data['data']['access_token'])) {
                        return $data['data']['access_token'];
                    }
                    return $data['token'] ?? $data['data']['token'] ?? null;
                }

                Log::error('Sideup login failed', [
                    'status' => $response->status(),
                    'response' => $response->body()
                ]);

                return null;
            } catch (\Exception $e) {
                Log::error('Sideup authentication error', [
                    'error' => $e->getMessage()
                ]);
                return null;
            }
        });
    }

    /**
     * Make authenticated request
     */
    protected function makeRequest(string $method, string $endpoint, array $data = [], bool $usePricingService = false): array
    {
        if ($usePricingService) {
            $url = $this->pricingServiceUrl . $endpoint;
        } else {
            // Ensure baseUrl ends with /api or add it if endpoint doesn't start with /api
            $baseUrl = $this->baseUrl;
            if (!str_ends_with($baseUrl, '/api') && !str_starts_with($endpoint, '/api')) {
                $baseUrl = rtrim($baseUrl, '/') . '/api';
            }
            $url = $baseUrl . $endpoint;
        }

        $token = $this->getToken();
        
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        if ($usePricingService) {
            $headers['x-tenant'] = $this->tenant;
        }

        if ($token) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $response = Http::timeout(30)
                ->withHeaders($headers);

            if ($method === 'GET') {
                $response = $response->get($url, $data);
            } else {
                $response = $response->$method($url, $data);
            }

            if ($response->successful()) {
                $responseData = $response->json();
                Log::debug('Sideup API successful response', [
                    'endpoint' => $endpoint,
                    'url' => $url,
                    'has_data' => isset($responseData),
                ]);
                return [
                    'success' => true,
                    'data' => $responseData
                ];
            }

            Log::warning('Sideup API request failed', [
                'endpoint' => $endpoint,
                'url' => $url,
                'status' => $response->status(),
                'response' => $response->body()
            ]);

            return [
                'success' => false,
                'error' => $response->json() ?? $response->body(),
                'status' => $response->status()
            ];

        } catch (\Exception $e) {
            Log::error('Sideup API request failed', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Get international states by country code
     */
    public function getInternationalStates(string $countryCode): array
    {
        $result = $this->makeRequest('GET', "/merchants/states/{$countryCode}");
        
        Log::info('SideupService getInternationalStates', [
            'country_code' => $countryCode,
            'success' => $result['success'] ?? false,
            'has_data' => isset($result['data']),
            'data_structure' => isset($result['data']) ? array_keys($result['data']) : [],
            'full_result' => $result,
        ]);
        
        if ($result['success'] && isset($result['data'])) {
            // Try different response formats
            // Format 1: { data: { data: [...] } }
            if (isset($result['data']['data']) && is_array($result['data']['data'])) {
                Log::info('Sideup states found in data.data', ['count' => count($result['data']['data'])]);
                return $result['data']['data'];
            }
            // Format 2: { data: [...] }
            if (is_array($result['data'])) {
                Log::info('Sideup states found in data', ['count' => count($result['data'])]);
                return $result['data'];
            }
        }

        Log::warning('Sideup getInternationalStates: No states found', ['result' => $result]);
        return [];
    }

    /**
     * Get international cities by state and country
     */
    public function getInternationalCities(?string $stateName, string $countryCode): array
    {
        // Handle null state - Sideup API expects "null" as string for countries without states
        $stateParam = ($stateName === null || $stateName === '') ? 'null' : $stateName;
        
        $result = $this->makeRequest('GET', "/merchants/cities/{$stateParam}/{$countryCode}");
        
        if ($result['success'] && isset($result['data']['data'])) {
            return $result['data']['data'];
        }

        return [];
    }

    /**
     * Get domestic cities (Egypt)
     */
    public function getDomesticCities(): array
    {
        $result = $this->makeRequest('GET', '/merchants/city');
        
        if ($result['success'] && isset($result['data']['data'])) {
            return $result['data']['data'];
        }

        return [];
    }

    /**
     * Get domestic zones
     */
    public function getDomesticZones(): array
    {
        \Log::info('SideupService getDomesticZones called');
        $result = $this->makeRequest('GET', '/merchants/zone');
        
        \Log::info('SideupService getDomesticZones result', [
            'success' => $result['success'] ?? false,
            'has_data' => isset($result['data']['data']),
            'data_count' => isset($result['data']['data']) ? count($result['data']['data']) : 0,
            'full_result' => $result
        ]);
        
        if ($result['success'] && isset($result['data']['data'])) {
            return $result['data']['data'];
        }

        return [];
    }

    /**
     * Get domestic areas by zone ID
     */
    public function getDomesticAreas(int $zoneId): array
    {
        $result = $this->makeRequest('GET', "/merchants/area/{$zoneId}");
        
        if ($result['success'] && isset($result['data']['data'])) {
            return $result['data']['data'];
        }

        return [];
    }

    /**
     * Get available couriers for an area
     */
    public function getAvailableCouriers(int $areaId): array
    {
        $result = $this->makeRequest('GET', "/merchants/courier/{$areaId}");
        
        if ($result['success'] && isset($result['data']['data'])) {
            return $result['data']['data'];
        }

        return [];
    }

    /**
     * Calculate international shipping price
     */
    public function calculateInternationalPrice(array $data): array
    {
        // Expected data: weight, country_code, state_name, city_name, postal_code
        $payload = [
            'weight' => $data['weight'] ?? 1,
            'country_code' => $data['country_code'],
            'state_name' => $data['state_name'] ?? null,
            'city_name' => $data['city_name'],
            'postal_code' => $data['postal_code'] ?? null,
        ];

        $result = $this->makeRequest('POST', '/merchants/order/internationalPrices', $payload);
        
        return $result;
    }

    /**
     * Get domestic prices
     */
    public function getDomesticPrices(array $params = []): array
    {
        // Expected params: from_zone, to_zone, drop_area_id, weight, cod, payment_method, include_blocked_couriers
        $result = $this->makeRequest('GET', '/domestic-prices', $params, true);
        
        return $result;
    }

    /**
     * Calculate domestic shipping price
     */
    public function calculateDomesticPrice(array $data): array
    {
        // Expected data: from_zone, to_zone, drop_area_id, weight, cod, payment_method, include_blocked_couriers
        $params = [
            'from_zone' => $data['from_zone'] ?? null,
            'to_zone' => $data['to_zone'] ?? null,
            'drop_area_id' => $data['drop_area_id'] ?? null,
            'weight' => $data['weight'] ?? 1,
            'cod' => $data['cod'] ?? 0,
            'payment_method' => $data['payment_method'] ?? 'PREPAID',
            'include_blocked_couriers' => $data['include_blocked_couriers'] ?? 1,
        ];

        $result = $this->makeRequest('GET', '/domestic-prices', $params, true);
        
        return $result;
    }

    /**
     * Get all countries
     */
    public function getCountries(): array
    {
        $endpoint = '/merchants/countries';
        
        $result = $this->makeRequest('GET', $endpoint);
        
        Log::info('Sideup getCountries result', [
            'success' => $result['success'] ?? false,
            'has_data' => isset($result['data']),
            'data_keys' => isset($result['data']) ? array_keys($result['data']) : [],
            'error' => $result['error'] ?? null,
            'full_result' => $result,
        ]);
        
        if ($result['success'] && isset($result['data'])) {
            // Try different response formats
            // Format 1: { data: { data: [...] } }
            if (isset($result['data']['data']) && is_array($result['data']['data'])) {
                Log::info('Sideup countries found in data.data', ['count' => count($result['data']['data'])]);
                return $result['data']['data'];
            }
            // Format 2: { data: [...] }
            if (is_array($result['data'])) {
                Log::info('Sideup countries found in data', ['count' => count($result['data'])]);
                return $result['data'];
            }
            // Format 3: { data: { countries: [...] } }
            if (isset($result['data']['countries']) && is_array($result['data']['countries'])) {
                Log::info('Sideup countries found in data.countries', ['count' => count($result['data']['countries'])]);
                return $result['data']['countries'];
            }
        }

        Log::warning('Sideup getCountries: No countries found in response', ['result' => $result]);
        return [];
    }

    // ==========================================
    // ORDER MANAGEMENT METHODS
    // ==========================================

    /**
     * Clean phone number for SideUp API
     * SideUp requires max 15 characters for phone numbers
     * Removes spaces, parentheses, dashes, and other non-digit characters (except +)
     */
    protected function cleanPhoneNumber(string $phone): string
    {
        // Remove all non-digit characters except +
        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        
        // If still too long (> 15), try removing country code prefix if it starts with +
        if (strlen($cleaned) > 15 && str_starts_with($cleaned, '+')) {
            // Keep only the last 15 chars but preserve + if possible
            $cleaned = substr($cleaned, -15);
        }
        
        // Ensure max 15 characters
        if (strlen($cleaned) > 15) {
            $cleaned = substr($cleaned, 0, 15);
        }
        
        return $cleaned;
    }

    /**
     * Create a domestic shipping order
     * 
     * @param array $data Order data including:
     *   - receiver_name: Recipient name (required)
     *   - receiver_phone: Recipient phone (required)
     *   - receiver_extra_phone: Additional phone (optional)
     *   - receiver_address: Delivery address (required)
     *   - drop: Array with zone, city, area IDs (required)
     *   - item_cost: COD amount (default 0)
     *   - description: Order description (optional)
     *   - notes: Delivery notes (optional)
     *   - courier_id: Preferred courier ID (optional)
     *   - pickup_location: Pickup address ID (optional)
     */
    public function createDomesticOrder(array $data): array
    {
        $payload = [
            'receiver_name' => $data['receiver_name'],
            'receiver_phone' => $this->cleanPhoneNumber($data['receiver_phone']),
            'receiver_extra_phone' => isset($data['receiver_extra_phone']) ? $this->cleanPhoneNumber($data['receiver_extra_phone']) : null,
            'receiver_address' => $data['receiver_address'],
            'drop' => $data['drop'], // { zone: int, city: int, area: int }
            'item_cost' => $data['item_cost'] ?? 0,
            'description' => $data['description'] ?? null,
            'notes' => $data['notes'] ?? null,
            'courier_id' => $data['courier_id'] ?? null,
            'pickup_location' => $data['pickup_location'] ?? null,
        ];

        // Remove null values
        $payload = array_filter($payload, fn($value) => $value !== null);

        $result = $this->makeRequest('POST', '/merchants/order/store', $payload);

        Log::info('Sideup createDomesticOrder', [
            'success' => $result['success'] ?? false,
            'payload' => $payload,
            'result' => $result,
        ]);

        return $result;
    }

    /**
     * Create an international shipping order
     * 
     * @param array $data Order data including:
     *   - name: Recipient name (required)
     *   - phone: Recipient phone (required)
     *   - address: Delivery address (required)
     *   - country_code: Destination country code (required)
     *   - state_name: State/province name (optional for some countries)
     *   - city_name: City name (required)
     *   - postal_code: Postal code (optional)
     *   - courier: Courier name e.g., 'aramex', 'fedex' (required)
     *   - service_type: Service type e.g., 'express', 'economy' (required)
     *   - item_description: Item description (optional)
     *   - item_cost: COD amount (optional, only for supported countries)
     *   - notes: Delivery notes (optional)
     *   - weight: Package weight in kg (optional)
     */
    public function createInternationalOrder(array $data): array
    {
        $payload = [
            'name' => $data['name'],
            'phone' => $this->cleanPhoneNumber($data['phone']),
            'address' => $data['address'],
            'country_code' => $data['country_code'],
            'state_name' => $data['state_name'] ?? null,
            'city_name' => $data['city_name'],
            'postal_code' => $data['postal_code'] ?? null,
            'courier' => $data['courier'],
            'service_type' => $data['service_type'],
            'item_description' => $data['item_description'] ?? null,
            'item_cost' => $data['item_cost'] ?? null,
            'notes' => $data['notes'] ?? null,
            'weight' => $data['weight'] ?? 1,
        ];

        // Remove null values
        $payload = array_filter($payload, fn($value) => $value !== null);

        $result = $this->makeRequest('POST', '/merchants/order/storeInternational', $payload);

        Log::info('Sideup createInternationalOrder', [
            'success' => $result['success'] ?? false,
            'payload' => $payload,
            'result' => $result,
        ]);

        return $result;
    }

    /**
     * List orders with filters
     * 
     * @param array $filters Filter options including:
     *   - per_page: Items per page (default 10)
     *   - page: Page number
     *   - keyword: Search keyword (shipment code, name, phone)
     *   - shipment_status: Array of status filters
     *   - from_date: Start date filter
     *   - to_date: End date filter
     *   - courier_id: Filter by courier
     *   - zone_id: Filter by zone
     */
    public function listOrders(array $filters = []): array
    {
        $params = [
            'per_page' => $filters['per_page'] ?? 10,
            'page' => $filters['page'] ?? 1,
        ];

        if (!empty($filters['keyword'])) {
            $params['keyword'] = $filters['keyword'];
        }
        if (!empty($filters['shipment_status'])) {
            $params['shipment_status'] = $filters['shipment_status'];
        }
        if (!empty($filters['from_date'])) {
            $params['from_date'] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $params['to_date'] = $filters['to_date'];
        }
        if (!empty($filters['courier_id'])) {
            $params['courier_id'] = $filters['courier_id'];
        }
        if (!empty($filters['zone_id'])) {
            $params['zone_id'] = $filters['zone_id'];
        }

        $result = $this->makeRequest('GET', '/merchants/order', $params);

        return $result;
    }

    /**
     * Get order details by shipment code
     */
    public function getOrderByShipmentCode(string $shipmentCode): array
    {
        $result = $this->listOrders(['keyword' => $shipmentCode, 'per_page' => 1]);
        
        if ($result['success'] && isset($result['data']['data']['items'][0])) {
            return [
                'success' => true,
                'data' => $result['data']['data']['items'][0]
            ];
        }

        return [
            'success' => false,
            'error' => 'Order not found'
        ];
    }

    /**
     * Cancel an order
     * Only works for orders with status: 'to_be_assigned' or 'to_be_picked'
     */
    public function cancelOrder(int $orderId): array
    {
        $result = $this->makeRequest('POST', "/merchants/orders/{$orderId}/cancelNormalOrder");

        Log::info('Sideup cancelOrder', [
            'order_id' => $orderId,
            'success' => $result['success'] ?? false,
            'result' => $result,
        ]);

        return $result;
    }

    /**
     * Create a reverse/return order from an existing order
     */
    public function createReverseOrder(int $orderId): array
    {
        $result = $this->makeRequest('POST', "/merchants/orders/{$orderId}/reverse/create");

        Log::info('Sideup createReverseOrder', [
            'order_id' => $orderId,
            'success' => $result['success'] ?? false,
            'result' => $result,
        ]);

        return $result;
    }

    /**
     * Assign orders to a courier
     * 
     * @param array $orderIds Array of order IDs
     * @param int $courierId Courier ID to assign to
     */
    public function assignOrdersToCourier(array $orderIds, int $courierId): array
    {
        $payload = [
            'order_ids' => $orderIds,
            'courier_id' => $courierId,
        ];

        $result = $this->makeRequest('POST', '/merchants/orders/assignOrderToCourier', $payload);

        Log::info('Sideup assignOrdersToCourier', [
            'order_ids' => $orderIds,
            'courier_id' => $courierId,
            'success' => $result['success'] ?? false,
            'result' => $result,
        ]);

        return $result;
    }

    /**
     * Get printable AWB (Airway Bill) HTML for a single order
     */
    public function getOrderAwb(int $orderId): array
    {
        return $this->makeHtmlRequest('GET', "/merchants/orders/{$orderId}/printSingleBillIframe");
    }

    /**
     * Get printable AWB HTML for multiple orders
     */
    public function getBulkOrdersAwb(array $orderIds): array
    {
        $params = ['ordersId' => $orderIds];
        return $this->makeHtmlRequest('GET', '/merchants/orders/printAllBillIframe', $params);
    }
    
    /**
     * Make authenticated request that expects HTML response (for AWB printing)
     */
    protected function makeHtmlRequest(string $method, string $endpoint, array $data = []): array
    {
        $baseUrl = $this->baseUrl;
        if (!str_ends_with($baseUrl, '/api') && !str_starts_with($endpoint, '/api')) {
            $baseUrl = rtrim($baseUrl, '/') . '/api';
        }
        $url = $baseUrl . $endpoint;

        $token = $this->getToken();
        
        $headers = [
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        ];

        if ($token) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $response = Http::timeout(30)->withHeaders($headers);

            if ($method === 'GET') {
                $response = $response->get($url, $data);
            } else {
                $response = $response->$method($url, $data);
            }

            if ($response->successful()) {
                $htmlContent = $response->body();
                
                Log::debug('Sideup AWB HTML response', [
                    'endpoint' => $endpoint,
                    'url' => $url,
                    'html_length' => strlen($htmlContent),
                ]);
                
                return [
                    'success' => true,
                    'data' => [
                        'awb' => $htmlContent,
                    ]
                ];
            }

            Log::warning('Sideup AWB request failed', [
                'endpoint' => $endpoint,
                'url' => $url,
                'status' => $response->status(),
                'response' => substr($response->body(), 0, 500)
            ]);

            return [
                'success' => false,
                'error' => 'Failed to get AWB: ' . $response->status(),
                'status' => $response->status()
            ];

        } catch (\Exception $e) {
            Log::error('Sideup AWB request failed', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Get manifesto HTML for orders
     */
    public function getOrdersManifesto(array $orderIds): array
    {
        $params = ['ordersId' => $orderIds];
        return $this->makeHtmlRequest('GET', '/merchants/orders/printManifesto', $params);
    }

    /**
     * Mark order as not urgent
     */
    public function markOrderNotUrgent(int $orderId): array
    {
        $result = $this->makeRequest('GET', "/merchants/orders/{$orderId}/mark-not-urgent");

        return $result;
    }

    /**
     * Get bulk orders sample Excel file URL
     */
    public function getBulkOrdersSampleUrl(): string
    {
        $baseUrl = $this->baseUrl;
        if (!str_ends_with($baseUrl, '/api')) {
            $baseUrl = rtrim($baseUrl, '/') . '/api';
        }
        return $baseUrl . '/merchants/orders/getBulkOrdersSamples';
    }

    /**
     * Get merchant profile
     */
    public function getMerchantProfile(): array
    {
        $result = $this->makeRequest('GET', '/merchants/profile');

        return $result;
    }

    /**
     * Get merchant pickup locations/addresses
     */
    public function getPickupLocations(): array
    {
        $result = $this->makeRequest('GET', '/merchants/address-book');

        if ($result['success'] && isset($result['data']['data'])) {
            return $result['data']['data'];
        }

        return [];
    }

    /**
     * Refresh the cached token (force new login)
     */
    public function refreshToken(): bool
    {
        $cacheKey = 'sideup_token_' . ($this->username ?? 'default');
        Cache::forget($cacheKey);
        
        $token = $this->getToken();
        return $token !== null;
    }

    /**
     * Check if service is configured and can authenticate
     */
    public function isConfigured(): bool
    {
        return !empty($this->username) && !empty($this->password) && !empty($this->baseUrl);
    }

    /**
     * Test the connection and authentication
     */
    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'SideUp credentials not configured'
            ];
        }

        // Force refresh token
        $this->refreshToken();
        $token = $this->getToken();

        if (!$token) {
            return [
                'success' => false,
                'error' => 'Authentication failed - please check your credentials'
            ];
        }

        // Try to get profile to verify token works
        $profile = $this->getMerchantProfile();
        
        if ($profile['success']) {
            return [
                'success' => true,
                'message' => 'Connection successful',
                'data' => $profile['data']['data'] ?? $profile['data'] ?? null
            ];
        }

        return [
            'success' => false,
            'error' => 'Connection test failed'
        ];
    }
}
