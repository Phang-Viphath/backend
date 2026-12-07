<?php

namespace App\Console\Commands;

use App\Http\Controllers\SystemBackupController;
use App\Models\ActivityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoDatabaseBackupCommand extends Command
{
    protected $signature = 'db:auto-backup {--keep=7 : Number of recent SQL backup files to keep}';

    protected $description = 'Create an automated daily SQL database backup and prune older backups beyond retention';

    public function handle(): int
    {
        $keep = max(1, (int) $this->option('keep'));

        try {
            $controller = app(SystemBackupController::class);
            $result = $controller->generateSqlBackup('Automated Daily Scheduler', $keep);

            ActivityLog::create([
                'user_id' => null,
                'user_name' => 'System Scheduler',
                'method' => 'CRON',
                'path' => 'artisan db:auto-backup',
                'action' => 'auto_backup_database',
                'subject' => "Scheduled backup created: {$result['filename']} ({$result['size_formatted']}), pruned {$result['pruned_count']} old file(s)",
                'payload' => $result,
                'status_code' => 200,
                'ip' => '127.0.0.1',
            ]);

            $this->info("Backup created: {$result['filename']} ({$result['size_formatted']}), pruned {$result['pruned_count']} old backup(s).");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('Automated database backup failed: ' . $e->getMessage());
            $this->error('Automated backup failed: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
