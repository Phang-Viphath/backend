<?php

namespace App\Http\Controllers;

use App\Models\Guests;
use App\Models\Reservations;
use App\Models\Room;
use App\Models\Review;
use App\Models\ActivityLog;
use App\Notifications\ReservationStatusNotification;
use App\Services\BakongPaymentService;
use App\Services\ReservationLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ReservationsController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondsWithList;

    private const STATUSES = ['Pending', 'Confirmed', 'Checked In', 'Checked Out', 'Cancelled', 'No Show'];

    /** Statuses a guest is allowed to cancel from the client website. */
    private const GUEST_CANCELLABLE = ['Pending', 'Confirmed'];

    private TelegramController $telegramController;

    public function __construct(
        private ReservationLifecycleService $lifecycle,
        private BakongPaymentService $bakong,
    ) {
        $this->telegramController = new TelegramController();
    }

    /** True when the request is authenticated as an admin/staff user (auth:api). */
    private function isStaff(): bool
    {
        return auth('api')->check();
    }

    private function currentGuest(): ?Guests
    {
        $guest = auth('guest')->user();
        return $guest instanceof Guests ? $guest : null;
    }

    /**
     * Admin list. Optional: ?status=, ?search= (guest name/email, room number, id), ?per_page=
     */
    public function index(Request $request): JsonResponse
    {
        // Primary trigger is the scheduler (reservations:auto-status); this keeps data
        // fresh even when the cron job is not configured.
        $this->lifecycle->runAutoStatusUpdates();

        $query = Reservations::with([
            'guest',
            'room',
            'posOrders' => fn ($q) => $q->where('payment_status', 'charged_to_room')
                ->where('status', '!=', 'cancelled')
                ->with('items'),
        ])->latest();

        if ($guestId = $request->query('guest_id')) {
            $query->where('guest_id', $guestId);
        }
        if ($status = trim((string) $request->query('status', ''))) {
            if ($status === 'group_booking') {
                $query->whereNotNull('booking_group_id')->where('booking_group_id', '!=', '');
            } elseif ($status === 'pre_checked_in') {
                $query->whereNotNull('pre_checked_in_at');
            } elseif ($status === 'awaiting_pre_checkin') {
                $query->where('status', 'Confirmed')->whereNull('pre_checked_in_at');
            } elseif ($status !== 'all') {
                $statusMap = [
                    'pending'     => 'Pending',
                    'confirmed'   => 'Confirmed',
                    'checked-in'  => 'Checked In',
                    'checked-out' => 'Checked Out',
                    'cancelled'   => 'Cancelled',
                    'no-show'     => 'No Show',
                ];
                $query->where('status', $statusMap[strtolower($status)] ?? $status);
            }
        }
        if ($checkIn = trim((string) $request->query('check_in', ''))) {
            $query->whereDate('check_in', '>=', $checkIn);
        }
        if ($checkOut = trim((string) $request->query('check_out', ''))) {
            $query->whereDate('check_out', '<=', $checkOut);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($w) use ($search) {
                if (ctype_digit($search)) {
                    $w->orWhere('id', (int) $search);
                }
                $w->orWhere('booking_group_id', 'like', "%{$search}%")
                    ->orWhereHas('guest', fn ($g) => $g->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('room', fn ($r) => $r->where('number', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%"));
            });
        }

        return $this->respondList($request, $query);
    }

    /**
     * Reservation history of the authenticated guest.
     */
    public function publicHistory(Request $request): JsonResponse
    {
        $guest = $this->currentGuest();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $this->lifecycle->runAutoStatusUpdates();

        $query = Reservations::with(['room', 'review'])
            ->where('guest_id', $guest->id)
            ->latest();

        if ($request->filled('status') && strtolower((string) $request->query('status')) !== 'all') {
            $status = trim((string) $request->query('status'));
            $query->whereRaw('LOWER(status) = ?', [strtolower($status)]);
        }

        if ($request->filled('per_page')) {
            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
            return response()->json($query->paginate($perPage)->withQueryString());
        }

        return response()->json($query->get());
    }

    /**
     * Admin: create a reservation for any guest with any status.
     * Supports both single room and multi-room group reservations.
     */
    public function store(Request $request): JsonResponse
    {
        if ($request->has('room_ids') && is_array($request->input('room_ids')) && count($request->input('room_ids')) > 1) {
            return $this->storeBatchAdmin($request);
        }

        $validated = $request->validate([
            'guest_id'    => ['required', 'integer', 'exists:guests,id'],
            'room_id'     => ['required', 'integer', 'exists:rooms,id'],
            'check_in'    => ['required', 'date', 'date_format:Y-m-d'],
            'check_out'   => ['required', 'date', 'date_format:Y-m-d', 'after:check_in'],
            'status'      => ['sometimes', Rule::in(self::STATUSES)],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'add_ons'     => ['nullable', 'array'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->createReservation($validated);
    }

    /**
     * Admin: create a unified multi-room group reservation with a shared booking_group_id.
     */
    public function storeBatchAdmin(Request $request): JsonResponse
    {
        $this->lifecycle->runAutoStatusUpdates();

        $validated = $request->validate([
            'guest_id'         => ['required', 'integer', 'exists:guests,id'],
            'room_ids'         => ['required', 'array', 'min:2', 'max:10'],
            'room_ids.*'       => ['required', 'integer', 'exists:rooms,id', 'distinct'],
            'check_in'         => ['required', 'date', 'date_format:Y-m-d'],
            'check_out'        => ['required', 'date', 'date_format:Y-m-d', 'after:check_in'],
            'status'           => ['sometimes', Rule::in(self::STATUSES)],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ]);

        $guest = Guests::findOrFail($validated['guest_id']);
        $status = $validated['status'] ?? 'Confirmed';
        $bookingGroupId = 'GRP-' . date('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6));

        try {
            return DB::transaction(function () use ($validated, $guest, $status, $bookingGroupId) {
                $created = [];
                $batchCount = count($validated['room_ids']);
                $pricingService = app(\App\Services\DynamicPricingService::class);

                foreach ($validated['room_ids'] as $idx => $roomId) {
                    $room = Room::lockForUpdate()->findOrFail($roomId);
                    $overlapping = Reservations::where('room_id', $room->id)
                        ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
                        ->whereDate('check_in', '<', $validated['check_out'])
                        ->whereDate('check_out', '>', $validated['check_in'])
                        ->exists();

                    if ($overlapping) {
                        throw new \Exception("Room #{$room->number} is already booked for the selected dates.");
                    }

                    $pricingCalc = $pricingService->calculateRoomStay($room, $validated['check_in'], $validated['check_out']);
                    $roomSubtotal = (float) $pricingCalc['adjusted_subtotal'];

                    $res = Reservations::create([
                        'guest_id'             => $guest->id,
                        'room_id'              => $room->id,
                        'check_in'             => $validated['check_in'],
                        'check_out'            => $validated['check_out'],
                        'status'               => $status,
                        'total'                => $roomSubtotal,
                        'booking_group_id'     => $bookingGroupId,
                        'is_primary_group_res' => ($idx === 0),
                        'special_requests'     => $validated['special_requests'] ?? null,
                    ]);

                    $res->load(['guest', 'room']);
                    $this->lifecycle->syncRoomStatus($room->id, $status);
                    $created[] = $res;
                }

                $this->lifecycle->syncHistoryForGuest($guest->id);
                $primary = $created[0];
                $primary->load(['guest', 'room', 'groupReservations']);

                ActivityLog::create([
                    'user_id'     => auth('api')->id(),
                    'user_name'   => auth('api')->user()?->name ?? 'Admin',
                    'method'      => 'POST',
                    'path'        => '/api/reservations/batch',
                    'action'      => 'create_group_booking',
                    'subject'     => "Created Multi-Room Group Booking {$bookingGroupId} with {$batchCount} rooms for {$guest->name}.",
                    'status_code' => 201,
                    'ip'          => request()?->ip(),
                ]);

                return response()->json([
                    'message' => "Successfully created group booking {$bookingGroupId} with {$batchCount} rooms.",
                    'booking_group_id' => $bookingGroupId,
                    'reservations' => $created,
                    'primary' => $primary,
                ], 201);
            });
        } catch (\Throwable $e) {
            Log::error('Admin batch booking failed: ' . $e->getMessage());
            return response()->json(['message' => $e->getMessage() ?: 'Failed to create group reservation.'], 422);
        }
    }

    /**
     * Client website: the authenticated guest books a room. Always starts as "Pending"
     * until the payment is verified.
     */
    public function storePublic(Request $request): JsonResponse
    {
        $guest = $this->currentGuest();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'room_id'          => ['required', 'integer', 'exists:rooms,id'],
            'check_in'         => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out'        => ['required', 'date', 'date_format:Y-m-d', 'after:check_in'],
            'coupon_code'      => ['nullable', 'string', 'max:50'],
            'points_to_redeem' => ['nullable', 'integer', 'min:0'],
            'add_ons'          => ['nullable', 'array'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
            'payment_option'   => ['nullable', 'string', Rule::in(['full', 'deposit_50'])],
        ]);

        $validated['guest_id'] = $guest->id;
        $validated['status'] = 'Pending';

        return $this->createReservation($validated);
    }

    /**
     * Multi-Room Cart Booking for Client Website.
     * Books multiple rooms in one unified cart, generating a single batch total and payment.
     */
    public function storeBatchPublic(Request $request): JsonResponse
    {
        $guest = $this->currentGuest();
        if (!$guest) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'rooms'            => ['required', 'array', 'min:1', 'max:10'],
            'rooms.*.room_id'  => ['required', 'integer', 'exists:rooms,id'],
            'rooms.*.check_in' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:today'],
            'rooms.*.check_out'=> ['required', 'date', 'date_format:Y-m-d'],
            'rooms.*.add_ons'  => ['nullable', 'array'],
            'coupon_code'      => ['nullable', 'string', 'max:50'],
            'points_to_redeem' => ['nullable', 'integer', 'min:0'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
            'payment_option'   => ['nullable', 'string', Rule::in(['full', 'deposit_50'])],
        ]);

        $this->lifecycle->runAutoStatusUpdates();

        try {
            return DB::transaction(function () use ($validated, $guest) {
                $bookingGroupId = 'GRP-' . date('ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6));
                $createdReservations = [];
                $batchRoomSubtotals = [];
                $batchTotalBeforeDiscount = 0.0;

                // 1. Validate dates and overlaps for each room
                foreach ($validated['rooms'] as $idx => $roomItem) {
                    $cIn = Carbon::parse($roomItem['check_in']);
                    $cOut = Carbon::parse($roomItem['check_out']);
                    if ($cOut->lte($cIn)) {
                        return response()->json([
                            'message' => "Check-out date must be after check-in date for room #" . ($idx + 1)
                        ], 422);
                    }

                    $room = Room::lockForUpdate()->findOrFail($roomItem['room_id']);

                    $overlapping = Reservations::where('room_id', $room->id)
                        ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
                        ->whereDate('check_in', '<', $roomItem['check_out'])
                        ->whereDate('check_out', '>', $roomItem['check_in'])
                        ->exists();

                    if ($overlapping || \App\Services\IcalService::hasBlockedOverlap($room->id, $roomItem['check_in'], $roomItem['check_out'])) {
                        return response()->json([
                            'message' => "Room #{$room->number} ({$room->type}) is already booked for the selected dates."
                        ], 422);
                    }

                    // Dynamic seasonal / weekend rate
                    $pricingService = app(\App\Services\DynamicPricingService::class);
                    $pricingCalc = $pricingService->calculateRoomStay($room, $roomItem['check_in'], $roomItem['check_out']);
                    $roomSubtotal = (float) $pricingCalc['adjusted_subtotal'];

                    // Add-ons
                    $addOnsTotal = 0.0;
                    $addOnsList = $roomItem['add_ons'] ?? [];
                    if (is_array($addOnsList)) {
                        foreach ($addOnsList as $addon) {
                            $price = (float) ($addon['price'] ?? 0);
                            $qty = max(1, (int) ($addon['qty'] ?? 1));
                            $addOnsTotal += $price * $qty;
                        }
                    }

                    $lineTotal = $roomSubtotal + $addOnsTotal;
                    $batchTotalBeforeDiscount += $lineTotal;

                    $batchRoomSubtotals[] = [
                        'room' => $room,
                        'check_in' => $roomItem['check_in'],
                        'check_out' => $roomItem['check_out'],
                        'room_subtotal' => $roomSubtotal,
                        'add_ons' => $addOnsList,
                        'line_total' => $lineTotal,
                    ];
                }

                // 2. VIP Loyalty Tier discount calculation for guest
                $lockedGuest = Guests::lockForUpdate()->find($guest->id) ?? $guest;
                $loyaltyService = app(\App\Services\LoyaltyService::class);
                $guestLoyalty = $loyaltyService->getGuestLoyaltySummary($lockedGuest);
                $loyaltyPercent = (int) ($guestLoyalty['discount_percent'] ?? 0);
                $loyaltyTierApplied = $loyaltyPercent > 0 ? $guestLoyalty['tier'] : null;

                // 3. Coupon discount across batch
                $couponDiscountTotal = 0.0;
                $appliedCouponCode = null;
                if (!empty($validated['coupon_code'])) {
                    $code = strtoupper(trim($validated['coupon_code']));
                    $coupon = \App\Models\Coupon::where('code', $code)->first();
                    if ($coupon && $coupon->isValidForAmount($batchTotalBeforeDiscount)) {
                        $couponDiscountTotal = $coupon->calculateDiscount($batchTotalBeforeDiscount);
                        $appliedCouponCode = $coupon->code;
                        $coupon->increment('used_count');
                    }
                }

                // 3b. Loyalty Points Redemption across batch
                $batchTotalLoyalty = 0.0;
                foreach ($batchRoomSubtotals as $item) {
                    if ($loyaltyPercent > 0) {
                        $batchTotalLoyalty += round($item['room_subtotal'] * ($loyaltyPercent / 100), 2);
                    }
                }
                $remainingBatchPayable = max(0, round($batchTotalBeforeDiscount - $batchTotalLoyalty - $couponDiscountTotal, 2));
                $requestedPoints = (int) ($validated['points_to_redeem'] ?? 0);
                $pointsCalc = $loyaltyService->calculatePointsRedemption($lockedGuest, $requestedPoints, $remainingBatchPayable);
                $totalPointsRedeemed = (int) $pointsCalc['points_redeemed'];
                $totalPointsDiscount = (float) $pointsCalc['discount_amount'];

                $batchCount = count($batchRoomSubtotals);
                $couponPerRoom = $batchCount > 0 ? round($couponDiscountTotal / $batchCount, 2) : 0.0;

                // 4. Create reservations with loyalty & coupon breakdown
                foreach ($batchRoomSubtotals as $idx => $item) {
                    $room = $item['room'];
                    $roomLoyaltyDiscount = $loyaltyPercent > 0
                        ? round($item['room_subtotal'] * ($loyaltyPercent / 100), 2)
                        : 0.0;

                    $roomCouponDiscount = ($idx === $batchCount - 1)
                        ? max(0, round($couponDiscountTotal - ($couponPerRoom * ($batchCount - 1)), 2))
                        : $couponPerRoom;

                    // Apply points redemption on primary reservation (idx === 0) to keep integer points exact
                    $roomPointsRedeemed = ($idx === 0) ? $totalPointsRedeemed : 0;
                    $roomPointsDiscount = ($idx === 0) ? $totalPointsDiscount : 0.0;

                    $roomTotalDiscount = $roomLoyaltyDiscount + $roomCouponDiscount + $roomPointsDiscount;
                    $roomFinalTotal = max(0, round($item['line_total'] - $roomTotalDiscount, 2));

                    $res = Reservations::create([
                        'booking_group_id'        => $bookingGroupId,
                        'is_primary_group_res'    => ($idx === 0),
                        'guest_id'                => $guest->id,
                        'room_id'                 => $room->id,
                        'check_in'                => $item['check_in'],
                        'check_out'               => $item['check_out'],
                        'status'                  => 'Pending',
                        'total'                   => $roomFinalTotal,
                        'payment_option'          => ($validated['payment_option'] ?? 'full'),
                        'deposit_amount'          => (($validated['payment_option'] ?? 'full') === 'deposit_50') ? round($roomFinalTotal * 0.5, 2) : 0,
                        'coupon_code'             => $appliedCouponCode,
                        'discount_amount'         => $roomCouponDiscount,
                        'loyalty_discount_amount' => $roomLoyaltyDiscount,
                        'loyalty_tier_applied'    => $loyaltyTierApplied,
                        'points_redeemed'         => $roomPointsRedeemed,
                        'points_discount_amount'  => $roomPointsDiscount,
                        'add_ons'                 => !empty($item['add_ons']) ? $item['add_ons'] : null,
                        'special_requests'        => $validated['special_requests'] ?? null,
                    ]);

                    $res->load(['guest', 'room']);
                    $this->lifecycle->syncRoomStatus($room->id, 'Pending');
                    $createdReservations[] = $res;
                }

                $primary = $createdReservations[0];
                $primaryBatchTotal = round((float) collect($createdReservations)->sum('total'), 2);

                $loyaltyService->getGuestLoyaltySummary($lockedGuest);
                $this->lifecycle->syncHistoryForGuest($guest->id);
                $this->telegramController->sendReservationNotification($primary->toArray());
                $this->lifecycle->notifyGuest($primary);

                $primary->load(['guest', 'room', 'groupReservations']);
                $primary->batch_total = $primaryBatchTotal;
                $primary->payable_amount = (($validated['payment_option'] ?? 'full') === 'deposit_50')
                    ? round($primaryBatchTotal * 0.5, 2)
                    : $primaryBatchTotal;
                $primary->batch_count = $batchCount;

                return response()->json($primary, 201);
            });
        } catch (\Throwable $e) {
            Log::error('Batch booking failed: ' . $e->getMessage());
            return response()->json([
                'message' => $e->getMessage() ?: 'Failed to create multi-room reservation.'
            ], 422);
        }
    }

    private function createReservation(array $validated): JsonResponse
    {
        $this->lifecycle->runAutoStatusUpdates();

        try {
            return DB::transaction(function () use ($validated) {
                $room = Room::lockForUpdate()->findOrFail($validated['room_id']);

                $overlapping = Reservations::where('room_id', $room->id)
                    ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
                    ->whereDate('check_in', '<', $validated['check_out'])
                    ->whereDate('check_out', '>', $validated['check_in'])
                    ->exists();

                if ($overlapping || \App\Services\IcalService::hasBlockedOverlap($room->id, $validated['check_in'], $validated['check_out'])) {
                    return response()->json([
                        'message' => 'This room is not available for the selected dates.'
                    ], 422);
                }

                $checkIn  = Carbon::parse($validated['check_in']);
                $checkOut = Carbon::parse($validated['check_out']);
                $nights   = max(1, $checkIn->diffInDays($checkOut));

                // Dynamic seasonal / weekend pricing calculation
                $pricingService = app(\App\Services\DynamicPricingService::class);
                $pricingCalc = $pricingService->calculateRoomStay($room, $validated['check_in'], $validated['check_out']);
                $roomSubtotal = (float) $pricingCalc['adjusted_subtotal'];

                // Add-ons subtotal
                $addOnsTotal = 0.0;
                $addOnsList = $validated['add_ons'] ?? [];
                if (is_array($addOnsList)) {
                    foreach ($addOnsList as $addon) {
                        $price = (float) ($addon['price'] ?? 0);
                        $qty = max(1, (int) ($addon['qty'] ?? 1));
                        $addOnsTotal += $price * $qty;
                    }
                }

                $subtotal = $roomSubtotal + $addOnsTotal;

                // 1. VIP Loyalty Tier discount calculation
                $loyaltyDiscount = 0.0;
                $loyaltyTierApplied = null;
                $pointsRedeemed = 0;
                $pointsDiscount = 0.0;
                $guestModel = Guests::lockForUpdate()->find($validated['guest_id']) ?? auth('guest')->user();
                $loyaltyService = app(\App\Services\LoyaltyService::class);
                if ($guestModel) {
                    $loyaltyResult = $loyaltyService->calculateLoyaltyDiscount($guestModel, $roomSubtotal);
                    $loyaltyDiscount = (float) ($loyaltyResult['discount_amount'] ?? 0);
                    if ($loyaltyDiscount > 0) {
                        $loyaltyTierApplied = $loyaltyResult['tier'];
                    }
                }

                // 2. Coupon / Promo code discount calculation (applied to remaining amount)
                $couponDiscount = 0.0;
                $appliedCouponCode = null;
                $subtotalAfterLoyalty = max(0, $subtotal - $loyaltyDiscount);
                if (!empty($validated['coupon_code'])) {
                    $code = strtoupper(trim($validated['coupon_code']));
                    $coupon = \App\Models\Coupon::where('code', $code)->first();
                    if ($coupon && $coupon->isValidForAmount($subtotalAfterLoyalty)) {
                        $couponDiscount = $coupon->calculateDiscount($subtotalAfterLoyalty);
                        $appliedCouponCode = $coupon->code;
                        $coupon->increment('used_count');
                    }
                }

                // 3. Loyalty Points Redemption
                $remainingAfterCoupon = max(0, round($subtotalAfterLoyalty - $couponDiscount, 2));
                $requestedPoints = (int) ($validated['points_to_redeem'] ?? 0);
                if ($guestModel && $requestedPoints > 0) {
                    $pointsCalc = $loyaltyService->calculatePointsRedemption($guestModel, $requestedPoints, $remainingAfterCoupon);
                    $pointsRedeemed = (int) $pointsCalc['points_redeemed'];
                    $pointsDiscount = (float) $pointsCalc['discount_amount'];
                }

                $totalDiscount = $loyaltyDiscount + $couponDiscount + $pointsDiscount;
                $finalTotal = max(0, round($subtotal - $totalDiscount, 2));

                $status = $this->lifecycle->resolveConfirmedStatus(
                    $validated['status'] ?? 'Pending',
                    $validated['check_in']
                );

                $paymentOption = $validated['payment_option'] ?? 'full';
                $reservation = Reservations::create([
                    'guest_id'                => $validated['guest_id'],
                    'room_id'                 => $room->id,
                    'check_in'                => $validated['check_in'],
                    'check_out'               => $validated['check_out'],
                    'status'                  => $status,
                    'total'                   => $finalTotal,
                    'payment_option'          => $paymentOption,
                    'deposit_amount'          => $paymentOption === 'deposit_50' ? round($finalTotal * 0.5, 2) : 0,
                    'coupon_code'             => $appliedCouponCode,
                    'discount_amount'         => $couponDiscount,
                    'loyalty_discount_amount' => $loyaltyDiscount,
                    'loyalty_tier_applied'    => $loyaltyTierApplied,
                    'points_redeemed'         => $pointsRedeemed,
                    'points_discount_amount'  => $pointsDiscount,
                    'add_ons'                 => !empty($addOnsList) ? $addOnsList : null,
                    'special_requests'        => $validated['special_requests'] ?? null,
                ]);

                if ($guestModel) {
                    $loyaltyService->getGuestLoyaltySummary($guestModel);
                }

                $reservation->load(['guest', 'room']);

                $this->telegramController->sendReservationNotification($reservation->toArray());

                $this->lifecycle->syncRoomStatus($room->id, $reservation->status);
                $this->lifecycle->syncHistoryForGuest($reservation->guest_id);
                $this->lifecycle->notifyGuest($reservation);

                $reservation->payable_amount = $paymentOption === 'deposit_50'
                    ? round($finalTotal * 0.5, 2)
                    : $finalTotal;

                return response()->json($reservation, 201);
            });
        } catch (ModelNotFoundException $e) {
            return response()->json(['message' => 'Resource not found'], 404);
        } catch (\Exception $e) {
            Log::error('Failed to create reservation: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create reservation'], 500);
        }
    }

    /**
     * Fast walk-in registration at Front Desk.
     * Combines guest lookup/creation, room assignment, deposit collection,
     * immediate Check-In status, and room status sync in a single atomic transaction.
     */
    public function walkIn(Request $request): JsonResponse
    {
        $isGroup = $request->has('room_ids') && is_array($request->input('room_ids')) && count($request->input('room_ids')) > 1;

        $rules = [
            'guest_name'       => ['required', 'string', 'max:150'],
            'phone'            => ['required', 'string', 'max:50'],
            'email'            => ['nullable', 'email', 'max:150'],
            'id_card_type'     => ['nullable', 'string', 'in:National ID,Passport,Driver License,Other'],
            'id_card_number'   => ['nullable', 'string', 'max:100'],
            'nationality'      => ['nullable', 'string', 'max:100'],
            'check_in'         => ['required', 'date', 'date_format:Y-m-d'],
            'check_out'        => ['required', 'date', 'date_format:Y-m-d', 'after:check_in'],
            'deposit_amount'   => ['nullable', 'numeric', 'min:0'],
            'payment_method'   => ['nullable', 'in:Cash,Bakong KHQR'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ];

        if ($isGroup) {
            $rules['room_ids']   = ['required', 'array', 'min:2', 'max:10'];
            $rules['room_ids.*'] = ['required', 'integer', 'exists:rooms,id', 'distinct'];
        } else {
            $rules['room_id']    = ['required', 'integer', 'exists:rooms,id'];
        }

        $validated = $request->validate($rules);
        $this->lifecycle->runAutoStatusUpdates();

        try {
            return DB::transaction(function () use ($validated, $request, $isGroup) {
                $roomIds = $isGroup ? $validated['room_ids'] : [$validated['room_id']];
                $rooms = [];

                foreach ($roomIds as $rid) {
                    $room = Room::lockForUpdate()->findOrFail($rid);
                    $overlapping = Reservations::where('room_id', $room->id)
                        ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
                        ->whereDate('check_in', '<', $validated['check_out'])
                        ->whereDate('check_out', '>', $validated['check_in'])
                        ->exists();

                    if ($overlapping) {
                        return response()->json([
                            'message' => "Room #{$room->number} is already booked or occupied for the selected dates."
                        ], 422);
                    }
                    $rooms[] = $room;
                }

                // 1. Guest lookup or auto-creation
                $cleanPhone = trim($validated['phone']);
                $guest = Guests::where('phone', $cleanPhone)->first();

                if (!$guest && !empty($validated['email'])) {
                    $guest = Guests::where('email', trim($validated['email']))->first();
                }

                $staffName = $request->user()?->name ?? 'Front Desk Staff';

                if ($guest) {
                    $updateFields = [
                        'name' => $validated['guest_name'],
                        'id_verified_at' => now(),
                        'id_verified_by' => $staffName,
                    ];
                    if (!empty($validated['id_card_type'])) $updateFields['id_card_type'] = $validated['id_card_type'];
                    if (!empty($validated['id_card_number'])) $updateFields['id_card_number'] = $validated['id_card_number'];
                    if (!empty($validated['nationality'])) $updateFields['nationality'] = $validated['nationality'];
                    $guest->update($updateFields);
                } else {
                    $cleanDigits = preg_replace('/\D/', '', $cleanPhone) ?: time();
                    $email = !empty($validated['email'])
                        ? trim($validated['email'])
                        : ("walkin.{$cleanDigits}." . time() . "@battambanghotel.com");

                    $guest = Guests::create([
                        'name'           => $validated['guest_name'],
                        'phone'          => $cleanPhone,
                        'email'          => $email,
                        'password'       => bcrypt(\Illuminate\Support\Str::random(16)),
                        'id_card_type'   => $validated['id_card_type'] ?? 'National ID',
                        'id_card_number' => $validated['id_card_number'] ?? null,
                        'nationality'    => $validated['nationality'] ?? 'Cambodian',
                        'id_verified_at' => now(),
                        'id_verified_by' => $staffName,
                    ]);
                }

                $nights = max(1, Carbon::parse($validated['check_in'])->diffInDays(Carbon::parse($validated['check_out'])));
                $depositTotal = isset($validated['deposit_amount']) ? (float) $validated['deposit_amount'] : 20.00;
                $pricingService = app(\App\Services\DynamicPricingService::class);

                $bookingGroupId = $isGroup
                    ? ('GRP-' . date('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6)))
                    : null;

                $createdReservations = [];

                foreach ($rooms as $idx => $room) {
                    $subtotal = (float) $room->price * $nights;
                    try {
                        $pricingCalc = $pricingService->calculateRoomStay($room, $validated['check_in'], $validated['check_out']);
                        if (!empty($pricingCalc['adjusted_subtotal'])) {
                            $subtotal = (float) $pricingCalc['adjusted_subtotal'];
                        }
                    } catch (\Throwable $pe) {
                        Log::warning('Dynamic pricing in walkIn fallback: ' . $pe->getMessage());
                    }

                    $res = Reservations::create([
                        'guest_id'             => $guest->id,
                        'room_id'              => $room->id,
                        'check_in'             => $validated['check_in'],
                        'check_out'            => $validated['check_out'],
                        'status'               => 'Checked In',
                        'total'                => round($subtotal, 2),
                        'deposit_amount'       => ($idx === 0 ? $depositTotal : 0),
                        'booking_group_id'     => $bookingGroupId,
                        'is_primary_group_res' => $isGroup ? ($idx === 0) : false,
                        'actual_checkin_at'    => now(),
                        'settlement_payment_method' => $validated['payment_method'] ?? 'Cash',
                        'special_requests'     => $validated['special_requests'] ?? ($isGroup ? 'Group Walk-In' : 'Walk-In Guest Registration'),
                        'settlement_notes'     => 'Checked in immediately via Front Desk Walk-In by ' . $staffName,
                    ]);

                    $res->load(['guest', 'room']);
                    $room->update(['status' => 'occupied']);
                    $createdReservations[] = $res;
                }

                $primary = $createdReservations[0];

                try {
                    $this->telegramController->sendReservationNotification($primary->toArray());
                } catch (\Throwable $t) {
                    Log::warning('Telegram notification error: ' . $t->getMessage());
                }

                $this->lifecycle->syncHistoryForGuest($guest->id);

                if ($isGroup) {
                    ActivityLog::create([
                        'user_id'     => auth('api')->id(),
                        'user_name'   => auth('api')->user()?->name ?? 'Admin',
                        'method'      => 'POST',
                        'path'        => '/api/reservations/walk-in',
                        'action'      => 'walk_in_group',
                        'subject'     => "Multi-Room Group Walk-In {$bookingGroupId} with " . count($rooms) . " rooms for {$guest->name}.",
                        'status_code' => 201,
                        'ip'          => request()?->ip(),
                    ]);

                    return response()->json([
                        'message' => "Group Walk-In successful! " . count($rooms) . " rooms are Checked In under group {$bookingGroupId}.",
                        'booking_group_id' => $bookingGroupId,
                        'reservations' => $createdReservations,
                        'reservation' => $primary,
                    ], 201);
                }

                return response()->json([
                    'message' => "Guest {$guest->name} successfully checked into Room #{$rooms[0]->number}",
                    'reservation' => $primary,
                ], 201);
            });
        } catch (\Exception $e) {
            Log::error('Walk-in check-in failed: ' . $e->getMessage());
            return response()->json(['message' => 'Walk-in registration failed: ' . $e->getMessage()], 500);
        }
    }

    public function show($id): JsonResponse
    {
        try {
            $reservation = Reservations::with(['guest', 'room', 'addOns', 'roomTransfers'])->findOrFail($id);
            if ($reservation->booking_group_id) {
                $reservation->group_reservations = Reservations::with(['room'])
                    ->where('booking_group_id', $reservation->booking_group_id)
                    ->get();
            }
            return response()->json($reservation);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Reservation not found'], 404);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'guest_id'  => ['sometimes', 'integer', 'exists:guests,id'],
            'room_id'   => ['sometimes', 'integer', 'exists:rooms,id'],
            'check_in'  => ['sometimes', 'date', 'date_format:Y-m-d'],
            'check_out' => ['sometimes', 'date', 'date_format:Y-m-d', 'after:check_in'],
            'status'    => ['sometimes', Rule::in(self::STATUSES)],
        ]);

        try {
            return DB::transaction(function () use ($validated, $id) {
                $reservation = Reservations::with('room')->findOrFail($id);
                $oldStatus = $reservation->status;
                $oldGuestId = $reservation->guest_id;
                $oldRoomId = $reservation->room_id;

                $newRoomId = $validated['room_id'] ?? $reservation->room_id;
                $newCheckIn  = $validated['check_in']  ?? $reservation->check_in;
                $newCheckOut = $validated['check_out'] ?? $reservation->check_out;

                if (Carbon::parse($newCheckOut)->lte(Carbon::parse($newCheckIn))) {
                    return response()->json(['message' => 'Check-out must be after check-in.'], 422);
                }

                if (isset($validated['check_in']) || isset($validated['check_out']) || isset($validated['room_id'])) {
                    $overlapping = Reservations::where('room_id', $newRoomId)
                        ->where('id', '!=', $reservation->id)
                        ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
                        ->whereDate('check_in', '<', $newCheckOut)
                        ->whereDate('check_out', '>', $newCheckIn)
                        ->exists();

                    if ($overlapping) {
                        return response()->json(['message' => 'Room not available for new dates'], 422);
                    }

                    $roomForPrice = Room::findOrFail($newRoomId);
                    $nights = max(1, Carbon::parse($newCheckIn)->diffInDays(Carbon::parse($newCheckOut)));
                    $validated['total'] = (float) $roomForPrice->price * $nights;
                }

                if (isset($validated['status'])) {
                    $validated['status'] = $this->lifecycle->resolveConfirmedStatus($validated['status'], $newCheckIn);
                }

                $reservation->update($validated);
                $reservation->refresh()->load(['guest', 'room']);

                $newStatus = $reservation->status;

                if (isset($validated['status']) && $oldStatus !== $newStatus) {
                    $this->telegramController->sendStatusUpdateNotification(
                        $reservation->toArray(),
                        $oldStatus
                    );
                    $this->lifecycle->notifyGuest($reservation);
                }

                if ($oldRoomId && $oldRoomId !== $reservation->room_id) {
                    Room::where('id', $oldRoomId)->update(['status' => 'available']);
                }

                $this->lifecycle->syncRoomStatus($reservation->room_id, $newStatus);
                if ($newStatus === 'Checked Out' && $oldStatus !== 'Checked Out') {
                    $this->lifecycle->sendReviewRequestIfEligible($reservation);
                }

                if (($validated['status'] ?? null) === 'Cancelled' && $oldStatus !== 'Cancelled') {
                    $this->telegramController->sendCancellationNotification($reservation->toArray());
                }

                $this->lifecycle->syncHistoryForGuest($oldGuestId);
                if ($reservation->guest_id !== $oldGuestId) {
                    $this->lifecycle->syncHistoryForGuest($reservation->guest_id);
                }

                return response()->json($reservation);
            });
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Reservation not found'], 404);
        } catch (\Exception $e) {
            Log::error('Failed to update reservation: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to update reservation'], 500);
        }
    }

    public function destroy($id): JsonResponse
    {
        try {
            $reservation = Reservations::findOrFail($id);

            return DB::transaction(function () use ($reservation) {
                $roomId = $reservation->room_id;
                $guestId = $reservation->guest_id;

                // 1. Delete associated foreign-key dependent records to avoid constraint errors
                \App\Models\Historys::where('reservation_id', $reservation->id)->delete();
                \App\Models\HotelNotification::where('reservation_id', $reservation->id)->delete();
                \App\Models\GuestServiceRequest::where('reservation_id', $reservation->id)->delete();
                \App\Models\Review::where('reservation_id', $reservation->id)->delete();

                // 2. Permanently delete the reservation record
                $reservation->delete();

                // 3. Free up room if it was occupied/reserved by this reservation
                if ($roomId) {
                    $hasOtherActive = Reservations::where('room_id', $roomId)
                        ->whereIn(DB::raw('LOWER(status)'), ['confirmed', 'checked-in', 'checked in'])
                        ->exists();
                    if (!$hasOtherActive) {
                        Room::where('id', $roomId)->update(['status' => 'Available']);
                    }
                }

                // 4. Resync guest history stats
                if ($guestId) {
                    $this->lifecycle->syncHistoryForGuest($guestId);
                }

                return response()->json(['message' => 'Reservation deleted successfully']);
            });
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Reservation not found'], 404);
        } catch (\Exception $e) {
            Log::error('Failed to delete reservation: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to delete reservation: ' . $e->getMessage()], 500);
        }
    }

    private function cancelReservation(Reservations $reservation): JsonResponse
    {
        try {
            return DB::transaction(function () use ($reservation) {
                $reservationData = $reservation->load(['guest', 'room'])->toArray();

                $reservation->update(['status' => 'Cancelled']);

                $this->telegramController->sendCancellationNotification($reservationData);

                $this->lifecycle->syncRoomStatus($reservation->room_id, 'Cancelled');
                $this->lifecycle->syncHistoryForGuest($reservation->guest_id);
                $this->lifecycle->notifyGuest($reservation);

                return response()->json(['message' => 'Reservation cancelled successfully']);
            });
        } catch (\Exception $e) {
            Log::error('Failed to cancel reservation: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to cancel reservation'], 500);
        }
    }

    /**
     * Cancel from the client website (guest, only own Pending/Confirmed reservations)
     * or from the admin panel (staff, any reservation).
     */
    public function cancelPublic($id): JsonResponse
    {
        $reservation = Reservations::find($id);
        if (!$reservation) {
            return response()->json(['message' => 'Reservation not found'], 404);
        }

        if (!$this->isStaff()) {
            $guest = $this->currentGuest();
            if (!$guest || $reservation->guest_id !== $guest->id) {
                return response()->json(['message' => 'Reservation not found'], 404);
            }
            if (!in_array($reservation->status, self::GUEST_CANCELLABLE, true)) {
                return response()->json([
                    'message' => "A reservation with status '{$reservation->status}' cannot be cancelled.",
                ], 422);
            }
        }

        if ($reservation->status === 'Cancelled') {
            return response()->json(['message' => 'Reservation is already cancelled.']);
        }

        return $this->cancelReservation($reservation);
    }

    /**
     * Allow guest (for own Pending/Confirmed reservations) or staff to reschedule dates.
     */
    public function reschedulePublic(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'check_in'  => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'date_format:Y-m-d', 'after:check_in'],
        ]);

        $reservation = Reservations::find($id);
        if (!$reservation) {
            return response()->json(['message' => 'Reservation not found'], 404);
        }

        if (!$this->isStaff()) {
            $guest = $this->currentGuest();
            if (!$guest || $reservation->guest_id !== $guest->id) {
                return response()->json(['message' => 'Reservation not found'], 404);
            }
            if (!in_array($reservation->status, self::GUEST_CANCELLABLE, true)) {
                return response()->json([
                    'message' => "A reservation with status '{$reservation->status}' cannot be rescheduled.",
                ], 422);
            }
        }

        try {
            return DB::transaction(function () use ($reservation, $validated) {
                $lockedRes = Reservations::lockForUpdate()->findOrFail($reservation->id);
                $room = Room::lockForUpdate()->findOrFail($lockedRes->room_id);

                $overlapping = Reservations::where('room_id', $room->id)
                    ->where('id', '!=', $lockedRes->id)
                    ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
                    ->whereDate('check_in', '<', $validated['check_out'])
                    ->whereDate('check_out', '>', $validated['check_in'])
                    ->exists();

                if ($overlapping) {
                    return response()->json([
                        'message' => 'This room is not available for the selected new dates.',
                    ], 422);
                }

                $oldTotal = (float) $lockedRes->total;

                $pricingService = app(\App\Services\DynamicPricingService::class);
                $pricingCalc = $pricingService->calculateRoomStay($room, $validated['check_in'], $validated['check_out']);
                $roomSubtotal = (float) $pricingCalc['adjusted_subtotal'];

                $addOnsTotal = 0.0;
                $addOnsList = is_array($lockedRes->add_ons) ? $lockedRes->add_ons : [];
                foreach ($addOnsList as $addon) {
                    $price = (float) ($addon['price'] ?? 0);
                    $qty = max(1, (int) ($addon['qty'] ?? 1));
                    $addOnsTotal += $price * $qty;
                }

                $subtotal = $roomSubtotal + $addOnsTotal;

                $loyaltyDiscount = 0.0;
                $loyaltyTierApplied = $lockedRes->loyalty_tier_applied;
                $guestModel = Guests::find($lockedRes->guest_id);
                if ($guestModel) {
                    $loyaltyService = app(\App\Services\LoyaltyService::class);
                    $loyaltyResult = $loyaltyService->calculateLoyaltyDiscount($guestModel, $roomSubtotal);
                    $loyaltyDiscount = (float) ($loyaltyResult['discount_amount'] ?? 0);
                    if ($loyaltyDiscount > 0) {
                        $loyaltyTierApplied = $loyaltyResult['tier'];
                    }
                }

                $couponDiscount = 0.0;
                $subtotalAfterLoyalty = max(0, $subtotal - $loyaltyDiscount);
                if (!empty($lockedRes->coupon_code)) {
                    $coupon = \App\Models\Coupon::where('code', $lockedRes->coupon_code)->first();
                    if ($coupon && $subtotalAfterLoyalty >= (float) ($coupon->min_spend ?? 0)) {
                        $couponDiscount = $coupon->calculateDiscount($subtotalAfterLoyalty);
                    }
                }

                $remainingAfterCoupon = max(0, round($subtotalAfterLoyalty - $couponDiscount, 2));
                $pointsDiscount = min((float) ($lockedRes->points_discount_amount ?? 0), $remainingAfterCoupon);

                $finalTotal = max(0, round($subtotal - $loyaltyDiscount - $couponDiscount - $pointsDiscount, 2));

                $lockedRes->update([
                    'check_in'                => $validated['check_in'],
                    'check_out'               => $validated['check_out'],
                    'total'                   => $finalTotal,
                    'loyalty_discount_amount' => $loyaltyDiscount,
                    'loyalty_tier_applied'    => $loyaltyTierApplied,
                    'discount_amount'         => $couponDiscount,
                    'points_discount_amount'  => $pointsDiscount,
                ]);

                $lockedRes->load(['guest', 'room']);
                $this->lifecycle->syncHistoryForGuest($lockedRes->guest_id);
                if ($guestModel) {
                    app(\App\Services\LoyaltyService::class)->getGuestLoyaltySummary($guestModel);
                }

                return response()->json([
                    'message'        => 'Reservation rescheduled successfully.',
                    'reservation'    => $lockedRes,
                    'previous_total' => $oldTotal,
                    'new_total'      => $finalTotal,
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('Failed to reschedule reservation: ' . $e->getMessage());
            return response()->json([
                'message' => $e->getMessage() ?: 'Failed to reschedule reservation.',
            ], 422);
        }
    }

    /**
     * Mark a reservation as paid.
     *  - Guest: must own the reservation and send the Bakong transaction md5; the
     *    payment is verified with Bakong on the server before confirming.
     *  - Staff: may confirm directly (e.g. cash / manual verification).
     */
    public function confirmPayment(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['Confirmed'])],
            'md5'    => ['nullable', 'string', 'max:64'],
        ]);

        $isStaff = $this->isStaff();
        $md5 = isset($validated['md5']) ? trim($validated['md5']) : null;

        $reservation = Reservations::find($id);
        if (!$reservation) {
            return response()->json(['message' => 'Reservation not found'], 404);
        }

        if (!$isStaff) {
            $guest = $this->currentGuest();
            if (!$guest || $reservation->guest_id !== $guest->id) {
                return response()->json(['message' => 'Reservation not found'], 404);
            }
            if ($reservation->status !== 'Pending') {
                return response()->json([
                    'message' => "Reservation is already '{$reservation->status}'.",
                ], 422);
            }
            if (!$md5) {
                return response()->json(['message' => 'md5 of the payment transaction is required.'], 422);
            }
        }

        if ($reservation->status === 'Cancelled') {
            return response()->json([
                'message' => 'Cannot confirm payment for a cancelled reservation.',
            ], 422);
        }

        if ($md5 && Reservations::where('payment_md5', $md5)->where('id', '!=', $reservation->id)->exists()) {
            return response()->json(['message' => 'This payment has already been used for another reservation.'], 422);
        }

        $fullTotal = (float) $reservation->total;
        if ($reservation->booking_group_id) {
            $fullTotal = (float) Reservations::where('booking_group_id', $reservation->booking_group_id)->sum('total');
        }
        $expectedTotal = ($reservation->payment_option === 'deposit_50')
            ? round($fullTotal * 0.5, 2)
            : $fullTotal;

        if (!$isStaff) {
            try {
                $error = app(BakongPaymentService::class)->validatePaymentFor($md5, $expectedTotal);
            } catch (\Throwable $e) {
                Log::error('Bakong verification failed: ' . $e->getMessage());
                return response()->json(['message' => 'Failed to verify payment. Please try again.'], 502);
            }
            if ($error !== null) {
                return response()->json(['message' => $error], 422);
            }
        }

        try {
            return DB::transaction(function () use ($id, $md5) {
                $reservation = Reservations::with(['guest', 'room'])->lockForUpdate()->findOrFail($id);
                $oldStatus = $reservation->status;

                $newStatus = $this->lifecycle->resolveConfirmedStatus('Confirmed', $reservation->check_in);

                $reservationPaidAmount = ($reservation->payment_option === 'deposit_50')
                    ? round((float) $reservation->total * 0.5, 2)
                    : (float) $reservation->total;

                $reservation->update([
                    'status' => $newStatus,
                    'payment_md5' => $md5 ?: $reservation->payment_md5,
                    'paid_amount' => $reservationPaidAmount,
                ]);

                $reservation->refresh()->load(['guest', 'room']);

                $this->lifecycle->syncRoomStatus($reservation->room_id, $reservation->status);
                $this->lifecycle->syncHistoryForGuest($reservation->guest_id);

                // If part of a multi-room group, confirm all sibling rooms in this group
                if ($reservation->booking_group_id) {
                    $siblings = Reservations::where('booking_group_id', $reservation->booking_group_id)
                        ->where('id', '!=', $reservation->id)
                        ->where('status', 'Pending')
                        ->get();
                    foreach ($siblings as $sib) {
                        $sibOld = $sib->status;
                        $sibPaid = ($sib->payment_option === 'deposit_50')
                            ? round((float) $sib->total * 0.5, 2)
                            : (float) $sib->total;
                        $sib->update([
                            'status' => $this->lifecycle->resolveConfirmedStatus('Confirmed', $sib->check_in),
                            'paid_amount' => $sibPaid,
                        ]);
                        $this->lifecycle->syncRoomStatus($sib->room_id, $sib->status);
                        $this->lifecycle->notifyGuest($sib);
                    }
                }

                // Send dedicated Payment Success alert to Telegram Bot & Admin Bell
                try {
                    $roomNumbers = [$reservation->room?->number ?? $reservation->room_id];
                    if ($reservation->booking_group_id) {
                        $groupRows = Reservations::with('room:id,number')
                            ->where('booking_group_id', $reservation->booking_group_id)
                            ->get();
                        $paidSum = (float) $groupRows->sum('total');
                        $roomNumbers = $groupRows->map(fn ($r) => $r->room?->number ?? $r->room_id)->filter()->values()->all();
                    } else {
                        $paidSum = (float) $reservation->total;
                    }

                    $this->telegramController->sendPaymentSuccessNotification(
                        $reservation->toArray(),
                        $md5 ?: $reservation->payment_md5,
                        $paidSum,
                        $roomNumbers
                    );
                } catch (\Throwable $e) {
                    Log::warning('Payment Telegram notification failed: ' . $e->getMessage());
                }

                // Booking completed & payment confirmed: send Receipt to Guest Email
                $this->lifecycle->notifyGuest($reservation);

                return response()->json($reservation);
            });
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Reservation not found'], 404);
        } catch (\Exception $e) {
            Log::error('Failed to confirm payment: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to confirm payment'], 500);
        }
    }

    /**
     * View / Download the official booking invoice as a PDF file.
     * Pulls all hotel settings, guest data, and reservation details directly from database.
     */
    public function downloadInvoicePdf(Request $request, $id)
    {
        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);

        if (empty($reservation->download_token)) {
            $reservation->download_token = \Illuminate\Support\Str::random(40);
            $reservation->saveQuietly();
        }

        // Security / IDOR Protection:
        // Allow if staff (auth:api), or authenticated guest owning this reservation, or valid download_token matches.
        $isStaff = auth('api')->check();
        if (!$isStaff && $request->filled('auth_token')) {
            try {
                $isStaff = auth('api')->setToken($request->query('auth_token'))->check();
            } catch (\Throwable $e) {
                $isStaff = false;
            }
        }
        $isOwnerGuest = auth('guest')->check() && (int) auth('guest')->id() === (int) $reservation->guest_id;
        $token = (string) $request->query('token', '');
        $hasValidToken = !empty($token) && hash_equals((string) $reservation->download_token, $token);

        if (!$isStaff && !$isOwnerGuest && !$hasValidToken) {
            return response()->json([
                'message' => 'Unauthorized access to invoice. Please provide a valid download token.'
            ], 403);
        }

        $settings = \App\Models\Setting::all()->pluck('value', 'key')->toArray();
        $hotelName = $settings['hotel_name'] ?? 'Battambang Hotel';
        $hotelAddress = $settings['address'] ?? 'City Center, Battambang, Cambodia';
        $hotelPhone = $settings['phone_number'] ?? '+855 96 361 2863';
        $hotelEmail = $settings['contact_email'] ?? 'viphathphang7@gmail.com';
        $checkInTime = $settings['check_in_time'] ?? '14:00';
        $checkOutTime = $settings['check_out_time'] ?? '12:00';
        $currency = $settings['currency'] ?? 'USD';

        $checkIn = Carbon::parse($reservation->check_in);
        $checkOut = Carbon::parse($reservation->check_out);
        $nights = max(1, $checkIn->diffInDays($checkOut));

        $room = $reservation->room;
        $roomRate = (float) ($room ? $room->price : 0);
        $roomSubtotal = $roomRate * $nights;

        $addOns = is_array($reservation->add_ons) ? $reservation->add_ons : [];
        $addOnsTotal = 0.0;
        foreach ($addOns as $addon) {
            $price = (float) ($addon['price'] ?? 0);
            $qty = max(1, (int) ($addon['qty'] ?? 1));
            $addOnsTotal += $price * $qty;
        }

        $discount = (float) ($reservation->discount_amount ?? 0);
        $subtotal = $roomSubtotal + $addOnsTotal;
        if ($subtotal <= 0 && (float) $reservation->total > 0) {
            $subtotal = (float) $reservation->total + $discount;
            $roomSubtotal = $subtotal - $addOnsTotal;
            $roomRate = $nights > 0 ? ($roomSubtotal / $nights) : 0;
        }

        $logoJpg = public_path('assets/Hotel_icon.jpg');
        $logoPng = public_path('assets/Hotel_icon.png');
        $logoBase64 = null;
        if (file_exists($logoJpg)) {
            $logoBase64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoJpg));
        } elseif (file_exists($logoPng) && extension_loaded('gd')) {
            $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPng));
        }

        $data = [
            'hotelName'      => $hotelName,
            'hotelAddress'   => $hotelAddress,
            'hotelPhone'     => $hotelPhone,
            'hotelEmail'     => $hotelEmail,
            'checkInTime'    => $checkInTime,
            'checkOutTime'   => $checkOutTime,
            'currency'       => $currency,
            'reservation'    => $reservation,
            'guest'          => $reservation->guest,
            'room'           => $room,
            'nights'         => $nights,
            'roomRate'       => $roomRate,
            'roomSubtotal'   => $roomSubtotal,
            'addOns'         => $addOns,
            'addOnsTotal'    => $addOnsTotal,
            'subtotal'       => $subtotal,
            'discount'       => $discount,
            'loyaltyDiscount'=> (float) ($reservation->loyalty_discount_amount ?? 0),
            'loyaltyTier'    => $reservation->loyalty_tier_applied ?? null,
            'checkInDate'    => $checkIn->format('M d, Y'),
            'checkOutDate'   => $checkOut->format('M d, Y'),
            'issuedDate'     => Carbon::parse($reservation->updated_at ?? $reservation->created_at ?? now())->format('M d, Y'),
            'logoBase64'     => $logoBase64,
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice', $data);
        $pdf->setPaper('a4', 'portrait');

        if ($request->query('download') === '1') {
            return $pdf->download("Invoice-REC-{$reservation->id}.pdf");
        }

        return $pdf->stream("Invoice-REC-{$reservation->id}.pdf");
    }

    /**
     * Dispatch / Resend the official booking invoice and confirmation email to the guest.
     * Can be invoked by staff (Admin Panel) or the guest who owns the booking.
     */
    public function sendEmailInvoice(Request $request, $id): JsonResponse
    {
        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);

        $isStaff = auth('api')->check();
        $isOwnerGuest = auth('guest')->check() && (int) auth('guest')->id() === (int) $reservation->guest_id;

        if (!$isStaff && !$isOwnerGuest) {
            return response()->json(['message' => 'Unauthorized access to reservation.'], 403);
        }

        $recipientEmail = trim((string) $request->input('email', $reservation->guest?->email));
        if (empty($recipientEmail) || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => 'A valid recipient email address is required.'], 422);
        }

        try {
            \Illuminate\Support\Facades\Notification::route('mail', $recipientEmail)
                ->notifyNow(new ReservationStatusNotification($reservation, forceInvoice: true));

            return response()->json([
                'message' => "Invoice & booking confirmation successfully emailed to {$recipientEmail}.",
                'recipient' => $recipientEmail,
            ]);
        } catch (\Throwable $e) {
            Log::error('Manual invoice email dispatch failed: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to dispatch email via SMTP: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add extra room service / minibar / laundry charges to a reservation folio.
     */
    public function addExtraService(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'name'  => 'required|string|max:100',
            'price' => 'required|numeric|min:0.01',
            'qty'   => 'nullable|integer|min:1',
            'notes' => 'nullable|string|max:255',
        ]);

        $reservation = Reservations::with(['room', 'guest'])->findOrFail($id);
        $addOns = is_array($reservation->add_ons) ? $reservation->add_ons : [];

        $qty = max(1, (int) ($validated['qty'] ?? 1));
        $itemTotal = round((float) $validated['price'] * $qty, 2);

        $addOns[] = [
            'id'       => 'svc_' . time() . '_' . rand(100, 999),
            'name'     => $validated['name'],
            'price'    => (float) $validated['price'],
            'qty'      => $qty,
            'total'    => $itemTotal,
            'notes'    => $validated['notes'] ?? '',
            'added_at' => now()->toDateTimeString(),
        ];

        $newTotal = round((float) $reservation->total + $itemTotal, 2);

        $reservation->update([
            'add_ons' => $addOns,
            'total'   => $newTotal,
        ]);

        return response()->json([
            'message'     => 'Extra service added successfully.',
            'reservation' => $reservation->refresh(),
        ]);
    }

    /**
     * 1-Click quick status update (e.g. Check-In, Check-Out) from admin panel.
     */
    public function quickStatus(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['Checked In', 'Checked Out', 'Confirmed', 'Cancelled'])],
        ]);

        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);
        $oldStatus = $reservation->status;
        $newStatus = $validated['status'];

        if ($oldStatus === $newStatus) {
            return response()->json(['message' => 'Status is already ' . $newStatus, 'reservation' => $reservation]);
        }

        $updateData = ['status' => $newStatus];
        if (in_array(strtolower($newStatus), ['checked in', 'checked-in']) && empty($reservation->actual_checkin_at)) {
            $updateData['actual_checkin_at'] = now();
        } elseif (in_array(strtolower($newStatus), ['checked out', 'checked-out'])) {
            $updateData['actual_checkout_at'] = now();
        }

        $reservation->update($updateData);
        $reservation->refresh();

        $this->lifecycle->syncRoomStatus($reservation->room_id, $newStatus);
        $this->lifecycle->notifyGuest($reservation);
        if ($newStatus === 'Checked Out' && $oldStatus !== 'Checked Out') {
            $this->lifecycle->sendReviewRequestIfEligible($reservation);
        }

        // Notify telegram channel
        try {
            $this->telegramController->sendStatusUpdateNotification($reservation->toArray(), $oldStatus, $newStatus);
        } catch (\Throwable $e) {}

        return response()->json([
            'message' => "Reservation status changed to {$newStatus} successfully.",
            'reservation' => $reservation,
        ]);
    }

    /**
     * 1-Click quick status update for all rooms in a Multi-Room Group Booking.
     */
    public function quickStatusGroup(Request $request, $bookingGroupId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['Checked In', 'Checked Out', 'Confirmed', 'Cancelled'])],
        ]);

        $newStatus = $validated['status'];
        $reservations = Reservations::with(['guest', 'room'])
            ->where('booking_group_id', $bookingGroupId)
            ->get();

        if ($reservations->isEmpty()) {
            return response()->json(['message' => 'No group reservations found for ID ' . $bookingGroupId], 404);
        }

        DB::transaction(function () use ($reservations, $newStatus) {
            foreach ($reservations as $res) {
                $oldStatus = $res->status;
                if ($oldStatus === $newStatus) continue;

                $updateData = ['status' => $newStatus];
                if (in_array(strtolower($newStatus), ['checked in', 'checked-in']) && empty($res->actual_checkin_at)) {
                    $updateData['actual_checkin_at'] = now();
                } elseif (in_array(strtolower($newStatus), ['checked out', 'checked-out'])) {
                    $updateData['actual_checkout_at'] = now();
                }

                $res->update($updateData);
                $this->lifecycle->syncRoomStatus($res->room_id, $newStatus);
                if ($newStatus === 'Checked Out') {
                    $this->lifecycle->sendReviewRequestIfEligible($res);
                }

                ActivityLog::create([
                    'user_id' => auth('api')->id(),
                    'action'  => 'update_status_group',
                    'details' => "Group {$res->booking_group_id}: Room #{$res->room?->number} status updated to {$newStatus}",
                ]);
            }
        });

        $updated = Reservations::with(['guest', 'room'])
            ->where('booking_group_id', $bookingGroupId)
            ->get();

        return response()->json([
            'message' => "All rooms in group {$bookingGroupId} updated to {$newStatus}.",
            'reservations' => $updated,
        ]);
    }


    /**
     * Transfer/move guest to a different room.
     */
    public function transferRoom(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'new_room_id' => 'required|exists:rooms,id',
            'reason' => 'nullable|string|max:500',
            'price_difference' => 'nullable|numeric',
            'adjust_total' => 'nullable|boolean',
        ]);

        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);

        $allowedStatuses = ['pending', 'confirmed', 'checked in', 'checked-in'];
        if (!in_array(strtolower(trim($reservation->status)), $allowedStatuses)) {
            return response()->json([
                'message' => 'Room transfer is only permitted for active Pending, Confirmed, or Checked-In stays.'
            ], 422);
        }

        $oldRoom = $reservation->room;
        $newRoom = Room::findOrFail($validated['new_room_id']);

        if ($oldRoom && (int)$oldRoom->id === (int)$newRoom->id) {
            return response()->json([
                'message' => 'Target room is the same as the current room.'
            ], 422);
        }

        if (strtolower(trim($newRoom->status)) !== 'available') {
            return response()->json([
                'message' => "Target room #{$newRoom->number} is not available (Current status: {$newRoom->status})."
            ], 422);
        }

        $user = auth('api')->user();
        $transferredByName = $user?->name ?? 'Front Desk Staff';
        $transferReason = !empty($validated['reason']) ? trim($validated['reason']) : 'Guest requested room transfer';

        $priceDiff = isset($validated['price_difference']) ? (float)$validated['price_difference'] : 0.0;
        $shouldAdjustTotal = $request->boolean('adjust_total', true);

        // Calculate remaining nights
        $checkOut = Carbon::parse($reservation->check_out);
        $today = now()->startOfDay();
        $remainingNights = max(1, (int)$today->diffInDays($checkOut, false));

        // Transfer history record
        $transferRecord = [
            'from_room_id' => $oldRoom?->id,
            'from_room_number' => $oldRoom?->number,
            'from_room_type' => $oldRoom?->type,
            'from_room_price' => (float)($oldRoom?->price ?? 0),
            'to_room_id' => $newRoom->id,
            'to_room_number' => $newRoom->number,
            'to_room_type' => $newRoom->type,
            'to_room_price' => (float)$newRoom->price,
            'reason' => $transferReason,
            'price_difference' => $priceDiff,
            'remaining_nights' => $remainingNights,
            'transferred_at' => now()->toDateTimeString(),
            'transferred_by' => $transferredByName,
        ];

        $history = $reservation->room_transfers ?? [];
        $history[] = $transferRecord;

        $updateData = [
            'original_room_id' => $reservation->original_room_id ?: ($oldRoom?->id ?? null),
            'room_id' => $newRoom->id,
            'room_transfers' => $history,
        ];

        if ($shouldAdjustTotal && $priceDiff != 0) {
            $newTotal = max(0, (float)$reservation->total + $priceDiff);
            $updateData['total'] = $newTotal;
        }

        $reservation->update($updateData);

        // Update room statuses:
        // Old room is set to cleaning only if reservation is active Checked In
        $isCheckedIn = in_array(strtolower(trim($reservation->status)), ['checked in', 'checked-in']);
        if ($oldRoom && $isCheckedIn) {
            $oldRoom->update([
                'status' => 'cleaning',
                'cleaning_notes' => "Room transferred to Room #{$newRoom->number} (Reason: {$transferReason})",
            ]);
        }

        // New room is set to occupied only if guest is currently checked in
        if ($isCheckedIn) {
            $newRoom->update([
                'status' => 'occupied',
            ]);
        }

        $reservation->load(['guest', 'room', 'originalRoom']);

        // Activity log
        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'transfer_room',
                'description' => "Transferred reservation #{$reservation->id} ({$reservation->guest?->name}) from Room #{$oldRoom?->number} to Room #{$newRoom->number}. Reason: {$transferReason}",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {}

        // Instant Telegram alert for management & housekeeping
        try {
            $diffText = $priceDiff > 0
                ? "+$" . number_format($priceDiff, 2) . " (Upgrade)"
                : ($priceDiff < 0 ? "-$" . number_format(abs($priceDiff), 2) . " (Credit)" : "$0.00 (Same Rate)");
            $tgMsg = "ðŸ”„ <b>ROOM TRANSFER ALERT</b>\n"
                . "â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”\n"
                . "ðŸ“‹ <b>Reservation:</b> #{$reservation->id}\n"
                . "ðŸ‘¤ <b>Guest:</b> {$reservation->guest?->name}\n"
                . "ðŸšª <b>From Room:</b> #{$oldRoom?->number} ({$oldRoom?->type})\n"
                . "âž¡ï¸ <b>To Room:</b> #{$newRoom->number} ({$newRoom->type})\n"
                . "ðŸ’µ <b>Rate Adjustment:</b> {$diffText}\n"
                . "ðŸ“ <b>Reason:</b> {$transferReason}\n"
                . "ðŸ‘¤ <b>Transferred By:</b> {$transferredByName}\n"
                . "ðŸ•’ <b>Time:</b> " . now()->format('Y-m-d H:i') . "\n"
                . "â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”\n"
                . "ðŸ§¹ <i>Housekeeping: Vacated Room #{$oldRoom?->number} is set to CLEANING.</i>";
            app(\App\Http\Controllers\TelegramController::class)->sendMessage($tgMsg);
        } catch (\Throwable $te) {}

        return response()->json([
            'message' => "Guest successfully transferred from Room #{$oldRoom?->number} to Room #{$newRoom->number}.",
            'reservation' => $reservation,
            'transfer_record' => $transferRecord,
        ]);
    }

    /**
     * Public Guest: Track reservation without login using Booking ID / Reference and Phone or Email.
     */
    public function trackBooking(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_code' => ['required', 'string', 'max:100'],
            'verify_contact' => ['required', 'string', 'max:100'],
        ]);

        $rawCode = trim($validated['booking_code']);
        // Strip #, RES-, res- prefix if entered (e.g., #128 -> 128, RES-00128 -> 128)
        $cleanId = preg_replace('/^(#|RES-|res-)/i', '', $rawCode);
        $cleanId = ltrim($cleanId, '0');
        if ($cleanId === '') {
            $cleanId = '0';
        }

        $verify = strtolower(trim($validated['verify_contact']));
        // Clean phone digits for loose comparison
        $verifyDigits = preg_replace('/[^0-9]/', '', $verify);

        // Run auto status updates if needed
        $this->lifecycle->runAutoStatusUpdates();

        // Query by id, or download_token
        $reservation = Reservations::with(['guest', 'room'])
            ->where(function ($q) use ($cleanId, $rawCode) {
                if (is_numeric($cleanId)) {
                    $q->where('id', (int) $cleanId);
                } else {
                    $q->where('download_token', $rawCode);
                }
            })
            ->first();

        if (!$reservation || !$reservation->guest) {
            return response()->json([
                'message' => 'No booking found matching the provided Booking ID / Reference.',
            ], 404);
        }

        $guest = $reservation->guest;
        $guestEmail = strtolower(trim((string) $guest->email));
        $guestPhone = (string) $guest->phone;
        $guestPhoneDigits = preg_replace('/[^0-9]/', '', $guestPhone);

        // Verify phone or email match
        $isMatch = false;
        if (!empty($verify) && $verify === $guestEmail) {
            $isMatch = true;
        } elseif (!empty($verifyDigits) && (
            $verifyDigits === $guestPhoneDigits ||
            str_ends_with($guestPhoneDigits, $verifyDigits) ||
            str_ends_with($verifyDigits, $guestPhoneDigits)
        )) {
            $isMatch = true;
        }

        // Allow authenticated guest who owns it as well
        if (!$isMatch && auth('guest')->check() && (int) auth('guest')->id() === (int) $guest->id) {
            $isMatch = true;
        }

        if (!$isMatch) {
            return response()->json([
                'message' => 'Verification failed. The phone number or email does not match this reservation.',
            ], 422);
        }

        if (empty($reservation->download_token)) {
            $reservation->download_token = \Illuminate\Support\Str::random(40);
            $reservation->saveQuietly();
        }

        // Hotel settings
        $settings = \App\Models\Setting::all()->pluck('value', 'key')->toArray();

        // Calculate nights
        $checkIn = Carbon::parse($reservation->check_in);
        $checkOut = Carbon::parse($reservation->check_out);
        $nights = max(1, $checkIn->diffInDays($checkOut));

        // Mask contact for privacy
        $maskedEmail = '';
        if (!empty($guestEmail)) {
            $parts = explode('@', $guestEmail);
            $namePart = $parts[0];
            $domainPart = $parts[1] ?? '';
            $maskedEmail = (strlen($namePart) > 2 ? substr($namePart, 0, 2) . '***' : substr($namePart, 0, 1) . '***') . '@' . $domainPart;
        }

        $maskedPhone = '';
        if (!empty($guestPhone)) {
            $len = strlen($guestPhone);
            $maskedPhone = $len > 6 ? substr($guestPhone, 0, 3) . ' **** ' . substr($guestPhone, -3) : $guestPhone;
        }

        // Fast pass QR payload (JSON string encoded)
        $fastPassPayload = json_encode([
            'hotel' => $settings['hotel_name'] ?? 'Battambang Hotel',
            'res_id' => $reservation->id,
            'code' => 'RES-' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT),
            'room' => $reservation->room?->number ?? 'N/A',
            'guest' => $guest->name,
            'check_in' => $reservation->check_in,
            'check_out' => $reservation->check_out,
            'status' => $reservation->status,
            'pre_checked_in' => !empty($reservation->pre_checked_in_at),
            'token' => $reservation->download_token,
        ]);

        return response()->json([
            'id' => $reservation->id,
            'booking_code' => 'RES-' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT),
            'status' => $reservation->status,
            'check_in' => $reservation->check_in,
            'check_out' => $reservation->check_out,
            'nights' => $nights,
            'total' => (float) $reservation->total,
            'deposit_amount' => (float) ($reservation->deposit_amount ?? 0),
            'discount_amount' => (float) ($reservation->discount_amount ?? 0),
            'coupon_code' => $reservation->coupon_code,
            'add_ons' => $reservation->add_ons,
            'special_requests' => $reservation->special_requests,
            'pre_checked_in_at' => $reservation->pre_checked_in_at,
            'arrival_time' => $reservation->arrival_time,
            'guest_signature' => $reservation->guest_signature,
            'download_token' => $reservation->download_token,
            'created_at' => $reservation->created_at,
            'guest' => [
                'id' => $guest->id,
                'name' => $guest->name,
                'masked_email' => $maskedEmail,
                'masked_phone' => $maskedPhone,
                'id_card_type' => $guest->id_card_type,
                'id_card_number' => $guest->id_card_number,
                'nationality' => $guest->nationality,
                'gender' => $guest->gender,
                'dob' => $guest->dob,
                'address' => $guest->address,
                'id_card_image' => $guest->id_card_image,
                'id_verified_at' => $guest->id_verified_at,
                'has_kyc' => !empty($guest->id_card_number) && (!empty($guest->id_card_image) || !empty($reservation->pre_checked_in_at)),
            ],
            'room' => $reservation->room ? [
                'id' => $reservation->room->id,
                'number' => $reservation->room->number,
                'type' => $reservation->room->type,
                'floor' => $reservation->room->floor,
                'price' => (float) $reservation->room->price,
                'image' => $reservation->room->image,
                'description' => $reservation->room->description,
            ] : null,
            'hotel' => [
                'name' => $settings['hotel_name'] ?? 'Battambang Hotel',
                'address' => $settings['address'] ?? 'City Center, Battambang, Cambodia',
                'phone' => $settings['phone_number'] ?? '+855 96 361 2863',
                'email' => $settings['contact_email'] ?? 'viphathphang7@gmail.com',
                'check_in_time' => $settings['check_in_time'] ?? '14:00',
                'check_out_time' => $settings['check_out_time'] ?? '12:00',
            ],
            'fast_pass_qr' => $fastPassPayload,
        ]);
    }

    /**
     * Submit online pre-check-in & KYC passport/ID upload.
     */
    public function preCheckIn(Request $request, $id): JsonResponse
    {
        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);

        $validated = $request->validate([
            'verify_contact'   => ['required', 'string', 'max:100'],
            'id_card_type'     => ['required', 'string', 'in:Passport,National ID,Driving License'],
            'id_card_number'   => ['required', 'string', 'max:100'],
            'nationality'      => ['required', 'string', 'max:100'],
            'dob'              => ['nullable', 'date'],
            'gender'           => ['nullable', 'string', 'in:Male,Female,Other'],
            'address'          => ['nullable', 'string', 'max:500'],
            'arrival_time'     => ['nullable', 'string', 'max:50'],
            'guest_signature'  => ['nullable', 'string'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
            'id_card_image'    => ['nullable'],
        ]);

        // Security check: verify contact matches reservation guest
        $verify = strtolower(trim($validated['verify_contact']));
        $guest = $reservation->guest;
        $guestEmail = strtolower(trim((string)$guest?->email));
        $guestPhone = preg_replace('/[^0-9]/', '', (string)$guest?->phone);
        $verifyDigits = preg_replace('/[^0-9]/', '', $verify);

        $matches = ($verify === $guestEmail) ||
                   ($verifyDigits !== '' && str_contains($guestPhone, $verifyDigits)) ||
                   ($verify === strtolower(trim((string)$reservation->download_token)));

        if (!$matches) {
            return response()->json(['message' => 'Contact verification failed. Please enter the email or phone number used during booking.'], 403);
        }

        // Process ID Card / Passport image if provided
        $storedImagePath = $guest->id_card_image;
        if ($request->hasFile('id_card_image')) {
            $file = $request->file('id_card_image');
            $filename = 'kyc_' . $reservation->id . '_' . time() . '.' . $file->getClientOriginalExtension();
            $file->storeAs('public/documents', $filename);
            $storedImagePath = '/storage/documents/' . $filename;
        } elseif (!empty($validated['id_card_image']) && str_starts_with($validated['id_card_image'], 'data:image')) {
            try {
                $base64 = $validated['id_card_image'];
                $ext = 'jpg';
                if (preg_match('/^data:image\/(\w+);base64,/', $base64, $m)) {
                    $ext = strtolower($m[1]) === 'png' ? 'png' : 'jpg';
                    $base64 = substr($base64, strpos($base64, ',') + 1);
                }
                $decoded = base64_decode($base64);
                if ($decoded) {
                    $filename = 'kyc_' . $reservation->id . '_' . time() . '.' . $ext;
                    \Illuminate\Support\Facades\Storage::disk('public')->put('documents/' . $filename, $decoded);
                    $storedImagePath = '/storage/documents/' . $filename;
                }
            } catch (\Exception $e) {
                // Keep existing or continue
            }
        }

        // Update Guest KYC Details
        $guest->update([
            'id_card_type'   => $validated['id_card_type'],
            'id_card_number' => $validated['id_card_number'],
            'nationality'    => $validated['nationality'],
            'dob'            => $validated['dob'] ?? $guest->dob,
            'gender'         => $validated['gender'] ?? $guest->gender,
            'address'        => $validated['address'] ?? $guest->address,
            'id_card_image'  => $storedImagePath,
        ]);

        // Update Reservation Pre-Check-in Info
        $reservation->update([
            'pre_checked_in_at' => Carbon::now(),
            'arrival_time'      => $validated['arrival_time'] ?? '14:00',
            'guest_signature'   => $validated['guest_signature'] ?? null,
            'special_requests'  => $validated['special_requests'] ?? $reservation->special_requests,
        ]);

        // Send Telegram alert to hotel reception
        try {
            $roomNum = $reservation->room?->number ?? 'TBD';
            $bot = new \App\Http\Controllers\TelegramController();
            $msg = "ðŸªª <b>Online Pre-Check-In Completed!</b>\n" .
                   "â€¢ <b>Guest:</b> {$guest->name}\n" .
                   "â€¢ <b>Booking:</b> RES-" . str_pad($reservation->id, 5, '0', STR_PAD_LEFT) . " (Room #{$roomNum})\n" .
                   "â€¢ <b>ID Type:</b> {$validated['id_card_type']} ({$validated['id_card_number']})\n" .
                   "â€¢ <b>Nationality:</b> {$validated['nationality']}\n" .
                   "â€¢ <b>Est. Arrival:</b> " . ($validated['arrival_time'] ?? 'Standard Check-in') . "\n" .
                   "â€¢ <b>Status:</b> Express Fast-Track Key Ready ðŸ”‘";
            $bot->sendMessage($msg);
        } catch (\Exception $tgErr) {
            // Ignore telegram error if bot not configured
        }

        return response()->json([
            'message' => 'Online pre-check-in completed successfully! Your express pass is now active.',
            'reservation' => $reservation->fresh(['guest', 'room']),
        ]);
    }

    /**
     * Get digital boarding pass for a reservation.
     */
    public function boardingPass(Request $request, $id): JsonResponse
    {
        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);

        if (empty($reservation->download_token)) {
            $reservation->download_token = \Illuminate\Support\Str::random(40);
            $reservation->saveQuietly();
        }

        $isStaff = auth('api')->check();
        $isOwnerGuest = auth('guest')->check() && (int) auth('guest')->id() === (int) $reservation->guest_id;
        $token = (string) $request->query('token', '');
        $hasValidToken = !empty($token) && hash_equals((string) $reservation->download_token, $token);

        if (!$isStaff && !$isOwnerGuest && !$hasValidToken) {
            return response()->json(['message' => 'Unauthorized boarding pass access.'], 403);
        }

        $checkIn = Carbon::parse($reservation->check_in);
        $checkOut = Carbon::parse($reservation->check_out);
        $nights = max(1, $checkIn->diffInDays($checkOut));

        $settings = \App\Models\Setting::all()->pluck('value', 'key')->toArray();

        $qrPayload = json_encode([
            'hotel' => $settings['hotel_name'] ?? 'Battambang Hotel',
            'res_id' => $reservation->id,
            'code' => 'RES-' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT),
            'room' => $reservation->room?->number ?? 'N/A',
            'guest' => $reservation->guest?->name ?? 'Guest',
            'check_in' => $reservation->check_in,
            'check_out' => $reservation->check_out,
            'status' => $reservation->status,
            'token' => $reservation->download_token,
        ]);

        return response()->json([
            'id' => $reservation->id,
            'booking_code' => 'RES-' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT),
            'status' => $reservation->status,
            'check_in' => $reservation->check_in,
            'check_out' => $reservation->check_out,
            'nights' => $nights,
            'total' => (float) $reservation->total,
            'deposit_amount' => (float) ($reservation->deposit_amount ?? 0),
            'payment_status' => !empty($reservation->payment_md5) ? 'Paid Online' : ($reservation->status === 'Checked In' || $reservation->status === 'Checked Out' ? 'Paid' : 'Unpaid / Pay at Desk'),
            'guest' => [
                'name' => $reservation->guest?->name ?? 'Guest',
                'phone' => $reservation->guest?->phone,
                'email' => $reservation->guest?->email,
                'nationality' => $reservation->guest?->nationality ?? 'Cambodian',
                'image' => $reservation->guest?->image,
            ],
            'room' => $reservation->room ? [
                'id' => $reservation->room->id,
                'number' => $reservation->room->number,
                'type' => $reservation->room->type,
                'floor' => $reservation->room->floor,
                'price' => (float) $reservation->room->price,
                'image' => $reservation->room->image,
                'amenities' => $reservation->room->amenities,
            ] : null,
            'hotel' => [
                'name' => $settings['hotel_name'] ?? 'Battambang Hotel',
                'address' => $settings['address'] ?? 'Street 2.5, Krong Battambang, Cambodia',
                'phone' => $settings['phone_number'] ?? '+855 96 361 2863',
                'email' => $settings['contact_email'] ?? 'viphathphang7@gmail.com',
                'wifi_ssid' => \App\Models\Integration::current()?->wifi_ssid ?: ($settings['wifi_ssid'] ?? (($settings['hotel_name'] ?? 'Battambang Hotel') . ' Guest Wi-Fi')),
                'wifi_password' => \App\Models\Integration::current()?->wifi_password ?: ($settings['wifi_password'] ?? 'Battambang@2026'),
                'check_in_time' => $settings['check_in_time'] ?? '14:00 (2:00 PM)',
                'check_out_time' => $settings['check_out_time'] ?? '12:00 (12:00 PM)',
            ],
            'qr_payload' => $qrPayload,
        ]);
    }

    /**
     * Fast 1-Second QR Code Check-In for Front Desk Scanner.
     */
    public function scanCheckIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $raw = trim($validated['code']);
        $resId = null;
        $token = null;

        // 1. Try decoding JSON payload from QR
        if (str_starts_with($raw, '{') && str_ends_with($raw, '}')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $resId = $decoded['res_id'] ?? $decoded['id'] ?? null;
                $token = $decoded['token'] ?? null;
            }
        }

        // 2. Try matching plain text / booking reference
        if (!$resId) {
            $cleanId = preg_replace('/^(#|RES-|res-)/i', '', $raw);
            $cleanId = ltrim($cleanId, '0');
            if (ctype_digit($cleanId)) {
                $resId = (int) $cleanId;
            }
        }

        // 3. Query reservation
        $query = Reservations::with(['guest', 'room']);
        if ($resId) {
            $reservation = $query->find($resId);
        } else {
            $reservation = $query->where('download_token', $raw)->first();
        }

        if (!$reservation) {
            return response()->json([
                'message' => 'No matching reservation found for this QR code / reference.',
            ], 404);
        }

        $user = auth('api')->user();
        $staffName = $user?->name ?? 'Front Desk Staff';
        $guestName = $reservation->guest?->name ?? 'Guest';
        $roomNum = $reservation->room?->number ?? 'N/A';
        $roomType = $reservation->room?->type ?? 'Room';

        $statusLower = strtolower(trim($reservation->status));

        // Already checked in
        if (in_array($statusLower, ['checked in', 'checked-in'])) {
            return response()->json([
                'success' => true,
                'already_checked_in' => true,
                'message' => "Guest {$guestName} is already Checked In to Room #{$roomNum}.",
                'reservation' => $reservation,
            ]);
        }

        if (in_array($statusLower, ['checked out', 'checked-out'])) {
            return response()->json([
                'message' => "Reservation #{$reservation->id} is already Checked Out.",
            ], 422);
        }

        if ($statusLower === 'cancelled') {
            return response()->json([
                'message' => "Reservation #{$reservation->id} is Cancelled.",
            ], 422);
        }

        // Perform Fast Check-In
        $reservation->update([
            'status' => 'Checked In',
        ]);

        if ($reservation->room && strtolower(trim($reservation->room->status)) !== 'occupied') {
            $reservation->room->update([
                'status' => 'occupied',
            ]);
        }

        // Activity log
        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'qr_scan_checkin',
                'description' => "Fast QR check-in: Guest {$guestName} checked in to Room #{$roomNum} by {$staffName}.",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {}

        // Instant Telegram Alert
        try {
            $tgMsg = "âš¡ <b>FAST QR CHECK-IN SUCCESSFUL</b>\n"
                . "â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”\n"
                . "ðŸ“‹ <b>Reservation:</b> #{$reservation->id}\n"
                . "ðŸ‘¤ <b>Guest:</b> {$guestName}\n"
                . "ðŸšª <b>Room Assigned:</b> #{$roomNum} ({$roomType})\n"
                . "ðŸ•’ <b>Check-in Time:</b> " . now()->format('Y-m-d H:i') . "\n"
                . "ðŸ‘¤ <b>Processed By:</b> {$staffName}\n"
                . "ðŸ“± <b>Method:</b> Scanned Digital Mobile Pass\n"
                . "â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”â”\n"
                . "ðŸŸ¢ <i>Status: Checked In â€¢ Room #{$roomNum} set to OCCUPIED.</i>";
            app(\App\Http\Controllers\TelegramController::class)->sendMessage($tgMsg);
        } catch (\Throwable $te) {}

        return response()->json([
            'success' => true,
            'already_checked_in' => false,
            'message' => "Check-in successful! Room #{$roomNum} assigned to {$guestName}.",
            'reservation' => $reservation->fresh(['guest', 'room']),
        ]);
    }

    /**
     * Get unpaid POS orders (charged_to_room) for a reservation before check-out.
     */
    public function unpaidPosOrders($id): JsonResponse
    {
        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);

        $orders = \App\Models\PosOrder::with('items')
            ->where('reservation_id', $reservation->id)
            ->where('payment_status', 'charged_to_room')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'reservation' => $reservation,
            'orders' => $orders,
            'unpaid_total' => round((float) $orders->sum('total'), 2),
        ]);
    }

    /**
     * Mark all unpaid POS orders for a reservation as paid (Cash or Bakong KHQR).
     */
    public function markPosPaid(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_status' => ['required', 'string', 'in:paid_cash,paid_khqr'],
        ]);

        $reservation = Reservations::findOrFail($id);

        $updated = \App\Models\PosOrder::where('reservation_id', $reservation->id)
            ->where('payment_status', 'charged_to_room')
            ->where('status', '!=', 'cancelled')
            ->update(['payment_status' => $validated['payment_status']]);

        return response()->json([
            'message' => "{$updated} POS order(s) marked as paid.",
            'updated_count' => $updated,
            'payment_status' => $validated['payment_status'],
        ]);
    }

    /**
     * Collect remaining balance for a 50% deposit reservation (Cash or Bakong KHQR).
     */
    public function collectBalance(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(['Cash', 'Bakong KHQR'])],
        ]);

        $reservation = Reservations::with(['guest', 'room'])->findOrFail($id);
        $total = (float) $reservation->total;
        $alreadyPaid = (float) ($reservation->paid_amount ?? ($reservation->payment_option === 'deposit_50' ? round($total * 0.5, 2) : $total));
        $remaining = round(max(0, $total - $alreadyPaid), 2);

        if ($remaining <= 0) {
            return response()->json(['message' => 'This reservation is already paid in full.'], 422);
        }

        $user = auth('api')->user();
        $staffName = $user?->name ?? 'Front Desk Staff';

        $reservation->update([
            'paid_amount' => $total,
            'settled_at' => now(),
            'settled_by_name' => $staffName,
            'settlement_notes' => trim(($reservation->settlement_notes ? $reservation->settlement_notes . ' | ' : '') . "Collected remaining balance \${$remaining} via {$validated['payment_method']}"),
        ]);

        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'collect_balance',
                'description' => "Collected remaining balance \${$remaining} ({$validated['payment_method']}) for Reservation #{$reservation->id}.",
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {}

        return response()->json([
            'message' => 'Remaining balance collected successfully.',
            'collected_amount' => $remaining,
            'payment_method' => $validated['payment_method'],
            'reservation' => $reservation->fresh(['guest', 'room']),
        ]);
    }
}
