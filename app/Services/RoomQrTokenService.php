<?php

namespace App\Services;

use App\Models\Reservations;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoomQrTokenService
{
    /**
     * Generate a deterministic HMAC-SHA256 token for a room number.
     */
    public function generate(string $roomNumber): string
    {
        $normalized = strtoupper(trim($roomNumber));
        $secret = (string) config('app.key');

        return substr(hash_hmac('sha256', 'room-qr:' . $normalized, $secret), 0, 32);
    }

    /**
     * Verify a room QR token using constant-time comparison.
     */
    public function verify(string $roomNumber, ?string $token): bool
    {
        if (empty($token) || empty(trim($roomNumber))) {
            return false;
        }

        return hash_equals($this->generate($roomNumber), trim($token));
    }

    /**
     * Extract a QR token from query string, request body, or header.
     */
    public function extractToken(Request $request): ?string
    {
        $token = $request->query('token')
            ?? $request->query('qr_token')
            ?? $request->input('qr_token')
            ?? $request->input('token')
            ?? $request->header('X-Room-QR-Token');

        return is_string($token) ? trim($token) : null;
    }

    /**
     * Authorize access to a room's public concierge / POS / chat endpoints.
     *
     * Allowed if ANY of the following holds:
     * 1. Authenticated staff user (auth:api).
     * 2. Guest-scoped chat room ("G-<guestId>") matching the authenticated guest.
     * 3. Valid HMAC QR token for the target room number.
     * 4. Authenticated guest (auth:guest) with an active/confirmed/checked-in stay in that room.
     */
    public function authorizeRoomAccess(Request $request, string $roomNumber): bool
    {
        $cleanRoom = trim($roomNumber);
        if ($cleanRoom === '') {
            return false;
        }

        // 1. Staff always permitted
        if (auth('api')->check()) {
            return true;
        }

        // 2. Logged-in guest chat thread ("G-<id>")
        if (str_starts_with($cleanRoom, 'G-')) {
            $guestId = (int) substr($cleanRoom, 2);
            return $guestId > 0 && auth('guest')->check() && (int) auth('guest')->id() === $guestId;
        }

        // 3. Valid signed QR token
        $token = $this->extractToken($request);
        if ($this->verify($cleanRoom, $token)) {
            return true;
        }

        // 4. Authenticated guest with an active reservation in this room
        $guest = auth('guest')->user();
        if ($guest) {
            $room = Room::where('number', $cleanRoom)->first();
            if ($room) {
                return Reservations::where('guest_id', $guest->id)
                    ->where('room_id', $room->id)
                    ->whereIn(DB::raw('LOWER(status)'), ['confirmed', 'checked-in', 'checked in'])
                    ->exists();
            }
        }

        return false;
    }
}
