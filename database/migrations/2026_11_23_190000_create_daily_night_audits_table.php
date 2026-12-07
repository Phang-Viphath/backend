<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_night_audits', function (Blueprint $table) {
            $table->id();
            $table->date('audit_date')->unique();
            $table->unsignedBigInteger('audited_by')->nullable();
            $table->string('audited_by_name')->nullable();
            $table->decimal('total_revenue', 10, 2)->default(0);
            $table->decimal('room_revenue', 10, 2)->default(0);
            $table->decimal('addons_revenue', 10, 2)->default(0);
            $table->decimal('discount_total', 10, 2)->default(0);
            $table->decimal('cash_total', 10, 2)->default(0);
            $table->decimal('online_total', 10, 2)->default(0);
            $table->decimal('actual_cash_counted', 10, 2)->nullable();
            $table->decimal('cash_variance', 10, 2)->nullable();
            $table->integer('checkins_count')->default(0);
            $table->integer('checkouts_count')->default(0);
            $table->integer('occupied_rooms_count')->default(0);
            $table->integer('cancellations_count')->default(0);
            $table->string('status')->default('open'); // 'open', 'closed'
            $table->text('notes')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->foreign('audited_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_night_audits');
    }
};
