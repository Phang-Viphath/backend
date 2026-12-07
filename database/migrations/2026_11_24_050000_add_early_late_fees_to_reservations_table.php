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
            if (!Schema::hasColumn('reservations', 'late_checkout_fee')) {
                $table->decimal('late_checkout_fee', 10, 2)->default(0)->after('minibar_charges');
            }
            if (!Schema::hasColumn('reservations', 'late_checkout_tier')) {
                $table->string('late_checkout_tier')->nullable()->after('late_checkout_fee');
            }
            if (!Schema::hasColumn('reservations', 'early_checkin_fee')) {
                $table->decimal('early_checkin_fee', 10, 2)->default(0)->after('late_checkout_tier');
            }
            if (!Schema::hasColumn('reservations', 'early_checkin_tier')) {
                $table->string('early_checkin_tier')->nullable()->after('early_checkin_fee');
            }
            if (!Schema::hasColumn('reservations', 'actual_checkin_at')) {
                $table->timestamp('actual_checkin_at')->nullable()->after('early_checkin_tier');
            }
            if (!Schema::hasColumn('reservations', 'actual_checkout_at')) {
                $table->timestamp('actual_checkout_at')->nullable()->after('actual_checkin_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $cols = [
                'late_checkout_fee',
                'late_checkout_tier',
                'early_checkin_fee',
                'early_checkin_tier',
                'actual_checkin_at',
                'actual_checkout_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
