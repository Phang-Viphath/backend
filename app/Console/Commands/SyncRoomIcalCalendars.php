<?php

namespace App\Console\Commands;

use App\Models\Room;
use App\Services\IcalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncRoomIcalCalendars extends Command
{
    protected $signature = 'ical:sync-all';
    protected $description = 'Sync external iCal (.ics) calendars for all rooms with a configured import URL.';

    public function handle(IcalService $ical): int
    {
        $rooms = Room::whereNotNull('ical_import_url')
            ->where('ical_import_url', '!=', '')
            ->get();

        $syncedRooms = 0;
        $totalEvents = 0;
        $failedRooms = 0;

        foreach ($rooms as $room) {
            try {
                $result = $ical->syncRoomFromUrl($room);
                $syncedRooms++;
                $totalEvents += (int) ($result['synced_count'] ?? 0);
            } catch (\Throwable $e) {
                $failedRooms++;
                Log::warning("iCal auto-sync failed for Room #{$room->number}: " . $e->getMessage());
            }
        }

        $this->info("iCal sync completed: {$syncedRooms} room(s) synced ({$totalEvents} events), {$failedRooms} failed.");

        return self::SUCCESS;
    }
}
