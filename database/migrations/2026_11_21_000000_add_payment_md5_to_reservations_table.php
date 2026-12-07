<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            // Bakong transaction md5 used to pay this reservation (prevents re-using one payment for many bookings).
            $table->string('payment_md5', 64)->nullable()->unique()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['payment_md5']);
            $table->dropColumn('payment_md5');
        });
    }
};
