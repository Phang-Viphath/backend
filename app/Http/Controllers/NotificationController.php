<?php

namespace App\Http\Controllers;

use App\Models\HotelNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    private function cleanBody(string $body): string
    {
        return html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function cleanCollection($notifications): \Illuminate\Support\Collection
    {
        return $notifications->map(function ($n) {
            $n->body = $this->cleanBody($n->body ?? '');
            return $n;
        });
    }

    public function index(): JsonResponse
    {
        $notifications = HotelNotification::orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json($this->cleanCollection($notifications));
    }

    public function publicIndex(Request $request): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $ids = $request->query('reservation_ids', '');
        if ($ids) {
            $requestedIds = array_filter(
                array_map('intval', explode(',', (string) $ids)),
                fn($id) => $id > 0
            );
            $reservationIds = \App\Models\Reservations::where('guest_id', $guest->id)
                ->whereIn('id', $requestedIds)
                ->pluck('id')
                ->all();
        } else {
            $reservationIds = \App\Models\Reservations::where('guest_id', $guest->id)
                ->pluck('id')
                ->all();
        }

        if (empty($reservationIds)) {
            return response()->json([]);
        }

        $notifications = HotelNotification::whereIn('reservation_id', $reservationIds)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        return response()->json($this->cleanCollection($notifications));
    }

    public function publicMarkRead(int $id): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $notification = HotelNotification::findOrFail($id);
        $owned = \App\Models\Reservations::where('id', $notification->reservation_id)
            ->where('guest_id', $guest->id)
            ->exists();

        if (!$owned) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $notification->update(['is_read' => true]);
        $notification->body = $this->cleanBody($notification->body ?? '');
        return response()->json($notification);
    }

    public function publicMarkAllRead(): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $reservationIds = \App\Models\Reservations::where('guest_id', $guest->id)->pluck('id');
        HotelNotification::whereIn('reservation_id', $reservationIds)->update(['is_read' => true]);

        return response()->json(['message' => 'All guest notifications marked as read.']);
    }

    public function markAllRead(): JsonResponse
    {
        HotelNotification::where('is_read', false)->update(['is_read' => true]);
        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function markRead(int $id): JsonResponse
    {
        $notification = HotelNotification::findOrFail($id);
        $notification->update(['is_read' => true]);
        $notification->body = $this->cleanBody($notification->body ?? '');
        return response()->json($notification);
    }

    public function unreadCount(): JsonResponse
    {
        $count = HotelNotification::where('is_read', false)->count();
        return response()->json(['count' => $count]);
    }
}