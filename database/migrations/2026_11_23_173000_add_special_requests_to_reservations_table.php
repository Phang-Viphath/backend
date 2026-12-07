<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('reservations', 'special_requests')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->text('special_requests')->nullable()->after('add_ons');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('reservations', 'special_requests')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('special_requests');
            });
        }
    }
};
