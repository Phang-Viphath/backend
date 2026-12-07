<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule)
    {
        // Requires the system cron: * * * * * php /path/to/artisan schedule:run
        // (or `php artisan schedule:work` during development).
        $schedule->command('reservations:auto-status')
            ->everyFiveMinutes()
            ->withoutOverlapping();

        $schedule->command('audit:telegram-dispatch')
            ->dailyAt('23:59')
            ->withoutOverlapping();

        $schedule->command('db:auto-backup --keep=7')
            ->dailyAt('02:00')
            ->withoutOverlapping();

        $schedule->command('reservations:send-reminders')
            ->dailyAt('08:00')
            ->withoutOverlapping();

        $schedule->command('ical:sync-all')
            ->everyThirtyMinutes()
            ->withoutOverlapping();
    }

    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
