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
        Schema::create('seasonal_pricings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->enum('type', ['weekend', 'holiday', 'season', 'custom'])->default('season');
            $table->string('room_type', 100)->nullable(); // null means all room types
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->json('days_of_week')->nullable(); // e.g. [5, 6] for Friday & Saturday (0 = Sunday, 6 = Saturday)
            $table->enum('adjustment_type', ['percentage', 'fixed_amount'])->default('percentage');
            $table->decimal('adjustment_value', 8, 2); // e.g. 15.00 for +15%, -10.00 for -10%, 20.00 for +$20
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seasonal_pricings');
    }
};
