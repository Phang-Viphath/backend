<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('reservations', 'add_ons')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->json('add_ons')->nullable()->after('discount_amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reservations', 'add_ons')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('add_ons');
            });
        }
    }
};
