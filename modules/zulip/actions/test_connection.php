<?php
require_once __DIR__ . '/_guard.php';

$guard = zulip_action_bootstrap(['zulip_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
$settings = zulip_get_settings($pdo);
$authorization = zulip_get_authorization($pdo);

try {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('La extensión cURL no está disponible en PHP.');
    }
    if ((string) ($settings['base_url'] ?? '') === '' || $authorization === null) {
        throw new InvalidArgumentException('Guarda primero la URL, el bot y la API key de Zulip.');
    }

    $url = zulip_api_url((string) $settings['base_url'], 'users/me');
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('No se pudo iniciar la prueba de conexión.');
    }
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => 'GET',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: ' . $authorization],
        CURLOPT_USERAGENT => 'NEXGestion-Zulip/0.1',
    ]);
    $body = (string) curl_exec($handle);
    $httpCode = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = trim((string) curl_error($handle));
    curl_close($handle);

    if ($curlError !== '') {
        error_log('zulip test_connection cURL error: ' . $curlError);
        throw new RuntimeException('No se pudo conectar con Zulip.');
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        $response = json_decode($body, true);
        $detail = is_array($response) ? trim((string) ($response['msg'] ?? '')) : '';
        $suffix = $detail !== '' ? ' ' . mb_substr($detail, 0, 180, 'UTF-8') : '';
        throw new RuntimeException('Zulip respondió HTTP ' . $httpCode . '.' . $suffix);
    }

    return [
        'ok' => true,
        'error' => null,
        'result_type' => 'zulip_connection_tested',
        'message' => 'Conexión correcta con Zulip y credenciales válidas.',
    ];
} catch (Throwable $exception) {
    return [
        'ok' => false,
        'error' => $exception instanceof InvalidArgumentException ? $exception->getMessage() : $exception->getMessage(),
        'result_type' => 'zulip_connection_tested',
    ];
}
