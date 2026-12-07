<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hotel_expenses')) {
            Schema::create('hotel_expenses', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('category')->default('other')->index(); // utilities, supplies, maintenance, salary, marketing, other
                $table->decimal('amount', 10, 2)->default(0);
                $table->date('expense_date')->index();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->string('recorded_by_name')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_expenses');
    }
};
