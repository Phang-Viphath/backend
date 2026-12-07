<?php

namespace App\Http\Controllers;

use App\Models\Integration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class IntegrationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'integration' => Integration::current(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
            'bakong_is_test' => 'required|boolean',
            'bakong_merchant_name' => 'nullable|string|max:100',
            'bakong_merchant_id' => 'nullable|string|max:150',
            'bakong_api_key' => 'nullable|string|max:1000',
            'bakong_api_base_url' => 'nullable|url|max:255',
            'bakong_receiver_name' => 'nullable|string|max:150',
            'bakong_receiver_city' => 'nullable|string|max:100',
            'bakong_currency' => 'nullable|string|in:USD,KHR',
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
        ]);

        $integration = Integration::current();
        $integration->update($validated);

        return response()->json([
            'message' => 'Integrations updated successfully',
            'integration' => $integration->fresh(),
        ]);
    }

    public function updateTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
        ]);

        $integration = Integration::current();
        $integration->update([
            'telegram_bot_token' => $validated['telegram_bot_token'] ?? '',
            'telegram_chat_id' => $validated['telegram_chat_id'] ?? '',
        ]);

        return response()->json([
            'message' => 'Telegram settings updated successfully',
            'integration' => $integration->fresh(),
        ]);
    }

    public function updateBakong(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bakong_is_test' => 'required|boolean',
            'bakong_merchant_name' => 'nullable|string|max:100',
            'bakong_merchant_id' => 'nullable|string|max:150',
            'bakong_api_key' => 'nullable|string|max:1000',
            'bakong_api_base_url' => 'nullable|url|max:255',
            'bakong_receiver_name' => 'nullable|string|max:150',
            'bakong_receiver_city' => 'nullable|string|max:100',
            'bakong_currency' => 'nullable|string|in:USD,KHR',
        ]);

        $integration = Integration::current();
        $receiverName = $validated['bakong_receiver_name'] ?? $validated['bakong_merchant_name'] ?? $integration->bakong_receiver_name ?? 'Battambang Hotel';
        $integration->update([
            'bakong_is_test' => (bool) $validated['bakong_is_test'],
            'bakong_merchant_name' => $validated['bakong_merchant_name'] ?? $receiverName,
            'bakong_merchant_id' => $validated['bakong_merchant_id'] ?? $integration->bakong_merchant_id,
            'bakong_api_key' => $validated['bakong_api_key'] ?? $integration->bakong_api_key,
            'bakong_api_base_url' => $validated['bakong_api_base_url'] ?? ($integration->bakong_api_base_url ?: 'https://api-bakong.nbc.gov.kh'),
            'bakong_receiver_name' => $receiverName,
            'bakong_receiver_city' => $validated['bakong_receiver_city'] ?? ($integration->bakong_receiver_city ?: 'Phnom Penh'),
            'bakong_currency' => $validated['bakong_currency'] ?? ($integration->bakong_currency ?: 'USD'),
        ]);

        return response()->json([
            'message' => 'Bakong settings updated successfully',
            'integration' => $integration->fresh(),
        ]);
    }

    public function updateWifi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wifi_ssid' => 'required|string|max:100',
            'wifi_password' => 'required|string|max:100',
        ]);

        $integration = Integration::current();
        $integration->update($validated);

        return response()->json([
            'message' => 'Hotel Guest Wi-Fi credentials updated successfully',
            'integration' => $integration->fresh(),
        ]);
    }

    public function testTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
        ]);

        $integration = Integration::current();
        $token = trim((string) ($validated['telegram_bot_token'] ?: $integration?->telegram_bot_token ?: config('services.telegram.bot_token') ?: ''));
        $chatId = trim((string) ($validated['telegram_chat_id'] ?: $integration?->telegram_chat_id ?: config('services.telegram.chat_id') ?: ''));

        if ($token === '' || $chatId === '') {
            return response()->json([
                'message' => 'Please enter both Telegram Bot Token and Chat ID first.',
            ], 422);
        }

        $res = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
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
