<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SideupService;
use Illuminate\Http\Request;

class SideupPricingController extends Controller
{
    protected $sideupService;

    public function __construct(SideupService $sideupService)
    {
        $this->sideupService = $sideupService;
    }

    /**
     * Calculate international shipping price
     */
    public function calculateInternationalPrice(Request $request)
    {
        $request->validate([
            'weight' => 'required|numeric|min:0.1',
            'country_code' => 'required|string|max:3',
            'state_name' => 'nullable|string',
            'city_name' => 'required|string',
            'postal_code' => 'nullable|string',
        ]);

        try {
            $result = $this->sideupService->calculateInternationalPrice([
                'weight' => $request->weight,
                'country_code' => $request->country_code,
                'state_name' => $request->state_name,
                'city_name' => $request->city_name,
                'postal_code' => $request->postal_code,
            ]);

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'prices' => $result['data']['data'] ?? $result['data'] ?? []
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Failed to calculate price',
                'prices' => []
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'prices' => []
            ], 500);
        }
    }

    /**
     * Calculate domestic shipping price
     */
    public function calculateDomesticPrice(Request $request)
    {
        $request->validate([
            'from_zone' => 'nullable|integer',
            'to_zone' => 'nullable|integer',
            'drop_area_id' => 'nullable|integer',
            'weight' => 'required|numeric|min:0.1',
            'cod' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|in:PREPAID,COD',
            'include_blocked_couriers' => 'nullable|boolean',
        ]);

        try {
            $result = $this->sideupService->calculateDomesticPrice([
                'from_zone' => $request->from_zone,
                'to_zone' => $request->to_zone,
                'drop_area_id' => $request->drop_area_id,
                'weight' => $request->weight,
                'cod' => $request->cod ?? 0,
                'payment_method' => $request->payment_method ?? 'PREPAID',
                'include_blocked_couriers' => $request->include_blocked_couriers ?? 1,
            ]);

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'prices' => $result['data']['data'] ?? $result['data'] ?? []
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Failed to calculate price',
                'prices' => []
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'prices' => []
            ], 500);
        }
    }
}
