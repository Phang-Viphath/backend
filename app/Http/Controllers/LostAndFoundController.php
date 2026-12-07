<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithList;
use App\Models\LostAndFound;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LostAndFoundController extends Controller
{
    use RespondsWithList;

    public function index(Request $request): JsonResponse
    {
        $query = LostAndFound::with(['room', 'foundByUser'])->latest();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }
        if ($request->filled('room_id')) {
            $query->where('room_id', $request->room_id);
        }
        if ($request->filled('category') && $request->category !== 'all') {
            $query->where('category', $request->category);
        }
        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($w) use ($q) {
                $w->where('item_name', 'like', "%{$q}%")
                  ->orWhere('location_stored', 'like', "%{$q}%")
                  ->orWhere('claimed_by_name', 'like', "%{$q}%")
                  ->orWhere('notes', 'like', "%{$q}%")
                  ->orWhereHas('room', function ($rq) use ($q) {
                      $rq->where('number', 'like', "%{$q}%")
                         ->orWhere('type', 'like', "%{$q}%");
                  });
            });
        }

        return $this->respondList($request, $query);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => 'required|integer|exists:rooms,id',
            'item_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'found_date' => 'required|date',
            'found_by' => 'nullable|integer|exists:users,id',
            'location_stored' => 'nullable|string|max:255',
            'status' => 'nullable|in:stored,claimed,disposed',
            'notes' => 'nullable|string|max:1000',
        ]);

        $item = LostAndFound::create([
            'room_id' => $validated['room_id'],
            'item_name' => $validated['item_name'],
            'category' => $validated['category'] ?? 'Other',
            'found_date' => $validated['found_date'],
            'found_by' => $validated['found_by'] ?? auth('api')->id(),
            'location_stored' => $validated['location_stored'] ?? 'Front Desk Locker',
            'status' => $validated['status'] ?? 'stored',
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json($item->load(['room', 'foundByUser']), 201);
    }

    public function show($id): JsonResponse
    {
        $item = LostAndFound::with(['room', 'foundByUser'])->find($id);
        if (!$item) {
            return response()->json(['message' => 'Item not found'], 404);
        }
        return response()->json($item);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $item = LostAndFound::find($id);
        if (!$item) {
            return response()->json(['message' => 'Item not found'], 404);
        }

        $validated = $request->validate([
            'room_id' => 'nullable|integer|exists:rooms,id',
            'item_name' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:100',
            'found_date' => 'nullable|date',
            'found_by' => 'nullable|integer|exists:users,id',
            'location_stored' => 'nullable|string|max:255',
            'status' => 'nullable|in:stored,claimed,disposed',
            'claimed_by_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ]);

        $updates = array_filter($validated, fn($val) => !is_null($val));

        if (($updates['status'] ?? null) === 'claimed' && $item->status !== 'claimed') {
            $updates['claimed_at'] = Carbon::now();
        } elseif (isset($updates['status']) && $updates['status'] !== 'claimed') {
            $updates['claimed_at'] = null;
            $updates['claimed_by_name'] = null;
        }

        $item->update($updates);

        return response()->json([
            'message' => 'Lost & Found item updated successfully',
            'item' => $item->load(['room', 'foundByUser']),
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $item = LostAndFound::find($id);
        if (!$item) {
            return response()->json(['message' => 'Item not found'], 404);
        }
        $item->delete();
        return response()->json(['message' => 'Item deleted successfully']);
    }
}
