<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('concierge_services')) {
            Schema::create('concierge_services', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->nullable();
                $table->string('type', 40)->default('other'); // cleaning, amenities, late_checkout, maintenance, other
                $table->string('icon', 60)->default('room_service');
                $table->string('title_en', 150);
                $table->string('title_km', 150)->nullable();
                $table->string('desc_en', 255)->nullable();
                $table->string('desc_km', 255)->nullable();
                $table->string('placeholder', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('concierge_services');
    }
};
