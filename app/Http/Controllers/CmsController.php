<?php

namespace App\Http\Controllers;

use App\Models\CmsAmenity;
use App\Models\CmsGallery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CmsController extends Controller
{
    public function index(): JsonResponse
    {
        CmsGallery::ensureDefaults();
        CmsAmenity::ensureDefaults();

        return response()->json([
            'galleries' => CmsGallery::orderBy('sort_order')->orderBy('id')->get(),
            'amenities' => CmsAmenity::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function storeGallery(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'title_km' => 'nullable|string|max:150',
            'alt' => 'nullable|string|max:255',
            'alt_km' => 'nullable|string|max:255',
            'src' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $gallery = CmsGallery::create([
            'title' => $validated['title'],
            'title_km' => $validated['title_km'] ?? null,
            'alt' => $validated['alt'] ?? null,
            'alt_km' => $validated['alt_km'] ?? null,
            'src' => $validated['src'] ?? '',
            'sort_order' => $validated['sort_order'] ?? ((CmsGallery::max('sort_order') ?? 0) + 1),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Gallery item created successfully',
            'gallery' => $gallery,
        ], 201);
    }

    public function updateGallery(Request $request, int $id): JsonResponse
    {
        $gallery = CmsGallery::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'title_km' => 'nullable|string|max:150',
            'alt' => 'nullable|string|max:255',
            'alt_km' => 'nullable|string|max:255',
            'src' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $gallery->update($validated);

        return response()->json([
            'message' => 'Gallery item updated successfully',
            'gallery' => $gallery->fresh(),
        ]);
    }

    public function destroyGallery(int $id): JsonResponse
    {
        $gallery = CmsGallery::findOrFail($id);
        $gallery->delete();

        return response()->json([
            'message' => 'Gallery item deleted successfully',
        ]);
    }

    public function storeAmenity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'icon' => 'nullable|string|max:60',
            'title' => 'required|string|max:150',
            'title_km' => 'nullable|string|max:150',
            'desc' => 'nullable|string|max:500',
            'desc_km' => 'nullable|string|max:500',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $amenity = CmsAmenity::create([
            'icon' => $validated['icon'] ?: 'star',
            'title' => $validated['title'],
            'title_km' => $validated['title_km'] ?? null,
            'desc' => $validated['desc'] ?? null,
            'desc_km' => $validated['desc_km'] ?? null,
            'sort_order' => $validated['sort_order'] ?? ((CmsAmenity::max('sort_order') ?? 0) + 1),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Amenity created successfully',
            'amenity' => $amenity,
        ], 201);
    }

    public function updateAmenity(Request $request, int $id): JsonResponse
    {
        $amenity = CmsAmenity::findOrFail($id);

        $validated = $request->validate([
            'icon' => 'nullable|string|max:60',
            'title' => 'required|string|max:150',
            'title_km' => 'nullable|string|max:150',
            'desc' => 'nullable|string|max:500',
            'desc_km' => 'nullable|string|max:500',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $amenity->update($validated);

        return response()->json([
            'message' => 'Amenity updated successfully',
            'amenity' => $amenity->fresh(),
        ]);
    }

    public function destroyAmenity(int $id): JsonResponse
    {
        $amenity = CmsAmenity::findOrFail($id);
        $amenity->delete();

        return response()->json([
            'message' => 'Amenity deleted successfully',
        ]);
    }
}
