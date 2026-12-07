<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE reservations MODIFY COLUMN status ENUM('Pending', 'Confirmed', 'Checked In', 'Checked Out', 'Cancelled', 'No Show') NOT NULL DEFAULT 'Pending'");
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE reservations MODIFY COLUMN status ENUM('Pending', 'Confirmed', 'Checked In', 'Checked Out', 'Cancelled') NOT NULL DEFAULT 'Pending'");
        }
    }
};
