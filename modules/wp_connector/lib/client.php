<?php

function wp_connector_api_request(array $site, string $path, array $query = []): array
{
    $baseUrl = rtrim((string) ($site['base_url'] ?? ''), '/');
    $url = $baseUrl . '/' . ltrim($path, '/');
    if (!empty($query)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('No se pudo inicializar cURL.');
    }

    $headers = ['Accept: application/json'];
    $user = (string) ($site['auth_user'] ?? '');
    $secret = (string) ($site['auth_secret'] ?? '');
    if ($user !== '' && $secret !== '') {
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, $user . ':' . $secret);
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException('Error de red: ' . $err);
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) && !is_object($decoded) && $raw !== 'null') {
        $decoded = ['raw' => $raw];
    }

    return ['status' => $httpCode, 'body' => $decoded, 'raw' => $raw];
}

function wp_connector_api_ok(array $response): bool
{
    $code = (int) ($response['status'] ?? 0);
    return $code >= 200 && $code < 300;
}
