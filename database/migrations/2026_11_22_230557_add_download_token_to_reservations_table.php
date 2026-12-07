<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('reservations', 'download_token')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->string('download_token', 64)->nullable()->index()->after('payment_md5');
            });
        }

        // Backfill existing reservations
        $reservations = DB::table('reservations')->whereNull('download_token')->get();
        foreach ($reservations as $res) {
            DB::table('reservations')->where('id', $res->id)->update([
                'download_token' => Str::random(40)
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reservations', 'download_token')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('download_token');
            });
        }
    }
};
