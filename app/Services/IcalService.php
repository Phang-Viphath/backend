<?php

namespace App\Services;

use App\Models\Reservations;
use App\Models\Room;
use App\Models\RoomBlockedDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class IcalService
{
    /**
     * Generate an RFC 5545 iCalendar (.ics) feed for a room's active bookings.
     */
    public function generateRoomIcs(Room $room): string
    {
        $reservations = Reservations::with('guest')
            ->where('room_id', $room->id)
            ->whereNotIn('status', ['Cancelled', 'Checked Out', 'No Show'])
            ->orderBy('check_in')
            ->get();

        $host = parse_url(config('app.url', 'http://localhost'), PHP_URL_HOST) ?: 'hotel.local';
        $dtStamp = gmdate('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Battambang Hotel//Channel Manager//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escapeText("Room #{$room->number} ({$room->type})"),
        ];

        foreach ($reservations as $res) {
            $start = Carbon::parse($res->check_in)->format('Ymd');
            $end = Carbon::parse($res->check_out)->format('Ymd');
            $guestName = $res->guest?->name ?? 'Guest';
            $summary = $this->escapeText("Reserved - Room #{$room->number} ({$guestName})");
            $description = $this->escapeText("Reservation #{$res->id} | Status: {$res->status}");

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = "UID:res-{$res->id}@{$host}";
            $lines[] = "DTSTAMP:{$dtStamp}";
            $lines[] = "DTSTART;VALUE=DATE:{$start}";
            $lines[] = "DTEND;VALUE=DATE:{$end}";
            $lines[] = "SUMMARY:{$summary}";
            $lines[] = "DESCRIPTION:{$description}";
            $lines[] = 'STATUS:CONFIRMED';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Parse VEVENT blocks from an .ics string into normalized date ranges.
     */
    public function parseIcsEvents(string $icsContent): array
    {
        // Unfold RFC 5545 folded lines (CRLF + space/tab)
        $unfolded = preg_replace("/\r\n[ \t]|\n[ \t]/", '', $icsContent);
        $rawLines = preg_split("/\r\n|\n|\r/", (string) $unfolded);

        $events = [];
        $current = null;

        foreach ($rawLines as $line) {
            $trimmed = trim($line);
            if ($trimmed === 'BEGIN:VEVENT') {
                $current = ['start_date' => null, 'end_date' => null, 'summary' => null, 'uid' => null];
                continue;
            }
            if ($trimmed === 'END:VEVENT') {
                if ($current && $current['start_date'] && $current['end_date']) {
                    if ($current['end_date'] > $current['start_date']) {
                        $events[] = $current;
                    }
                }
                $current = null;
                continue;
            }
            if ($current === null || !str_contains($trimmed, ':')) {
                continue;
            }

            [$propPart, $value] = explode(':', $trimmed, 2);
            $propName = strtoupper(explode(';', $propPart, 2)[0]);

            if ($propName === 'DTSTART') {
                $current['start_date'] = $this->parseIcsDate($value);
            } elseif ($propName === 'DTEND') {
                $current['end_date'] = $this->parseIcsDate($value);
            } elseif ($propName === 'SUMMARY') {
                $current['summary'] = mb_substr(stripcslashes($value), 0, 255);
            } elseif ($propName === 'UID') {
                $current['uid'] = mb_substr(trim($value), 0, 255);
            }
        }

        return $events;
    }

    /**
     * Fetch and sync external .ics calendar into room_blocked_dates.
     */
    public function syncRoomFromUrl(Room $room): array
    {
        $url = trim((string) $room->ical_import_url);
        if (!$url) {
            RoomBlockedDate::where('room_id', $room->id)->where('source', 'ical')->delete();
            $room->update(['ical_last_synced_at' => now()]);
            return ['synced_count' => 0];
        }

        $response = Http::timeout(10)->accept('text/calendar,text/plain,*/*')->get($url);
        if (!$response->successful()) {
            throw new \RuntimeException("Failed to fetch iCal feed (HTTP {$response->status()}).");
        }

        $events = $this->parseIcsEvents($response->body());

        DB::transaction(function () use ($room, $events) {
            RoomBlockedDate::where('room_id', $room->id)->where('source', 'ical')->delete();

            foreach ($events as $ev) {
                RoomBlockedDate::create([
                    'room_id'    => $room->id,
                    'start_date' => $ev['start_date'],
                    'end_date'   => $ev['end_date'],
                    'source'     => 'ical',
                    'summary'    => $ev['summary'] ?: 'External Channel Booking',
                    'uid'        => $ev['uid'],
                ]);
            }

            $room->update(['ical_last_synced_at' => now()]);
        });

        return ['synced_count' => count($events)];
    }

    /**
     * Check if a room has any external iCal blocked date overlapping [checkIn, checkOut).
     */
    public static function hasBlockedOverlap(int $roomId, string $checkIn, string $checkOut): bool
    {
        return RoomBlockedDate::where('room_id', $roomId)
            ->whereDate('start_date', '<', $checkOut)
            ->whereDate('end_date', '>', $checkIn)
            ->exists();
    }

    private function parseIcsDate(string $raw): ?string
    {
        $clean = trim($raw);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $clean, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        try {
            return Carbon::parse($clean)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function escapeText(string $text): string
    {
        return str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], $text);
    }
}
