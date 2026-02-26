<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Services\SideupService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SideupOrderController extends Controller
{
    protected $sideupService;

    public function __construct(SideupService $sideupService)
    {
        $this->sideupService = $sideupService;
    }

    /**
     * Test the SideUp connection
     */
    public function testConnection(): JsonResponse
    {
        try {
            $result = $this->sideupService->testConnection();

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error('SideUp connection test failed', ['error' => $e->getMessage()]);
            
            return response()->json([
                'success' => false,
                'message' => 'Connection test failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get available couriers from SideUp
     * Fetches couriers by doing a sample international price calculation
     */
    public function getAvailableCouriers(): JsonResponse
    {
        try {
            // Do a sample price calculation to get available couriers
            // Using Egypt as destination as it has good coverage
            $sampleData = [
                'weight' => 1,
                'country_code' => 'EG',
                'state_name' => null,
                'city_name' => 'Cairo',
                'postal_code' => null,
            ];

            $result = $this->sideupService->calculateInternationalPrice($sampleData);
            
            Log::info('SideUp available couriers response', ['result' => $result]);

            if ($result['success']) {
                $apiResponse = $result['data'] ?? [];
                $prices = $apiResponse['data'] ?? $apiResponse ?? [];
                
                // Extract unique couriers from the response
                $couriers = [];
                $seenCouriers = [];
                
                if (is_array($prices)) {
                    foreach ($prices as $price) {
                        $courierName = $price['courier'] ?? $price['courier_name'] ?? $price['name'] ?? null;
                        if ($courierName && !in_array(strtolower($courierName), $seenCouriers)) {
                            $seenCouriers[] = strtolower($courierName);
                            $couriers[] = [
                                'id' => strtolower(str_replace(' ', '-', $courierName)),
                                'name' => $courierName,
                                'service_type' => $price['service_type'] ?? null,
                                'logo' => $price['logo'] ?? null,
                            ];
                        }
                    }
                }

                return response()->json([
                    'success' => true,
                    'couriers' => $couriers,
                    'count' => count($couriers)
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch couriers from SideUp',
                'couriers' => []
            ], 500);

        } catch (\Exception $e) {
            Log::error('Failed to get available couriers', ['error' => $e->getMessage()]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to get available couriers: ' . $e->getMessage(),
                'couriers' => []
            ], 500);
        }
    }

    /**
     * Create a SideUp shipment for an order (Domestic)
     */
    public function createDomesticShipment(Request $request, int $orderId): JsonResponse
    {
        $request->validate([
            'zone_id' => 'required|integer',
            'city_id' => 'required|integer',
            'area_id' => 'required|integer',
            'courier_id' => 'nullable|integer',
            'pickup_location' => 'nullable|integer',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $user = Auth::user();
            $storeId = getCurrentStoreId($user);

            $order = Order::where('store_id', $storeId)
                ->where('id', $orderId)
                ->firstOrFail();

            // Check if order can be synced
            if ($order->isSyncedWithSideup()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order is already synced with SideUp',
                    'sideup_shipment_code' => $order->sideup_shipment_code
                ], 400);
            }

            if (!$order->isPaymentCompleted()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order payment must be completed before creating shipment'
                ], 400);
            }

            // Prepare order data for SideUp
            $sideupData = [
                'receiver_name' => $order->customer_full_name,
                'receiver_phone' => $order->customer_phone,
                'receiver_address' => $order->shipping_address,
                'drop' => [
                    'zone' => $request->zone_id,
                    'city' => $request->city_id,
                    'area' => $request->area_id,
                ],
                'item_cost' => $order->payment_method === 'cod' ? $order->total_amount : 0,
                'description' => 'Order #' . $order->order_number,
                'notes' => $request->notes ?? $order->notes,
                'courier_id' => $request->courier_id,
                'pickup_location' => $request->pickup_location,
            ];

            $result = $this->sideupService->createDomesticOrder($sideupData);

            if ($result['success']) {
                $responseData = $result['data']['data'] ?? $result['data'] ?? [];
                
                // Update order with SideUp data
                $order->update([
                    'sideup_order_id' => $responseData['id'] ?? null,
                    'sideup_shipment_code' => $responseData['shipment_code'] ?? null,
                    'sideup_tracking_code' => $responseData['tracking_code'] ?? $responseData['shipment_code'] ?? null,
                    'sideup_status' => $responseData['status'] ?? 'to_be_assigned',
                    'sideup_courier' => $responseData['courier']['name'] ?? null,
                    'is_international_shipping' => false,
                    'sideup_synced_at' => now(),
                    'status' => 'processing',
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Shipment created successfully',
                    'data' => [
                        'order_id' => $order->id,
                        'sideup_order_id' => $order->sideup_order_id,
                        'shipment_code' => $order->sideup_shipment_code,
                        'tracking_code' => $order->sideup_tracking_code,
                        'status' => $order->sideup_status,
                    ]
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to create shipment',
                'error' => $result['error'] ?? 'Unknown error'
            ], 400);

        } catch (\Exception $e) {
            Log::error('SideUp domestic shipment creation failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create shipment: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create a SideUp shipment for an order (International)
     */
    public function createInternationalShipment(Request $request, int $orderId): JsonResponse
    {
        $request->validate([
            'country_code' => 'required|string|max:3',
            'state_name' => 'nullable|string|max:255',
            'city_name' => 'required|string|max:255',
            'postal_code' => 'nullable|string|max:20',
            'courier' => 'required|string|max:50',
            'service_type' => 'required|string|max:50',
            'weight' => 'nullable|numeric|min:0.1',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $user = Auth::user();
            $storeId = getCurrentStoreId($user);

            $order = Order::where('store_id', $storeId)
                ->where('id', $orderId)
                ->firstOrFail();

            // Check if order can be synced
            if ($order->isSyncedWithSideup()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order is already synced with SideUp',
                    'sideup_shipment_code' => $order->sideup_shipment_code
                ], 400);
            }

            if (!$order->isPaymentCompleted()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order payment must be completed before creating shipment'
                ], 400);
            }

            // Prepare order data for SideUp
            $sideupData = [
                'name' => $order->customer_full_name,
                'phone' => $order->customer_phone,
                'address' => $order->shipping_address,
                'country_code' => $request->country_code,
                'state_name' => $request->state_name,
                'city_name' => $request->city_name,
                'postal_code' => $request->postal_code ?? $order->shipping_postal_code,
                'courier' => $request->courier,
                'service_type' => $request->service_type,
                'item_description' => $this->getOrderItemsDescription($order),
                'item_cost' => $order->payment_method === 'cod' ? $order->total_amount : 0,
                'notes' => $request->notes ?? $order->notes,
                'weight' => $request->weight ?? 1,
            ];

            $result = $this->sideupService->createInternationalOrder($sideupData);

            if ($result['success']) {
                $responseData = $result['data']['data'] ?? $result['data'] ?? [];
                
                // Update order with SideUp data
                $order->update([
                    'sideup_order_id' => $responseData['order_id'] ?? $responseData['id'] ?? null,
                    'sideup_shipment_code' => $responseData['shipment_code'] ?? null,
                    'sideup_tracking_code' => $responseData['tracking_code'] ?? $responseData['shipment_code'] ?? null,
                    'sideup_status' => $responseData['status'] ?? 'to_be_assigned',
                    'sideup_courier' => $request->courier,
                    'is_international_shipping' => true,
                    'sideup_synced_at' => now(),
                    'status' => 'processing',
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'International shipment created successfully',
                    'data' => [
                        'order_id' => $order->id,
                        'sideup_order_id' => $order->sideup_order_id,
                        'shipment_code' => $order->sideup_shipment_code,
                        'tracking_code' => $order->sideup_tracking_code,
                        'status' => $order->sideup_status,
                    ]
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to create international shipment',
                'error' => $result['error'] ?? 'Unknown error'
            ], 400);

        } catch (\Exception $e) {
            Log::error('SideUp international shipment creation failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create shipment: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cancel a SideUp shipment
     */
    public function cancelShipment(int $orderId): JsonResponse
    {
        try {
            $user = Auth::user();
            $storeId = getCurrentStoreId($user);

            $order = Order::where('store_id', $storeId)
                ->where('id', $orderId)
                ->firstOrFail();

            if (!$order->isSyncedWithSideup()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order is not synced with SideUp'
                ], 400);
            }

            if (!$order->canCancelSideupOrder()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Shipment cannot be cancelled. Status must be "to be assigned" or "to be picked up"'
                ], 400);
            }

            $result = $this->sideupService->cancelOrder($order->sideup_order_id);

            if ($result['success']) {
                $order->update([
                    'sideup_status' => 'cancelled',
                    'status' => 'cancelled',
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Shipment cancelled successfully'
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel shipment',
                'error' => $result['error'] ?? 'Unknown error'
            ], 400);

        } catch (\Exception $e) {
            Log::error('SideUp shipment cancellation failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel shipment: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get shipment status from SideUp
     */
    public function getShipmentStatus(int $orderId): JsonResponse
    {
        try {
            $user = Auth::user();
            $storeId = getCurrentStoreId($user);

            $order = Order::where('store_id', $storeId)
                ->where('id', $orderId)
                ->firstOrFail();

            if (!$order->isSyncedWithSideup()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order is not synced with SideUp'
                ], 400);
            }

            // Get latest status from SideUp
            $result = $this->sideupService->getOrderByShipmentCode($order->sideup_shipment_code);

            if ($result['success']) {
                $sideupOrder = $result['data'];
                
                // Update local status if changed
                if ($order->sideup_status !== $sideupOrder['status']) {
                    $order->update([
                        'sideup_status' => $sideupOrder['status'],
                    ]);

                    // Update order status based on SideUp status
                    $this->updateOrderStatusFromSideup($order, $sideupOrder['status']);
                }

                return response()->json([
                    'success' => true,
                    'data' => [
                        'order_id' => $order->id,
                        'shipment_code' => $order->sideup_shipment_code,
                        'tracking_code' => $order->sideup_tracking_code,
                        'status' => $order->sideup_status,
                        'status_label' => $order->sideup_status_label,
                        'courier' => $order->sideup_courier,
                        'sideup_data' => $sideupOrder,
                    ]
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'order_id' => $order->id,
                    'shipment_code' => $order->sideup_shipment_code,
                    'tracking_code' => $order->sideup_tracking_code,
                    'status' => $order->sideup_status,
                    'status_label' => $order->sideup_status_label,
                    'courier' => $order->sideup_courier,
                    'message' => 'Using cached status'
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get SideUp shipment status', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get shipment status: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get AWB (Airway Bill) for printing
     */
    public function getAwb(int $orderId): JsonResponse
    {
        try {
            $user = Auth::user();
            $storeId = getCurrentStoreId($user);

            $order = Order::where('store_id', $storeId)
                ->where('id', $orderId)
                ->firstOrFail();

            if (!$order->isSyncedWithSideup()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order is not synced with SideUp'
                ], 400);
            }

            $result = $this->sideupService->getOrderAwb($order->sideup_order_id);

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'html' => $result['data'] ?? '',
                        'order_id' => $order->id,
                        'shipment_code' => $order->sideup_shipment_code,
                    ]
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to get AWB',
                'error' => $result['error'] ?? 'Unknown error'
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get AWB: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sync multiple orders to SideUp (bulk operation)
     */
    public function bulkSync(Request $request): JsonResponse
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer',
            'shipping_config' => 'required|array',
        ]);

        try {
            $user = Auth::user();
            $storeId = getCurrentStoreId($user);

            $orders = Order::where('store_id', $storeId)
                ->whereIn('id', $request->order_ids)
                ->get();

            $results = [
                'success' => [],
                'failed' => [],
            ];

            foreach ($orders as $order) {
                if ($order->isSyncedWithSideup()) {
                    $results['failed'][] = [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'error' => 'Already synced with SideUp'
                    ];
                    continue;
                }

                if (!$order->isPaymentCompleted()) {
                    $results['failed'][] = [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'error' => 'Payment not completed'
                    ];
                    continue;
                }

                // This is a simplified version - in production, you'd need proper shipping config per order
                $results['success'][] = [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'message' => 'Ready for sync'
                ];
            }

            return response()->json([
                'success' => true,
                'message' => 'Bulk sync processed',
                'data' => $results
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Bulk sync failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get merchant pickup locations
     */
    public function getPickupLocations(): JsonResponse
    {
        try {
            $locations = $this->sideupService->getPickupLocations();

            return response()->json([
                'success' => true,
                'data' => $locations
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get pickup locations: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get SideUp orders list
     */
    public function listSideupOrders(Request $request): JsonResponse
    {
        try {
            $filters = $request->only([
                'per_page', 'page', 'keyword', 'shipment_status',
                'from_date', 'to_date', 'courier_id', 'zone_id'
            ]);

            $result = $this->sideupService->listOrders($filters);

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to list orders: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Helper: Get order items description
     */
    protected function getOrderItemsDescription(Order $order): string
    {
        $items = $order->items;
        if ($items->isEmpty()) {
            return 'Order #' . $order->order_number;
        }

        $descriptions = $items->map(function ($item) {
            return $item->product_name . ' x' . $item->quantity;
        });

        return $descriptions->implode(', ');
    }

    /**
     * Helper: Update order status based on SideUp status
     */
    protected function updateOrderStatusFromSideup(Order $order, string $sideupStatus): void
    {
        $statusMapping = [
            'to_be_assigned' => 'processing',
            'to_be_picked' => 'processing',
            'picked_up' => 'shipped',
            'in_transit' => 'shipped',
            'out_for_delivery' => 'shipped',
            'delivered' => 'delivered',
            'returned' => 'returned',
            'cancelled' => 'cancelled',
        ];

        if (isset($statusMapping[$sideupStatus])) {
            $newStatus = $statusMapping[$sideupStatus];
            
            if ($order->status !== $newStatus) {
                $order->update(['status' => $newStatus]);

                // Update timestamps
                if ($newStatus === 'shipped' && !$order->shipped_at) {
                    $order->update(['shipped_at' => now()]);
                } elseif ($newStatus === 'delivered' && !$order->delivered_at) {
                    $order->update(['delivered_at' => now()]);
                }
            }
        }
    }
}
