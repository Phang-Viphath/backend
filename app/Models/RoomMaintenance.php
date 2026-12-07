<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomMaintenance extends Model
{
    use HasFactory;

    protected $table = 'room_maintenances';

    protected $fillable = [
        'room_id',
        'title',
        'category',
        'priority',
        'status',
        'description',
        'technician_name',
        'reported_by',
        'cost',
        'expected_completion',
        'resolved_at',
        'resolved_by',
        'resolution_notes',
    ];

    protected $casts = [
        'cost' => 'float',
        'expected_completion' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
}
