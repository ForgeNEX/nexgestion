<?php

namespace App\Payments\Redsys;

class RedsysResponse
{
    /**
     * @param array<string,mixed> $params
     */
    public static function paymentStatus(array $params): string
    {
        $response = self::responseCode($params);
        if ($response >= 0 && $response <= 99) {
            return 'succeeded';
        }
        if ($response === 900) {
            return 'refunded';
        }
        return 'failed';
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function responseCode(array $params): int
    {
        return (int) self::first($params, ['Ds_Response', 'DS_RESPONSE'], '9999');
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function merchantOrder(array $params): string
    {
        return trim((string) self::first($params, ['Ds_Order', 'DS_ORDER'], ''));
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function authorisationCode(array $params): string
    {
        return trim((string) self::first($params, ['Ds_AuthorisationCode', 'DS_AUTHORISATIONCODE'], ''));
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function amount(array $params): string
    {
        return trim((string) self::first($params, ['Ds_Amount', 'DS_AMOUNT'], ''));
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function currency(array $params): string
    {
        return trim((string) self::first($params, ['Ds_Currency', 'DS_CURRENCY'], ''));
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function terminal(array $params): string
    {
        return trim((string) self::first($params, ['Ds_Terminal', 'DS_TERMINAL'], ''));
    }

    /**
     * @param array<string,mixed> $params
     */
    private static function first(array $params, array $keys, string $default): string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $params) && $params[$key] !== null) {
                return (string) $params[$key];
            }
        }
        return $default;
    }
}
