<?php

declare(strict_types=1);

namespace App\Security;

final class TwoFactorAuth
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $length = 32): string
    {
        $length = max(16, min(64, $length));
        $alphabet = self::BASE32_ALPHABET;
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $secret;
    }

    public static function buildOtpAuthUri(string $accountLabel, string $secret, string $issuer = 'NEXGestion'): string
    {
        $label = rawurlencode($issuer . ':' . $accountLabel);
        $issuerParam = rawurlencode($issuer);
        $secretParam = rawurlencode($secret);
        return "otpauth://totp/{$label}?secret={$secretParam}&issuer={$issuerParam}&algorithm=SHA1&digits=6&period=30";
    }

    public static function verifyTotp(string $secret, string $code, int $window = 1, ?int $atTime = null): bool
    {
        $normalizedCode = preg_replace('/\D+/', '', $code) ?? '';
        if ($normalizedCode === '' || strlen($normalizedCode) !== 6) {
            return false;
        }
        $time = $atTime ?? time();
        $counter = (int) floor($time / 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = self::totpForCounter($secret, $counter + $offset);
            if (hash_equals($expected, $normalizedCode)) {
                return true;
            }
        }
        return false;
    }

    public static function generateRecoveryCodes(int $count = 8): array
    {
        $count = max(4, min(20, $count));
        $plain = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(bin2hex(random_bytes(4)));
            $formatted = substr($code, 0, 4) . '-' . substr($code, 4, 4);
            $plain[] = $formatted;
            $hashed[] = password_hash($formatted, PASSWORD_DEFAULT);
        }
        return ['plain' => $plain, 'hashed' => $hashed];
    }

    public static function consumeRecoveryCode(string $submittedCode, array $hashedCodes): array
    {
        $normalized = strtoupper(trim($submittedCode));
        if ($normalized === '') {
            return ['ok' => false, 'remaining' => $hashedCodes];
        }

        foreach ($hashedCodes as $idx => $hash) {
            if (!is_string($hash) || $hash === '') {
                continue;
            }
            if (password_verify($normalized, $hash)) {
                unset($hashedCodes[$idx]);
                return ['ok' => true, 'remaining' => array_values($hashedCodes)];
            }
        }

        return ['ok' => false, 'remaining' => $hashedCodes];
    }

    public static function decodeJsonCodes(?string $json): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_filter($decoded, static fn ($row): bool => is_string($row) && $row !== ''));
    }

    private static function totpForCounter(string $secret, int $counter): string
    {
        $secretKey = self::base32Decode($secret);
        if ($secretKey === '') {
            return '000000';
        }

        $counterBytes = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $counterBytes, $secretKey, true);
        $offset = ord(substr($hash, -1)) & 0x0f;
        $segment = substr($hash, $offset, 4);
        $value = unpack('N', $segment)[1] & 0x7fffffff;
        $otp = (string) ($value % 1000000);
        return str_pad($otp, 6, '0', STR_PAD_LEFT);
    }

    private static function base32Decode(string $value): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $value) ?? '');
        if ($clean === '') {
            return '';
        }

        $bits = '';
        $alphabet = self::BASE32_ALPHABET;
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $ch = $clean[$i];
            $idx = strpos($alphabet, $ch);
            if ($idx === false) {
                continue;
            }
            $bits .= str_pad(decbin($idx), 5, '0', STR_PAD_LEFT);
        }

        $output = '';
        $bitsLen = strlen($bits);
        for ($i = 0; $i + 8 <= $bitsLen; $i += 8) {
            $byte = substr($bits, $i, 8);
            $output .= chr(bindec($byte));
        }

        return $output;
    }
}
