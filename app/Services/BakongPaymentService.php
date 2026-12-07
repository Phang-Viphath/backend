<?php

namespace App\Services;

use App\Models\Integration;
use App\Models\Setting;
use KHQR\BakongKHQR;

/**
 * Server-side verification of Bakong KHQR transactions.
 */
class BakongPaymentService
{
    public function token(): string
    {
        $integration = Integration::current();
        $token = ($integration?->bakong_api_key ?: config('services.bakong.token')) ?? '';
        return is_string($token) ? trim($token) : '';
    }

    public function isTest(): bool
    {
        $integration = Integration::current();
        if ($integration) {
            return (bool) $integration->bakong_is_test;
        }
        $saved = Setting::get('bakong_is_test');
        if ($saved !== null && $saved !== '') {
            return in_array((string) $saved, ['1', 'true', 'on'], true);
        }
        return (bool) config('services.bakong.is_test', false);
    }

    /**
     * @return array{paid: bool, data: array, raw: array}
     */
    public static function interpret(array $raw): array
    {
        $data = $raw['data'] ?? null;
        $paid = isset($raw['responseCode'])
            && (int) $raw['responseCode'] === 0
            && is_array($data)
            && $data !== [];

        return ['paid' => $paid, 'data' => is_array($data) ? $data : [], 'raw' => $raw];
    }

    /**
     * @return array{paid: bool, data: array, raw: array}
     */
    public function checkMd5(string $md5): array
    {
        $token = $this->token();
        if ($token === '') {
            throw new \RuntimeException('Missing Bakong API key. Set BAKONG_API_KEY in .env');
        }

        $bakong = new BakongKHQR($token);
        return self::interpret($bakong->checkTransactionByMD5(trim($md5), $this->isTest()));
    }

    /**
     * Returns null when the transaction is a valid payment of $expectedAmount to the
     * hotel's merchant account, otherwise an error message.
     */
    public function validatePaymentFor(string $md5, float $expectedAmount): ?string
    {
        $result = $this->checkMd5($md5);
        if (!$result['paid']) {
            return 'Transaction not found or not paid yet.';
        }

        $data = $result['data'];

        $merchantId = config('services.bakong.merchant.bakong_id');
        if (is_string($merchantId) && $merchantId !== '' && isset($data['toAccountId'])
            && strcasecmp(trim((string) $data['toAccountId']), trim($merchantId)) !== 0) {
            return 'Payment was not made to the hotel account.';
        }

        $currency = strtoupper((string) ($data['currency'] ?? config('services.bakong.currency', 'USD')));
        if ($currency === 'USD' && isset($data['amount'])
            && (float) $data['amount'] + 0.009 < $expectedAmount) {
            return 'Paid amount does not match the reservation total.';
        }

        return null;
    }
}
