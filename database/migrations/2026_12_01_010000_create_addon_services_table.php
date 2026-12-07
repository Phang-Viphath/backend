<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('addon_services')) {
            Schema::create('addon_services', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->nullable();
                $table->string('name_en', 150);
                $table->string('name_km', 150)->nullable();
                $table->string('desc_en', 255)->nullable();
                $table->string('desc_km', 255)->nullable();
                $table->decimal('price', 10, 2)->default(0);
                $table->boolean('per_night')->default(false);
                $table->string('icon', 60)->default('room_service');
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_services');
    }
};
