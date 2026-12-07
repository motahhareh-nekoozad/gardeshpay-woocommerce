<?php
/**
 * Merchant API HMAC helpers (matches Node / PHP SDKs).
 */

if (!defined('ABSPATH')) {
    exit;
}

class GardeshPay_Hmac
{
    public static function sha256_hex(string $body): string
    {
        return hash('sha256', $body);
    }

    public static function merchant_canonical(
        string $method,
        string $pathWithQuery,
        string $timestamp,
        string $nonce,
        string $bodySha256Hex
    ): string {
        return implode("\n", [$method, $pathWithQuery, $timestamp, $nonce, $bodySha256Hex]);
    }

    public static function hmac_sha256_base64(string $secret, string $canonical): string
    {
        return base64_encode(hash_hmac('sha256', $canonical, $secret, true));
    }

    public static function sign_merchant_request(
        string $secret,
        string $method,
        string $pathWithQuery,
        string $timestamp,
        string $nonce,
        string $body
    ): string {
        $bodyHash = self::sha256_hex($body);
        $canonical = self::merchant_canonical(
            strtoupper($method),
            $pathWithQuery,
            $timestamp,
            $nonce,
            $bodyHash
        );
        return self::hmac_sha256_base64($secret, $canonical);
    }

    public static function new_nonce(): string
    {
        return 'n-' . self::uuid();
    }

    public static function new_idempotency_key(): string
    {
        return self::uuid();
    }

    public static function unix_seconds(): string
    {
        return (string) time();
    }

    private static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
