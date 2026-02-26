<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Services\SideupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class CountryController extends Controller
{
    protected $sideupService;

    public function __construct(SideupService $sideupService)
    {
        $this->sideupService = $sideupService;
    }

    public function index(Request $request)
    {
        // Get countries from Sideup API first
        $sideupCountries = [];
        try {
            $sideupResult = $this->sideupService->getCountries();
            Log::info('CountryController: Sideup countries result', [
                'count' => is_array($sideupResult) ? count($sideupResult) : 0,
                'is_array' => is_array($sideupResult),
                'first_item' => !empty($sideupResult) ? $sideupResult[0] : null,
            ]);

            if ($sideupResult && !empty($sideupResult) && is_array($sideupResult)) {
                $sideupCountries = $sideupResult;
            }
        } catch (\Exception $e) {
            Log::error('Sideup countries fetch error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }

        // If we have countries from Sideup, use them as primary source
        if (!empty($sideupCountries)) {
            // Convert Sideup countries to collection format
            $countriesCollection = collect($sideupCountries)->map(function ($country) {
                // Handle different response formats from Sideup API
                // Sideup API uses: country_code, country_name (check these first)
                $countryCode = strtoupper(
                    $country['country_code'] ??
                        $country['CountryCode'] ??
                        $country['code'] ??
                        $country['Code'] ??
                        $country['iso_code'] ??
                        $country['iso'] ??
                        ''
                );

                $countryName =
                    $country['country_name'] ??
                    $country['CountryName'] ??
                    $country['name'] ??
                    $country['Name'] ??
                    $country['title'] ??
                    $country['Title'] ??
                    $countryCode;

                Log::debug('Processing Sideup country', [
                    'raw_country' => $country,
                    'extracted_code' => $countryCode,
                    'extracted_name' => $countryName,
                ]);

                // Check if country exists in local database
                $localCountry = null;
                if (!empty($countryCode)) {
                    $localCountry = Country::where('code', $countryCode)->first();
                }

                return (object) [
                    'id' => $localCountry ? $localCountry->id : null,
                    'name' => $countryName,
                    'code' => $countryCode,
                    'status' => $localCountry ? $localCountry->status : true,
                    'blocked_for_shipping' => $localCountry ? $localCountry->blocked_for_shipping : false,
                    'states_count' => $localCountry ? $localCountry->states()->count() : 0,
                    'is_supported_by_sideup' => true,
                    'is_from_sideup' => true,
                    'created_at' => $localCountry ? $localCountry->created_at : now(),
                ];
            });

            // Apply search filter
            if ($request->filled('search')) {
                $searchTerm = $request->search;
                $countriesCollection = $countriesCollection->filter(function ($country) use ($searchTerm) {
                    return stripos($country->name, $searchTerm) !== false
                        || stripos($country->code, $searchTerm) !== false;
                });
            }

            // Apply status filter
            if ($request->filled('status') && $request->status !== 'all') {
                $statusValue = $request->status == '1';
                $countriesCollection = $countriesCollection->filter(function ($country) use ($statusValue) {
                    return $country->status == $statusValue;
                });
            }

            // Filter out blocked countries
            $countriesCollection = $countriesCollection->filter(function ($country) {
                return !$country->blocked_for_shipping;
            });

            // Sort by name
            $countriesCollection = $countriesCollection->sortBy('name')->values();

            // Paginate manually
            $perPage = $request->get('per_page', 10);
            $currentPage = $request->get('page', 1);
            $total = $countriesCollection->count();
            $items = $countriesCollection->forPage($currentPage, $perPage)->values();

            // Create paginator-like structure
            $countries = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            return Inertia::render('countries/index', [
                'countries' => $countries,
                'sideupCountries' => $sideupCountries,
                'filters' => $request->only(['search', 'status', 'per_page']),
                'source' => 'sideup'
            ]);
        }

        // Fallback to local countries if Sideup is not available
        $query = Country::withCount('states')
            ->where('blocked_for_shipping', false);

        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%')
                ->orWhere('code', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status == '1');
        }

        $countries = $query->orderBy('name')->paginate($request->get('per_page', 10));

        return Inertia::render('countries/index', [
            'countries' => $countries,
            'sideupCountries' => [],
            'filters' => $request->only(['search', 'status', 'per_page']),
            'source' => 'local'
        ]);
    }

    public function create()
    {
        return Inertia::render('countries/create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:3|unique:countries',
            'status' => 'boolean'
        ]);

        Country::create($request->all());

        return redirect()->route('countries.index')->with('success', 'Country created successfully.');
    }

    public function show(Country $country)
    {
        $country->load(['states' => function ($query) {
            $query->withCount('cities');
        }]);

        return Inertia::render('countries/show', [
            'country' => $country
        ]);
    }

    public function edit(Country $country)
    {
        return Inertia::render('countries/edit', [
            'country' => $country
        ]);
    }

    public function update(Request $request, Country $country)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:3|unique:countries,code,' . $country->id,
            'status' => 'boolean',
            'blocked_for_shipping' => 'boolean'
        ]);

        $country->update($request->all());

        return redirect()->route('countries.index')->with('success', 'Country updated successfully.');
    }

    public function destroy(Country $country)
    {
        $country->delete();

        return redirect()->route('countries.index')->with('success', 'Country deleted successfully.');
    }
}
