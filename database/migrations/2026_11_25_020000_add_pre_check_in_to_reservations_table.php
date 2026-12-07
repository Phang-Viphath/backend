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
            if (!Schema::hasColumn('reservations', 'pre_checked_in_at')) {
                $table->timestamp('pre_checked_in_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('reservations', 'arrival_time')) {
                $table->string('arrival_time', 50)->nullable()->after('pre_checked_in_at');
            }
            if (!Schema::hasColumn('reservations', 'guest_signature')) {
                $table->longText('guest_signature')->nullable()->after('arrival_time');
            }
            if (!Schema::hasColumn('reservations', 'kyc_notes')) {
                $table->text('kyc_notes')->nullable()->after('guest_signature');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn([
                'pre_checked_in_at',
                'arrival_time',
                'guest_signature',
                'kyc_notes',
            ]);
        });
    }
};
