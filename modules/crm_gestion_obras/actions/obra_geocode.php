<?php
/**
 * CORECONS · Geocodifica una dirección (Nominatim/OSM) para autorrellenar el
 * campo Geolocalización del formulario de obra mientras el usuario escribe la
 * Dirección. GET, rate-limited por IP. Devuelve el primer resultado como
 * lat,lon listo para el input (mismo formato que el placeholder del campo).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyectos.editar'], ['GET']);
if (!$__guard['ok']) {
    return $__guard;
}

$query = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($query) < 5) {
    return ['ok' => false, 'error' => 'Escribe al menos 5 caracteres.', 'items' => []];
}

$ip = function_exists('app_client_ip') ? (string)app_client_ip() : '';
$rateKey = 'crm_gestion_obras_geocoder|' . ($ip !== '' ? $ip : 'unknown');
if (function_exists('app_rate_limit_allow') && !app_rate_limit_allow($rateKey, 20, 60)) {
    return ['ok' => false, 'error' => 'Demasiadas búsquedas seguidas. Espera un minuto.', 'items' => []];
}

$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
    'format'        => 'jsonv2',
    'addressdetails' => 0,
    'limit'         => 1,
    'countrycodes'  => 'es',
    'q'             => $query,
]);

$userAgent = 'CORECONS-GestionObras/1.0';
$body = null;

try {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'User-Agent: ' . $userAgent],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($body) || $body === '' || $status >= 400) {
            throw new RuntimeException('nominatim_http_' . $status);
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method'  => 'GET',
            'timeout' => 8,
            'header'  => "Accept: application/json\r\nUser-Agent: {$userAgent}\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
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
        if (!is_array($item)) continue;
        $lat = isset($item['lat']) ? (float)$item['lat'] : null;
        $lon = isset($item['lon']) ? (float)$item['lon'] : null;
        if (!is_finite($lat) || !is_finite($lon)) continue;
        $items[] = [
            'display_name' => (string)($item['display_name'] ?? ''),
            'lat'          => $lat,
            'lon'          => $lon,
        ];
    }

    return ['ok' => true, 'items' => $items];
} catch (Throwable $e) {
    error_log('crm_gestion_obras obra_geocode failed: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo geolocalizar la dirección ahora mismo.', 'items' => []];
}
