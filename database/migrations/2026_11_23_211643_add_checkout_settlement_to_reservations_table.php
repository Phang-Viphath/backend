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
            if (!Schema::hasColumn('reservations', 'deposit_amount')) {
                $table->decimal('deposit_amount', 10, 2)->default(0)->after('total');
            }
            if (!Schema::hasColumn('reservations', 'deposit_refunded')) {
                $table->decimal('deposit_refunded', 10, 2)->default(0)->after('deposit_amount');
            }
            if (!Schema::hasColumn('reservations', 'minibar_charges')) {
                $table->decimal('minibar_charges', 10, 2)->default(0)->after('deposit_refunded');
            }
            if (!Schema::hasColumn('reservations', 'consumption_details')) {
                $table->json('consumption_details')->nullable()->after('minibar_charges');
            }
            if (!Schema::hasColumn('reservations', 'settlement_notes')) {
                $table->text('settlement_notes')->nullable()->after('consumption_details');
            }
            if (!Schema::hasColumn('reservations', 'settled_at')) {
                $table->timestamp('settled_at')->nullable()->after('settlement_notes');
            }
            if (!Schema::hasColumn('reservations', 'settled_by_name')) {
                $table->string('settled_by_name')->nullable()->after('settled_at');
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
                'deposit_amount',
                'deposit_refunded',
                'minibar_charges',
                'consumption_details',
                'settlement_notes',
                'settled_at',
                'settled_by_name',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
