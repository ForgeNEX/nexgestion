<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Security;

final class HoneycombGuard
{
    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool,reason:string,signals:array<int,string>}
     */
    public static function inspectPublicTicketPayload(array $payload): array
    {
        if (!self::enabled()) {
            return ['ok' => true, 'reason' => '', 'signals' => []];
        }

        $signals = [];
        self::collectHoneypotSignals($payload, $signals);
        self::collectTimingSignals($payload, $signals);
        self::collectPayloadSignals($payload, $signals);

        if ($signals === []) {
            return ['ok' => true, 'reason' => '', 'signals' => []];
        }

        return [
            'ok' => false,
            'reason' => 'honeycomb',
            'signals' => array_values(array_unique($signals)),
        ];
    }

    /**
     * @return array<int,string>
     */
    public static function honeypotFieldNames(): array
    {
        $raw = function_exists('app_env')
            ? (string) app_env('API_TICKETS_HONEYCOMB_FIELDS', '')
            : '';

        if (trim($raw) === '') {
            $raw = 'crm_hp,crm_hp_url,crm_website_confirm,website_confirm,_honeycomb,honeycomb';
        }

        return array_values(array_filter(array_map(static function (string $field): string {
            return trim($field);
        }, explode(',', $raw)), static fn(string $field): bool => $field !== ''));
    }

    private static function enabled(): bool
    {
        $raw = function_exists('app_env')
            ? strtolower(trim((string) app_env('API_TICKETS_HONEYCOMB_ENABLED', '1')))
            : '1';

        return !in_array($raw, ['0', 'false', 'no', 'off'], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $signals
     */
    private static function collectHoneypotSignals(array $payload, array &$signals): void
    {
        $fields = array_fill_keys(self::honeypotFieldNames(), true);
        foreach ($payload as $key => $value) {
            $field = trim((string) $key);
            if ($field === '' || !isset($fields[$field])) {
                continue;
            }
            if (trim(self::scalarToString($value)) !== '') {
                $signals[] = 'honeypot:' . $field;
            }
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $signals
     */
    private static function collectTimingSignals(array $payload, array &$signals): void
    {
        $minSeconds = function_exists('app_env')
            ? (int) app_env('API_TICKETS_HONEYCOMB_MIN_SECONDS', 2)
            : 2;
        $minSeconds = max(0, min(30, $minSeconds));
        if ($minSeconds <= 0) {
            return;
        }

        $startedAt = null;
        foreach (['crm_form_started_at', 'form_started_at', '_started_at'] as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $startedAt = self::parseTimestamp(self::scalarToString($payload[$field]));
            break;
        }
        if ($startedAt === null) {
            return;
        }

        $age = time() - $startedAt;
        if ($age >= 0 && $age < $minSeconds) {
            $signals[] = 'timing:too_fast';
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $signals
     */
    private static function collectPayloadSignals(array $payload, array &$signals): void
    {
        $fields = self::flattenPayload($payload);
        foreach ($fields as $field => $value) {
            $text = trim($value);
            if ($text === '') {
                continue;
            }
            foreach (self::maliciousPatterns() as $code => $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    $signals[] = 'payload:' . $field . ':' . $code;
                }
            }
        }
    }

    /**
     * @return array<string,string>
     */
    private static function maliciousPatterns(): array
    {
        return [
            'pg_sleep' => '/\bpg_sleep\s*\(/i',
            'waitfor_delay' => '/\bwaitfor\s+delay\b/i',
            'sleep_call' => '/(?<![a-z])sleep\s*\(\s*\d+/i',
            'benchmark_call' => '/\bbenchmark\s*\(/i',
            'union_select' => '/\bunion\b.{0,64}\bselect\b/i',
            'or_select_sleep' => '/\bor\b.{0,32}\bselect\b.{0,96}\bsleep\s*\(/i',
            'inline_select_from' => '/\bselect\s*\(.{0,160}\bfrom\b/i',
            'sql_comment_payload' => '/(?:--|\/\*|\*\/).{0,120}(?:select|sleep|waitfor|pg_sleep|benchmark)/i',
            'script_tag' => '/<\s*script\b/i',
            'javascript_uri' => '/javascript\s*:/i',
            'event_handler_attr' => '/\bon[a-z]{3,}\s*=/i',
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,string>
     */
    private static function flattenPayload(array $payload): array
    {
        $out = [];
        self::flattenInto($payload, '', $out, 0, 0);
        return $out;
    }

    /**
     * @param mixed $value
     * @param array<string,string> $out
     */
    private static function flattenInto(mixed $value, string $prefix, array &$out, int $depth, int $count): int
    {
        if ($count > 200 || $depth > 6) {
            return $count;
        }

        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $field = $prefix === '' ? (string) $key : $prefix . '.' . (string) $key;
                $count = self::flattenInto($child, $field, $out, $depth + 1, $count + 1);
                if ($count > 200) {
                    break;
                }
            }
            return $count;
        }

        $field = $prefix !== '' ? $prefix : 'payload';
        $out[$field] = self::scalarToString($value);
        return $count + 1;
    }

    private static function scalarToString(mixed $value): string
    {
        if (is_scalar($value) || $value === null) {
            return (string) $value;
        }
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : '';
    }

    private static function parseTimestamp(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{13}$/', $value) === 1) {
            return (int) floor(((int) $value) / 1000);
        }
        if (preg_match('/^\d{10}$/', $value) === 1) {
            return (int) $value;
        }

        $parsed = strtotime($value);
        return $parsed !== false ? $parsed : null;
    }
}
