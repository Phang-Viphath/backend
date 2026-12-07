<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->index(['status', 'check_in', 'check_out'], 'idx_reservations_status_dates');
            $table->index(['room_id', 'status', 'check_in', 'check_out'], 'idx_reservations_room_avail');
            $table->index(['guest_id', 'created_at'], 'idx_reservations_guest_created');
            $table->index('created_at', 'idx_reservations_created_at');
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->index('status', 'idx_rooms_status');
            $table->index(['type', 'status'], 'idx_rooms_type_status');
        });

        Schema::table('hotel_notifications', function (Blueprint $table) {
            $table->index(['is_read', 'created_at'], 'idx_hotel_notifications_read_created');
        });

        Schema::table('guest_service_requests', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_service_requests_status_created');
        });

        Schema::table('pos_orders', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_pos_orders_status_created');
            $table->index(['payment_status', 'reservation_id'], 'idx_pos_orders_payment_res');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('idx_reservations_status_dates');
            $table->dropIndex('idx_reservations_room_avail');
            $table->dropIndex('idx_reservations_guest_created');
            $table->dropIndex('idx_reservations_created_at');
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropIndex('idx_rooms_status');
            $table->dropIndex('idx_rooms_type_status');
        });

        Schema::table('hotel_notifications', function (Blueprint $table) {
            $table->dropIndex('idx_hotel_notifications_read_created');
        });

        Schema::table('guest_service_requests', function (Blueprint $table) {
            $table->dropIndex('idx_service_requests_status_created');
        });

        Schema::table('pos_orders', function (Blueprint $table) {
            $table->dropIndex('idx_pos_orders_status_created');
            $table->dropIndex('idx_pos_orders_payment_res');
        });
    }
};
