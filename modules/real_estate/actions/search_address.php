<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);

$query = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($query) < 4) {
    return [
        'ok' => false,
        'error' => 'Escribe al menos 4 caracteres.',
        'items' => [],
    ];
}

$ip = function_exists('app_client_ip') ? (string) app_client_ip() : '';
$rateKey = 'real_estate_geocoder|' . ($ip !== '' ? $ip : 'unknown');
if (function_exists('app_rate_limit_allow') && !app_rate_limit_allow($rateKey, 25, 60)) {
    return [
        'ok' => false,
        'error' => 'Demasiadas búsquedas seguidas. Espera un minuto.',
        'items' => [],
    ];
}

$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
    'format' => 'jsonv2',
    'addressdetails' => 1,
    'limit' => 5,
    'countrycodes' => 'es',
    'q' => $query,
]);

$body = null;
$userAgent = 'CRM-Dehesa-RealEstate/1.0';

try {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: ' . $userAgent,
            ],
        ]);
        $body = curl_exec($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($body) || $body === '' || $statusCode >= 400) {
            throw new RuntimeException('nominatim_http_' . $statusCode);
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 10,
                'header' => "Accept: application/json\r\nUser-Agent: {$userAgent}\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if (!is_string($body) || $body === '') {
            throw new RuntimeException('nominatim_stream_failed');
        }
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('nominatim_invalid_json');
    }

    $items = [];
    foreach ($decoded as $item) {
        if (!is_array($item)) {
            continue;
        }
        $lat = isset($item['lat']) ? (float) $item['lat'] : null;
        $lon = isset($item['lon']) ? (float) $item['lon'] : null;
        if (!is_finite($lat) || !is_finite($lon)) {
            continue;
        }
        $items[] = [
            'display_name' => (string) ($item['display_name'] ?? ''),
            'lat' => $lat,
            'lon' => $lon,
            'type' => (string) ($item['type'] ?? ''),
            'address' => is_array($item['address'] ?? null) ? $item['address'] : [],
        ];
    }

    return [
        'ok' => true,
        'items' => $items,
    ];
} catch (Throwable $e) {
    error_log('real_estate search_address failed: ' . $e->getMessage());
    return [
        'ok' => false,
        'error' => 'No se pudieron cargar sugerencias ahora mismo.',
        'items' => [],
    ];
}
