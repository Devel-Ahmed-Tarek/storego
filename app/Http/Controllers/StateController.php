<?php

namespace App\Http\Controllers;

use App\Models\State;
use App\Models\Country;
use App\Services\SideupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class StateController extends Controller
{
    protected $sideupService;

    public function __construct(SideupService $sideupService)
    {
        $this->sideupService = $sideupService;
    }

    public function index(Request $request)
    {
        // Get states from Sideup API only if a country is selected
        $sideupStates = [];
        $selectedCountry = null;

        if ($request->filled('country_id')) {
            $selectedCountry = Country::find($request->country_id);
        } elseif ($request->filled('country_code')) {
            $selectedCountry = Country::where('code', strtoupper($request->country_code))->first();
        }

        // Determine country code to use
        $countryCode = null;
        if ($selectedCountry) {
            $countryCode = $selectedCountry->code;
        } elseif ($request->filled('country_code')) {
            $countryCode = strtoupper($request->country_code);
        } elseif ($request->filled('country_id')) {
            $country = Country::find($request->country_id);
            if ($country) {
                $countryCode = $country->code;
                $selectedCountry = $country;
            }
        }

        // Get states from Sideup API if we have a country code
        if ($countryCode) {
            // Check if country is blocked (only if found in DB)
            $isBlocked = $selectedCountry && isset($selectedCountry->blocked_for_shipping) && $selectedCountry->blocked_for_shipping;

            if (!$isBlocked) {
                try {
                    $sideupResult = $this->sideupService->getInternationalStates($countryCode);
                    Log::info('StateController: Sideup states result', [
                        'country_code' => $countryCode,
                        'count' => is_array($sideupResult) ? count($sideupResult) : 0,
                        'is_array' => is_array($sideupResult),
                        'first_item' => !empty($sideupResult) ? $sideupResult[0] : null,
                    ]);

                    if ($sideupResult && !empty($sideupResult) && is_array($sideupResult)) {
                        $sideupStates = $sideupResult;

                        // Create virtual country object if not found in DB
                        if (!$selectedCountry) {
                            // Try to get country name from Sideup countries list
                            try {
                                $sideupCountries = $this->sideupService->getCountries();
                                $sideupCountry = collect($sideupCountries)->first(function ($c) use ($countryCode) {
                                    return strtoupper($c['country_code'] ?? $c['code'] ?? '') === $countryCode;
                                });

                                $selectedCountry = (object) [
                                    'id' => null,
                                    'code' => $countryCode,
                                    'name' => $sideupCountry['country_name'] ?? $sideupCountry['name'] ?? $countryCode,
                                    'blocked_for_shipping' => false,
                                ];
                            } catch (\Exception $e) {
                                $selectedCountry = (object) [
                                    'id' => null,
                                    'code' => $countryCode,
                                    'name' => $countryCode,
                                    'blocked_for_shipping' => false,
                                ];
                            }
                        }
                    }
                } catch (\Exception $e) {
                    Log::error('Sideup states fetch error: ' . $e->getMessage());
                }
            }
        }

        // If we have states from Sideup, use them as primary source
        Log::info('StateController: Checking sideup states', [
            'has_sideup_states' => !empty($sideupStates),
            'sideup_states_count' => is_array($sideupStates) ? count($sideupStates) : 0,
            'selected_country' => $selectedCountry ? ($selectedCountry->code ?? null) : null,
            'country_code' => $countryCode,
            'request_country_code' => $request->filled('country_code') ? $request->country_code : null,
            'request_country_id' => $request->filled('country_id') ? $request->country_id : null,
        ]);

        // If country_code is provided but no states from Sideup, still show empty list with country filter
        // This ensures that when user filters by country, they see the filtered view even if no states exist
        if ($request->filled('country_code') || $request->filled('country_id')) {
            // If we tried to get states from Sideup but got empty array, still show empty filtered view
            if (empty($sideupStates) && $countryCode) {
                // Create virtual country if not exists
                if (!$selectedCountry) {
                    try {
                        $sideupCountries = $this->sideupService->getCountries();
                        $sideupCountry = collect($sideupCountries)->first(function ($c) use ($countryCode) {
                            return strtoupper($c['country_code'] ?? $c['code'] ?? '') === $countryCode;
                        });

                        $selectedCountry = (object) [
                            'id' => null,
                            'code' => $countryCode,
                            'name' => $sideupCountry['country_name'] ?? $sideupCountry['name'] ?? $countryCode,
                            'blocked_for_shipping' => false,
                        ];
                    } catch (\Exception $e) {
                        $selectedCountry = (object) [
                            'id' => null,
                            'code' => $countryCode,
                            'name' => $countryCode,
                            'blocked_for_shipping' => false,
                        ];
                    }
                }

                // Return empty states list with country filter applied
                $statesCollection = collect([]);

                // Paginate manually
                $perPage = $request->get('per_page', 10);
                $currentPage = $request->get('page', 1);
                $total = 0;
                $items = collect([]);

                $states = new \Illuminate\Pagination\LengthAwarePaginator(
                    $items,
                    $total,
                    $perPage,
                    $currentPage,
                    ['path' => $request->url(), 'query' => $request->query()]
                );

                $countries = Country::where('status', true)
                    ->where('blocked_for_shipping', false)
                    ->orderBy('name')
                    ->get();

                return Inertia::render('states/index', [
                    'states' => $states,
                    'countries' => $countries,
                    'sideupStates' => [],
                    'filters' => $request->only(['search', 'status', 'per_page', 'country_id', 'country_code']),
                    'source' => 'sideup',
                    'selectedCountry' => $selectedCountry,
                ]);
            }
        }

        if (!empty($sideupStates)) {
            // Convert Sideup states to collection format
            $statesCollection = collect($sideupStates)->map(function ($state) use ($selectedCountry) {
                // Handle different response formats from Sideup API
                $stateName =
                    $state['name'] ??
                    $state['Name'] ??
                    $state['state_name'] ??
                    $state['StateName'] ??
                    $state['title'] ??
                    $state['Title'] ??
                    '';

                $stateCode =
                    $state['code'] ??
                    $state['Code'] ??
                    $state['state_code'] ??
                    $state['StateCode'] ??
                    '';

                // Check if state exists in local database
                $localState = null;

                if ($selectedCountry && $selectedCountry->id && !empty($stateName)) {
                    $localState = State::where('country_id', $selectedCountry->id)
                        ->where('name', $stateName)
                        ->first();
                }

                return (object) [
                    'id' => $localState ? $localState->id : null,
                    'name' => $stateName,
                    'code' => $stateCode,
                    'country_id' => $selectedCountry ? $selectedCountry->id : null,
                    'country' => $selectedCountry ? (object) [
                        'id' => $selectedCountry->id,
                        'name' => $selectedCountry->name,
                        'code' => $selectedCountry->code,
                    ] : null,
                    'status' => $localState ? $localState->status : true,
                    'cities_count' => $localState ? $localState->cities()->count() : 0,
                    'is_supported_by_sideup' => true,
                    'is_from_sideup' => true,
                    'created_at' => $localState ? $localState->created_at : now(),
                ];
            });

            // Apply search filter
            if ($request->filled('search')) {
                $searchTerm = $request->search;
                $statesCollection = $statesCollection->filter(function ($state) use ($searchTerm) {
                    return stripos($state->name, $searchTerm) !== false
                        || stripos($state->code, $searchTerm) !== false
                        || ($state->country && stripos($state->country->name, $searchTerm) !== false);
                });
            }

            // Apply status filter
            if ($request->filled('status') && $request->status !== 'all') {
                $statusValue = $request->status == '1';
                $statesCollection = $statesCollection->filter(function ($state) use ($statusValue) {
                    return $state->status == $statusValue;
                });
            }


            // Sort by name
            $statesCollection = $statesCollection->sortBy('name')->values();

            // Paginate manually
            $perPage = $request->get('per_page', 10);
            $currentPage = $request->get('page', 1);
            $total = $statesCollection->count();
            $items = $statesCollection->forPage($currentPage, $perPage)->values();

            // Create paginator-like structure
            $states = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            // Get countries for filter dropdown
            $countries = Country::where('status', true)
                ->where('blocked_for_shipping', false)
                ->orderBy('name')
                ->get();

            return Inertia::render('states/index', [
                'states' => $states,
                'countries' => $countries,
                'sideupStates' => $sideupStates,
                'filters' => $request->only(['search', 'status', 'per_page', 'country_id']),
                'source' => 'sideup'
            ]);
        }

        // Fallback to local states if Sideup is not available
        // BUT: If country_code is provided, don't show local states - show empty list instead
        // This ensures that when filtering by Sideup country, we don't mix local and Sideup data
        if ($request->filled('country_code') && !$request->filled('country_id')) {
            // User is filtering by country_code (likely from Sideup), but no states found
            // Return empty list instead of local states
            $perPage = $request->get('per_page', 10);
            $currentPage = $request->get('page', 1);

            // Create virtual country object
            $virtualCountry = (object) [
                'id' => null,
                'code' => strtoupper($request->country_code),
                'name' => strtoupper($request->country_code),
                'blocked_for_shipping' => false,
            ];

            $emptyStates = new \Illuminate\Pagination\LengthAwarePaginator(
                collect([]),
                0,
                $perPage,
                $currentPage,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            $countries = Country::where('status', true)
                ->where('blocked_for_shipping', false)
                ->orderBy('name')
                ->get();

            return Inertia::render('states/index', [
                'states' => $emptyStates,
                'countries' => $countries,
                'sideupStates' => [],
                'filters' => $request->only(['search', 'status', 'per_page', 'country_id', 'country_code']),
                'source' => 'sideup',
                'selectedCountry' => $virtualCountry,
            ]);
        }

        $query = State::with('country')->withCount('cities');

        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status == '1');
        }

        if ($request->filled('country_id')) {
            $query->where('country_id', $request->country_id);
        }

        $states = $query->orderBy('name')->paginate($request->get('per_page', 10));
        $countries = Country::where('status', true)
            ->where('blocked_for_shipping', false)
            ->orderBy('name')
            ->get();

        return Inertia::render('states/index', [
            'states' => $states,
            'countries' => $countries,
            'sideupStates' => [],
            'filters' => $request->only(['search', 'status', 'per_page', 'country_id']),
            'source' => 'local'
        ]);
    }

    public function create()
    {
        $countries = Country::active()->orderBy('name')->get();

        return Inertia::render('states/create', [
            'countries' => $countries
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'country_id' => 'required|exists:countries,id',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:10',
            'status' => 'boolean'
        ]);

        State::create($request->all());

        return redirect()->route('states.index')->with('success', 'State created successfully.');
    }

    public function show(State $state)
    {
        $state->load(['country', 'cities']);

        return Inertia::render('states/show', [
            'state' => $state
        ]);
    }

    public function edit(State $state)
    {
        $countries = Country::active()->orderBy('name')->get();

        return Inertia::render('states/edit', [
            'state' => $state,
            'countries' => $countries
        ]);
    }

    public function update(Request $request, State $state)
    {
        $request->validate([
            'country_id' => 'required|exists:countries,id',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:10',
            'status' => 'boolean'
        ]);

        $state->update($request->all());

        return redirect()->route('states.index')->with('success', 'State updated successfully.');
    }

    public function destroy(State $state)
    {
        $state->delete();

        return redirect()->route('states.index')->with('success', 'State deleted successfully.');
    }

    /**
     * Get states by country for API
     */
    public function getByCountry($countryId)
    {
        $states = State::where('country_id', $countryId)
            ->where('status', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'states' => $states
        ]);
    }
}
