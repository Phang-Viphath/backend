<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('rooms', 'ical_token')) {
                $table->string('ical_token', 64)->nullable()->unique()->after('amenities');
            }
            if (!Schema::hasColumn('rooms', 'ical_import_url')) {
                $table->string('ical_import_url', 500)->nullable()->after('ical_token');
            }
            if (!Schema::hasColumn('rooms', 'ical_last_synced_at')) {
                $table->timestamp('ical_last_synced_at')->nullable()->after('ical_import_url');
            }
        });

        if (!Schema::hasTable('room_blocked_dates')) {
            Schema::create('room_blocked_dates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('room_id')->constrained('rooms')->onDelete('cascade');
                $table->date('start_date');
                $table->date('end_date');
                $table->string('source', 40)->default('ical');
                $table->string('summary', 255)->nullable();
                $table->string('uid', 255)->nullable();
                $table->timestamps();

                $table->index(['room_id', 'start_date', 'end_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('room_blocked_dates');

        Schema::table('rooms', function (Blueprint $table) {
            foreach (['ical_last_synced_at', 'ical_import_url', 'ical_token'] as $col) {
                if (Schema::hasColumn('rooms', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
