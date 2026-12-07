<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostAndFound extends Model
{
    use HasFactory;

    protected $table = 'lost_and_founds';

    protected $fillable = [
        'room_id',
        'item_name',
        'category',
        'found_date',
        'found_by',
        'location_stored',
        'status',
        'claimed_by_name',
        'claimed_at',
        'notes',
        'image',
    ];

    protected $casts = [
        'found_date' => 'date:Y-m-d',
        'claimed_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id')->select('id', 'number', 'type', 'floor');
    }

    public function foundByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'found_by')->select('id', 'name', 'email');
    }
}
