<?php

namespace App\Console\Commands;

use App\Models\Reservations;
use App\Notifications\ReservationReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SendReservationReminders extends Command
{
    protected $signature = 'reservations:send-reminders';
    protected $description = 'Send automated pre-arrival (1 day before check-in) and check-out morning email reminders to guests.';

    public function handle(): int
    {
        $tomorrow = Carbon::tomorrow()->toDateString();
        $today = Carbon::today()->toDateString();

        $preArrivalSent = 0;
        $checkoutSent = 0;

        // 1. Pre-arrival reminders for Confirmed bookings checking in tomorrow
        $arrivals = Reservations::with(['guest', 'room'])
            ->where('status', 'Confirmed')
            ->whereDate('check_in', $tomorrow)
            ->get();

        foreach ($arrivals as $res) {
            if (!$res->guest || empty($res->guest->email)) {
                continue;
            }
            $cacheKey = "reminder:pre_arrival:{$res->id}:{$tomorrow}";
            if (!Cache::add($cacheKey, true, now()->addDays(3))) {
                continue;
            }
            try {
                $res->guest->notify(new ReservationReminderNotification($res, 'pre_arrival'));
                $preArrivalSent++;
            } catch (\Throwable $e) {
                Cache::forget($cacheKey);
                Log::warning("Failed pre-arrival reminder for reservation #{$res->id}: " . $e->getMessage());
            }
        }

        // 2. Check-out reminders for Checked In bookings departing today
        $departures = Reservations::with(['guest', 'room'])
            ->where('status', 'Checked In')
            ->whereDate('check_out', $today)
            ->get();

        foreach ($departures as $res) {
            if (!$res->guest || empty($res->guest->email)) {
                continue;
            }
            $cacheKey = "reminder:checkout:{$res->id}:{$today}";
            if (!Cache::add($cacheKey, true, now()->addDays(2))) {
                continue;
            }
            try {
                $res->guest->notify(new ReservationReminderNotification($res, 'checkout'));
                $checkoutSent++;
            } catch (\Throwable $e) {
                Cache::forget($cacheKey);
                Log::warning("Failed check-out reminder for reservation #{$res->id}: " . $e->getMessage());
            }
        }

        // 3. Automated post-checkout review requests (for recently checked-out stays not yet invited)
        $reviewSent = 0;
        $lifecycle = app(\App\Services\ReservationLifecycleService::class);
        $checkedOutStays = Reservations::with(['guest', 'room'])
            ->where('status', 'Checked Out')
            ->whereNull('review_requested_at')
            ->whereDoesntHave('review')
            ->whereDate('check_out', '>=', Carbon::today()->subDays(3)->toDateString())
            ->get();

        foreach ($checkedOutStays as $res) {
            if ($lifecycle->sendReviewRequestIfEligible($res)) {
                $reviewSent++;
            }
        }

        $this->info("Reminders dispatched: {$preArrivalSent} pre-arrival, {$checkoutSent} check-out, {$reviewSent} review-request.");

        return self::SUCCESS;
    }
}
