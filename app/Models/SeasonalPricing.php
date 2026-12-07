<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class SeasonalPricing extends Model
{
    use HasFactory;

    protected $table = 'seasonal_pricings';

    protected $fillable = [
        'name',
        'type',
        'room_type',
        'room_id',
        'start_date',
        'end_date',
        'days_of_week',
        'adjustment_type',
        'adjustment_value',
        'priority',
        'is_active',
        'description',
    ];

    protected $casts = [
        'days_of_week' => 'array',
        'adjustment_value' => 'float',
        'priority' => 'integer',
        'is_active' => 'boolean',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    /**
     * Check if this pricing rule applies to a specific date and room.
     */
    public function appliesTo(Carbon $date, Room $room): bool
    {
        if (!$this->is_active || (int) $this->is_active === 0 || $this->is_active === '0' || $this->is_active === false) {
            return false;
        }

        // Room specific check
        if ($this->room_id && (int) $this->room_id !== (int) $room->id) {
            return false;
        }

        // Room type check (case-insensitive)
        if (!empty($this->room_type) && strcasecmp(trim($this->room_type), trim($room->type)) !== 0) {
            return false;
        }

        $dateStr = $date->format('Y-m-d');

        // Date range check (for holiday, season, custom)
        if ($this->start_date && $this->end_date) {
            $startStr = Carbon::parse($this->start_date)->format('Y-m-d');
            $endStr = Carbon::parse($this->end_date)->format('Y-m-d');
            if ($dateStr < $startStr || $dateStr > $endStr) {
                return false;
            }
        } elseif ($this->start_date) {
            $startStr = Carbon::parse($this->start_date)->format('Y-m-d');
            if ($dateStr < $startStr) {
                return false;
            }
        }

        // Days of week check (0 = Sunday, 1 = Monday, ..., 5 = Friday, 6 = Saturday)
        if (!empty($this->days_of_week) && is_array($this->days_of_week)) {
            $dayOfWeek = (int) $date->dayOfWeek;
            if (!in_array($dayOfWeek, array_map('intval', $this->days_of_week), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Calculate adjusted rate for a given base rate.
     */
    public function calculateAdjustment(float $basePrice): array
    {
        $value = (float) $this->adjustment_value;
        $difference = 0.0;

        if ($this->adjustment_type === 'percentage') {
            // E.g. +20% -> $50 * 0.20 = $10.00
            $difference = round(($basePrice * $value) / 100, 2);
        } else {
            // Fixed amount -> +$15.00
            $difference = round($value, 2);
        }

        $finalPrice = max(0.0, round($basePrice + $difference, 2));

        return [
            'rule_id' => $this->id,
            'rule_name' => $this->name,
            'rule_type' => $this->type,
            'adjustment_type' => $this->adjustment_type,
            'adjustment_value' => $value,
            'difference' => $difference,
            'final_price' => $finalPrice,
        ];
    }
}
