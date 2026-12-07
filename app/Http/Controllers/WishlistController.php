<?php

namespace App\Http\Controllers;

use App\Models\GuestWishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    /**
     * Guest: list saved room IDs and room details.
     */
    public function index(): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $items = GuestWishlist::with('room')
            ->where('guest_id', $guest->id)
            ->latest()
            ->get();

        return response()->json([
            'room_ids' => $items->pluck('room_id')->values(),
            'rooms' => $items->pluck('room')->filter()->values(),
        ]);
    }

    /**
     * Guest: toggle a room in wishlist.
     */
    public function toggle(Request $request): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
        ]);

        $roomId = (int) $validated['room_id'];
        $existing = GuestWishlist::where('guest_id', $guest->id)
            ->where('room_id', $roomId)
            ->first();

        if ($existing) {
            $existing->delete();
            $saved = false;
        } else {
            GuestWishlist::create([
                'guest_id' => $guest->id,
                'room_id' => $roomId,
            ]);
            $saved = true;
        }

        $roomIds = GuestWishlist::where('guest_id', $guest->id)
            ->latest()
            ->pluck('room_id')
            ->values();

        return response()->json([
            'saved' => $saved,
            'room_ids' => $roomIds,
        ]);
    }
}
