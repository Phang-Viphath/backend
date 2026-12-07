<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Modify status column to allow flexible statuses (available, occupied, cleaning, cleaned, inspected, maintenance)
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE rooms MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'available'");
        }

        Schema::table('rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('rooms', 'inspector_id')) {
                $table->foreignId('inspector_id')->nullable()->after('housekeeper_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('rooms', 'inspected_at')) {
                $table->timestamp('inspected_at')->nullable()->after('cleaned_at');
            }
            if (!Schema::hasColumn('rooms', 'inspection_notes')) {
                $table->text('inspection_notes')->nullable()->after('inspected_at');
            }
            if (!Schema::hasColumn('rooms', 'inspection_checklist')) {
                $table->json('inspection_checklist')->nullable()->after('inspection_notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            if (Schema::hasColumn('rooms', 'inspector_id')) {
                $table->dropForeign(['inspector_id']);
                $table->dropColumn('inspector_id');
            }
            if (Schema::hasColumn('rooms', 'inspected_at')) {
                $table->dropColumn('inspected_at');
            }
            if (Schema::hasColumn('rooms', 'inspection_notes')) {
                $table->dropColumn('inspection_notes');
            }
            if (Schema::hasColumn('rooms', 'inspection_checklist')) {
                $table->dropColumn('inspection_checklist');
            }
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE rooms MODIFY COLUMN status ENUM('available', 'occupied', 'cleaning', 'maintenance') NOT NULL DEFAULT 'available'");
        }
    }
};
