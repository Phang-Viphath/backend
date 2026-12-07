<?php

namespace App\Services;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;

class KHQRService
{
    protected string $apiUrl;
    protected string $token;
    protected array $merchant;

    const QR_EXPIRY_MINUTES = 30;

    public function __construct()
    {
        $integration = Integration::current();
        $envMerchant = config('services.bakong.merchant') ?? [];

        $this->apiUrl = ($integration?->bakong_api_base_url ?: config('services.bakong.api_url')) ?? 'https://api-bakong.nbc.gov.kh';
        $this->token  = ($integration?->bakong_api_key ?: config('services.bakong.token')) ?? '';
        $this->merchant = [
            'bakong_id' => $integration?->bakong_merchant_id ?: ($envMerchant['bakong_id'] ?? ''),
            'name' => $integration?->bakong_receiver_name ?: ($integration?->bakong_merchant_name ?: ($envMerchant['name'] ?? 'Merchant')),
            'city' => $integration?->bakong_receiver_city ?: ($envMerchant['city'] ?? 'PHNOM PENH'),
            'acquiring_bank' => $envMerchant['acquiring_bank'] ?? '',
            'currency' => $integration?->bakong_currency ?: config('services.bakong.currency', 'USD'),
        ];
    }

    public function generateIndividualQR(array $data): array
    {
        try {
            $qrString = $this->buildKHQRString($data);
            $md5 = md5($qrString);

            return [
                'data' => [
                    'qr'  => $qrString,
                    'md5' => $md5,
                ],
                'status' => ['code' => 0],
            ];
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public function generateMerchantQR(array $data): array
    {
        return $this->generateIndividualQR($data);
    }

    protected function buildKHQRString(array $data): string
    {
        $bakongId     = $data['bakong_account_id'] ?? $this->merchant['bakong_id'] ?? '';
        $amount       = $data['amount'] ?? 0;
        $currency     = $data['currency'] ?? 'USD';
        $merchantName = $data['merchant_name'] ?? $this->merchant['name'] ?? 'Merchant';
        $merchantCity = $data['merchant_city'] ?? $this->merchant['city'] ?? 'PHNOM PENH';
        $billNumber   = $data['bill_number'] ?? '';
        $mobileNumber = $data['mobile_number'] ?? '';
        $storeLabel   = $data['store_label'] ?? '';
        $terminalLabel = $data['terminal_label'] ?? '';
        $acquiringBank = $data['acquiring_bank'] ?? $this->merchant['acquiring_bank'] ?? '';

        if (!is_string($bakongId) || trim($bakongId) === '') {
            throw new \InvalidArgumentException('Missing bakong_account_id');
        }

        $nowMs = (int) round(microtime(true) * 1000);

        $expiryMs = $data['expiration_timestamp'] ?? ($nowMs + self::QR_EXPIRY_MINUTES * 60 * 1000);
        $expiryMs = is_numeric($expiryMs) ? (int) $expiryMs : 0;

        if ($expiryMs > 0 && $expiryMs < 1000000000000) {
            $expiryMs *= 1000;
        }

        if ($amount > 0 && $expiryMs <= $nowMs) {
            $expiryMs = $nowMs + self::QR_EXPIRY_MINUTES * 60 * 1000;
        }

        $qr = '';

        $qr .= $this->tlv('00', '01');

        $qr .= $this->tlv('01', ($amount > 0) ? '12' : '11');

        $merchantAccount = $this->tlv('00', $bakongId);
        if (!empty($mobileNumber)) {
            $merchantAccount .= $this->tlv('01', $mobileNumber);
        }
        if (!empty($acquiringBank)) {
            $merchantAccount .= $this->tlv('02', $acquiringBank);
        }
        $qr .= $this->tlv('29', $merchantAccount);

        $qr .= $this->tlv('52', $data['merchant_category_code'] ?? '5999');

        $qr .= $this->tlv('53', $currency === 'KHR' ? '116' : '840');

        if ($amount > 0) {
            $qr .= $this->tlv('54', number_format((float) $amount, 2, '.', ''));
        }

        $qr .= $this->tlv('58', 'KH');

        $qr .= $this->tlv('59', substr($merchantName, 0, 25));

        $qr .= $this->tlv('60', substr($merchantCity, 0, 15));

        $additionalData = '';
        if (!empty($billNumber)) {
            $additionalData .= $this->tlv('01', $billNumber);
        }
        if (!empty($mobileNumber)) {
            $additionalData .= $this->tlv('02', $mobileNumber);
        }
        if (!empty($storeLabel)) {
            $additionalData .= $this->tlv('03', $storeLabel);
        }
        if (!empty($terminalLabel)) {
            $additionalData .= $this->tlv('07', $terminalLabel);
        }
        if (!empty($additionalData)) {
            $qr .= $this->tlv('62', $additionalData);
        }

        $timestampData = $this->tlv('00', (string) $nowMs);
        if ($amount > 0) {
            $timestampData .= $this->tlv('01', (string) $expiryMs);
        }
        $qr .= $this->tlv('99', $timestampData);

        $qr .= '6304';
        $crc = $this->crc16($qr);
        $qr  = substr($qr, 0, -4) . '6304' . strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));

        return $qr;
    }

    protected function tlv(string $tag, string $value): string
    {
        return $tag . str_pad(strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    protected function crc16(string $data): int
    {
        $crc = 0xFFFF;
        $poly = 0x1021;
        for ($i = 0; $i < strlen($data); $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000)
                    ? (($crc << 1) ^ $poly) & 0xFFFF
                    : ($crc << 1) & 0xFFFF;
            }
        }
        return $crc;
    }


    public function checkPayment(string $md5): array
    {
        return $this->apiPost('/v1/check_transaction_by_md5', ['md5' => $md5]);
    }

    public function getPayment(string $md5): array
    {
        return $this->apiPost('/v1/get_transaction_by_md5', ['md5' => $md5]);
    }

    public function checkBulkPayments(array $md5List): array
    {
        if (count($md5List) > 50) {
            return ['error' => 'Bulk check limit is 50 MD5 hashes per request.'];
        }

        return $this->apiPost('/v1/check_transaction_by_md5_list', ['md5' => $md5List]);
    }

    public function generateDeepLink(string $qrCode, array $options = []): array
    {
        try {
            $payload = ['qr' => $qrCode];

            if (!empty($options['callback'])) {
                $payload['sourceInfo'] = [
                    'appIconUrl'  => $options['appIconUrl'] ?? '',
                    'appName'     => $options['appName'] ?? '',
                    'appDeepLink' => $options['callback'],
                ];
            }

            $response = $this->apiPost('/v1/generate_deeplink_by_qr', $payload);

            if (isset($response['data']['shortLink'])) {
                return [
                    'success'    => true,
                    'deep_link'  => $response['data']['shortLink'],
                    'raw'        => $response,
                ];
            }

            $encoded = urlencode($qrCode);
            return [
                'success'    => true,
                'deep_links' => [
                    'bakong'  => "bakong://qr?data={$encoded}",
                    'aba'     => "aba://qr?data={$encoded}",
                    'acleda'  => "acleda://qr?data={$encoded}",
                    'generic' => "khqr://pay?data={$encoded}",
                ],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function verifyQR(string $qrCode): array
    {
        if (empty($qrCode)) {
            return ['success' => false, 'message' => 'QR code is empty'];
        }
        if (!str_starts_with($qrCode, '00')) {
            return ['success' => false, 'message' => 'Invalid QR format'];
        }
        if (strlen($qrCode) < 8) {
            return ['success' => false, 'message' => 'QR code too short'];
        }

        $crcFromQR   = substr($qrCode, -4);
        $dataForCRC  = substr($qrCode, 0, -4) . '6304';
        $calculated  = strtoupper(str_pad(dechex($this->crc16($dataForCRC)), 4, '0', STR_PAD_LEFT));

        if ($crcFromQR !== $calculated) {
            return ['success' => false, 'message' => 'Invalid CRC checksum'];
        }

        return ['success' => true, 'message' => 'QR code is valid'];
    }

    public function decodeQR(string $qrCode): array
    {
        try {
            $data = [];
            $pos  = 0;
            $len  = strlen($qrCode);

            while ($pos + 4 <= $len - 4) {
                $tag   = substr($qrCode, $pos, 2);
                $vLen  = (int) substr($qrCode, $pos + 2, 2);
                $value = substr($qrCode, $pos + 4, $vLen);
                $data[$tag] = $value;
                $pos += 4 + $vLen;
            }

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }


    protected function apiPost(string $path, array $body): array
    {
        try {
            $response = Http::withOptions([
                'verify'  => false,
                'timeout' => 30,
            ])->withHeaders([
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
            ])->post($this->apiUrl . $path, $body);

            if ($response->successful()) {
                return $response->json() ?? ['error' => 'Empty response'];
            }

            return [
                'error'       => 'HTTP ' . $response->status(),
                'body'        => $response->body(),
                'status_code' => $response->status(),
            ];
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
}