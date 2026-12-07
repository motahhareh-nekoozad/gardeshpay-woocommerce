<?php
/**
 * GardeshPay Merchant API client (mirrors Node SDK).
 */

if (!defined('ABSPATH')) {
    exit;
}

class GardeshPay_Client
{
    private string $api_key;
    private string $hmac_secret;
    private string $base_url;
    private int $timeout;

    public function __construct(string $api_key, string $hmac_secret, string $base_url, int $timeout = 30)
    {
        if (trim($api_key) === '') {
            throw new InvalidArgumentException('apiKey is required');
        }
        if (trim($hmac_secret) === '') {
            throw new InvalidArgumentException('hmacSecret is required');
        }
        if (trim($base_url) === '') {
            throw new InvalidArgumentException('baseUrl is required (include /v1)');
        }
        $this->api_key = trim($api_key);
        $this->hmac_secret = trim($hmac_secret);
        $this->base_url = rtrim(trim($base_url), '/');
        $this->timeout = $timeout > 0 ? $timeout : 30;
    }

    public function create_payment(array $input): array
    {
        $body = array_filter([
            'orderRef' => $input['orderRef'] ?? null,
            'amountRial' => $input['amountRial'] ?? null,
            'returnUrl' => $input['returnUrl'] ?? null,
            'callbackUrl' => $input['callbackUrl'] ?? null,
            'description' => $input['description'] ?? null,
            'expiresInSec' => $input['expiresInSec'] ?? null,
            'gatewayId' => $input['gatewayId'] ?? null,
            'customerMobile' => $input['customerMobile'] ?? null,
            'customerFullName' => $input['customerFullName'] ?? null,
        ], static fn($v) => $v !== null && $v !== '');

        $idem = $input['idempotencyKey'] ?? GardeshPay_Hmac::new_idempotency_key();
        return $this->request('POST', '/payments', $body, $idem, $input['correlationId'] ?? null);
    }

    public function get_payment(string $payment_id): array
    {
        return $this->request('GET', '/payments/' . rawurlencode($payment_id), null, null, null);
    }

    public function verify_payment(string $payment_id, ?string $idempotency_key = null): array
    {
        $idem = $idempotency_key ?: GardeshPay_Hmac::new_idempotency_key();
        return $this->request(
            'POST',
            '/payments/' . rawurlencode($payment_id) . '/verify',
            null,
            $idem,
            null
        );
    }

    private function request(
        string $method,
        string $path,
        ?array $body,
        ?string $idempotency_key,
        ?string $correlation_id
    ): array {
        $pathWithQuery = str_starts_with($path, '/') ? $path : '/' . $path;
        $url = $this->base_url . $pathWithQuery;
        $body_text = ($method === 'GET' || $body === null) ? '' : wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $timestamp = GardeshPay_Hmac::unix_seconds();
        $nonce = GardeshPay_Hmac::new_nonce();
        $sign_path = '/v1' . $pathWithQuery;
        $signature = GardeshPay_Hmac::sign_merchant_request(
            $this->hmac_secret,
            $method,
            $sign_path,
            $timestamp,
            $nonce,
            $body_text
        );

        $headers = [
            'Accept' => 'application/json',
            'X-Api-Key' => $this->api_key,
            'X-Timestamp' => $timestamp,
            'X-Nonce' => $nonce,
            'X-Signature' => $signature,
        ];
        if ($body_text !== '') {
            $headers['Content-Type'] = 'application/json';
        }
        if ($idempotency_key) {
            $headers['Idempotency-Key'] = $idempotency_key;
        }
        if ($correlation_id) {
            $headers['X-Correlation-Id'] = $correlation_id;
        }

        $response = wp_remote_request($url, [
            'method' => $method,
            'timeout' => $this->timeout,
            'headers' => $headers,
            'body' => $body_text !== '' ? $body_text : null,
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $text = (string) wp_remote_retrieve_body($response);
        $json = json_decode($text, true);

        if ($status < 200 || $status >= 300) {
            $msg = is_array($json) ? ($json['detail'] ?? $json['title'] ?? null) : null;
            throw new RuntimeException($msg ?: ('HTTP ' . $status), $status);
        }

        if (is_array($json) && array_key_exists('data', $json) && is_array($json['data'])) {
            return $json['data'];
        }
        return is_array($json) ? $json : [];
    }
}
