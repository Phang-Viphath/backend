<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            try {
                DB::statement("ALTER TABLE roles MODIFY description TEXT NULL");
            } catch (\Throwable $e) {}
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            try {
                DB::statement("ALTER TABLE roles MODIFY description TEXT NOT NULL");
            } catch (\Throwable $e) {}
        }
    }
};
