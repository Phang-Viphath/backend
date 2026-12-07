<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PosOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'reservation_id',
        'guest_id',
        'room_number',
        'guest_name',
        'order_source',
        'status',
        'payment_status',
        'subtotal',
        'tax',
        'total',
        'special_instructions',
        'delivered_at',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'tax' => 'float',
        'total' => 'float',
        'delivered_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(PosOrderItem::class, 'order_id');
    }

    public function reservation()
    {
        return $this->belongsTo(Reservations::class, 'reservation_id');
    }
}
