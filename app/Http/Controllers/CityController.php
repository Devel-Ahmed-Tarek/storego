<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\State;
use App\Models\Country;
use App\Services\SideupService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CityController extends Controller
{
    protected $sideupService;

    public function __construct(SideupService $sideupService)
    {
        $this->sideupService = $sideupService;
    }

    public function index(Request $request)
    {
        // Get cities from Sideup API if state and country are selected
        $sideupCities = [];
        if ($request->filled('state_id')) {
            $state = State::with('country')->find($request->state_id);
            if ($state && $state->country && !$state->country->blocked_for_shipping) {
                try {
                    $sideupResult = $this->sideupService->getInternationalCities($state->name, $state->country->code);
                    if ($sideupResult && !empty($sideupResult)) {
                        $sideupCities = $sideupResult;
                    }
                } catch (\Exception $e) {
                    // Sideup API not available or error
                }
            }
        }
        
        // Get local cities from database
        $query = City::with(['state.country']);
        
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }
        
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status == '1');
        }
        
        if ($request->filled('state_id')) {
            $query->where('state_id', $request->state_id);
        }
        
        $cities = $query->orderBy('name')->paginate($request->get('per_page', 10));
        $countries = Country::where('status', true)
            ->where('blocked_for_shipping', false)
            ->orderBy('name')
            ->get();
        
        return Inertia::render('cities/index', [
            'cities' => $cities,
            'countries' => $countries,
            'sideupCities' => $sideupCities,
            'filters' => $request->only(['search', 'status', 'per_page', 'state_id'])
        ]);
    }

    public function create()
    {
        $countries = Country::active()->orderBy('name')->get();
        
        return Inertia::render('cities/create', [
            'countries' => $countries
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'state_id' => 'required|exists:states,id',
            'name' => 'required|string|max:255',
            'status' => 'boolean'
        ]);

        City::create($request->all());

        return redirect()->route('cities.index')->with('success', 'City created successfully.');
    }

    public function show(City $city)
    {
        $city->load(['state.country']);

        return Inertia::render('cities/show', [
            'city' => $city
        ]);
    }

    public function edit(City $city)
    {
        $countries = Country::active()->orderBy('name')->get();
        $states = State::where('country_id', $city->state->country_id)->active()->orderBy('name')->get();
        
        return Inertia::render('cities/edit', [
            'city' => $city,
            'countries' => $countries,
            'states' => $states
        ]);
    }

    public function update(Request $request, City $city)
    {
        $request->validate([
            'state_id' => 'required|exists:states,id',
            'name' => 'required|string|max:255',
            'status' => 'boolean'
        ]);

        $city->update($request->all());

        return redirect()->route('cities.index')->with('success', 'City updated successfully.');
    }

    public function destroy(City $city)
    {
        $city->delete();

        return redirect()->route('cities.index')->with('success', 'City deleted successfully.');
    }
}