<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use HasFactory;

    protected $fillable = [
        'number',
        'type',
        'type_km',
        'floor',
        'capacity',
        'price',
        'status',
        'housekeeper_id',
        'inspector_id',
        'cleaning_notes',
        'cleaned_at',
        'inspected_at',
        'inspection_notes',
        'inspection_checklist',
        'image',
        'description',
        'description_km',
        'amenities',
        'ical_token',
        'ical_import_url',
        'ical_last_synced_at',
    ];

    protected $casts = [
        'amenities' => 'array',
        'cleaned_at' => 'datetime',
        'inspected_at' => 'datetime',
        'inspection_checklist' => 'array',
        'ical_last_synced_at' => 'datetime',
    ];

    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id')->select('id', 'name', 'email');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id')->select('id', 'name', 'email');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservations::class);
    }

    public function blockedDates(): HasMany
    {
        return $this->hasMany(RoomBlockedDate::class, 'room_id');
    }

    public function ensureIcalToken(): string
    {
        if (empty($this->ical_token)) {
            $this->ical_token = \Illuminate\Support\Str::random(32);
            $this->save();
        }
        return $this->ical_token;
    }
    public function historys(): HasMany
    {
        return $this->hasMany(Historys::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(RoomMaintenance::class, 'room_id');
    }

    public function activeMaintenance(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(RoomMaintenance::class, 'room_id')
            ->whereIn('status', ['reported', 'in_progress'])
            ->latestOfMany();
    }
}