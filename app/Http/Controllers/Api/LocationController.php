<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\State;
use App\Models\City;
use App\Services\SideupService;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    protected $sideupService;

    public function __construct(SideupService $sideupService)
    {
        $this->sideupService = $sideupService;
    }

    public function getCountries()
    {
        // Filter out countries blocked for shipping by superadmin
        $countries = Country::active()
            ->where('blocked_for_shipping', false)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'countries' => $countries
        ]);
    }

    public function getStatesByCountry($countryIdOrCode)
    {
        // Accept either numeric country id or country code (e.g. EG, SA)
        $countryId = is_numeric($countryIdOrCode)
            ? (int) $countryIdOrCode
            : Country::where('code', $countryIdOrCode)->value('id');

        if (!$countryId) {
            return response()->json(['states' => []]);
        }

        $states = State::where('country_id', $countryId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'states' => $states
        ]);
    }

    public function getCitiesByState($stateIdOrCode)
    {
        // Accept either numeric state id or state code
        $stateId = is_numeric($stateIdOrCode)
            ? (int) $stateIdOrCode
            : State::where('code', $stateIdOrCode)->value('id');

        if (!$stateId) {
            return response()->json(['cities' => []]);
        }

        $cities = City::where('state_id', $stateId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'cities' => $cities
        ]);
    }

    /**
     * Get international states from Sideup API
     */
    public function getInternationalStates(Request $request, $countryCode)
    {
        try {
            $states = $this->sideupService->getInternationalStates($countryCode);

            // Filter states based on store's allowed shipping states
            $storeId = $request->get('store_id');
            if ($storeId) {
                $store = \App\Models\Store::find($storeId);
                if ($store && $store->allowed_shipping_states && !empty($store->allowed_shipping_states)) {
                    $allowedStateIds = array_keys($store->allowed_shipping_states);
                    $states = array_filter($states, function ($state) use ($allowedStateIds) {
                        $stateId = $state['id'] ?? $state['Code'] ?? null;
                        return $stateId && in_array($stateId, $allowedStateIds);
                    });
                }
            }

            return response()->json([
                'success' => true,
                'states' => array_values($states)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'states' => []
            ], 500);
        }
    }

    /**
     * Get international cities from Sideup API
     */
    public function getInternationalCities(Request $request, $stateName, $countryCode)
    {
        try {
            // Handle "null" string as actual null
            $stateParam = $stateName === 'null' || $stateName === '' ? null : $stateName;

            $cities = $this->sideupService->getInternationalCities($stateParam, $countryCode);


            return response()->json([
                'success' => true,
                'cities' => array_values($cities)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'cities' => []
            ], 500);
        }
    }

    /**
     * Get domestic cities (Egypt) from Sideup API
     */
    public function getDomesticCities()
    {
        try {
            $cities = $this->sideupService->getDomesticCities();

            return response()->json([
                'success' => true,
                'cities' => $cities
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'cities' => []
            ], 500);
        }
    }

    /**
     * Get domestic zones from Sideup API
     */
    public function getDomesticZones()
    {
        try {
            $zones = $this->sideupService->getDomesticZones();

            return response()->json([
                'success' => true,
                'zones' => $zones
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'zones' => []
            ], 500);
        }
    }

    /**
     * Get domestic areas by zone ID from Sideup API
     */
    public function getDomesticAreas($zoneId)
    {
        try {
            $areas = $this->sideupService->getDomesticAreas((int)$zoneId);

            return response()->json([
                'success' => true,
                'areas' => $areas
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'areas' => []
            ], 500);
        }
    }

    /**
     * Get available couriers for an area
     */
    public function getAvailableCouriers($areaId)
    {
        try {
            $couriers = $this->sideupService->getAvailableCouriers((int)$areaId);

            return response()->json([
                'success' => true,
                'couriers' => $couriers
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'couriers' => []
            ], 500);
        }
    }

    /**
     * Get countries available for international shipping from Sideup API
     */
    public function getSideupCountries()
    {
        try {
            $countries = $this->sideupService->getCountries();

            return response()->json([
                'success' => true,
                'countries' => $countries
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'countries' => []
            ], 500);
        }
    }
}
