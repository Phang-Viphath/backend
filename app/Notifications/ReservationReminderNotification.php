<?php

namespace App\Notifications;

use App\Models\Reservations;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class ReservationReminderNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 10;

    public function __construct(
        public Reservations $reservation,
        public string $reminderType = 'pre_arrival'
    ) {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $r = $this->reservation;
        $r->loadMissing(['guest', 'room']);

        $settings = Setting::all()->pluck('value', 'key')->toArray();
        $hotelName = $settings['hotel_name'] ?? 'Battambang Hotel';
        $hotelPhone = $settings['phone_number'] ?? '+855 96 361 2863';
        $checkInTime = $settings['check_in_time'] ?? '14:00';
        $checkOutTime = $settings['check_out_time'] ?? '12:00';

        $frontend = rtrim((string) config('services.google.frontend_url', 'http://localhost:5173'), '/');
        $bookingCode = 'RES-' . str_pad((string) $r->id, 5, '0', STR_PAD_LEFT);
        $roomNumber = $r->room?->number ?? 'TBA';
        $roomType = $r->room?->type ?? 'Room';
        $guestName = $r->guest?->name ?? 'Valued Guest';

        if ($this->reminderType === 'review_request') {
            return (new MailMessage)
                ->subject("How was your stay at {$hotelName}? Share your review ({$bookingCode})")
                ->greeting("Thank you for staying with us, {$guestName}!")
                ->line("We hope you had a wonderful stay in **Room #{$roomNumber} ({$roomType})** at **{$hotelName}**.")
                ->line('Your feedback helps us serve you better — it only takes 30 seconds to rate your experience.')
                ->action('Leave a Review', $frontend . '/history-booking?review=' . $r->id)
                ->line("We look forward to welcoming you back soon! ({$hotelPhone})")
                ->salutation("Warm regards,\n{$hotelName}");
        }

        if ($this->reminderType === 'checkout') {
            $checkOutDate = Carbon::parse($r->check_out)->format('d M Y');

            return (new MailMessage)
                ->subject("Check-out Reminder Today — {$hotelName} ({$bookingCode})")
                ->greeting("Good morning, {$guestName}!")
                ->line("We hope you enjoyed your stay at **{$hotelName}** in **Room #{$roomNumber} ({$roomType})**.")
                ->line("This is a friendly reminder that your scheduled check-out is today (**{$checkOutDate}**) by **{$checkOutTime}**.")
                ->line('If you need a late check-out or luggage assistance, please contact Reception (Dial 0) or submit a request via your In-Room Digital Concierge.')
                ->action('View My Booking & Invoice', $frontend . '/history-booking')
                ->line("Front Desk Phone: {$hotelPhone}")
                ->salutation("Safe travels,\n{$hotelName}");
        }

        $checkInDate = Carbon::parse($r->check_in)->format('d M Y');
        $checkOutDate = Carbon::parse($r->check_out)->format('d M Y');

        return (new MailMessage)
            ->subject("Pre-Arrival Reminder: Your Stay Tomorrow at {$hotelName} ({$bookingCode})")
            ->greeting("Hello {$guestName}, we look forward to welcoming you!")
            ->line("Your upcoming stay at **{$hotelName}** begins tomorrow (**{$checkInDate}**) from **{$checkInTime}**.")
            ->line("**Booking Code:** {$bookingCode} • **Room:** #{$roomNumber} ({$roomType}) • **Check-out:** {$checkOutDate} ({$checkOutTime})")
            ->line('Save time at the front desk by completing your online **Pre-Check-In** and downloading your **Digital Boarding Pass** before arrival.')
            ->action('Pre-Check-In & Boarding Pass', $frontend . '/history-booking')
            ->line("Need airport pickup or special room arrangements? Call us at {$hotelPhone}.")
            ->salutation("Warm regards,\n{$hotelName}");
    }
}
