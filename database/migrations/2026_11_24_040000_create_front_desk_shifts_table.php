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
        Schema::create('front_desk_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('user_name', 150);
            $table->string('shift_name', 100); // e.g. Morning Shift (វេនព្រឹក), Evening Shift, Night Shift
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->enum('status', ['open', 'closed'])->default('open');
            
            // Opening floats
            $table->decimal('opening_float_usd', 10, 2)->default(0);
            $table->decimal('opening_float_khr', 12, 2)->default(0);
            
            // Financial transactions during shift
            $table->decimal('cash_collected_usd', 10, 2)->default(0);
            $table->decimal('cash_refunded_usd', 10, 2)->default(0);
            $table->decimal('khqr_collected_usd', 10, 2)->default(0);
            $table->decimal('card_collected_usd', 10, 2)->default(0);
            $table->decimal('total_revenue_usd', 10, 2)->default(0);

            // Reconcile / Counting
            $table->decimal('expected_cash_usd', 10, 2)->default(0);
            $table->decimal('actual_cash_usd', 10, 2)->nullable();
            $table->decimal('actual_cash_khr', 12, 2)->nullable();
            $table->decimal('cash_variance_usd', 10, 2)->nullable(); // actual - expected (positive = over, negative = short)

            // Front desk operations count
            $table->integer('checkins_count')->default(0);
            $table->integer('checkouts_count')->default(0);
            $table->integer('transfers_count')->default(0);

            // Handover & Notes
            $table->text('notes')->nullable();
            $table->foreignId('handover_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handover_to_user_name', 150)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('front_desk_shifts');
    }
};
