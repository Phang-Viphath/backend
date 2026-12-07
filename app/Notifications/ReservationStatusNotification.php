<?php

namespace App\Notifications;

use App\Models\Reservations;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Email sent to the guest whenever their reservation is completed/paid or changes status.
 * Automatically generates and attaches an official PDF Invoice when booking is confirmed.
 */
class ReservationStatusNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 10;

    public function __construct(
        public Reservations $reservation,
        public bool $forceInvoice = false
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

        $settings = \App\Models\Setting::all()->pluck('value', 'key')->toArray();
        $hotelName = $settings['hotel_name'] ?? 'Battambang Hotel';
        $hotelAddress = $settings['address'] ?? 'City Center, Battambang, Cambodia';
        $hotelPhone = $settings['phone_number'] ?? '+855 96 361 2863';
        $hotelEmail = $settings['contact_email'] ?? 'viphathphang7@gmail.com';
        $checkInTime = $settings['check_in_time'] ?? '14:00';
        $checkOutTime = $settings['check_out_time'] ?? '12:00';
        $currency = $settings['currency'] ?? 'USD';

        $room = $r->room;
        $frontend = rtrim((string) config('services.google.frontend_url', 'http://localhost:5173'), '/');
        $viewBookingUrl = $frontend . '/history-booking';

        $checkIn = Carbon::parse($r->check_in);
        $checkOut = Carbon::parse($r->check_out);
        $nights = max(1, $checkIn->diffInDays($checkOut));

        $roomRate = (float) ($room ? $room->price : 0);
        $roomSubtotal = $roomRate * $nights;

        $addOns = is_array($r->add_ons) ? $r->add_ons : [];
        $addOnsTotal = 0.0;
        foreach ($addOns as $addon) {
            $price = (float) ($addon['price'] ?? 0);
            $qty = max(1, (int) ($addon['qty'] ?? 1));
            $addOnsTotal += $price * $qty;
        }

        $subtotal = $roomSubtotal + $addOnsTotal;
        $discount = (float) ($r->discount_amount ?? 0);
        $loyaltyDiscount = (float) ($r->loyalty_discount_amount ?? 0);
        $loyaltyTier = $r->loyalty_tier_applied ?? null;

        // Sanity fallback for total
        if ($subtotal <= 0 && (float) $r->total > 0) {
            $subtotal = (float) $r->total + $discount + $loyaltyDiscount;
            $roomSubtotal = $subtotal - $addOnsTotal;
            $roomRate = $nights > 0 ? ($roomSubtotal / $nights) : 0;
        }

        $checkInDate = $checkIn->format('d M Y');
        $checkOutDate = $checkOut->format('d M Y');
        $issuedDate = Carbon::parse($r->updated_at ?? now())->format('d M Y, h:i A');
        $paymentMethod = $r->payment_md5 ? 'Bakong KHQR (Verified)' : 'Hotel Front Desk / Online Payment';

        $backendUrl = rtrim((string) (config('app.url') ?: 'http://localhost:8000'), '/');
        if ($backendUrl === 'http://localhost') {
            $backendUrl = 'http://localhost:8000';
        }
        $tokenParam = !empty($r->download_token) ? "&token={$r->download_token}" : "";
        $viewReceiptPdfUrl = "{$backendUrl}/api/public/reservations/{$r->id}/invoice-pdf?download=1{$tokenParam}";

        $viewData = [
            'hotelName'          => $hotelName,
            'hotelAddress'       => $hotelAddress,
            'hotelPhone'         => $hotelPhone,
            'hotelEmail'         => $hotelEmail,
            'checkInTime'        => $checkInTime,
            'checkOutTime'       => $checkOutTime,
            'currency'           => $currency,
            'reservation'        => $r,
            'guest'              => $notifiable instanceof \App\Models\Guests ? $notifiable : ($r->guest ?? (object)['name' => 'Valued Guest']),
            'room'               => $room,
            'nights'             => $nights,
            'roomRate'           => $roomRate,
            'roomSubtotal'       => $roomSubtotal,
            'addOns'             => $addOns,
            'addOnsTotal'        => $addOnsTotal,
            'subtotal'           => $subtotal,
            'discount'           => $discount,
            'loyaltyDiscount'    => $loyaltyDiscount,
            'loyaltyTier'        => $loyaltyTier,
            'checkInDate'        => $checkInDate,
            'checkOutDate'       => $checkOutDate,
            'issuedDate'         => $issuedDate,
            'paymentMethod'      => $paymentMethod,
            'viewBookingUrl'     => $viewBookingUrl,
            'viewReceiptPdfUrl'  => $viewReceiptPdfUrl,
        ];

        // When booking is completed (Confirmed or Checked In) or forced on-demand, generate PDF invoice and attach
        if (in_array($r->status, ['Confirmed', 'Checked In']) || $this->forceInvoice) {
            // Generate Official PDF Invoice
            $pdfBinary = $this->generateInvoicePdf($viewData);
            $viewData['hasPdfAttachment'] = !empty($pdfBinary);
            $viewData['isPending'] = false;

            $mail = (new MailMessage)
                ->subject("{$hotelName} — Official Booking Receipt #REC-" . str_pad($r->id, 5, '0', STR_PAD_LEFT))
                ->view('emails.booking_receipt', $viewData);

            // Attach PDF invoice to the email
            if ($pdfBinary) {
                $mail->attachData($pdfBinary, "Invoice-#{$r->id}.pdf", [
                    'mime' => 'application/pdf',
                ]);
            }

            return $mail;
        }

        // When booking is Pending (newly placed reservation awaiting payment)
        if ($r->status === 'Pending') {
            $pdfBinary = $this->generateInvoicePdf($viewData);
            $viewData['hasPdfAttachment'] = !empty($pdfBinary);
            $viewData['isPending'] = true;

            $mail = (new MailMessage)
                ->subject("{$hotelName} — Booking Confirmation #RES-" . str_pad($r->id, 5, '0', STR_PAD_LEFT))
                ->view('emails.booking_receipt', $viewData);

            if ($pdfBinary) {
                $mail->attachData($pdfBinary, "Booking-Voucher-#{$r->id}.pdf", [
                    'mime' => 'application/pdf',
                ]);
            }

            return $mail;
        }

        // For Checked Out status
        if ($r->status === 'Checked Out') {
            return (new MailMessage)
                ->subject("{$hotelName} — Thank You for Staying With Us #RE-{$r->id}")
                ->view('emails.booking_status', [
                    'hotelName'      => $hotelName,
                    'title'          => 'Thank You for Your Stay',
                    'statusBadge'    => 'CHECKED OUT / បានចាកចេញ',
                    'statusColor'    => '#f0fdf4',
                    'statusTextColor'=> '#15803d',
                    'reservation'    => $r,
                    'guest'          => $notifiable,
                    'room'           => $room,
                    'checkInDate'    => $checkInDate,
                    'checkOutDate'   => $checkOutDate,
                    'messageText'    => 'Thank you for choosing Battambang Hotel for your stay! We hope you had a relaxing and memorable experience. We would love to hear your thoughts — you can share your feedback and review in your booking history.',
                    'actionUrl'      => $viewBookingUrl,
                    'actionText'     => 'Leave a Review / សរសេរការវាយតម្លៃ',
                ]);
        }

        // For Cancelled status
        if ($r->status === 'Cancelled') {
            return (new MailMessage)
                ->subject("{$hotelName} — Reservation Cancelled #RE-{$r->id}")
                ->view('emails.booking_status', [
                    'hotelName'      => $hotelName,
                    'title'          => 'Reservation Cancelled',
                    'statusBadge'    => 'CANCELLED / បានលុបចោល',
                    'statusColor'    => '#fef2f2',
                    'statusTextColor'=> '#b91c1c',
                    'reservation'    => $r,
                    'guest'          => $notifiable,
                    'room'           => $room,
                    'checkInDate'    => $checkInDate,
                    'checkOutDate'   => $checkOutDate,
                    'messageText'    => 'Your room reservation has been cancelled. If you did not make this request or have any questions about refunds and policies, please contact our front desk team.',
                    'actionUrl'      => $viewBookingUrl,
                    'actionText'     => 'View Account / ពិនិត្យគណនី',
                ]);
        }

        // Default status fallback
        return (new MailMessage)
            ->subject("{$hotelName} — Booking Update #RE-{$r->id}")
            ->greeting('Hello ' . ($notifiable->name ?? 'Guest') . ',')
            ->line("Your booking status has been updated to: {$r->status}")
            ->line("Room: Room #{$room->number} ({$room->type})")
            ->line("Check-in: {$checkInDate}")
            ->line("Check-out: {$checkOutDate}")
            ->line('Total: $' . number_format((float) $r->total, 2))
            ->action('View My Bookings', $viewBookingUrl);
    }

    /**
     * Render the official invoice as a PDF binary string.
     */
    protected function generateInvoicePdf(array $viewData): ?string
    {
        try {
            $logoJpg = public_path('assets/Hotel_icon.jpg');
            $logoPng = public_path('assets/Hotel_icon.png');
            $logoBase64 = null;
            if (file_exists($logoJpg)) {
                $logoBase64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoJpg));
            } elseif (file_exists($logoPng) && extension_loaded('gd')) {
                $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPng));
            }

            $pdfData = array_merge($viewData, [
                'logoBase64' => $logoBase64,
            ]);

            $pdf = Pdf::loadView('pdf.invoice', $pdfData);
            $pdf->setPaper('a4', 'portrait');

            return $pdf->output();
        } catch (\Throwable $e) {
            Log::error('Invoice PDF Generation Error: ' . $e->getMessage());
            return null;
        }
    }
}


