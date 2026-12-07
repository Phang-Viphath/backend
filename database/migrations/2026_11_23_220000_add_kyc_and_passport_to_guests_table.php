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
        Schema::table('guests', function (Blueprint $table) {
            if (!Schema::hasColumn('guests', 'id_card_type')) {
                $table->string('id_card_type')->default('National ID')->after('phone');
            }
            if (!Schema::hasColumn('guests', 'id_card_number')) {
                $table->string('id_card_number')->nullable()->after('id_card_type');
            }
            if (!Schema::hasColumn('guests', 'nationality')) {
                $table->string('nationality')->default('Cambodian')->after('id_card_number');
            }
            if (!Schema::hasColumn('guests', 'gender')) {
                $table->string('gender')->nullable()->after('nationality');
            }
            if (!Schema::hasColumn('guests', 'dob')) {
                $table->date('dob')->nullable()->after('gender');
            }
            if (!Schema::hasColumn('guests', 'address')) {
                $table->text('address')->nullable()->after('dob');
            }
            if (!Schema::hasColumn('guests', 'id_card_image')) {
                $table->string('id_card_image')->nullable()->after('image');
            }
            if (!Schema::hasColumn('guests', 'id_verified_at')) {
                $table->timestamp('id_verified_at')->nullable()->after('id_card_image');
            }
            if (!Schema::hasColumn('guests', 'id_verified_by')) {
                $table->string('id_verified_by')->nullable()->after('id_verified_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn([
                'id_card_type',
                'id_card_number',
                'nationality',
                'gender',
                'dob',
                'address',
                'id_card_image',
                'id_verified_at',
                'id_verified_by',
            ]);
        });
    }
};
