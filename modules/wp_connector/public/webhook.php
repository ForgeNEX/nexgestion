<?php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/sync.php';

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo HTTP no permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$raw = file_get_contents('php://input');
if ($raw === false) {
    $raw = '';
}

$eventType = trim((string) ($_SERVER['HTTP_X_WP_EVENT'] ?? 'wp.unknown'));
$eventId = trim((string) ($_SERVER['HTTP_X_EVENT_ID'] ?? ''));
if ($eventId === '') {
    $eventId = 'wp-' . bin2hex(random_bytes(8));
}
$signature = trim((string) ($_SERVER['HTTP_X_WP_SIGNATURE'] ?? ''));
$siteKey = strtolower(trim((string) ($_GET['site_key'] ?? '')));

try {
    wp_connector_ensure_schema($pdo);

    if ($siteKey === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'site_key requerido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $site = wp_connector_get_site($pdo, $siteKey);
    if (!$site) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'site_key no encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $secret = (string) ($site['webhook_secret'] ?? '');
    if (!wp_connector_verify_signature($raw, $signature, $secret)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Firma inválida'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $stmt = $pdo->prepare('INSERT INTO wp_connector_webhook_events (site_id, event_id, event_type, signature, payload, status, processed_at, error_message, created_at) VALUES (:site_id, :event_id, :event_type, :signature, :payload, :status, NULL, NULL, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':site_id' => (int) $site['id'],
        ':event_id' => $eventId,
        ':event_type' => $eventType,
        ':signature' => $signature,
        ':payload' => $raw,
        ':status' => 'received',
    ]);

    echo json_encode(['ok' => true, 'event_id' => $eventId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        echo json_encode(['ok' => true, 'event_id' => $eventId, 'duplicate' => true], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo registrar webhook'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo registrar webhook'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
