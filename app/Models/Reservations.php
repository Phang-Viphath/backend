<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservations extends Model
{
    use HasFactory;

    protected $table = 'reservations';

    protected $fillable = [
        'guest_id',
        'room_id',
        'check_in',
        'check_out',
        'status',
        'total',
        'payment_md5',
        'payment_option',
        'paid_amount',
        'download_token',
        'coupon_code',
        'discount_amount',
        'loyalty_discount_amount',
        'loyalty_tier_applied',
        'points_redeemed',
        'points_discount_amount',
        'add_ons',
        'special_requests',
        'deposit_amount',
        'deposit_refunded',
        'minibar_charges',
        'consumption_details',
        'settlement_notes',
        'settled_at',
        'settled_by_name',
        'original_room_id',
        'room_transfers',
        'booking_group_id',
        'is_primary_group_res',
        'late_checkout_fee',
        'late_checkout_tier',
        'early_checkin_fee',
        'early_checkin_tier',
        'actual_checkin_at',
        'actual_checkout_at',
        'review_requested_at',
        'pre_checked_in_at',
        'arrival_time',
        'guest_signature',
    ];

    protected static function booted(): void
    {
        static::creating(function (Reservations $reservation) {
            if (empty($reservation->download_token)) {
                $reservation->download_token = \Illuminate\Support\Str::random(40);
            }
        });
    }

    protected $casts = [
        'add_ons' => 'array',
        'consumption_details' => 'array',
        'total' => 'float',
        'paid_amount' => 'float',
        'discount_amount' => 'float',
        'loyalty_discount_amount' => 'float',
        'points_redeemed' => 'integer',
        'points_discount_amount' => 'float',
        'deposit_amount' => 'float',
        'deposit_refunded' => 'float',
        'minibar_charges' => 'float',
        'late_checkout_fee' => 'float',
        'early_checkin_fee' => 'float',
        'actual_checkin_at' => 'datetime',
        'actual_checkout_at' => 'datetime',
        'review_requested_at' => 'datetime',
        'pre_checked_in_at' => 'datetime',
        'settled_at' => 'datetime',
        'room_transfers' => 'array',
    ];

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guests::class, 'guest_id');
    }
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
    public function originalRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'original_room_id');
    }
    public function historys(): HasMany
    {
        return $this->hasMany(Historys::class, 'reservation_id');
    }

    public function review(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Review::class, 'reservation_id');
    }

    public function groupReservations(): HasMany
    {
        return $this->hasMany(Reservations::class, 'booking_group_id', 'booking_group_id')->with('room');
    }

    public function posOrders(): HasMany
    {
        return $this->hasMany(PosOrder::class, 'reservation_id');
    }
}