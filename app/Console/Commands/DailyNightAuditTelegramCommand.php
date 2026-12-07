<?php

namespace App\Console\Commands;

use App\Http\Controllers\ReportsController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

class DailyNightAuditTelegramCommand extends Command
{
    protected $signature = 'audit:telegram-dispatch {--date= : Specific audit date in YYYY-MM-DD}';

    protected $description = 'Compile and send daily night audit summary report to hotel management Telegram channel';

    public function handle(ReportsController $reportsController): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $this->info("Executing automated daily midnight night audit for date: {$date}...");

        $req = new Request(['date' => $date]);
        $resp = $reportsController->runAutomatedNightAudit($req);
        $data = $resp->getData(true);

        $sent = $data['telegram_sent'] ?? false;
        $cleaned = $data['expired_cleaned_count'] ?? 0;
        $this->info("Night Audit processed successfully! Stale pending bookings cleaned: {$cleaned}");

        if ($sent) {
            $this->info("Successfully dispatched Night Audit report to Telegram channel!");
        } else {
            $this->warn("Daily night audit record closed. (Telegram alert logged).");
        }

        return self::SUCCESS;
    }
}
