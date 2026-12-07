<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Integration extends Model
{
    use HasFactory;

    protected $fillable = [
        'telegram_bot_token',
        'telegram_chat_id',
        'bakong_is_test',
        'bakong_merchant_name',
        'bakong_merchant_id',
        'bakong_api_key',
        'bakong_api_base_url',
        'bakong_receiver_name',
        'bakong_receiver_city',
        'bakong_currency',
        'wifi_ssid',
        'wifi_password',
    ];

    protected $casts = [
        'bakong_is_test' => 'boolean',
    ];

    public static function current(): ?self
    {
        if (!Schema::hasTable('integrations')) {
            return null;
        }

        $record = self::first();
        if ($record) {
            return $record;
        }

        $savedTest = Setting::get('bakong_is_test');
        $isTest = ($savedTest !== null && $savedTest !== '')
            ? in_array((string) $savedTest, ['1', 'true', 'on'], true)
            : (bool) config('services.bakong.is_test', false);

        return self::create([
            'telegram_bot_token' => Setting::get('telegram_bot_token') ?: (string) (config('services.telegram.bot_token') ?? ''),
            'telegram_chat_id' => Setting::get('telegram_chat_id') ?: (string) (config('services.telegram.chat_id') ?? ''),
            'bakong_is_test' => $isTest,
            'bakong_merchant_name' => Setting::get('bakong_merchant_name') ?: (string) (config('services.bakong.merchant.name') ?: 'Battambang Hotel'),
            'bakong_merchant_id' => (string) (config('services.bakong.merchant.bakong_id') ?? ''),
            'bakong_api_key' => (string) (config('services.bakong.token') ?? ''),
            'bakong_api_base_url' => (string) (config('services.bakong.api_url') ?: 'https://api-bakong.nbc.gov.kh'),
            'bakong_receiver_name' => (string) (config('services.bakong.merchant.name') ?: 'Battambang Hotel'),
            'bakong_receiver_city' => (string) (config('services.bakong.merchant.city') ?: 'Phnom Penh'),
            'bakong_currency' => (string) (config('services.bakong.currency') ?: 'USD'),
            'wifi_ssid' => Setting::get('wifi_ssid') ?: 'Battambang Hotel Guest Wi-Fi',
            'wifi_password' => Setting::get('wifi_password') ?: 'Battambang@2026',
        ]);
    }
}
