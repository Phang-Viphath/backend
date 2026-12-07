<?php

namespace App\Http\Controllers;

use App\Models\GuestServiceRequest;
use App\Models\Reservations;
use App\Models\Room;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GuestServiceRequestController extends Controller
{
    /**
     * Client Website: Get all service requests belonging to the logged-in guest.
     */
    public function publicIndex(Request $request): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $requests = GuestServiceRequest::with(['room:id,number,type', 'reservation:id,status,check_in,check_out'])
            ->where('guest_id', $guest->id)
            ->orderByDesc('id')
            ->get();

        return response()->json($requests);
    }

    /**
     * Client Website: Submit a new in-stay room service or maintenance request.
     */
    public function publicStore(Request $request, $reservationId): JsonResponse
    {
        $guest = auth('guest')->user();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $reservation = Reservations::with('room')->find($reservationId);
        if (!$reservation) {
            return response()->json(['message' => 'Reservation not found.'], 404);
        }

        if ((int) $reservation->guest_id !== (int) $guest->id) {
            return response()->json(['message' => 'Unauthorized for this reservation.'], 403);
        }

        $validated = $request->validate([
            'type' => 'required|string|in:cleaning,amenities,late_checkout,maintenance,other',
            'title' => 'required|string|max:255',
            'details' => 'nullable|string|max:1000',
        ]);

        $serviceRequest = GuestServiceRequest::create([
            'reservation_id' => $reservation->id,
            'guest_id' => $guest->id,
            'room_id' => $reservation->room_id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'details' => $validated['details'] ?? null,
            'status' => 'pending',
        ]);

        // Attempt telegram alert to hotel staff
        try {
            $telegram = new TelegramController();
            $roomNum = $reservation->room?->number ?? $reservation->room_id;
            $msg = "🛎️ *New In-Stay Guest Request*\n"
                 . "Room: *#{$roomNum}* ({$reservation->room?->type})\n"
                 . "Guest: *{$guest->name}*\n"
                 . "Request: *{$serviceRequest->title}*\n"
                 . "Type: *{$serviceRequest->type}*\n"
                 . ($serviceRequest->details ? "Details: _{$serviceRequest->details}_\n" : '')
                 . "Status: *Pending*";
            $telegram->sendMessage($msg);
        } catch (\Throwable $e) {
            Log::warning('Telegram service request alert failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Your request has been received by front desk & housekeeping.',
            'service_request' => $serviceRequest->load(['room:id,number,type']),
        ], 201);
    }

    /**
     * Admin: List all guest service requests with filters and counts.
     */
    public function adminIndex(Request $request): JsonResponse
    {
        $query = GuestServiceRequest::with([
            'guest:id,name,email,phone,image',
            'room:id,number,type',
            'reservation:id,status,check_in,check_out',
            'handler:id,name',
        ])->orderByDesc('id');

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($type = $request->query('type')) {
            if ($type !== 'all') {
                $query->where('type', $type);
            }
        }

        if ($roomId = $request->query('room_id')) {
            $query->where('room_id', $roomId);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                $w->where('title', 'like', "%{$search}%")
                  ->orWhere('details', 'like', "%{$search}%")
                  ->orWhereHas('guest', fn ($g) => $g->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                  ->orWhereHas('room', fn ($r) => $r->where('number', 'like', "%{$search}%"));
            });
        }

        $requests = $query->get();

        $stats = [
            'total' => GuestServiceRequest::count(),
            'pending' => GuestServiceRequest::where('status', 'pending')->count(),
            'in_progress' => GuestServiceRequest::where('status', 'in_progress')->count(),
            'completed' => GuestServiceRequest::where('status', 'completed')->count(),
        ];

        return response()->json([
            'requests' => $requests,
            'stats' => $stats,
        ]);
    }

    /**
     * Admin: Update status of a request (pending -> in_progress -> completed / cancelled).
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        $serviceRequest = GuestServiceRequest::find($id);
        if (!$serviceRequest) {
            return response()->json(['message' => 'Service request not found.'], 404);
        }

        $validated = $request->validate([
            'status' => 'required|string|in:pending,in_progress,completed,cancelled',
            'staff_notes' => 'nullable|string|max:1000',
        ]);

        $user = auth('api')->user();

        $serviceRequest->status = $validated['status'];
        $serviceRequest->staff_notes = $validated['staff_notes'] ?? $serviceRequest->staff_notes;
        $serviceRequest->handled_by = $user?->id ?? $serviceRequest->handled_by;
        $serviceRequest->handled_by_name = $user?->name ?? $serviceRequest->handled_by_name;

        if ($validated['status'] === 'completed' && !$serviceRequest->completed_at) {
            $serviceRequest->completed_at = Carbon::now();
        }

        $serviceRequest->save();

        return response()->json([
            'message' => 'Service request status updated successfully.',
            'service_request' => $serviceRequest->fresh(['guest', 'room', 'handler']),
        ]);
    }

    /**
     * Admin: Delete request.
     */
    public function destroy($id): JsonResponse
    {
        $serviceRequest = GuestServiceRequest::find($id);
        if (!$serviceRequest) {
            return response()->json(['message' => 'Service request not found.'], 404);
        }

        $serviceRequest->delete();

        return response()->json(['message' => 'Service request deleted successfully.']);
    }

    /**
     * Resolve room by number or id.
     */
    private function resolveConciergeRoom(string $roomIdentifier): ?Room
    {
        $clean = preg_replace('/[^0-9]/', '', $roomIdentifier);
        return Room::where('number', $roomIdentifier)
            ->orWhere('id', is_numeric($roomIdentifier) ? (int)$roomIdentifier : 0)
            ->when(!empty($clean), function ($q) use ($clean) {
                $q->orWhere('number', 'like', "%{$clean}%")
                  ->orWhere('number', ltrim($clean, '0'));
            })
            ->first();
    }

    /**
     * In-Room QR Concierge: Fetch room details, active stay info, hotel Wi-Fi, and recent requests.
     */
    public function conciergeRoomInfo(Request $request, string $roomIdentifier): JsonResponse
    {
        $room = $this->resolveConciergeRoom($roomIdentifier);
        if (!$room) {
            return response()->json(['message' => "Room '{$roomIdentifier}' not found."], 404);
        }

        // Active reservation for this room
        $reservation = Reservations::with('guest:id,name,phone')
            ->where('room_id', $room->id)
            ->whereIn(DB::raw('LOWER(status)'), ['checked-in', 'checked in', 'confirmed'])
            ->latest('id')
            ->first();

        // Masked guest name for privacy (e.g. "Mr. Phang V***")
        $guestName = null;
        if ($reservation && $reservation->guest) {
            $raw = trim($reservation->guest->name);
            $parts = explode(' ', $raw);
            if (count($parts) > 1) {
                $last = array_pop($parts);
                $guestName = implode(' ', $parts) . ' ' . substr($last, 0, 1) . '***';
            } else {
                $guestName = substr($raw, 0, min(3, strlen($raw))) . '***';
            }
        }

        // Recent service requests scoped to logged-in guest or current active reservation (never leak previous guests' requests)
        $authGuest = auth('guest')->user();
        if ($authGuest) {
            $recentRequests = GuestServiceRequest::where('guest_id', $authGuest->id)
                ->orderByDesc('id')
                ->take(10)
                ->get(['id', 'type', 'title', 'details', 'status', 'created_at', 'completed_at']);
        } elseif ($reservation) {
            $recentRequests = GuestServiceRequest::where('reservation_id', $reservation->id)
                ->orderByDesc('id')
                ->take(10)
                ->get(['id', 'type', 'title', 'details', 'status', 'created_at', 'completed_at']);
        } else {
            $recentRequests = collect();
        }

        // Hotel settings
        $settings = Setting::all()->pluck('value', 'key')->toArray();
        $hotelName = $settings['hotel_name'] ?? 'Battambang Hotel';
        $hotelPhone = $settings['phone_number'] ?? '+855 96 361 2863';
        $hotelEmail = $settings['contact_email'] ?? 'info@battambanghotel.com';
        $hotelAddress = $settings['address'] ?? 'City Center, Battambang, Cambodia';
        $integration = \App\Models\Integration::current();
        $wifiSsid = $integration?->wifi_ssid ?: ($settings['wifi_ssid'] ?? ($hotelName . ' Guest Wi-Fi'));
        $wifiPassword = $integration?->wifi_password ?: ($settings['wifi_password'] ?? 'Battambang@2026');

        return response()->json([
            'room' => [
                'id' => $room->id,
                'number' => $room->number,
                'type' => $room->type,
                'floor' => $room->floor,
                'status' => $room->status,
                'capacity' => $room->capacity,
                'price' => (float)$room->price,
                'image' => $room->image,
                'amenities' => $room->amenities,
            ],
            'stay' => $reservation ? [
                'reservation_id' => $reservation->id,
                'guest_display' => $guestName,
                'check_in' => $reservation->check_in,
                'check_out' => $reservation->check_out,
                'status' => $reservation->status,
            ] : null,
            'hotel' => [
                'name' => $hotelName,
                'phone' => $hotelPhone,
                'email' => $hotelEmail,
                'address' => $hotelAddress,
                'wifi_ssid' => $wifiSsid,
                'wifi_password' => $wifiPassword,
                'reception_ext' => '0',
                'housekeeping_ext' => '1',
                'emergency_phone' => $hotelPhone,
            ],
            'recent_requests' => $recentRequests,
            'services' => (function () {
                \App\Models\ConciergeService::ensureDefaults();
                return \App\Models\ConciergeService::where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            })(),
        ]);
    }

    /**
     * In-Room QR Concierge: Submit service request directly from room QR page without login.
     */
    public function conciergeStoreRequest(Request $request, string $roomIdentifier): JsonResponse
    {
        $room = $this->resolveConciergeRoom($roomIdentifier);
        if (!$room) {
            return response()->json(['message' => "Room '{$roomIdentifier}' not found."], 404);
        }

        $validated = $request->validate([
            'type' => 'required|string|in:cleaning,amenities,late_checkout,maintenance,other',
            'title' => 'required|string|max:255',
            'details' => 'nullable|string|max:1000',
            'guest_name' => 'nullable|string|max:100',
            'guest_phone' => 'nullable|string|max:50',
        ]);

        // Find active reservation if any
        $reservation = Reservations::with('guest')
            ->where('room_id', $room->id)
            ->whereIn(DB::raw('LOWER(status)'), ['checked-in', 'checked in', 'confirmed'])
            ->latest('id')
            ->first();

        $guestId = $reservation?->guest_id;
        $guestDisplayName = !empty($validated['guest_name'])
            ? trim($validated['guest_name'])
            : ($reservation?->guest?->name ?? 'In-Room Guest');

        $serviceRequest = GuestServiceRequest::create([
            'reservation_id' => $reservation?->id,
            'guest_id' => $guestId,
            'room_id' => $room->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'details' => $validated['details'] ?? null,
            'status' => 'pending',
            'staff_notes' => !empty($validated['guest_phone']) ? "Guest Contact: {$validated['guest_phone']}" : null,
        ]);

        // Create in-app Hotel Notification for Admin Bell
        try {
            \App\Models\HotelNotification::create([
                'type'           => 'service_request',
                'title'          => "🛎️ Service Request – Room #{$room->number}",
                'body'           => "{$guestDisplayName}: {$serviceRequest->title}",
                'reservation_id' => $reservation?->id,
                'is_read'        => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to create service request notification: ' . $e->getMessage());
        }

        // Instant Telegram alert for Front Desk & Housekeeping
        try {
            $telegram = new TelegramController();
            $msg = "🛎️ <b>IN-ROOM QR CONCIERGE REQUEST</b>\n"
                 . "━━━━━━━━━━━━━━━━━━━━━\n"
                 . "🚪 <b>Room:</b> #{$room->number} ({$room->type} • Floor {$room->floor})\n"
                 . "👤 <b>Guest:</b> {$guestDisplayName}\n"
                 . "📌 <b>Request:</b> {$serviceRequest->title}\n"
                 . "🏷️ <b>Category:</b> " . strtoupper($serviceRequest->type) . "\n"
                 . ($serviceRequest->details ? "📝 <b>Details:</b> <i>{$serviceRequest->details}</i>\n" : '')
                 . (!empty($validated['guest_phone']) ? "📞 <b>Phone:</b> {$validated['guest_phone']}\n" : '')
                 . "⏰ <b>Time:</b> " . now()->format('Y-m-d H:i') . "\n"
                 . "⚡ <b>Status:</b> 🟡 PENDING";
            $telegram->sendMessage($msg);
        } catch (\Throwable $e) {
            Log::warning('Telegram concierge alert failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Your request has been received by front desk & housekeeping.',
            'service_request' => $serviceRequest->load(['room:id,number,type']),
        ], 201);
    }

    /**
     * In-Room QR Concierge: Submit feedback & rating directly from room QR page without login.
     */
    public function conciergeStoreFeedback(Request $request, string $roomIdentifier): JsonResponse
    {
        $room = $this->resolveConciergeRoom($roomIdentifier);
        if (!$room) {
            return response()->json(['message' => "Room '{$roomIdentifier}' not found."], 404);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
            'guest_name' => 'nullable|string|max:100',
            'aspects' => 'nullable|array',
        ]);

        // Find active or recent checked-in reservation for this room
        $reservation = Reservations::with('guest')
            ->where('room_id', $room->id)
            ->latest('id')
            ->first();

        $guestId = $reservation?->guest_id;
        $guestDisplayName = !empty($validated['guest_name'])
            ? trim($validated['guest_name'])
            : ($reservation?->guest?->name ?? 'In-Room Guest');

        $rating = (int)$validated['rating'];
        $comment = $validated['comment'] ?? '';
        $aspects = $validated['aspects'] ?? [];
        if (!empty($aspects) && is_array($aspects)) {
            $aspectsText = implode(', ', $aspects);
            $comment = trim($comment . " [Highlights: {$aspectsText}]");
        }

        $review = \App\Models\Review::create([
            'reservation_id' => $reservation?->id,
            'guest_id' => $guestId,
            'room_id' => $room->id,
            'rating' => $rating,
            'comment' => $comment ?: 'Guest feedback submitted via In-Room QR Concierge.',
        ]);

        // Instant Telegram Notification
        try {
            $stars = str_repeat('⭐', $rating);
            $alertHeader = $rating <= 3 ? "⚠️ <b>IN-ROOM CONCIERGE: LOW GUEST RATING ALERT</b>" : "🌟 <b>IN-ROOM CONCIERGE: GUEST REVIEW RECEIVED</b>";
            $telegram = new TelegramController();
            $msg = "{$alertHeader}\n"
                 . "━━━━━━━━━━━━━━━━━━━━━\n"
                 . "🚪 <b>Room:</b> #{$room->number} ({$room->type})\n"
                 . "👤 <b>Guest:</b> {$guestDisplayName}\n"
                 . "⭐ <b>Rating:</b> {$stars} ({$rating}/5)\n"
                 . (!empty($comment) ? "💬 <b>Feedback:</b> <i>{$comment}</i>\n" : '')
                 . "⏰ <b>Time:</b> " . now()->format('Y-m-d H:i') . "\n";
            $telegram->sendMessage($msg);
        } catch (\Throwable $e) {
            Log::warning('Telegram concierge feedback alert failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Thank you for your valuable feedback! We hope you enjoyed your stay.',
            'review' => $review,
        ], 201);
    }

    /**
     * Public: List active Concierge Services for Client In-Stay Service Modal.
     */
    public function publicServicesIndex(): JsonResponse
    {
        \App\Models\ConciergeService::ensureDefaults();

        $services = \App\Models\ConciergeService::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['services' => $services]);
    }

    /**
     * Admin: List all configurable Concierge Services.
     */
    public function adminServicesIndex(): JsonResponse
    {
        \App\Models\ConciergeService::ensureDefaults();

        $services = \App\Models\ConciergeService::orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['services' => $services]);
    }

    /**
     * Admin: Create a new Concierge Service.
     */
    public function storeService(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slug'        => ['nullable', 'string', 'max:60'],
            'type'        => ['required', 'string', 'in:cleaning,amenities,late_checkout,maintenance,other'],
            'icon'        => ['nullable', 'string', 'max:60'],
            'title_en'    => ['required', 'string', 'max:150'],
            'title_km'    => ['nullable', 'string', 'max:150'],
            'desc_en'     => ['nullable', 'string', 'max:255'],
            'desc_km'     => ['nullable', 'string', 'max:255'],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'sort_order'  => ['nullable', 'integer', 'min:0'],
            'is_active'   => ['nullable', 'boolean'],
        ]);

        $service = \App\Models\ConciergeService::create([
            'slug'        => !empty($validated['slug']) ? $validated['slug'] : \Illuminate\Support\Str::slug($validated['title_en']),
            'type'        => $validated['type'],
            'icon'        => !empty($validated['icon']) ? $validated['icon'] : 'room_service',
            'title_en'    => $validated['title_en'],
            'title_km'    => $validated['title_km'] ?? null,
            'desc_en'     => $validated['desc_en'] ?? null,
            'desc_km'     => $validated['desc_km'] ?? null,
            'placeholder' => $validated['placeholder'] ?? null,
            'sort_order'  => $validated['sort_order'] ?? 0,
            'is_active'   => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Service created successfully.',
            'service' => $service,
        ], 201);
    }

    /**
     * Admin: Update an existing Concierge Service.
     */
    public function updateService(Request $request, int $id): JsonResponse
    {
        $service = \App\Models\ConciergeService::findOrFail($id);
        $validated = $request->validate([
            'slug'        => ['nullable', 'string', 'max:60'],
            'type'        => ['required', 'string', 'in:cleaning,amenities,late_checkout,maintenance,other'],
            'icon'        => ['nullable', 'string', 'max:60'],
            'title_en'    => ['required', 'string', 'max:150'],
            'title_km'    => ['nullable', 'string', 'max:150'],
            'desc_en'     => ['nullable', 'string', 'max:255'],
            'desc_km'     => ['nullable', 'string', 'max:255'],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'sort_order'  => ['nullable', 'integer', 'min:0'],
            'is_active'   => ['nullable', 'boolean'],
        ]);

        $service->update([
            'slug'        => $validated['slug'] ?? $service->slug,
            'type'        => $validated['type'],
            'icon'        => !empty($validated['icon']) ? $validated['icon'] : $service->icon,
            'title_en'    => $validated['title_en'],
            'title_km'    => $validated['title_km'] ?? null,
            'desc_en'     => $validated['desc_en'] ?? null,
            'desc_km'     => $validated['desc_km'] ?? null,
            'placeholder' => $validated['placeholder'] ?? null,
            'sort_order'  => $validated['sort_order'] ?? $service->sort_order,
            'is_active'   => $validated['is_active'] ?? $service->is_active,
        ]);

        return response()->json([
            'message' => 'Service updated successfully.',
            'service' => $service,
        ]);
    }

    /**
     * Admin: Delete a Concierge Service.
     */
    public function deleteService(int $id): JsonResponse
    {
        $service = \App\Models\ConciergeService::findOrFail($id);
        $service->delete();

        return response()->json(['message' => 'Service deleted successfully.']);
    }
}
