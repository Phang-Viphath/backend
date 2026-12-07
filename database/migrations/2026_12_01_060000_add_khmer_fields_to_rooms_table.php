<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('rooms', 'type_km')) {
                $table->string('type_km', 120)->nullable()->after('type');
            }
            if (!Schema::hasColumn('rooms', 'description_km')) {
                $table->text('description_km')->nullable()->after('description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            foreach (['description_km', 'type_km'] as $col) {
                if (Schema::hasColumn('rooms', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
