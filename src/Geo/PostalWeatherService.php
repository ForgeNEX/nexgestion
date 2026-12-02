<?php
declare(strict_types=1);

namespace App\Geo;

use PDO;

/** A small, cached weather brief for the tenant's business postal code. */
final class PostalWeatherService
{
    /** @return array{temperature:int,icon:string,place:string,source:string}|null */
    public static function forBusiness(PDO $pdo, ?callable $request = null): ?array
    {
        try {
            $stmt = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ('business_postal_code', 'business_country')");
            $settings = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        } catch (\Throwable) {
            return null;
        }

        return self::forPostalCode(
            (string) ($settings['business_postal_code'] ?? ''),
            (string) ($settings['business_country'] ?? 'España'),
            $request
        );
    }

    /** @return array{temperature:int,icon:string,place:string,source:string}|null */
    public static function forPostalCode(string $postalCode, string $country, ?callable $request = null): ?array
    {
        $postalCode = trim($postalCode);
        $countryCode = self::countryCode($country);
        if ($countryCode === null || !preg_match('/^[\pL\pN][\pL\pN -]{1,11}$/u', $postalCode)) {
            return null;
        }

        $request ??= self::request(...);
        $key = hash('sha256', $countryCode . ':' . strtoupper($postalCode));
        $location = self::cached('workspace_postal_location_v1:' . $key, 86400 * 30, static function () use ($request, $countryCode, $postalCode): ?array {
            $response = $request('https://api.zippopotam.us/' . strtolower($countryCode) . '/' . rawurlencode($postalCode));
            $data = self::decode($response);
            $place = $data['places'][0] ?? null;
            if (!is_array($place)) {
                return null;
            }
            $lat = filter_var($place['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
            $lon = filter_var($place['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($lat === false || $lon === false || abs($lat) > 90 || abs($lon) > 180) {
                return null;
            }
            return [
                'lat' => round($lat, 4),
                'lon' => round($lon, 4),
                'place' => trim((string) ($place['place name'] ?? '')),
            ];
        });
        if (!is_array($location)) {
            return null;
        }

        $weatherKey = 'workspace_weather_v1:' . $key;
        return self::cached($weatherKey, 1800, static function () use ($request, $location): ?array {
            $query = http_build_query(['lat' => $location['lat'], 'lon' => $location['lon']]);
            $response = $request('https://api.met.no/weatherapi/locationforecast/2.0/compact?' . $query);
            $data = self::decode($response);
            $instant = $data['properties']['timeseries'][0]['data']['instant']['details'] ?? null;
            if (!is_array($instant) || !is_numeric($instant['air_temperature'] ?? null)) {
                return null;
            }
            $temperature = (float) $instant['air_temperature'];
            if (!is_finite($temperature) || $temperature < -100 || $temperature > 70) {
                return null;
            }
            $symbol = (string) ($data['properties']['timeseries'][0]['data']['next_1_hours']['summary']['symbol_code'] ?? '');
            return [
                'temperature' => (int) round($temperature),
                'icon' => self::icon($symbol),
                'place' => $location['place'],
                'source' => 'MET Norway',
                '_cache_seconds' => max(0, (int) ($response['cache_seconds'] ?? 0)),
            ];
        });
    }

    private static function countryCode(string $country): ?string
    {
        $country = strtolower(trim($country));
        if (preg_match('/^[a-z]{2}$/', $country)) {
            return strtoupper($country);
        }
        return [
            'españa' => 'ES', 'espana' => 'ES', 'spain' => 'ES',
            'portugal' => 'PT', 'francia' => 'FR', 'france' => 'FR',
            'alemania' => 'DE', 'germany' => 'DE', 'italia' => 'IT', 'italy' => 'IT',
            'reino unido' => 'GB', 'united kingdom' => 'GB',
        ][$country] ?? null;
    }

    private static function icon(string $symbol): string
    {
        if (str_contains($symbol, 'thunder')) return '⛈️';
        if (str_contains($symbol, 'snow') || str_contains($symbol, 'sleet')) return '🌨️';
        if (str_contains($symbol, 'rain')) return '🌧️';
        if (str_contains($symbol, 'fog')) return '🌫️';
        if (str_contains($symbol, 'partlycloudy') || str_contains($symbol, 'fair')) return '🌤️';
        if (str_contains($symbol, 'cloudy')) return '☁️';
        if (str_contains($symbol, 'clearsky')) return '☀️';
        return '🌡️';
    }

    private static function decode(mixed $response): ?array
    {
        if (!is_array($response) || !isset($response['body']) || !is_string($response['body'])) {
            return null;
        }
        $data = json_decode($response['body'], true);
        return is_array($data) ? $data : null;
    }

    private static function cached(string $key, int $ttl, callable $producer): mixed
    {
        try {
            $cache = function_exists('app_cache') ? \app_cache() : null;
            $stored = $cache?->get($key);
            if (is_array($stored) && isset($stored['expires']) && $stored['expires'] > time()) {
                return $stored['value'] ?? null;
            }
        } catch (\Throwable) {
            $cache = null;
        }
        try {
            $value = $producer();
        } catch (\Throwable) {
            $value = null;
        }
        $providerTtl = is_array($value) ? max(0, (int) ($value['_cache_seconds'] ?? 0)) : 0;
        if (is_array($value)) {
            unset($value['_cache_seconds']);
        }
        try {
            $seconds = $value === null ? 300 : max($ttl, $providerTtl);
            $cache?->set($key, ['value' => $value, 'expires' => time() + $seconds], $seconds);
        } catch (\Throwable) {
            // El clima es decorativo: un fallo de caché no interrumpe el shell.
        }
        return $value;
    }

    /** @return array{body:string,cache_seconds:int}|null */
    private static function request(string $url): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $curl = curl_init($url);
        $expiresAt = 0;
        $maxAge = 0;
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'NEXGestion/1.0 (https://www.forgenex.com; info@forgenex.com)',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$expiresAt, &$maxAge): int {
                if (stripos($header, 'Expires:') === 0) {
                    $expiresAt = strtotime(trim(substr($header, 8))) ?: 0;
                } elseif (stripos($header, 'Cache-Control:') === 0 && preg_match('/max-age=(\d+)/i', $header, $matches)) {
                    $maxAge = (int) $matches[1];
                }
                return strlen($header);
            },
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return is_string($body) && $status === 200
            ? ['body' => $body, 'cache_seconds' => max($maxAge, $expiresAt - time())]
            : null;
    }
}
