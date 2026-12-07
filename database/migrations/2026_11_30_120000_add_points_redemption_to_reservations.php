<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('reservations', 'points_redeemed')) {
                $table->unsignedInteger('points_redeemed')->default(0)->after('loyalty_tier_applied');
            }
            if (!Schema::hasColumn('reservations', 'points_discount_amount')) {
                $table->decimal('points_discount_amount', 10, 2)->default(0.00)->after('points_redeemed');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $cols = array_filter(['points_redeemed', 'points_discount_amount'], fn ($c) => Schema::hasColumn('reservations', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
