<?php

/**
 * Polar hosted checkout. The biller's Polar product should allow a custom
 * amount (pay-what-you-want) or accept an ad-hoc fixed price, so the invoice
 * total is what the customer pays.
 *
 * Add another backend by extending AbstractGateway and registering it in
 * include/payment_gateways.php. Stripe, PayPal, Mollie, and the other
 * existing gateways stay on their own checkout files.
 */
class PolarGateway extends AbstractGateway {

    public function createCheckoutSession(
        int    $invoiceId,
        string $invoiceRef,
        float  $amount,
        string $currencyCode,
        string $successUrl,
        string $cancelUrl,
        string $webhookUrl,
        int    $domainId,
        int    $billerId,
        string $description = ''
    ): string {
        $token = trim((string) ($this->config['access_token'] ?? ''));
        $productId = trim((string) ($this->config['product_id'] ?? ''));
        if ($token === '' || $productId === '') {
            throw new RuntimeException('Polar access token and product id are required.');
        }

        $environment = strtolower((string) ($this->config['environment'] ?? 'sandbox'));
        $base = $environment === 'production'
            ? 'https://api.polar.sh/v1'
            : 'https://sandbox-api.polar.sh/v1';

        $currency = strtolower($currencyCode !== '' ? $currencyCode : 'usd');
        $cents = (int) round($amount * 100);
        $payload = [
            'products' => [$productId],
            'amount' => $cents,
            'prices' => [
                $productId => [[
                    'amount_type' => 'fixed',
                    'price_currency' => $currency,
                    'price_amount' => $cents,
                ]],
            ],
            'metadata' => [
                'invoice_id' => (string) $invoiceId,
                'invoice_ref' => $invoiceRef,
                'domain_id' => (string) $domainId,
                'biller_id' => (string) $billerId,
            ],
            'success_url' => $successUrl . (str_contains($successUrl, '?') ? '&' : '?') . 'checkout_id={CHECKOUT_ID}',
            'return_url' => $cancelUrl,
            'customer_email' => (string) ($this->config['customer_email'] ?? ''),
        ];
        if ($payload['customer_email'] === '') {
            unset($payload['customer_email']);
        }

        $response = $this->post($base . '/checkouts/', $token, $payload);
        $url = (string) ($response['url'] ?? '');
        if ($url === '') {
            $detail = $response['detail'] ?? $response['error'] ?? 'Polar did not return a checkout URL.';
            if (is_array($detail)) {
                $detail = json_encode($detail);
            }
            throw new RuntimeException((string) $detail);
        }
        return $url;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $url, string $token, array $payload): array {
        $body = json_encode($payload);
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Could not start the Polar request.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT => 20,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Polar request failed: ' . $error);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Polar returned an unreadable response (HTTP ' . $status . ').');
        }
        if ($status >= 400) {
            $decoded['detail'] = $decoded['detail'] ?? ('HTTP ' . $status);
            return $decoded;
        }
        return $decoded;
    }
}
