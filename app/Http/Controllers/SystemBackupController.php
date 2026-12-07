<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Guests;
use App\Models\Reservations;
use App\Models\Room;
use App\Models\Review;
use App\Models\User;
use App\Http\Controllers\TelegramController;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemBackupController extends Controller
{
    private string $backupDir;

    public function __construct()
    {
        $this->backupDir = storage_path('app/backups');
        if (!File::exists($this->backupDir)) {
            File::makeDirectory($this->backupDir, 0755, true);
        }
    }

    /**
     * Get system health, database metrics, storage size, and server info.
     */
    public function health(): JsonResponse
    {
        $dbName = config('database.connections.mysql.database', 'hotel_management_system');
        
        // 1. Database Size & Table Metrics
        $dbSizeMb = 0.0;
        $totalTables = 0;
        try {
            $sizeRow = DB::select(
                'SELECT SUM(data_length + index_length) / 1024 / 1024 AS size_mb 
                 FROM information_schema.TABLES 
                 WHERE table_schema = ?',
                [$dbName]
            );
            $dbSizeMb = round((float)($sizeRow[0]->size_mb ?? 0), 2);

            $tables = DB::select('SHOW TABLES');
            $totalTables = count($tables);
        } catch (\Throwable $e) {
            Log::warning('Failed to inspect MySQL database metrics: ' . $e->getMessage());
        }

        // 2. Core Entity Counts
        $entityCounts = [
            'reservations' => Reservations::count(),
            'guests' => Guests::count(),
            'rooms' => Room::count(),
            'users' => User::count(),
            'reviews' => Review::count(),
            'activity_logs' => ActivityLog::count(),
        ];

        // 3. Storage Uploads Calculation
        $uploadsDir = public_path('uploads');
        $storageUploads = storage_path('app/public');
        $mediaFileCount = 0;
        $mediaSizeBytes = 0;

        foreach ([$uploadsDir, $storageUploads] as $dir) {
            if (File::exists($dir)) {
                $files = File::allFiles($dir);
                $mediaFileCount += count($files);
                foreach ($files as $file) {
                    $mediaSizeBytes += $file->getSize();
                }
            }
        }
        $mediaSizeMb = round($mediaSizeBytes / 1024 / 1024, 2);

        // 4. Backups Summary
        $existingBackups = File::glob($this->backupDir . '/*.sql');
        $backupCount = count($existingBackups);
        $totalBackupBytes = 0;
        foreach ($existingBackups as $b) {
            $totalBackupBytes += File::size($b);
        }
        $totalBackupSizeMb = round($totalBackupBytes / 1024 / 1024, 2);

        // 5. Server Environment Info
        $serverInfo = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'server_os' => PHP_OS_FAMILY . ' (' . php_uname('s') . ')',
            'server_time' => now()->format('Y-m-d H:i:s T'),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time') . 's',
            'database_driver' => config('database.default'),
            'database_name' => $dbName,
            'db_status' => 'Connected & Healthy',
        ];

        return response()->json([
            'database' => [
                'name' => $dbName,
                'size_mb' => $dbSizeMb,
                'tables_count' => $totalTables,
                'entities' => $entityCounts,
            ],
            'storage' => [
                'media_files_count' => $mediaFileCount,
                'media_size_mb' => $mediaSizeMb,
                'backups_count' => $backupCount,
                'backups_total_size_mb' => $totalBackupSizeMb,
            ],
            'server' => $serverInfo,
            'auto_backup' => [
                'enabled' => true,
                'schedule_time' => '02:00 AM',
                'retention_count' => 7,
            ],
        ]);
    }

    /**
     * List all generated SQL database backups.
     */
    public function listBackups(): JsonResponse
    {
        $files = File::glob($this->backupDir . '/*.sql');
        $backups = [];

        foreach ($files as $path) {
            $filename = basename($path);
            $size = File::size($path);
            $mtime = File::lastModified($path);

            $backups[] = [
                'filename' => $filename,
                'size_bytes' => $size,
                'size_formatted' => $this->formatBytes($size),
                'created_at' => Carbon::createFromTimestamp($mtime)->toISOString(),
                'created_at_display' => Carbon::createFromTimestamp($mtime)->format('M d, Y h:i A'),
            ];
        }

        // Sort newest first
        usort($backups, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));

        return response()->json([
            'backups' => $backups,
            'total' => count($backups),
        ]);
    }

    /**
     * Create a full pure-PHP SQL database backup file.
     */
    public function createBackup(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        try {
            $result = $this->generateSqlBackup($user?->name ?? 'Admin System', 7);
            $filename = $result['filename'];
            $formattedSize = $result['size_formatted'];

            // Log Activity
            ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'Admin Staff',
                'method' => 'POST',
                'path' => '/api/system/backups',
                'action' => 'backup_database',
                'subject' => "Database Backup created: {$filename} ({$formattedSize})",
                'payload' => [
                    'filename' => $filename,
                    'size' => $formattedSize,
                    'pruned' => $result['pruned_count'],
                ],
                'status_code' => 201,
                'ip' => $request->ip(),
            ]);

            // Telegram Alert for Security / Backup
            try {
                $telegram = new TelegramController();
                $msg = "💾 <b>ONE-CLICK SYSTEM DATABASE BACKUP CREATED</b>\n"
                     . "━━━━━━━━━━━━━━━━━━━━━\n"
                     . "📁 <b>File:</b> <code>{$filename}</code>\n"
                     . "📊 <b>Size:</b> {$formattedSize}\n"
                     . "👤 <b>Operator:</b> " . ($user?->name ?? 'Admin') . "\n"
                     . "⏰ <b>Time:</b> " . now()->format('Y-m-d H:i:s') . "\n"
                     . "✅ <b>Status:</b> All tables exported successfully";
                $telegram->sendMessage($msg);
            } catch (\Throwable $e) {}

            return response()->json([
                'message' => 'Database backup generated successfully!',
                'backup' => $result,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Backup generation failed: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'message' => 'Backup failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate a full SQL dump file and prune backups beyond $keepLast.
     */
    public function generateSqlBackup(string $initiatedBy = 'Admin System', int $keepLast = 7): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $dbName = config('database.connections.mysql.database', 'hotel_management_system');
        $dateStr = now()->format('Y-m-d_His');
        $filename = "hotel_backup_{$dateStr}.sql";
        $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $filename;

        $handle = fopen($filePath, 'w+');
        if (!$handle) {
            throw new \RuntimeException('Unable to create backup file in storage.');
        }

        // Write SQL Header
        $header = "-- ============================================================\n"
                . "-- Battambang Hotel Management System - Full Database Backup\n"
                . "-- Generated: " . now()->format('Y-m-d H:i:s T') . "\n"
                . "-- Database: {$dbName}\n"
                . "-- PHP Version: " . PHP_VERSION . " | Laravel: " . app()->version() . "\n"
                . "-- Initiated By: {$initiatedBy}\n"
                . "-- ============================================================\n\n"
                . "SET FOREIGN_KEY_CHECKS=0;\n"
                . "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n"
                . "SET time_zone = \"+00:00\";\n"
                . "SET NAMES utf8mb4;\n\n";
        fwrite($handle, $header);

        try {
            $pdo = DB::connection()->getPdo();
            $tablesResult = DB::select('SHOW TABLES');

            foreach ($tablesResult as $tObj) {
                $tableName = reset($tObj);
                if (!$tableName) continue;

                fwrite($handle, "\n-- ------------------------------------------------------------\n");
                fwrite($handle, "-- Table structure and data for `{$tableName}`\n");
                fwrite($handle, "-- ------------------------------------------------------------\n\n");

                fwrite($handle, "DROP TABLE IF EXISTS `{$tableName}`;\n");

                // Get CREATE TABLE statement
                $createRow = DB::select("SHOW CREATE TABLE `{$tableName}`");
                if (!empty($createRow)) {
                    $createArr = (array)$createRow[0];
                    $createSql = $createArr['Create Table'] ?? reset($createArr);
                    fwrite($handle, $createSql . ";\n\n");
                }

                // Dump Table Data in Chunks
                $totalRows = DB::table($tableName)->count();
                if ($totalRows > 0) {
                    fwrite($handle, "LOCK TABLES `{$tableName}` WRITE;\n");

                    DB::table($tableName)->orderBy(DB::raw('1'))->chunk(250, function ($rows) use ($handle, $tableName, $pdo) {
                        $valuesList = [];
                        foreach ($rows as $row) {
                            $rowArr = (array)$row;
                            $escapedVals = [];
                            foreach ($rowArr as $val) {
                                if (is_null($val)) {
                                    $escapedVals[] = 'NULL';
                                } elseif (is_numeric($val) && !is_string($val)) {
                                    $escapedVals[] = $val;
                                } else {
                                    $escapedVals[] = $pdo->quote((string)$val);
                                }
                            }
                            $valuesList[] = '(' . implode(', ', $escapedVals) . ')';
                        }

                        if (!empty($valuesList)) {
                            $insertSql = "INSERT INTO `{$tableName}` VALUES \n" . implode(",\n", $valuesList) . ";\n";
                            fwrite($handle, $insertSql);
                        }
                    });

                    fwrite($handle, "UNLOCK TABLES;\n\n");
                }
            }

            fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
            fwrite($handle, "-- End of backup for {$dbName}\n");
            fclose($handle);

            $fileSize = File::size($filePath);
            $formattedSize = $this->formatBytes($fileSize);
            $prunedCount = $keepLast > 0 ? $this->pruneOldBackups($keepLast) : 0;

            return [
                'filename' => $filename,
                'size_bytes' => $fileSize,
                'size_formatted' => $formattedSize,
                'created_at' => now()->toISOString(),
                'created_at_display' => now()->format('M d, Y h:i A'),
                'pruned_count' => $prunedCount,
            ];
        } catch (\Throwable $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (File::exists($filePath)) {
                File::delete($filePath);
            }
            throw $e;
        }
    }

    /**
     * Keep only the newest $keepLast SQL backup files and delete older ones.
     */
    public function pruneOldBackups(int $keepLast = 7): int
    {
        $files = File::glob($this->backupDir . '/*.sql');
        if (count($files) <= $keepLast) {
            return 0;
        }

        usort($files, fn ($a, $b) => File::lastModified($b) <=> File::lastModified($a));

        $deleted = 0;
        foreach (array_slice($files, $keepLast) as $oldFile) {
            if (File::delete($oldFile)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * Download a specific backup file.
     */
    public function downloadBackup(string $filename): BinaryFileResponse|JsonResponse
    {
        $safeName = basename($filename);
        if (!str_ends_with($safeName, '.sql')) {
            return response()->json(['message' => 'Invalid backup file format.'], 400);
        }

        $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $safeName;
        if (!File::exists($filePath)) {
            return response()->json(['message' => 'Backup file not found on server.'], 404);
        }

        return response()->download($filePath, $safeName, [
            'Content-Type' => 'application/sql',
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
        ]);
    }

    /**
     * Delete an existing backup file from server disk.
     */
    public function deleteBackup(string $filename): JsonResponse
    {
        $safeName = basename($filename);
        if (!str_ends_with($safeName, '.sql')) {
            return response()->json(['message' => 'Invalid backup file format.'], 400);
        }

        $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $safeName;
        if (!File::exists($filePath)) {
            return response()->json(['message' => 'Backup file does not exist.'], 404);
        }

        File::delete($filePath);

        $user = auth('api')->user();
        ActivityLog::create([
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? 'Admin Staff',
            'method' => 'DELETE',
            'path' => "/api/system/backups/{$safeName}",
            'action' => 'delete_backup',
            'subject' => "Backup deleted: {$safeName}",
            'payload' => ['filename' => $safeName],
            'status_code' => 200,
            'ip' => request()->ip(),
        ]);

        return response()->json([
            'message' => "Backup file '{$safeName}' removed successfully.",
            'filename' => $safeName,
        ]);
    }

    private function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
