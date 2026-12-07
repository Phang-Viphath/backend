<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConciergeMessage extends Model
{
    use HasFactory;

    protected $table = 'concierge_messages';

    protected $fillable = [
        'room_number',
        'reservation_id',
        'guest_name',
        'sender',
        'staff_name',
        'message',
        'is_read',
    ];

    protected $casts = [
        'is_read' => 'boolean',
    ];

    public function reservation()
    {
        return $this->belongsTo(Reservations::class, 'reservation_id');
    }
}
