<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('reservations', 'payment_option')) {
                $table->string('payment_option', 30)->default('full')->after('payment_md5');
            }
            if (!Schema::hasColumn('reservations', 'paid_amount')) {
                $table->decimal('paid_amount', 10, 2)->nullable()->after('payment_option');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (Schema::hasColumn('reservations', 'paid_amount')) {
                $table->dropColumn('paid_amount');
            }
            if (Schema::hasColumn('reservations', 'payment_option')) {
                $table->dropColumn('payment_option');
            }
        });
    }
};
