<?php

namespace App\Http\Controllers;

use App\Jobs\SendTelegramMessageJob;
use App\Models\HotelNotification;
use App\Models\Integration;
use App\Models\DailyNightAudit;
use App\Models\Room;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramController extends Controller
{
    private string $botToken;
    private string $chatId;

    public function __construct()
    {
        $integration = Integration::current();
        $botToken = $integration?->telegram_bot_token ?: Setting::get('telegram_bot_token') ?: config('services.telegram.bot_token');
        $chatId = $integration?->telegram_chat_id ?: Setting::get('telegram_chat_id') ?: config('services.telegram.chat_id');

        $this->botToken = is_string($botToken) ? trim($botToken) : '';
        $this->chatId = is_string($chatId) ? trim($chatId) : '';
    }

    public function sendReservationNotification(array $reservationData): bool
    {
        // 1. Always create internal Hotel Notification in Database first
        try {
            $guestName = $reservationData['guest']['name'] ?? 'Unknown';
            HotelNotification::create([
                'type'           => 'reservation',
                'title'          => '📋 New Reservation – ' . $guestName,
                'body'           => $this->formatReservationMessage($reservationData),
                'reservation_id' => $reservationData['id'] ?? null,
                'is_read'        => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to create in-app hotel notification: ' . $e->getMessage());
        }

        // 2. Optionally forward to Telegram channel if configured
        if ($this->botToken === '' || $this->chatId === '') {
            Log::info('Telegram notification skipped (missing bot credentials, DB notification saved)', [
                'reservation_id' => $reservationData['id'] ?? null,
            ]);
            return true;
        }

        try {
            $message = $this->formatReservationMessage($reservationData);
            SendTelegramMessageJob::dispatch(
                $this->botToken,
                $this->chatId,
                $message,
                'HTML',
                ['type' => 'reservation', 'reservation_id' => $reservationData['id'] ?? null]
            );
            return true;
        } catch (\Throwable $e) {
            Log::warning('Exception queueing Telegram reservation notification: ' . $e->getMessage(), [
                'reservation_id' => $reservationData['id'] ?? null,
            ]);
            return false;
        }
    }

    public function sendPaymentSuccessNotification(array $reservationData, ?string $md5 = null, ?float $paidTotal = null, array $roomNumbers = []): bool
    {
        $guestName = htmlspecialchars($reservationData['guest']['name'] ?? 'Guest', ENT_QUOTES, 'UTF-8');
        $guestEmail = htmlspecialchars($reservationData['guest']['email'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
        $guestPhone = htmlspecialchars($reservationData['guest']['phone'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
        $resId = $reservationData['id'] ?? 'N/A';
        $groupCode = $reservationData['booking_group_id'] ?? null;

        $roomsText = !empty($roomNumbers)
            ? implode(', ', array_map(fn ($r) => '#' . htmlspecialchars((string) $r, ENT_QUOTES, 'UTF-8'), $roomNumbers))
            : '#' . htmlspecialchars((string) ($reservationData['room']['number'] ?? 'N/A'), ENT_QUOTES, 'UTF-8');

        $amount = $paidTotal !== null ? $paidTotal : (float) ($reservationData['total'] ?? 0);
        $amountUsd = number_format($amount, 2);
        $amountKhr = number_format($amount * 4100, 0);
        $method = $md5 ? 'Bakong KHQR (Verified)' : 'Front Desk / Confirmed';
        $checkIn = !empty($reservationData['check_in']) ? Carbon::parse($reservationData['check_in'])->format('d M Y') : 'N/A';
        $checkOut = !empty($reservationData['check_out']) ? Carbon::parse($reservationData['check_out'])->format('d M Y') : 'N/A';

        $message = "💳 <b>BOOKING PAYMENT SUCCESS</b>\n"
            . "━━━━━━━━━━━━━━━━━━━━━\n"
            . "🔖 <b>Booking:</b> #{$resId}" . ($groupCode ? " (Group: {$groupCode})" : "") . "\n"
            . "👤 <b>Guest:</b> {$guestName}\n"
            . "📧 <b>Email:</b> {$guestEmail}\n"
            . "📞 <b>Phone:</b> {$guestPhone}\n"
            . "🚪 <b>Room(s):</b> {$roomsText}\n"
            . "📅 <b>Stay:</b> {$checkIn} → {$checkOut}\n"
            . "💰 <b>Paid Amount:</b> <b>\${$amountUsd}</b> (~ {$amountKhr} ៛)\n"
            . "🏦 <b>Method:</b> {$method}\n"
            . ($md5 ? "🔑 <b>Ref MD5:</b> <code>" . substr(htmlspecialchars($md5, ENT_QUOTES, 'UTF-8'), 0, 16) . "...</code>\n" : '')
            . "⏰ <b>Paid At:</b> " . now()->format('Y-m-d H:i:s');

        try {
            HotelNotification::create([
                'type'           => 'payment',
                'title'          => "💳 Payment Success – {$guestName} (\${$amountUsd})",
                'body'           => "Booking #{$resId} ({$roomsText}) paid \${$amountUsd} via {$method}.",
                'reservation_id' => is_numeric($resId) ? (int) $resId : null,
                'is_read'        => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to create in-app payment notification: ' . $e->getMessage());
        }

        if ($this->botToken === '' || $this->chatId === '') {
            Log::info('Telegram payment notification skipped (missing bot credentials, DB notification saved)');
            return true;
        }

        try {
            SendTelegramMessageJob::dispatch(
                $this->botToken,
                $this->chatId,
                $message,
                'HTML',
                ['type' => 'payment_success', 'reservation_id' => $resId]
            );
            return true;
        } catch (\Throwable $e) {
            Log::warning('Exception queueing Telegram payment notification: ' . $e->getMessage());
            return false;
        }
    }

    public function sendStatusUpdateNotification(array $reservationData, string $oldStatus = null): bool
    {
        // 1. Always create internal Hotel Notification in Database first
        try {
            $guestName = $reservationData['guest']['name'] ?? 'Unknown';
            $newStatus = $reservationData['status'] ?? 'Updated';
            HotelNotification::create([
                'type'           => 'status_update',
                'title'          => '🔄 Status Updated – ' . $guestName . ' → ' . $newStatus,
                'body'           => $this->formatStatusUpdateMessage($reservationData, $oldStatus),
                'reservation_id' => $reservationData['id'] ?? null,
                'is_read'        => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to create in-app status update notification: ' . $e->getMessage());
        }

        // 2. Optionally forward to Telegram channel if configured
        if ($this->botToken === '' || $this->chatId === '') {
            return true;
        }

        try {
            $message = $this->formatStatusUpdateMessage($reservationData, $oldStatus);
            SendTelegramMessageJob::dispatch(
                $this->botToken,
                $this->chatId,
                $message,
                'HTML',
                ['type' => 'status_update', 'reservation_id' => $reservationData['id'] ?? null]
            );
            return true;
        } catch (\Throwable $e) {
            Log::warning('Exception queueing status update notification: ' . $e->getMessage());
            return false;
        }
    }

    public function sendCancellationNotification(array $reservationData): bool
    {
        // 1. Always create internal Hotel Notification in Database first
        try {
            $guestName = $reservationData['guest']['name'] ?? 'Unknown';
            HotelNotification::create([
                'type'           => 'cancellation',
                'title'          => '❌ Reservation Cancelled – ' . $guestName,
                'body'           => $this->formatCancellationMessage($reservationData),
                'reservation_id' => $reservationData['id'] ?? null,
                'is_read'        => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to create in-app cancellation notification: ' . $e->getMessage());
        }

        // 2. Optionally forward to Telegram channel if configured
        if ($this->botToken === '' || $this->chatId === '') {
            return true;
        }

        try {
            $message = $this->formatCancellationMessage($reservationData);
            
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$this->botToken}/sendMessage", [
                'chat_id' => $this->chatId,
                'text' => $message,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Exception sending cancellation notification: ' . $e->getMessage());
            return false;
        }
    }

    private function formatReservationMessage(array $data): string
    {
        $guestName = $data['guest']['name'] ?? 'N/A';
        $roomName = $data['room']['number'] ?? 'N/A';
        $roomfloor = $data['room']['floor'] ?? 'N/A';
        $roomtype = $data['room']['type'] ?? 'N/A';
        $price = $data['room']['price'] ?? 0;
        $total = $data['total'] ?? 0;
        $checkIn = $data['check_in'] ?? 'N/A';
        $checkOut = $data['check_out'] ?? 'N/A';
        $status = $data['status'] ?? 'Pending';

        $priceText = number_format($price, 2) . ' $';
        $totalText = number_format($total, 2) . ' $';

        $loyaltyTier = $data['loyalty_tier_applied'] ?? null;
        $loyaltyDiscount = (float) ($data['loyalty_discount_amount'] ?? 0);
        $loyaltyLine = '';
        if ($loyaltyTier && $loyaltyDiscount > 0) {
            $loyaltyLine = "🌟 <b>VIP Loyalty Tier:</b> {$loyaltyTier} (Saved -\${$loyaltyDiscount})\n";
        }

        return trim(
            "📋 <b>New Reservation Created</b>\n" .
            "━━━━━━━━━━━━━━━━━━━━━\n" .
            "👤 <b>Guest:</b> {$guestName}\n" .
            $loyaltyLine .
            "🏨 <b>Room:</b> {$roomName}\n" .
            "📊 <b>Floor:</b> {$roomfloor}\n" .
            "🏷️  <b>Type:</b> {$roomtype}\n" .
            "💰 <b>Price per night:</b> {$priceText}\n" .
            "💵 <b>Total amount:</b> {$totalText}\n" .
            "📅 <b>Check-in:</b> {$checkIn}\n" .
            "📅 <b>Check-out:</b> {$checkOut}\n" .
            "🔄 <b>Status:</b> {$status}\n" .
            "⏰ <b>Created at:</b> " . now()->toDateTimeString()
        );
    }

    private function formatStatusUpdateMessage(array $data, string $oldStatus = null): string
    {
        $guestName = $data['guest']['name'] ?? 'N/A';
        $roomName = $data['room']['number'] ?? 'N/A';
        $roomfloor = $data['room']['floor'] ?? 'N/A';
        $roomtype = $data['room']['type'] ?? 'N/A';
        $newStatus = $data['status'] ?? 'N/A';
        $reservationId = $data['id'] ?? 'N/A';

        $statusIcon = match ($newStatus) {
            'Confirmed' => '✅',
            'Checked In' => '🔑',
            'Checked Out' => '🚶‍♂️',
            'Cancelled' => '❌',
            'No Show' => '👻',
            'Pending' => '⏳',
            default => '🔄',
        };

        $message = "{$statusIcon} <b>Reservation Updated</b>\n" .
                  "━━━━━━━━━━━━━━━━━━━━━\n" .
                  "👤 <b>Guest:</b> {$guestName}\n" .
                  "🏨 <b>Room:</b> {$roomName}\n" .
                  "📊 <b>Floor:</b> {$roomfloor}\n" .
                  "🏷️  <b>Type:</b> {$roomtype}\n" .
                  "🆔 <b>Reservation ID:</b> #{$reservationId}\n";

        if ($oldStatus) {
            $message .= "📈 <b>Status changed:</b> {$oldStatus} → {$newStatus}\n";
        } else {
            $message .= "📈 <b>New status:</b> {$newStatus}\n";
        }

        $message .= "⏰ <b>Updated at:</b> " . now()->toDateTimeString();

        return trim($message);
    }

    private function formatCancellationMessage(array $data): string
    {
        $guestName = $data['guest']['name'] ?? 'N/A';
        $roomName = $data['room']['number'] ?? 'N/A';
        $reservationId = $data['id'] ?? 'N/A';
        $total = $data['total'] ?? 0;
        $totalText = number_format($total, 2) . ' $';

        return trim(
            "❌ <b>Reservation Cancelled</b>\n" .
            "━━━━━━━━━━━━━━━━━━━━━\n" .
            "👤 <b>Guest:</b> {$guestName}\n" .
            "🏨 <b>Room:</b> {$roomName}\n" .
            "🆔 <b>Reservation ID:</b> #{$reservationId}\n" .
            "💵 <b>Total amount:</b> {$totalText}\n" .
            "⏰ <b>Cancelled at:</b> " . now()->toDateTimeString()
        );
    }

    public function sendContactNotification(array $data): bool
    {
        if ($this->botToken === '' || $this->chatId === '') {
            Log::warning('Telegram contact notification skipped (missing bot credentials)');
            return false;
        }

        try {
            $name = htmlspecialchars($data['name'] ?? 'Guest', ENT_QUOTES, 'UTF-8');
            $email = htmlspecialchars($data['email'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
            $phone = htmlspecialchars($data['phone'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
            $content = htmlspecialchars($data['message'] ?? '', ENT_QUOTES, 'UTF-8');
            $time = now()->format('Y-m-d H:i:s');

            $message = "📬 <b>New Website Contact Message</b>\n";
            $message .= "━━━━━━━━━━━━━━━━━━━━━\n";
            $message .= "👤 <b>From:</b> {$name}\n";
            $message .= "📧 <b>Email:</b> {$email}\n";
            if (!empty($data['phone']) && $data['phone'] !== 'N/A') {
                $message .= "📞 <b>Phone:</b> {$phone}\n";
            }
            $message .= "🕒 <b>Time:</b> {$time}\n\n";
            $message .= "💬 <b>Message:</b>\n<i>{$content}</i>";

            HotelNotification::create([
                'type'           => 'contact',
                'title'          => '📬 Contact from ' . $name,
                'body'           => $data['message'] ?? '',
                'reservation_id' => null,
                'is_read'        => false,
            ]);

            SendTelegramMessageJob::dispatch(
                $this->botToken,
                $this->chatId,
                $message,
                'HTML',
                ['type' => 'contact']
            );

            return true;
        } catch (\Throwable $e) {
            Log::error('Exception sending contact notification to Telegram: ' . $e->getMessage());
            return false;
        }
    }

    public function sendMessage(string $message): bool
    {
        if ($this->botToken === '' || $this->chatId === '') {
            Log::info('Telegram notification skipped (missing bot credentials)');
            return false;
        }

        try {
            SendTelegramMessageJob::dispatch(
                $this->botToken,
                $this->chatId,
                $message,
                'HTML',
                ['type' => 'message']
            );
            return true;
        } catch (\Throwable $e) {
            Log::warning('Exception queueing Telegram message: ' . $e->getMessage());
            return false;
        }
    }

    public function sendNightAuditNotification(DailyNightAudit $audit, array $operations = []): bool
    {
        $dateStr = Carbon::parse($audit->audit_date)->toDateString();
        $rate = 4100;
        $totalUsd = (float) $audit->total_revenue;
        $totalKhr = number_format($totalUsd * $rate, 0);
        $totalUsdFormatted = number_format($totalUsd, 2);

        $roomRev = number_format((float) $audit->room_revenue, 2);
        $addonsRev = number_format((float) $audit->addons_revenue, 2);
        $discount = number_format((float) $audit->discount_total, 2);
        $cashTotal = number_format((float) $audit->cash_total, 2);
        $onlineTotal = number_format((float) $audit->online_total, 2);
        $actualCash = number_format((float) $audit->actual_cash_counted, 2);
        $variance = (float) $audit->cash_variance;

        $varianceText = $variance == 0 
            ? "✅ Balanced ($0.00)" 
            : ($variance > 0 ? "⚠️ +$" . number_format($variance, 2) . " (Over)" : "🚨 -$" . number_format(abs($variance), 2) . " (Short)");

        $auditorName = htmlspecialchars($audit->audited_by_name ?: 'Front Desk Cashier', ENT_QUOTES, 'UTF-8');
        $closedAt = $audit->closed_at ? Carbon::parse($audit->closed_at)->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s');
        $statusStr = strtoupper($audit->status ?: 'CLOSED');

        $totalRooms = Room::count();
        $occCount = (int) $audit->occupied_rooms_count;
        $occPercent = $totalRooms > 0 ? round(($occCount / $totalRooms) * 100, 1) : 0;

        $body = "📋 <b>Daily Night Audit & Cashier Reconciliation</b>\n"
              . "━━━━━━━━━━━━━━━━━━━━━\n"
              . "🏨 <b>Battambang Hotel</b>\n"
              . "📅 <b>Audit Date:</b> {$dateStr}\n"
              . "👤 <b>Auditor:</b> {$auditorName}\n"
              . "⏰ <b>Closed At:</b> {$closedAt}\n"
              . "🔒 <b>Audit Status:</b> <b>{$statusStr}</b>\n"
              . "━━━━━━━━━━━━━━━━━━━━━\n"
              . "💰 <b>FINANCIAL RECONCILIATION / សង្ខេបចំណូល</b>\n"
              . "• 💵 <b>Total Revenue:</b> <b>\${$totalUsdFormatted}</b> (~ {$totalKhr} ៛)\n"
              . "• 🛏️ Room Revenue: \${$roomRev}\n"
              . "• 🛎️ Extra Add-on Services: \${$addonsRev}\n"
              . "• 🎟️ Discounts Deducted: -\${$discount}\n"
              . "• 📱 Bakong KHQR / Online: \${$onlineTotal}\n"
              . "• 💵 System Cash Expected: \${$cashTotal}\n"
              . "• 📥 Physical Cash Counted: \${$actualCash}\n"
              . "• ⚖️ Cash Variance: <b>{$varianceText}</b>\n"
              . "━━━━━━━━━━━━━━━━━━━━━\n"
              . "📊 <b>OPERATIONS & OCCUPANCY / ប្រតិបត្តិការ</b>\n"
              . "• 🏨 Occupancy: <b>{$occCount} / {$totalRooms} rooms ({$occPercent}%)</b>\n"
              . "• 📥 Check-ins Processed: {$audit->checkins_count}\n"
              . "• 📤 Check-outs Completed: {$audit->checkouts_count}\n"
              . "• ❌ Cancellations: {$audit->cancellations_count}\n";

        if (!empty($audit->notes)) {
            $notesSafe = htmlspecialchars($audit->notes, ENT_QUOTES, 'UTF-8');
            $body .= "━━━━━━━━━━━━━━━━━━━━━\n"
                   . "📝 <b>Auditor Notes / កំណត់ចំណាំ:</b>\n<i>{$notesSafe}</i>\n";
        }

        $body .= "━━━━━━━━━━━━━━━━━━━━━\n"
               . "✨ <i>Automated Hotel Management Audit Bot</i>";

        // Always create internal Hotel Notification in Database
        try {
            HotelNotification::create([
                'type'           => 'night_audit',
                'title'          => "🌙 Daily Night Audit Closed – {$dateStr}",
                'body'           => "Reconciled by {$auditorName}. Revenue: \${$totalUsdFormatted} | Variance: {$varianceText}",
                'reservation_id' => null,
                'is_read'        => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to create in-app night audit notification: ' . $e->getMessage());
        }

        return $this->sendMessage($body);
    }

    public function getUpdates(): JsonResponse
    {
        if ($this->botToken === '') {
            return response()->json(['error' => 'Telegram bot token not configured'], 500);
        }

        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$this->botToken}/getUpdates");
            
            if ($response->successful()) {
                return response()->json($response->json());
            }

            Log::error('Failed to fetch updates from Telegram', [
                'response' => $response->json(),
                'status' => $response->status(),
            ]);
            
            return response()->json(['error' => 'Failed to fetch updates from Telegram'], $response->status());
        } catch (\Exception $e) {
            Log::error('Exception fetching Telegram updates', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Exception fetching Telegram updates'], 500);
        }
    }
}