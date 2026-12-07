<?php

namespace App\Console\Commands;

use App\Services\ReservationLifecycleService;
use Illuminate\Console\Command;

class AutoUpdateReservationStatus extends Command
{
    protected $signature = 'reservations:auto-status';

    protected $description = 'Automatically check in confirmed reservations and check out finished stays';

    public function handle(ReservationLifecycleService $lifecycle): int
    {
        $noShow = $lifecycle->autoMarkNoShow();
        $out = $lifecycle->autoCheckOut();
        $in = $lifecycle->autoCheckIn();

        $this->info("No show: {$noShow}, checked out: {$out}, checked in: {$in}");

        return self::SUCCESS;
    }
}
