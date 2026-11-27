<?php

namespace App\Modules\Finance\Support\Gateways;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * درگاه زرین‌پال (API نسخه ۴).
 * فعال‌سازی: PAYMENT_DRIVER=zarinpal و ZARINPAL_MERCHANT_ID=...
 * مبالغ به «ریال» ارسال می‌شوند (زرین‌پال واحد پیش‌فرض را ریال می‌گیرد).
 */
final class ZarinpalGateway implements Gateway
{
    public function name(): string
    {
        return 'zarinpal';
    }

    public function request(int $amount, string $description, string $callbackUrl, ?string $mobile = null, ?string $email = null): array
    {
        $merchant = (string) config('payment.zarinpal.merchant_id');
        if ($merchant === '') {
            throw new RuntimeException('ZARINPAL_MERCHANT_ID تنظیم نشده است.');
        }

        $payload = [
            'merchant_id' => $merchant,
            'amount' => $amount,
            'callback_url' => $callbackUrl,
            'description' => mb_substr($description, 0, 255),
            'metadata' => array_filter(['mobile' => $mobile, 'email' => $email]),
        ];

        $response = Http::timeout((int) config('payment.zarinpal.timeout', 15))
            ->acceptJson()
            ->post($this->requestUrl(), $payload);

        if (! $response->successful()) {
            throw new RuntimeException('ارتباط با درگاه پرداخت برقرار نشد.');
        }

        $code = (int) ($response->json('data.code') ?? 0);
        $authority = (string) ($response->json('data.authority') ?? '');

        if ($code !== 100 || $authority === '') {
            throw new RuntimeException('درگاه پرداخت درخواست را نپذیرفت: '.($response->json('errors.message') ?? $code));
        }

        return [
            'authority' => $authority,
            'redirect_url' => $this->startUrl().$authority,
        ];
    }

    public function verify(string $authority, int $amount): array
    {
        $merchant = (string) config('payment.zarinpal.merchant_id');

        try {
            $response = Http::timeout((int) config('payment.zarinpal.timeout', 15))
                ->acceptJson()
                ->post($this->verifyUrl(), [
                    'merchant_id' => $merchant,
                    'amount' => $amount,
                    'authority' => $authority,
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'ref_id' => null, 'message' => 'ارتباط با درگاه برای تأیید تراکنش برقرار نشد.'];
        }

        $code = (int) ($response->json('data.code') ?? 0);
        $refId = $response->json('data.ref_id');

        if (in_array($code, [100, 101], true)) {
            return ['ok' => true, 'ref_id' => $refId ? (string) $refId : null, 'message' => null];
        }

        return ['ok' => false, 'ref_id' => null, 'message' => $response->json('errors.message') ?? 'تراکنش تأیید نشد.'];
    }

    private function requestUrl(): string
    {
        return (string) config('payment.zarinpal.request_url');
    }

    private function verifyUrl(): string
    {
        return (string) config('payment.zarinpal.verify_url');
    }

    private function startUrl(): string
    {
        $base = (string) config('payment.zarinpal.start_url');
        if (config('payment.zarinpal.sandbox')) {
            return str_replace('payment.zarinpal.com', 'sandbox.zarinpal.com', $base);
        }

        return $base;
    }
}
