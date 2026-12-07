<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyNightAudit extends Model
{
    use HasFactory;

    protected $table = 'daily_night_audits';

    protected $fillable = [
        'audit_date',
        'audited_by',
        'audited_by_name',
        'total_revenue',
        'room_revenue',
        'addons_revenue',
        'discount_total',
        'cash_total',
        'online_total',
        'actual_cash_counted',
        'cash_variance',
        'checkins_count',
        'checkouts_count',
        'occupied_rooms_count',
        'cancellations_count',
        'status',
        'notes',
        'closed_at',
    ];

    protected $casts = [
        'audit_date' => 'date:Y-m-d',
        'total_revenue' => 'float',
        'room_revenue' => 'float',
        'addons_revenue' => 'float',
        'discount_total' => 'float',
        'cash_total' => 'float',
        'online_total' => 'float',
        'actual_cash_counted' => 'float',
        'cash_variance' => 'float',
        'checkins_count' => 'integer',
        'checkouts_count' => 'integer',
        'occupied_rooms_count' => 'integer',
        'cancellations_count' => 'integer',
        'closed_at' => 'datetime',
    ];

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'audited_by');
    }
}
