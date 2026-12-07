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
        Schema::table('rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('rooms', 'housekeeper_id')) {
                $table->foreignId('housekeeper_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('rooms', 'cleaning_notes')) {
                $table->text('cleaning_notes')->nullable()->after('housekeeper_id');
            }
            if (!Schema::hasColumn('rooms', 'cleaned_at')) {
                $table->timestamp('cleaned_at')->nullable()->after('cleaning_notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            if (Schema::hasColumn('rooms', 'housekeeper_id')) {
                $table->dropForeign(['housekeeper_id']);
                $table->dropColumn('housekeeper_id');
            }
            if (Schema::hasColumn('rooms', 'cleaning_notes')) {
                $table->dropColumn('cleaning_notes');
            }
            if (Schema::hasColumn('rooms', 'cleaned_at')) {
                $table->dropColumn('cleaned_at');
            }
        });
    }
};
