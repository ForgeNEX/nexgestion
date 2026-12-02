<?php

namespace App\Payments\Redsys;

class RedsysSignature
{
    public static function buildRequestSignature(string $secret, string $merchantOrder, string $merchantParameters): string
    {
        $derivedKey = self::deriveKey($secret, $merchantOrder);
        if ($derivedKey === '') {
            return '';
        }
        return base64_encode(hash_hmac('sha256', $merchantParameters, $derivedKey, true));
    }

    public static function buildNotificationSignature(string $secret, string $merchantOrder, string $merchantParameters): string
    {
        $derivedKey = self::deriveKey($secret, $merchantOrder);
        if ($derivedKey === '') {
            return '';
        }
        return RedsysPayload::base64UrlEncode(hash_hmac('sha256', $merchantParameters, $derivedKey, true));
    }

    public static function signaturesMatch(string $expected, string $received): bool
    {
        $expected = self::normalizeSignature($expected);
        $received = self::normalizeSignature($received);
        if ($expected === '' || $received === '') {
            return false;
        }
        return hash_equals($expected, $received);
    }

    private static function deriveKey(string $secret, string $merchantOrder): string
    {
        $binarySecret = base64_decode(trim($secret), true);
        if (!is_string($binarySecret) || $binarySecret === '') {
            $binarySecret = $secret;
        }
        return self::encrypt3Des($merchantOrder, $binarySecret);
    }

    private static function encrypt3Des(string $message, string $key): string
    {
        $key24 = substr($key . $key . $key, 0, 24);
        $iv = str_repeat("\0", 8);
        $blockLength = (int) (ceil(strlen($message) / 16) * 16);
        $padded = $message . str_repeat("\0", max(0, $blockLength - strlen($message)));
        $encrypted = openssl_encrypt($padded, 'des-ede3-cbc', $key24, OPENSSL_RAW_DATA, $iv);
        if (!is_string($encrypted) || $encrypted === '') {
            return '';
        }
        return substr($encrypted, 0, $blockLength);
    }

    private static function normalizeSignature(string $signature): string
    {
        $signature = trim($signature);
        if ($signature === '') {
            return '';
        }
        return strtr($signature, '-_', '+/');
    }
}
