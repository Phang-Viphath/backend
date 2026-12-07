<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'user_name',
        'method',
        'path',
        'action',
        'subject',
        'payload',
        'status_code',
        'ip',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (ActivityLog $log) {
            if (empty($log->method)) {
                $log->method = request()?->method() ?: 'POST';
            }
            if (empty($log->path)) {
                $log->path = '/' . ltrim((string) (request()?->path() ?: 'api'), '/');
            }
            if (empty($log->user_name)) {
                $log->user_name = auth('api')->user()?->name ?? 'System';
            }
            if (is_null($log->status_code)) {
                $log->status_code = 200;
            }
            if (empty($log->ip)) {
                $log->ip = request()?->ip() ?? '127.0.0.1';
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
