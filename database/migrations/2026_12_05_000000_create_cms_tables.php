<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cms_galleries')) {
            Schema::create('cms_galleries', function (Blueprint $table) {
                $table->id();
                $table->string('title', 150);
                $table->string('title_km', 150)->nullable();
                $table->string('alt', 255)->nullable();
                $table->string('alt_km', 255)->nullable();
                $table->string('src', 1000)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('cms_amenities')) {
            Schema::create('cms_amenities', function (Blueprint $table) {
                $table->id();
                $table->string('icon', 60)->default('star');
                $table->string('title', 150);
                $table->string('title_km', 150)->nullable();
                $table->string('desc', 500)->nullable();
                $table->string('desc_km', 500)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_amenities');
        Schema::dropIfExists('cms_galleries');
    }
};
