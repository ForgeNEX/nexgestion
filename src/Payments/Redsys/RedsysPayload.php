<?php

namespace App\Payments\Redsys;

class RedsysPayload
{
    /**
     * @param array<string,mixed> $params
     */
    public static function encodeMerchantParameters(array $params): string
    {
        $json = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return '';
        }
        return base64_encode($json);
    }

    /**
     * @return array<string,mixed>
     */
    public static function decodeMerchantParameters(string $encoded): array
    {
        $encoded = self::sanitizeMerchantParameters($encoded);
        if ($encoded === '') {
            return [];
        }
        $decoded = self::base64UrlDecode($encoded);
        if (!is_string($decoded) || $decoded === '') {
            return [];
        }
        $params = json_decode($decoded, true);
        return is_array($params) ? $params : [];
    }

    public static function sanitizeMerchantParameters(string $raw): string
    {
        return (string) preg_replace('/[^A-Za-z0-9+\/=_-]/', '', str_replace(' ', '+', $raw));
    }

    public static function base64UrlEncode(string $value): string
    {
        return strtr(base64_encode($value), '+/', '-_');
    }

    public static function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        return is_string($decoded) ? $decoded : '';
    }
}
