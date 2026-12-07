<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('integrations')) {
            Schema::create('integrations', function (Blueprint $table) {
                $table->id();
                $table->string('telegram_bot_token', 255)->nullable();
                $table->string('telegram_chat_id', 100)->nullable();
                $table->boolean('bakong_is_test')->default(false);
                $table->string('bakong_merchant_name', 100)->nullable();
                $table->string('wifi_ssid', 100)->nullable();
                $table->string('wifi_password', 100)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations');
    }
};
