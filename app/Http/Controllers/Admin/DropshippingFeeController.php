<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DropshippingFee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class DropshippingFeeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $fees = DropshippingFee::with('creator')
            ->latest()
            ->get()
            ->map(function ($fee) {
                return [
                    'id' => $fee->id,
                    'name' => $fee->name,
                    'is_active' => $fee->is_active,
                    'description' => $fee->description,
                    'created_by' => $fee->creator ? $fee->creator->name : null,
                    'created_at' => $fee->created_at->format('Y-m-d H:i:s'),
                ];
            });

        return Inertia::render('dropshipping-fees/index', [
            'fees' => $fees,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $fee = DropshippingFee::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => Auth::id(),
        ]);

        return redirect()->back()->with('success', __('Dropshipping fee created successfully.'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, DropshippingFee $dropshippingFee)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $dropshippingFee->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()->back()->with('success', __('Dropshipping fee updated successfully.'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DropshippingFee $dropshippingFee)
    {
        // Check if fee is being used
        if ($dropshippingFee->dropshippingStoreProducts()->count() > 0) {
            return redirect()->back()->with('error', __('Cannot delete fee that is being used by products.'));
        }

        $dropshippingFee->delete();

        return redirect()->back()->with('success', __('Dropshipping fee deleted successfully.'));
    }
}
