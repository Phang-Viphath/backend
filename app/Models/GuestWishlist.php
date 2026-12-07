<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GuestWishlist extends Model
{
    use HasFactory;

    protected $fillable = [
        'guest_id',
        'room_id',
    ];

    public function guest()
    {
        return $this->belongsTo(Guests::class, 'guest_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
}
