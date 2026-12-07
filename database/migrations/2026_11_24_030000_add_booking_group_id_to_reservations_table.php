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
            if (!Schema::hasColumn('reservations', 'booking_group_id')) {
                $table->string('booking_group_id', 50)->nullable()->after('id')->index();
            }
            if (!Schema::hasColumn('reservations', 'is_primary_group_res')) {
                $table->boolean('is_primary_group_res')->default(false)->after('booking_group_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (Schema::hasColumn('reservations', 'is_primary_group_res')) {
                $table->dropColumn('is_primary_group_res');
            }
            if (Schema::hasColumn('reservations', 'booking_group_id')) {
                $table->dropIndex(['booking_group_id']);
                $table->dropColumn('booking_group_id');
            }
        });
    }
};
