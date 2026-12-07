<?php

namespace App\Http\Controllers;

use App\Models\ConciergeMessage;
use App\Models\Reservations;
use App\Models\Guests;
use App\Models\Room;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ConciergeChatController extends Controller
{
    /**
     * Guest: Fetch message history for a specific room.
     */
    public function getGuestMessages(Request $request, string $roomNumber)
    {
        $roomNumber = trim($roomNumber);

        if (strcasecmp($roomNumber, 'Lobby') !== 0) {
            $isRoom = Room::where('number', $roomNumber)->exists();
            if (($isRoom || str_starts_with($roomNumber, 'G-')) && !app(\App\Services\RoomQrTokenService::class)->authorizeRoomAccess($request, $roomNumber)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unauthorized access to room chat history.',
                ], 403);
            }
        }

        $messages = ConciergeMessage::where('room_number', $roomNumber)
            ->orderBy('created_at', 'asc')
            ->take(80)
            ->get();

        // Mark reception messages as read by guest
        ConciergeMessage::where('room_number', $roomNumber)
            ->where('sender', 'reception')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'status' => 'success',
            'data' => $messages,
        ]);
    }

    /**
     * Guest: Send a new message to the Front Desk / Reception.
     */
    public function sendGuestMessage(Request $request)
    {
        $validated = $request->validate([
            'room_number' => ['required', 'string', 'max:20'],
            'message' => ['required', 'string', 'max:1000'],
            'guest_name' => ['nullable', 'string', 'max:100'],
        ]);

        $roomNumber = trim($validated['room_number']);

        if (strcasecmp($roomNumber, 'Lobby') !== 0) {
            $isRoom = Room::where('number', $roomNumber)->exists();
            if (($isRoom || str_starts_with($roomNumber, 'G-')) && !app(\App\Services\RoomQrTokenService::class)->authorizeRoomAccess($request, $roomNumber)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid or missing room QR token for room chat.',
                ], 403);
            }
        }

        // Attempt to find active checked-in reservation for this room
        $room = Room::where('number', $roomNumber)->first();
        $activeRes = null;
        if ($room) {
            $activeRes = Reservations::with('guest')
                ->where('room_id', $room->id)
                ->whereIn('status', ['Checked In', 'Confirmed'])
                ->latest()
                ->first();
        }

        $guestName = $validated['guest_name'] ?? null;
        if (!$guestName) {
            if (str_starts_with($roomNumber, 'G-')) {
                $guestId = substr($roomNumber, 2);
                $g = Guests::find($guestId);
                $guestName = $g?->name ?: "Guest #{$guestId}";
            } else {
                $guestName = $activeRes?->guest?->name ?: "Guest #{$roomNumber}";
            }
        }

        $msg = ConciergeMessage::create([
            'room_number' => $roomNumber,
            'reservation_id' => $activeRes?->id,
            'guest_name' => $guestName,
            'sender' => 'guest',
            'staff_name' => null,
            'message' => trim($validated['message']),
            'is_read' => false,
        ]);

        // Optional: Telegram notification to front desk
        try {
            if (class_exists(TelegramService::class)) {
                $telegram = app(TelegramService::class);
                $cleanMsg = mb_substr($msg->message, 0, 150);
                $telegram->send("💬 *Guest Chat Alert*\n🚪 Room: #{$roomNumber}\n👤 Guest: {$guestName}\n📝 Message: \"{$cleanMsg}\"");
            }
        } catch (\Throwable $e) {
            Log::warning('Could not send Telegram chat notification: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Message sent to Front Desk',
            'data' => $msg,
        ], 201);
    }

    /**
     * Admin/Reception: List all active chat threads grouped by room.
     */
    public function getAdminChatThreads()
    {
        // Get all unique room numbers that have messages
        $roomNumbers = ConciergeMessage::select('room_number')
            ->distinct()
            ->pluck('room_number');

        $threads = [];

        foreach ($roomNumbers as $rNum) {
            $latestMsg = ConciergeMessage::where('room_number', $rNum)
                ->latest()
                ->first();

            $unreadCount = ConciergeMessage::where('room_number', $rNum)
                ->where('sender', 'guest')
                ->where('is_read', false)
                ->count();

            // Room and Guest context
            $room = Room::where('number', $rNum)->first();
            $activeRes = null;
            if ($room) {
                $activeRes = Reservations::with('guest')
                    ->where('room_id', $room->id)
                    ->where('status', 'Checked In')
                    ->latest()
                    ->first();
            }

            $guestAccount = null;
            if (str_starts_with($rNum, 'G-')) {
                $guestId = substr($rNum, 2);
                $guestAccount = Guests::find($guestId);
            }

            $threads[] = [
                'room_number' => $rNum,
                'room_type' => $room?->type ?? ($guestAccount ? 'Online Guest' : 'Website Visitor'),
                'guest_name' => $guestAccount?->name ?: ($latestMsg?->guest_name ?: ($activeRes?->guest?->name ?: "Room #{$rNum}")),
                'guest_phone' => $guestAccount?->phone ?: ($activeRes?->guest?->phone ?? null),
                'is_active_stay' => (bool) $activeRes,
                'unread_count' => $unreadCount,
                'last_message' => $latestMsg?->message,
                'last_sender' => $latestMsg?->sender,
                'last_staff_name' => $latestMsg?->staff_name,
                'last_time' => $latestMsg?->created_at?->toIso8601String(),
            ];
        }

        // Sort threads: highest unread first, then latest activity
        usort($threads, function ($a, $b) {
            if ($a['unread_count'] !== $b['unread_count']) {
                return $b['unread_count'] <=> $a['unread_count'];
            }
            return strcmp($b['last_time'] ?? '', $a['last_time'] ?? '');
        });

        $totalUnread = ConciergeMessage::where('sender', 'guest')->where('is_read', false)->count();

        return response()->json([
            'status' => 'success',
            'data' => $threads,
            'total_unread' => $totalUnread,
        ]);
    }

    /**
     * Admin/Reception: Fetch conversation thread for a specific room and mark as read.
     */
    public function getAdminThreadMessages(string $roomNumber)
    {
        $roomNumber = trim($roomNumber);

        $messages = ConciergeMessage::where('room_number', $roomNumber)
            ->orderBy('created_at', 'asc')
            ->take(100)
            ->get();

        // Mark guest messages as read by admin/reception
        ConciergeMessage::where('room_number', $roomNumber)
            ->where('sender', 'guest')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        // Get Room & Active Guest details
        $room = Room::where('number', $roomNumber)->first();
        $activeRes = null;
        if ($room) {
            $activeRes = Reservations::with('guest')
                ->where('room_id', $room->id)
                ->where('status', 'Checked In')
                ->latest()
                ->first();
        }

        $guestAccount = null;
        if (str_starts_with($roomNumber, 'G-')) {
            $guestId = substr($roomNumber, 2);
            $guestAccount = Guests::find($guestId);
        }

        return response()->json([
            'status' => 'success',
            'room' => $room,
            'active_reservation' => $activeRes,
            'guest_account' => $guestAccount,
            'data' => $messages,
        ]);
    }

    /**
     * Admin/Reception: Reply to a guest in a room.
     */
    public function sendAdminReply(Request $request, string $roomNumber)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $roomNumber = trim($roomNumber);
        $user = auth()->user();
        $staffName = $user?->name ?: 'Reception Desk';

        $room = Room::where('number', $roomNumber)->first();
        $activeRes = null;
        if ($room) {
            $activeRes = Reservations::with('guest')
                ->where('room_id', $room->id)
                ->where('status', 'Checked In')
                ->latest()
                ->first();
        }

        $guestName = null;
        if (str_starts_with($roomNumber, 'G-')) {
            $guestId = substr($roomNumber, 2);
            $g = Guests::find($guestId);
            $guestName = $g?->name ?: "Guest #{$guestId}";
        } else {
            $guestName = $activeRes?->guest?->name ?: "Room #{$roomNumber}";
        }

        $msg = ConciergeMessage::create([
            'room_number' => $roomNumber,
            'reservation_id' => $activeRes?->id,
            'guest_name' => $guestName,
            'sender' => 'reception',
            'staff_name' => $staffName,
            'message' => trim($validated['message']),
            'is_read' => false,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Reply sent to guest',
            'data' => $msg,
        ], 201);
    }
}
