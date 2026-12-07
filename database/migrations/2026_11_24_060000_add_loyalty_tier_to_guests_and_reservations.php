<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guests')) {
            Schema::table('guests', function (Blueprint $table) {
                if (!Schema::hasColumn('guests', 'loyalty_tier')) {
                    $table->string('loyalty_tier', 20)->default('Bronze')->after('phone');
                }
                if (!Schema::hasColumn('guests', 'loyalty_points')) {
                    $table->unsignedInteger('loyalty_points')->default(0)->after('loyalty_tier');
                }
                if (!Schema::hasColumn('guests', 'lifetime_spent')) {
                    $table->decimal('lifetime_spent', 10, 2)->default(0.00)->after('loyalty_points');
                }
            });
        }

        if (Schema::hasTable('reservations')) {
            Schema::table('reservations', function (Blueprint $table) {
                if (!Schema::hasColumn('reservations', 'loyalty_discount_amount')) {
                    $table->decimal('loyalty_discount_amount', 10, 2)->default(0.00)->after('discount_amount');
                }
                if (!Schema::hasColumn('reservations', 'loyalty_tier_applied')) {
                    $table->string('loyalty_tier_applied', 20)->nullable()->after('loyalty_discount_amount');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('guests')) {
            Schema::table('guests', function (Blueprint $table) {
                $table->dropColumn(['loyalty_tier', 'loyalty_points', 'lifetime_spent']);
            });
        }

        if (Schema::hasTable('reservations')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn(['loyalty_discount_amount', 'loyalty_tier_applied']);
            });
        }
    }
};
