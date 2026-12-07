<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrontDeskShift extends Model
{
    use HasFactory;

    protected $table = 'front_desk_shifts';

    protected $fillable = [
        'user_id',
        'user_name',
        'shift_name',
        'opened_at',
        'closed_at',
        'status',
        'opening_float_usd',
        'opening_float_khr',
        'cash_collected_usd',
        'cash_refunded_usd',
        'khqr_collected_usd',
        'card_collected_usd',
        'total_revenue_usd',
        'expected_cash_usd',
        'actual_cash_usd',
        'actual_cash_khr',
        'cash_variance_usd',
        'checkins_count',
        'checkouts_count',
        'transfers_count',
        'notes',
        'handover_to_user_id',
        'handover_to_user_name',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_float_usd' => 'float',
        'opening_float_khr' => 'float',
        'cash_collected_usd' => 'float',
        'cash_refunded_usd' => 'float',
        'khqr_collected_usd' => 'float',
        'card_collected_usd' => 'float',
        'total_revenue_usd' => 'float',
        'expected_cash_usd' => 'float',
        'actual_cash_usd' => 'float',
        'actual_cash_khr' => 'float',
        'cash_variance_usd' => 'float',
        'checkins_count' => 'integer',
        'checkouts_count' => 'integer',
        'transfers_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function handoverUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handover_to_user_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
