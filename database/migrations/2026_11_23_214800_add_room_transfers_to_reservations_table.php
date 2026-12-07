<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('reservations', 'original_room_id')) {
                $table->unsignedBigInteger('original_room_id')->nullable()->after('room_id');
            }
            if (!Schema::hasColumn('reservations', 'room_transfers')) {
                $table->json('room_transfers')->nullable()->after('consumption_details');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (Schema::hasColumn('reservations', 'original_room_id')) {
                $table->dropColumn('original_room_id');
            }
            if (Schema::hasColumn('reservations', 'room_transfers')) {
                $table->dropColumn('room_transfers');
            }
        });
    }
};
