<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';

$whatsStatus = [
    'available' => false,
    'connected' => false,
    'connection_state' => 'unknown',
    'qr_base64' => '',
    'last_error' => '',
    'error' => '',
];

try {
    $wserverBase = rtrim(trim((string) app_env('WSERVER_INTERNAL_URL', 'http://wserver:3000')), '/');
    $wserverApiKey = trim((string) app_env('WSERVER_API_KEY', ''));
    if ($wserverBase === '') {
        $whatsStatus['error'] = 'WSERVER_INTERNAL_URL no configurado.';
        return $whatsStatus;
    }

    $statusUrl = $wserverBase . '/api/v1/session/status';
    $ch = curl_init($statusUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 3,
        CURLOPT_HTTPHEADER => array_filter([
            $wserverApiKey !== '' ? 'X-Api-Key: ' . $wserverApiKey : null,
        ]),
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (is_string($raw) && $raw !== '' && $httpCode >= 200 && $httpCode < 300) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $whatsStatus['available'] = true;
            $whatsStatus['connected'] = ((bool) ($decoded['connected'] ?? false));
            $whatsStatus['connection_state'] = (string) ($decoded['connection_state'] ?? 'unknown');
            $whatsStatus['last_error'] = trim((string) ($decoded['last_error'] ?? ''));
        }
    } else {
        $whatsStatus['error'] = 'No se pudo contactar con WServer.';
    }

    if (
        $whatsStatus['available']
        && !$whatsStatus['connected']
        && in_array(strtoupper($whatsStatus['connection_state']), ['ERROR', 'DISCONNECTED', 'UNPAIRED', 'UNPAIRED_IDLE'], true)
    ) {
        $startUrl = $wserverBase . '/api/v1/session/start';
        $chStart = curl_init($startUrl);
        curl_setopt_array($chStart, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => array_filter([
                'Content-Type: application/json',
                $wserverApiKey !== '' ? 'X-Api-Key: ' . $wserverApiKey : null,
            ]),
            CURLOPT_POSTFIELDS => '{}',
        ]);
        curl_exec($chStart);
        curl_close($chStart);
    }

    if (!$whatsStatus['connected']) {
        $qrUrl = $wserverBase . '/api/v1/session/qr';
        $chQr = curl_init($qrUrl);
        curl_setopt_array($chQr, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_HTTPHEADER => array_filter([
                $wserverApiKey !== '' ? 'X-Api-Key: ' . $wserverApiKey : null,
            ]),
        ]);
        $rawQr = curl_exec($chQr);
        $qrHttpCode = (int) curl_getinfo($chQr, CURLINFO_HTTP_CODE);
        curl_close($chQr);
        if (is_string($rawQr) && $rawQr !== '' && $qrHttpCode >= 200 && $qrHttpCode < 300) {
            $qrDecoded = json_decode($rawQr, true);
            if (is_array($qrDecoded)) {
                $whatsStatus['qr_base64'] = trim((string) ($qrDecoded['qr_base64'] ?? ''));
            }
        }
    }

    if ($whatsStatus['error'] === '' && $whatsStatus['last_error'] !== '') {
        $whatsStatus['error'] = 'WServer: ' . $whatsStatus['last_error'];
    }
} catch (Throwable $e) {
    $whatsStatus['error'] = 'Error consultando estado de WhatsApp.';
}

return $whatsStatus;
