<?php

namespace App\Services;

use App\Models\Historys;
use App\Models\Reservations;
use App\Models\Room;
use App\Notifications\ReservationStatusNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Shared reservation status / room status / guest history logic.
 */
class ReservationLifecycleService
{
    public const ACTIVE_STATUSES = ['Pending', 'Confirmed', 'Checked In'];

    public function checkInHour(): int
    {
        return (int) config('services.hotel.check_in_hour', 12);
    }

    public function checkOutHour(): int
    {
        return (int) config('services.hotel.check_out_hour', 12);
    }

    /**
     * A confirmed reservation whose check-in day is today and the check-in hour
     * has passed should go straight to "Checked In".
     */
    public function resolveConfirmedStatus(string $status, $checkIn): string
    {
        if ($status === 'Confirmed'
            && Carbon::parse($checkIn)->isToday()
            && Carbon::now()->hour >= $this->checkInHour()) {
            return 'Checked In';
        }

        return $status;
    }

    /**
     * Update the room status to match the reservation status.
     */
    public function syncRoomStatus(?int $roomId, string $reservationStatus): void
    {
        if (!$roomId) {
            return;
        }

        if ($reservationStatus === 'Checked In') {
            Room::where('id', $roomId)->update(['status' => 'occupied']);
        } elseif ($reservationStatus === 'Checked Out') {
            // After check-out, the room needs housekeeping/cleaning before becoming available again
            Room::where('id', $roomId)->update(['status' => 'cleaning']);
        } elseif ($reservationStatus === 'Cancelled') {
            // Only mark available if there is no other checked-in guest
            $hasActiveCheckedIn = Reservations::where('room_id', $roomId)
                ->where('status', 'Checked In')
                ->exists();
            if (!$hasActiveCheckedIn) {
                Room::where('id', $roomId)->update(['status' => 'available']);
            }
        }
    }

    /**
     * Email the guest about the reservation's current status (Receipt / Confirmation).
     * Only sent once booking is finalized/paid (not while still Pending).
     * Sent after the surrounding DB transaction commits; mail failures never break the request.
     */
    public function notifyGuest(Reservations $reservation, bool $allowPending = true): void
    {
        $send = function () use ($reservation, $allowPending) {
            try {
                if ($reservation->status === 'Pending' && !$allowPending) {
                    return;
                }
                $reservation->loadMissing(['guest', 'room']);
                if ($reservation->guest && $reservation->guest->email) {
                    $reservation->guest->notify(new ReservationStatusNotification($reservation));
                }
            } catch (\Throwable $e) {
                Log::warning('Reservation email failed: ' . $e->getMessage(), ['reservation_id' => $reservation->id]);
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($send);
        } else {
            $send();
        }
    }

    /**
     * Rebuild the single history row for a guest from their latest non-cancelled reservation.
     */
    public function syncHistoryForGuest(int $guestId): void
    {
        Historys::where('guest_id', $guestId)->delete();

        $latestReservation = Reservations::where('guest_id', $guestId)
            ->where('status', '!=', 'Cancelled')
            ->latest()
            ->first();

        if (!$latestReservation) {
            return;
        }

        $historyStatus = match ($latestReservation->status) {
            'Checked In' => 'current',
            'Checked Out', 'Cancelled' => 'past',
            default => 'upcoming',
        };

        $totalStays = Reservations::where('guest_id', $guestId)
            ->where('status', '!=', 'Cancelled')
            ->count();

        Historys::create([
            'guest_id' => $guestId,
            'room_id' => $latestReservation->room_id,
            'reservation_id' => $latestReservation->id,
            'total_stays' => $totalStays,
            'status' => $historyStatus,
        ]);
    }

    /**
     * Move "Checked In" reservations past their check-out time to "Checked Out".
     */
    public function autoCheckOut(): int
    {
        $now = Carbon::now();
        $today = $now->toDateString();
        $pastHour = $now->hour >= $this->checkOutHour();

        $reservations = Reservations::where('status', 'Checked In')
            ->where(function ($query) use ($today, $pastHour) {
                $query->where('check_out', '<', $today);
                if ($pastHour) {
                    $query->orWhere('check_out', '=', $today);
                }
            })
            ->get();

        foreach ($reservations as $reservation) {
            $reservation->update(['status' => 'Checked Out']);
            $this->syncRoomStatus($reservation->room_id, 'Checked Out');
            $this->syncHistoryForGuest($reservation->guest_id);
            $this->notifyGuest($reservation);
            $this->sendReviewRequestIfEligible($reservation);
        }

        return $reservations->count();
    }

    /**
     * Send an automated post-checkout review invitation email once per stay.
     */
    public function sendReviewRequestIfEligible(Reservations $reservation): bool
    {
        if ($reservation->status !== 'Checked Out' || $reservation->review_requested_at !== null) {
            return false;
        }
        if ($reservation->review()->exists()) {
            return false;
        }

        $reservation->loadMissing(['guest', 'room']);
        if (!$reservation->guest || empty($reservation->guest->email)) {
            return false;
        }

        $reservation->update(['review_requested_at' => now()]);

        $dispatch = function () use ($reservation) {
            try {
                $reservation->guest->notify(
                    new \App\Notifications\ReservationReminderNotification($reservation, 'review_request')
                );
            } catch (\Throwable $e) {
                Log::warning('Review request email failed: ' . $e->getMessage(), [
                    'reservation_id' => $reservation->id,
                ]);
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatch);
        } else {
            $dispatch();
        }

        return true;
    }

    /**
     * Move "Confirmed" reservations past their check-in time to "Checked In".
     */
    public function autoCheckIn(): int
    {
        $now = Carbon::now();
        $today = $now->toDateString();
        $pastHour = $now->hour >= $this->checkInHour();

        $reservations = Reservations::where('status', 'Confirmed')
            ->where(function ($query) use ($today, $pastHour) {
                $query->where('check_in', '<', $today);
                if ($pastHour) {
                    $query->orWhere('check_in', '=', $today);
                }
            })
            ->get();

        foreach ($reservations as $reservation) {
            $reservation->update(['status' => 'Checked In']);
            $this->syncRoomStatus($reservation->room_id, 'Checked In');
            $this->syncHistoryForGuest($reservation->guest_id);
            $this->notifyGuest($reservation);
        }

        return $reservations->count();
    }

    /**
     * Cancel any "Pending" reservation created more than $minutes minutes ago
     * without completed payment, freeing up the room.
     */
    public function autoCancelExpiredPending(int $minutes = 15): int
    {
        $cutoff = Carbon::now()->subMinutes($minutes);

        $expired = Reservations::where('status', 'Pending')
            ->where('created_at', '<=', $cutoff)
            ->get();

        foreach ($expired as $reservation) {
            $reservation->update(['status' => 'Cancelled']);
            $this->syncRoomStatus($reservation->room_id, 'Cancelled');
            $this->syncHistoryForGuest($reservation->guest_id);
            Log::info("Auto-cancelled expired pending reservation #{$reservation->id}");
        }

        return $expired->count();
    }

    /**
     * Mark "Confirmed" reservations whose check-in date has already passed (before today) as "No Show".
     */
    public function autoMarkNoShow(): int
    {
        $today = Carbon::today()->toDateString();

        $missed = Reservations::where('status', 'Confirmed')
            ->where('check_in', '<', $today)
            ->get();

        foreach ($missed as $reservation) {
            $reservation->update(['status' => 'No Show']);
            $this->syncRoomStatus($reservation->room_id, 'Cancelled');
            $this->syncHistoryForGuest($reservation->guest_id);
            Log::info("Auto-marked missed reservation #{$reservation->id} as No Show");
        }

        return $missed->count();
    }

    public function runAutoStatusUpdates(bool $force = false): void
    {
        if (!$force && !Cache::add('hotel:auto_status_updates_lock', true, 120)) {
            return;
        }

        $this->autoCancelExpiredPending(15);
        $this->autoMarkNoShow();
        $this->autoCheckOut();
        $this->autoCheckIn();
    }
}
