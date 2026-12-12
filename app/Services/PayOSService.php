<?php

namespace App\Services;

use GuzzleHttp\Client as GuzzleClient;
use PayOS\Core\HTTPClient as PayOSHttpClient;
use PayOS\Models\V2\PaymentRequests\CreatePaymentLinkRequest;
use PayOS\Models\V2\PaymentRequests\PaymentLink;
use PayOS\Models\Webhooks\WebhookData;
use PayOS\PayOS;

class PayOSService
{
    private PayOS $payOS;

    public function __construct()
    {
        $caBundle = config('payos.ca_bundle')
            ?: ini_get('curl.cainfo')
            ?: ini_get('openssl.cafile');

        if ($caBundle && (! is_file($caBundle) || ! is_readable($caBundle))) {
            throw new \RuntimeException(
                'CA certificate bundle configured for PayOS is not readable.'
            );
        }

        // Ghim CA bundle của runtime Laravel vào Guzzle mà SDK sử dụng.
        $httpClient = new PayOSHttpClient(
            new GuzzleClient([
                'verify' => $caBundle ?: true,
            ])
        );

        $this->payOS = new PayOS(
            clientId: config('payos.client_id'),
            apiKey: config('payos.api_key'),
            checksumKey: config('payos.checksum_key'),
            httpClient: $httpClient,
        );
    }

    // Tạo link thanh toán
    public function createPaymentLink(
        int $orderCode,
        int $amount,
        string $description,
        int $expiredAt
    ) {
        $data = new CreatePaymentLinkRequest(
            orderCode: $orderCode,
            amount: $amount,
            description: $description,
            returnUrl: $this->callbackUrl('return'),
            cancelUrl: $this->callbackUrl('cancel'),
            expiredAt: $expiredAt,
        );

        return $this->payOS->paymentRequests->create($data, ['maxRetries' => 0]);
    }

    private function callbackUrl(string $action): string
    {
        // Dùng cùng host với phiên checkout khi chạy local.
        if (in_array(request()->getHost(), ['localhost', '127.0.0.1'], true)) {
            return route('payos.' . $action);
        }

        return config('payos.' . $action . '_url') ?: route('payos.' . $action);
    }

    public function getPaymentLink(int $orderCode): PaymentLink
    {
        return $this->payOS->paymentRequests->get($orderCode);
    }

    public static function checkoutUrlFor(PaymentLink $paymentLink): string
    {
        if ($paymentLink->id === '') {
            throw new \InvalidArgumentException('PayOS payment link ID is missing.');
        }

        return 'https://pay.payos.vn/web/' . rawurlencode($paymentLink->id);
    }

    public function cancelPaymentLink(string $paymentLinkId): PaymentLink
    {
        return $this->payOS->paymentRequests->cancel($paymentLinkId, 'Hủy đơn hàng', ['maxRetries' => 0]);
    }

    // Xác minh dữ liệu webhook
    public function verifyWebhook(array $data): WebhookData
    {
        return $this->payOS->webhooks->verify($data);
    }

    // Đăng ký webhook với payOS
    public function confirmWebhook(string $url)
    {
        return $this->payOS->webhooks->confirm($url);
    }
}
