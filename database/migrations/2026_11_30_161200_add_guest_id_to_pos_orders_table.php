<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_orders') && !Schema::hasColumn('pos_orders', 'guest_id')) {
            Schema::table('pos_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('guest_id')->nullable()->after('reservation_id')->index();
                $table->foreign('guest_id')->references('id')->on('guests')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pos_orders') && Schema::hasColumn('pos_orders', 'guest_id')) {
            Schema::table('pos_orders', function (Blueprint $table) {
                $table->dropForeign(['guest_id']);
                $table->dropColumn('guest_id');
            });
        }
    }
};
