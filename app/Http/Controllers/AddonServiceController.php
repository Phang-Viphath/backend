<?php

namespace App\Http\Controllers;

use App\Models\AddonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AddonServiceController extends Controller
{
    /**
     * Public: List active Add-on Services for Client BookingPage.
     */
    public function publicIndex(): JsonResponse
    {
        AddonService::ensureDefaults();

        $addons = AddonService::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['addons' => $addons]);
    }

    /**
     * Admin: List all Add-on Services.
     */
    public function index(): JsonResponse
    {
        AddonService::ensureDefaults();

        $addons = AddonService::orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['addons' => $addons]);
    }

    /**
     * Admin: Create a new Add-on Service.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slug'       => ['nullable', 'string', 'max:60'],
            'name_en'    => ['required', 'string', 'max:150'],
            'name_km'    => ['nullable', 'string', 'max:150'],
            'desc_en'    => ['nullable', 'string', 'max:255'],
            'desc_km'    => ['nullable', 'string', 'max:255'],
            'price'      => ['required', 'numeric', 'min:0'],
            'per_night'  => ['nullable', 'boolean'],
            'icon'       => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active'  => ['nullable', 'boolean'],
        ]);

        $addon = AddonService::create([
            'slug'       => !empty($validated['slug']) ? $validated['slug'] : Str::slug($validated['name_en']),
            'name_en'    => $validated['name_en'],
            'name_km'    => $validated['name_km'] ?? null,
            'desc_en'    => $validated['desc_en'] ?? null,
            'desc_km'    => $validated['desc_km'] ?? null,
            'price'      => (float) $validated['price'],
            'per_night'  => (bool) ($validated['per_night'] ?? false),
            'icon'       => !empty($validated['icon']) ? $validated['icon'] : 'room_service',
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active'  => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json([
            'message' => 'Add-on service created successfully.',
            'addon'   => $addon,
        ], 201);
    }

    /**
     * Admin: Update an existing Add-on Service.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $addon = AddonService::findOrFail($id);
        $validated = $request->validate([
            'slug'       => ['nullable', 'string', 'max:60'],
            'name_en'    => ['required', 'string', 'max:150'],
            'name_km'    => ['nullable', 'string', 'max:150'],
            'desc_en'    => ['nullable', 'string', 'max:255'],
            'desc_km'    => ['nullable', 'string', 'max:255'],
            'price'      => ['required', 'numeric', 'min:0'],
            'per_night'  => ['nullable', 'boolean'],
            'icon'       => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active'  => ['nullable', 'boolean'],
        ]);

        $addon->update([
            'slug'       => !empty($validated['slug']) ? $validated['slug'] : $addon->slug,
            'name_en'    => $validated['name_en'],
            'name_km'    => $validated['name_km'] ?? null,
            'desc_en'    => $validated['desc_en'] ?? null,
            'desc_km'    => $validated['desc_km'] ?? null,
            'price'      => (float) $validated['price'],
            'per_night'  => (bool) ($validated['per_night'] ?? $addon->per_night),
            'icon'       => !empty($validated['icon']) ? $validated['icon'] : $addon->icon,
            'sort_order' => (int) ($validated['sort_order'] ?? $addon->sort_order),
            'is_active'  => (bool) ($validated['is_active'] ?? $addon->is_active),
        ]);

        return response()->json([
            'message' => 'Add-on service updated successfully.',
            'addon'   => $addon,
        ]);
    }

    /**
     * Admin: Delete an Add-on Service.
     */
    public function destroy(int $id): JsonResponse
    {
        $addon = AddonService::findOrFail($id);
        $addon->delete();

        return response()->json(['message' => 'Add-on service deleted successfully.']);
    }
}
