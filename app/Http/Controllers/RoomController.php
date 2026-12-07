<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithList;
use App\Http\Requests\RoomRequest;
use App\Models\ActivityLog;
use App\Models\Reservations;
use App\Models\Room;
use App\Services\S3Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoomController extends Controller
{
    use RespondsWithList;

    /**
     * List rooms with optional filters (all optional, combinable):
     *  q, type, status, min_price, max_price, capacity (min guests),
     *  amenity (room must have it), check_in + check_out (only rooms free for those dates),
     *  sort = price_asc | price_desc | rating | capacity, per_page.
     */
    public function index(Request $request)
    {
        $request->validate([
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'capacity' => 'nullable|integer|min:1',
            'check_in' => 'nullable|date_format:Y-m-d',
            'check_out' => 'nullable|date_format:Y-m-d|after:check_in',
            'sort' => 'nullable|in:price_asc,price_desc,rating,capacity',
        ]);

        $query = Room::query()
            ->with(['housekeeper', 'inspector'])
            ->with(['reservations' => function ($query) {
                $query->select('id', 'room_id', 'guest_id', 'check_in', 'check_out', 'status')
                    ->with('guest:id,name,email,phone,image')
                    ->whereIn('status', ['Pending', 'Confirmed', 'Checked In'])
                    ->where('check_out', '>=', Carbon::today()->toDateString())
                    ->orderBy('check_in', 'asc');
            }])
            ->with(['reviews' => function ($q) {
                $q->with('guest:id,name,image')->latest();
            }])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($w) use ($q) {
                $w->where('number', 'like', "%{$q}%")
                    ->orWhere('type', 'like', "%{$q}%")
                    ->orWhere('type_km', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%")
                    ->orWhere('description_km', 'like', "%{$q}%");
            });
        }
        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($request->filled('min_price')) {
            $query->where('price', '>=', (float) $request->query('min_price'));
        }
        if ($request->filled('max_price')) {
            $query->where('price', '<=', (float) $request->query('max_price'));
        }
        if ($request->filled('capacity')) {
            $query->where('capacity', '>=', (int) $request->query('capacity'));
        }
        if ($amenity = $request->query('amenity')) {
            $query->whereJsonContains('amenities', $amenity);
        }
        if ($request->filled('check_in') && $request->filled('check_out')) {
            $checkIn = $request->query('check_in');
            $checkOut = $request->query('check_out');
            $query->whereNotIn('status', ['maintenance'])
                ->whereDoesntHave('reservations', function ($r) use ($checkIn, $checkOut) {
                    $r->where('status', '!=', 'Cancelled')
                        ->whereDate('check_in', '<', $checkOut)
                        ->whereDate('check_out', '>', $checkIn);
                });
        }

        match ($request->query('sort')) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'rating' => $query->orderByDesc('reviews_avg_rating'),
            'capacity' => $query->orderByDesc('capacity'),
            default => $query->orderBy('id'),
        };

        return $this->respondList($request, $query);
    }

    /**
     * Distinct room types (for filter dropdowns).
     */
    public function types()
    {
        return response()->json(
            Room::query()->select('type')->distinct()->orderBy('type')->pluck('type')
        );
    }

    public function store(RoomRequest $request)
    {
        $imageUrl = null;
        if ($request->hasFile('image')) {
            $s3 = app(S3Service::class);
            $upload = $s3->uploadImage($request->file('image')->getRealPath(), 'rooms');
            $imageUrl = $upload['url'];
        }

        $room = Room::create([
            'number' => $request->number,
            'type' => $request->type,
            'type_km' => $request->input('type_km'),
            'floor' => $request->floor,
            'capacity' => $request->capacity,
            'price' => $request->price,
            'status' => $request->status,
            'description' => $request->input('description'),
            'description_km' => $request->input('description_km'),
            'amenities' => $request->input('amenities'),
            'image' => $imageUrl,
        ]);

        return response()->json($room, 201);
    }

    public function show($id)
    {
        $room = Room::withAvg('reviews', 'rating')->withCount('reviews')->find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }
        return response()->json($room);
    }

    public function update(RoomRequest $request, $id)
    {
        $room = Room::find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        // Authorization: Housekeeping role can only self-assign or unassign, cannot assign other staff members
        $user = auth('api')->user();
        if ($user && $request->exists('housekeeper_id')) {
            $isHousekeepingRole = false;
            if (method_exists($user, 'roles')) {
                $isHousekeepingRole = $user->roles()->where(function ($q) {
                    $q->where('code', 'HOUSEKEEPING')->orWhere('name', 'Housekeeping');
                })->exists();
            }
            if (!$isHousekeepingRole && isset($user->role)) {
                $isHousekeepingRole = strtolower((string)$user->role) === 'housekeeping';
            }

            $isAdminOrManager = false;
            if (method_exists($user, 'roles')) {
                $isAdminOrManager = $user->roles()->where(function ($q) {
                    $q->whereIn('code', ['ADMIN', 'MANAGER', 'SUPER_ADMIN'])
                      ->orWhereIn('name', ['Admin', 'Manager', 'Super Admin']);
                })->exists();
            }
            if (!$isAdminOrManager && isset($user->role)) {
                $isAdminOrManager = in_array(strtolower((string)$user->role), ['admin', 'super-admin', 'manager']);
            }

            if ($isHousekeepingRole && !$isAdminOrManager) {
                if ($request->housekeeper_id !== null && (int)$request->housekeeper_id !== (int)$user->id) {
                    return response()->json([
                        'error' => 'Permission denied: Housekeeping staff cannot assign rooms to other staff members.'
                    ], 403);
                }
            }
        }

        if ($request->hasFile('image')) {
            $s3 = app(S3Service::class);
            if ($room->image) {
                $s3->deleteImage($room->image);
            }
            $upload = $s3->uploadImage($request->file('image')->getRealPath(), 'rooms');
            $room->image = $upload['url'];
        }

        $data = [
            'number' => $request->number ?? $room->number,
            'type' => $request->type ?? $room->type,
            'floor' => $request->floor ?? $room->floor,
            'capacity' => $request->capacity ?? $room->capacity,
            'price' => $request->price ?? $room->price,
            'status' => $request->status ?? $room->status,
        ];
        // Only touch description / amenities when the form sends them.
        if ($request->exists('type_km')) {
            $data['type_km'] = $request->input('type_km');
        }
        if ($request->exists('description')) {
            $data['description'] = $request->input('description');
        }
        if ($request->exists('description_km')) {
            $data['description_km'] = $request->input('description_km');
        }
        if ($request->exists('amenities')) {
            $data['amenities'] = $request->input('amenities') ?: [];
        }

        $room->update($data);

        return response()->json($room);
    }

    public function destroy($id)
    {
        $room = Room::find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        $hasActive = Reservations::where('room_id', $room->id)
            ->whereIn('status', ['Pending', 'Confirmed', 'Checked In'])
            ->exists();
        if ($hasActive) {
            $msg = 'Cannot delete a room that has active reservations (Pending, Confirmed or Checked In).';
            return response()->json(['error' => $msg, 'message' => $msg], 422);
        }

        if ($room->image) {
            $s3 = app(S3Service::class);
            $s3->deleteImage($room->image);
        }

        $room->delete();
        return response()->json(['message' => 'Room deleted successfully']);
    }

    /**
     * Fast status update (e.g. from housekeeping marking room clean/available).
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:available,occupied,cleaning,cleaned,inspected,maintenance',
        ]);

        $room = Room::find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        $user = auth('api')->user();
        $data = ['status' => $request->status];

        if ($request->status === 'cleaned') {
            $data['cleaned_at'] = Carbon::now();
            if (!$room->housekeeper_id && $user) {
                $data['housekeeper_id'] = $user->id;
            }
        } elseif ($request->status === 'available') {
            $data['inspected_at'] = Carbon::now();
            if ($user) {
                $data['inspector_id'] = $user->id;
            }
        }

        $room->update($data);
        $room->load(['housekeeper', 'inspector']);

        return response()->json([
            'message' => 'Room status updated successfully',
            'room' => $room,
        ]);
    }

    /**
     * Interactive Room Availability Calendar.
     * Returns booked dates and date ranges for calendar display.
     */
    public function availability(Request $request, $id)
    {
        $room = Room::find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        $month = $request->query('month'); // optional format: 'YYYY-MM'
        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $startDate = Carbon::parse($month . '-01')->startOfMonth();
            $endDate = Carbon::parse($month . '-01')->endOfMonth();
        } else {
            $startDate = Carbon::today();
            $endDate = Carbon::today()->addMonths(3)->endOfMonth();
        }

        $reservations = $room->reservations()
            ->whereIn('status', ['Pending', 'Confirmed', 'Checked In'])
            ->where('check_out', '>=', $startDate->toDateString())
            ->where('check_in', '<=', $endDate->toDateString())
            ->select('id', 'check_in', 'check_out', 'status')
            ->orderBy('check_in', 'asc')
            ->get();

        $bookedDates = [];
        $bookedRanges = [];

        foreach ($reservations as $res) {
            $cIn = Carbon::parse($res->check_in);
            $cOut = Carbon::parse($res->check_out);

            $bookedRanges[] = [
                'id' => $res->id,
                'check_in' => $cIn->toDateString(),
                'check_out' => $cOut->toDateString(),
                'status' => $res->status,
            ];

            // Every night the room is occupied (from check_in up to day before check_out)
            $curr = $cIn->copy();
            while ($curr->lt($cOut)) {
                $dateStr = $curr->toDateString();
                if (!in_array($dateStr, $bookedDates)) {
                    $bookedDates[] = $dateStr;
                }
                $curr->addDay();
            }
        }

        // Also include external iCal blocked dates
        $externalBlocks = \App\Models\RoomBlockedDate::where('room_id', $room->id)
            ->where('end_date', '>=', $startDate->toDateString())
            ->where('start_date', '<=', $endDate->toDateString())
            ->get();

        foreach ($externalBlocks as $block) {
            $bStart = Carbon::parse($block->start_date);
            $bEnd = Carbon::parse($block->end_date);
            $bookedRanges[] = [
                'id' => 'ical-' . $block->id,
                'check_in' => $bStart->toDateString(),
                'check_out' => $bEnd->toDateString(),
                'status' => 'External iCal',
            ];
            $curr = $bStart->copy();
            while ($curr->lt($bEnd)) {
                $dateStr = $curr->toDateString();
                if (!in_array($dateStr, $bookedDates)) {
                    $bookedDates[] = $dateStr;
                }
                $curr->addDay();
            }
        }

        return response()->json([
            'room_id' => $room->id,
            'room_number' => $room->number,
            'room_type' => $room->type,
            'price' => (float)$room->price,
            'status' => $room->status,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'booked_dates' => $bookedDates,
            'booked_ranges' => $bookedRanges,
        ]);
    }

    /**
     * Housekeeping update (status, staff assignment, cleaning notes).
     */
    public function updateHousekeeping(Request $request, $id)
    {
        $request->validate([
            'status' => 'nullable|in:available,occupied,cleaning,cleaned,inspected,maintenance',
            'housekeeper_id' => 'nullable|exists:users,id',
            'cleaning_notes' => 'nullable|string|max:1000',
        ]);

        $room = Room::find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        // Authorization: Housekeeping role can only self-assign or unassign, cannot assign other staff members
        $user = auth('api')->user();
        if ($user && $request->exists('housekeeper_id')) {
            $isHousekeepingRole = false;
            if (method_exists($user, 'roles')) {
                $isHousekeepingRole = $user->roles()->where(function ($q) {
                    $q->where('code', 'HOUSEKEEPING')->orWhere('name', 'Housekeeping');
                })->exists();
            }
            if (!$isHousekeepingRole && isset($user->role)) {
                $isHousekeepingRole = strtolower((string)$user->role) === 'housekeeping';
            }

            $isAdminOrManager = false;
            if (method_exists($user, 'roles')) {
                $isAdminOrManager = $user->roles()->where(function ($q) {
                    $q->whereIn('code', ['ADMIN', 'MANAGER', 'SUPER_ADMIN'])
                      ->orWhereIn('name', ['Admin', 'Manager', 'Super Admin']);
                })->exists();
            }
            if (!$isAdminOrManager && isset($user->role)) {
                $isAdminOrManager = in_array(strtolower((string)$user->role), ['admin', 'super-admin', 'manager']);
            }

            if ($isHousekeepingRole && !$isAdminOrManager) {
                if ($request->housekeeper_id !== null && (int)$request->housekeeper_id !== (int)$user->id) {
                    return response()->json([
                        'error' => 'Permission denied: Housekeeping staff cannot assign rooms to other staff members.'
                    ], 403);
                }
            }
        }

        $updates = [];
        if ($request->has('status')) {
            $updates['status'] = $request->status;
            if ($request->status === 'cleaned') {
                $updates['cleaned_at'] = Carbon::now();
            } elseif ($request->status === 'available') {
                $updates['inspected_at'] = Carbon::now();
            }
        }
        if ($request->exists('housekeeper_id')) {
            $updates['housekeeper_id'] = $request->housekeeper_id;
        }
        if ($request->exists('cleaning_notes')) {
            $updates['cleaning_notes'] = $request->cleaning_notes;
        }

        $room->update($updates);
        $room->load(['housekeeper', 'inspector']);

        return response()->json([
            'message' => 'Housekeeping details updated successfully',
            'room' => $room,
        ]);
    }

    /**
     * 5-Star Hotel Housekeeping Quality Inspection.
     * Supervisor inspects room (pass -> available, fail -> back to cleaning).
     */
    public function inspectRoom(Request $request, $id)
    {
        $request->validate([
            'action' => 'required|in:pass,fail',
            'inspection_notes' => 'nullable|string|max:1000',
            'checklist' => 'nullable|array',
        ]);

        $room = Room::find($id);
        if (!$room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        $user = auth('api')->user();
        $passed = $request->action === 'pass';

        $room->status = $passed ? 'available' : 'cleaning';
        $room->inspector_id = $user ? $user->id : null;
        $room->inspected_at = Carbon::now();
        $room->inspection_notes = $request->inspection_notes;
        $room->inspection_checklist = $request->checklist;
        $room->save();

        // Audit log
        try {
            ActivityLog::create([
                'user_id' => $user ? $user->id : null,
                'user_name' => $user ? $user->name : 'System',
                'method' => 'PUT',
                'path' => "/api/rooms/{$id}/inspect",
                'action' => $passed ? 'INSPECT_ROOM_PASS' : 'INSPECT_ROOM_FAIL',
                'subject' => "Room #{$room->number}",
                'payload' => [
                    'room_id' => $room->id,
                    'room_number' => $room->number,
                    'result' => $passed ? 'APPROVED_AVAILABLE' : 'FAILED_RE_CLEAN',
                    'notes' => $request->inspection_notes,
                    'checklist' => $request->checklist,
                ],
                'status_code' => 200,
                'ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            // Ignore audit log error
        }

        $room->load(['housekeeper', 'inspector']);

        return response()->json([
            'message' => $passed 
                ? "Room #{$room->number} inspected and approved for guest check-in."
                : "Room #{$room->number} failed inspection and sent back for re-cleaning.",
            'room' => $room,
        ]);
    }

    /**
     * List housekeeping staff members for assignment.
     */
    public function housekeepingStaff()
    {
        $staff = DB::table('users as u')
            ->join('user_role as ur', 'ur.user_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->leftJoin('profiles as prf', 'prf.user_id', '=', 'u.id')
            ->where(function ($q) {
                $q->where('r.code', 'HOUSEKEEPING')
                  ->orWhere('r.name', 'Housekeeping');
            })
            ->select('u.id', 'u.name', 'u.email', 'prf.image as avatar', 'r.name as role')
            ->get();

        if ($staff->isEmpty()) {
            $staff = DB::table('users as u')
                ->leftJoin('profiles as prf', 'prf.user_id', '=', 'u.id')
                ->select('u.id', 'u.name', 'u.email', 'prf.image as avatar')
                ->get();
        }

        return response()->json($staff);
    }

    /**
     * Return the signed QR concierge token for a room (Admin/Receptionist QR tent card).
     */
    public function qrToken($id, \App\Services\RoomQrTokenService $qrService)
    {
        $room = Room::findOrFail($id);

        return response()->json([
            'room_id' => $room->id,
            'room_number' => $room->number,
            'qr_token' => $qrService->generate((string) $room->number),
        ]);
    }

    /**
     * Public iCal (.ics) feed for Channel Manager sync (Booking.com / Agoda / Airbnb).
     */
    public function publicIcalFeed($id, string $token, \App\Services\IcalService $ical)
    {
        $room = Room::where('id', $id)->where('ical_token', $token)->firstOrFail();
        $ics = $ical->generateRoomIcs($room);

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="room-' . $room->number . '.ics"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * Admin: Get iCal export URL, import URL, and synced external blocked dates for a room.
     */
    public function icalSettings($id)
    {
        $room = Room::findOrFail($id);
        $token = $room->ensureIcalToken();
        $feedUrl = url("/api/public/rooms/{$room->id}/ical/{$token}.ics");

        $blockedDates = $room->blockedDates()
            ->where('end_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->get();

        return response()->json([
            'room_id' => $room->id,
            'room_number' => $room->number,
            'ical_feed_url' => $feedUrl,
            'ical_import_url' => $room->ical_import_url,
            'ical_last_synced_at' => $room->ical_last_synced_at,
            'blocked_dates' => $blockedDates,
        ]);
    }

    /**
     * Admin: Save import URL and/or sync external .ics calendar for a room.
     */
    public function syncIcal(Request $request, $id, \App\Services\IcalService $ical)
    {
        $room = Room::findOrFail($id);

        $validated = $request->validate([
            'ical_import_url' => ['nullable', 'url', 'max:500'],
            'regenerate_token' => ['nullable', 'boolean'],
        ]);

        if (!empty($validated['regenerate_token'])) {
            $room->ical_token = \Illuminate\Support\Str::random(32);
        } else {
            $room->ensureIcalToken();
        }

        if (array_key_exists('ical_import_url', $validated)) {
            $room->ical_import_url = $validated['ical_import_url'] ?: null;
        }
        $room->save();

        try {
            $result = $ical->syncRoomFromUrl($room);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Failed to sync external iCal feed.',
            ], 422);
        }

        $feedUrl = url("/api/public/rooms/{$room->id}/ical/{$room->ical_token}.ics");
        $blockedDates = $room->blockedDates()
            ->where('end_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->get();

        return response()->json([
            'message' => "Synced {$result['synced_count']} event(s) from iCal.",
            'synced_count' => $result['synced_count'],
            'ical_feed_url' => $feedUrl,
            'ical_import_url' => $room->ical_import_url,
            'ical_last_synced_at' => $room->ical_last_synced_at,
            'blocked_dates' => $blockedDates,
        ]);
    }
}
