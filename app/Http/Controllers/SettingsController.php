<?php

namespace App\Http\Controllers;

use App\Models\CmsAmenity;
use App\Models\CmsGallery;
use App\Models\Setting;
use App\Services\S3Service;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

class SettingsController extends Controller
{
    private const DEFAULTS = [
        'hotel_name' => 'Battambang Hotel',
        'contact_email' => 'viphathphang7@gmail.com',
        'phone_number' => '+855 96 361 2863',
        'whatsapp_number' => '+855 96 361 2863',
        'address' => 'City Center, Battambang, Cambodia',
        'map_embed_url' => 'https://www.google.com/maps?q=Battambang%20Cambodia&output=embed',
        'currency' => 'USD',
        'exchange_rate_khr' => '4100',
        'timezone' => 'UTC+07:00 Phnom Penh',
        'check_in_time' => '14:00',
        'check_out_time' => '12:00',
        'enable_dark_mode' => '1',
        'wifi_ssid' => 'Battambang Hotel Guest Wi-Fi',
        'wifi_password' => 'Battambang@2026',
        'telegram_bot_token' => '',
        'telegram_chat_id' => '',
        'bakong_is_test' => '0',
        'bakong_merchant_name' => 'Battambang Hotel',
    ];

    private function defaultGallery(): array
    {
        return [
            ['title' => 'Deluxe King Room', 'title_km' => 'បន្ទប់ Deluxe King', 'alt' => 'Warm wood finishes and ambient lighting', 'alt_km' => 'ការរចនាបែបឈើដ៏កក់ក្តៅ និងភ្លើងបំភ្លឺទំនើប', 'src' => ''],
            ['title' => 'Grand Lobby', 'title_km' => 'ឡប់ប៊ីធំ', 'alt' => 'Welcoming reception and lounge', 'alt_km' => 'កន្លែងទទួលភ្ញៀវដ៏ប្រណិត និងកន្លែងសម្រាក', 'src' => ''],
            ['title' => 'Khmer & International Dining', 'title_km' => 'ភោជនីយដ្ឋានខ្មែរ និងអន្តរជាតិ', 'alt' => 'Fresh seasonal cuisine', 'alt_km' => 'ម្ហូបអាហារស្រស់ៗប្រចាំរដូវកាល', 'src' => ''],
            ['title' => 'Outdoor Infinity Pool', 'title_km' => 'អាងហែលទឹកក្រៅអគារ', 'alt' => 'Relaxing poolside loungers', 'alt_km' => 'កន្លែងសម្រាកមាត់អាងហែលទឹក', 'src' => ''],
            ['title' => 'Executive Suite', 'title_km' => 'បន្ទប់ Executive Suite', 'alt' => 'Spacious living area with city view', 'alt_km' => 'បន្ទប់ធំទូលាយជាមួយទេសភាពក្រុង', 'src' => ''],
            ['title' => 'Battambang Riverside Views', 'title_km' => 'ទេសភាពមាត់ស្ទឹងបាត់ដំបង', 'alt' => 'Scenic sunset panorama', 'alt_km' => 'ទេសភាពថ្ងៃលិចដ៏ស្រស់ស្អាត', 'src' => ''],
        ];
    }

    private function defaultAmenities(): array
    {
        return [
            ['icon' => 'pool', 'title' => 'Infinity Swimming Pool', 'title_km' => 'អាងហែលទឹក', 'desc' => 'Temperature-controlled outdoor pool open daily from 6 AM to 9 PM.', 'desc_km' => 'អាងហែលទឹកក្រៅអគារបើកជារៀងរាល់ថ្ងៃពីម៉ោង ៦ ព្រឹក ដល់ ៩ យប់។'],
            ['icon' => 'spa', 'title' => 'Wellness & Spa', 'title_km' => 'ស្ប៉ា និងសុខុមាលភាព', 'desc' => 'Traditional Khmer massage, aromatherapy, and steam room.', 'desc_km' => 'ម៉ាស្សាបែបខ្មែរបុរាណ ស្ទីម និងសេវាថែរក្សាសុខភាព។'],
            ['icon' => 'fitness_center', 'title' => 'Fitness Center', 'title_km' => 'ក្លឹបហាត់ប្រាណ', 'desc' => 'Modern cardio machines and free weights available 24/7.', 'desc_km' => 'បំពាក់ដោយឧបករណ៍ហាត់ប្រាណទំនើប បើក ២៤ ម៉ោង។'],
            ['icon' => 'restaurant', 'title' => 'All-Day Dining', 'title_km' => 'ភោជនីយដ្ឋាន', 'desc' => 'Authentic Battambang dishes and international breakfast buffet.', 'desc_km' => 'ម្ហូបខ្មែរដើម និងអាហារពេលព្រឹកប៊ូហ្វេអន្តរជាតិ។'],
            ['icon' => 'local_bar', 'title' => 'Skyline Lounge & Bar', 'title_km' => 'បារ និងកន្លែងសម្រាក', 'desc' => 'Craft cocktails, specialty coffee, and evening acoustic music.', 'desc_km' => 'ភេសជ្ជៈពិសេស កាហ្វេឆ្ងាញ់ៗ និងតន្ត្រីពេលល្ងាច។'],
            ['icon' => 'wifi', 'title' => 'High-Speed Wi-Fi', 'title_km' => 'អ៊ីនធឺណិត Wi-Fi ល្បឿនលឿន', 'desc' => 'Complimentary fiber internet across all rooms and public spaces.', 'desc_km' => 'ភ្ជាប់អ៊ីនធឺណិតល្បឿនលឿនឥតគិតថ្លៃគ្រប់បន្ទប់ និងកន្លែងទូទៅ។'],
        ];
    }

    private function decodeJsonArray(?string $raw, array $fallback): array
    {
        if (!$raw) {
            return $fallback;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) && count($decoded) > 0 ? array_values($decoded) : $fallback;
    }

    private function formatSettings(array $saved): array
    {
        $defaults = self::DEFAULTS;
        $defaults['telegram_bot_token'] = (string) (config('services.telegram.bot_token') ?? '');
        $defaults['telegram_chat_id'] = (string) (config('services.telegram.chat_id') ?? '');
        $defaults['bakong_is_test'] = config('services.bakong.is_test', false) ? '1' : '0';

        $merged = array_merge($defaults, $saved);
        $merged['bakong_is_test'] = in_array((string) $merged['bakong_is_test'], ['1', 'true', 'on'], true);

        if (Schema::hasTable('cms_galleries')) {
            CmsGallery::ensureDefaults();
            $merged['cms_gallery'] = CmsGallery::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->toArray();
        } else {
            $merged['cms_gallery'] = $this->decodeJsonArray($saved['cms_gallery'] ?? null, $this->defaultGallery());
        }

        if (Schema::hasTable('cms_amenities')) {
            CmsAmenity::ensureDefaults();
            $merged['cms_amenities'] = CmsAmenity::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->toArray();
        } else {
            $merged['cms_amenities'] = $this->decodeJsonArray($saved['cms_amenities'] ?? null, $this->defaultAmenities());
        }

        return $merged;
    }

    /**
     * Get all current settings merged with default fallback values.
     */
    public function index(): JsonResponse
    {
        $saved = Setting::all()->pluck('value', 'key')->toArray();

        return response()->json($this->formatSettings($saved));
    }

    /**
     * Public endpoint to get basic hotel profile & CMS info.
     */
    public function getPublicSettings(): JsonResponse
    {
        $saved = Setting::all()->pluck('value', 'key')->toArray();
        $merged = $this->formatSettings($saved);

        return response()->json([
            'hotel_name' => $merged['hotel_name'],
            'contact_email' => $merged['contact_email'],
            'phone_number' => $merged['phone_number'],
            'whatsapp_number' => $merged['whatsapp_number'],
            'address' => $merged['address'],
            'map_embed_url' => $merged['map_embed_url'],
            'currency' => $merged['currency'],
            'exchange_rate_khr' => (int) ($merged['exchange_rate_khr'] ?? 4100),
            'check_in_time' => $merged['check_in_time'],
            'check_out_time' => $merged['check_out_time'],
            'cms_gallery' => $merged['cms_gallery'],
            'cms_amenities' => $merged['cms_amenities'],
        ]);
    }

    /**
     * Update settings (admin staff only).
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hotel_name' => 'nullable|string|max:150',
            'contact_email' => 'nullable|email|max:150',
            'phone_number' => 'nullable|string|max:50',
            'whatsapp_number' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'map_embed_url' => 'nullable|string|max:1000',
            'currency' => 'nullable|string|in:USD,KHR',
            'exchange_rate_khr' => 'nullable|numeric|min:1000|max:10000',
            'timezone' => 'nullable|string|max:100',
            'check_in_time' => 'nullable|string|max:20',
            'check_out_time' => 'nullable|string|max:20',
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
            'bakong_is_test' => 'nullable|boolean',
            'bakong_merchant_name' => 'nullable|string|max:100',
            'cms_gallery' => 'nullable|array',
            'cms_gallery.*.title' => 'required_with:cms_gallery|string|max:150',
            'cms_gallery.*.title_km' => 'nullable|string|max:150',
            'cms_gallery.*.alt' => 'nullable|string|max:255',
            'cms_gallery.*.alt_km' => 'nullable|string|max:255',
            'cms_gallery.*.src' => 'nullable|string|max:1000',
            'cms_amenities' => 'nullable|array',
            'cms_amenities.*.icon' => 'nullable|string|max:60',
            'cms_amenities.*.title' => 'required_with:cms_amenities|string|max:150',
            'cms_amenities.*.title_km' => 'nullable|string|max:150',
            'cms_amenities.*.desc' => 'nullable|string|max:500',
            'cms_amenities.*.desc_km' => 'nullable|string|max:500',
        ]);

        foreach ($validated as $key => $val) {
            if ($val !== null) {
                if (is_array($val)) {
                    Setting::set($key, json_encode(array_values($val), JSON_UNESCAPED_UNICODE));
                } elseif (is_bool($val)) {
                    Setting::set($key, $val ? '1' : '0');
                } else {
                    Setting::set($key, (string) $val);
                }
            }
        }

        $saved = Setting::all()->pluck('value', 'key')->toArray();
        return response()->json([
            'message' => 'Settings updated successfully',
            'settings' => $this->formatSettings($saved),
        ]);
    }

    /**
     * Update Integrations settings (Telegram, Bakong KHQR, Guest Wi-Fi).
     */
    public function updateIntegrations(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
            'bakong_is_test' => 'required|boolean',
            'bakong_merchant_name' => 'nullable|string|max:100',
        ]);

        foreach ($validated as $key => $val) {
            if ($val !== null) {
                Setting::set($key, is_bool($val) ? ($val ? '1' : '0') : (string) $val);
            }
        }

        $saved = Setting::all()->pluck('value', 'key')->toArray();
        return response()->json([
            'message' => 'Integrations updated successfully',
            'settings' => $this->formatSettings($saved),
        ]);
    }

    /**
     * Upload a CMS image (gallery photo) to S3 / storage.
     */
    public function uploadCmsImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $s3 = app(S3Service::class);
        $upload = $s3->uploadImage($request->file('image')->getRealPath(), 'cms');
        $url = is_array($upload) ? ($upload['url'] ?? '') : (string) $upload;

        return response()->json([
            'url' => $url,
        ]);
    }

    /**
     * Send a test Telegram notification using configured or provided credentials.
     */
    public function testTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
        ]);

        $token = trim((string) ($validated['telegram_bot_token'] ?: Setting::get('telegram_bot_token') ?: config('services.telegram.bot_token') ?: ''));
        $chatId = trim((string) ($validated['telegram_chat_id'] ?: Setting::get('telegram_chat_id') ?: config('services.telegram.chat_id') ?: ''));

        if ($token === '' || $chatId === '') {
            return response()->json([
                'message' => 'Please enter both Telegram Bot Token and Chat ID first.',
            ], 422);
        }

        $res = \Illuminate\Support\Facades\Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $chatId,
            'text' => "✅ <b>Battambang Hotel</b>\nTelegram integration test succeeded!",
            'parse_mode' => 'HTML',
        ]);

        if (!$res->successful()) {
            return response()->json([
                'message' => 'Telegram API returned an error: ' . ($res->json('description') ?? $res->status()),
            ], 422);
        }

        return response()->json([
            'message' => 'Test message sent to Telegram successfully!',
        ]);
    }
}
