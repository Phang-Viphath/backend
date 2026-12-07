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
        Schema::create('concierge_messages', function (Blueprint $table) {
            $table->id();
            $table->string('room_number', 20)->index();
            $table->unsignedBigInteger('reservation_id')->nullable()->index();
            $table->string('guest_name', 100)->nullable();
            $table->enum('sender', ['guest', 'reception'])->default('guest');
            $table->string('staff_name', 100)->nullable();
            $table->text('message');
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('concierge_messages');
    }
};
