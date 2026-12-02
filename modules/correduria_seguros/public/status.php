<?php
/**
 * CORREDURÍA · Estado público del módulo (?public=correduria/status).
 * Healthcheck JSON: emite su propio body y termina (no-array).
 *
 * Autenticación (contrato M2M): si el ajuste cs_settings.status_token está
 * definido, se exige ?token=<valor> (comparación en tiempo constante). Sin
 * ajuste, el endpoint es público y solo expone agregados no sensibles.
 */
require_once __DIR__ . '/../includes/helpers.php';

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Metodo HTTP no permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$statusToken = trim((string)cs_setting_get('status_token', ''));
if ($statusToken !== '' && !hash_equals($statusToken, (string)($_GET['token'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Token no valido'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$manifest = json_decode((string)@file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
$version  = (string)($manifest['version'] ?? '1.0.0');

$counts = ['clients' => 0, 'policies' => 0, 'portal_users_active' => 0];
try {
    $counts['clients']  = (int)$pdo->query('SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL')->fetchColumn();
    $counts['policies'] = (int)$pdo->query('SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL')->fetchColumn();
    $counts['portal_users_active'] = (int)$pdo->query("SELECT COUNT(*) FROM cs_portal_users WHERE status = 'activo'")->fetchColumn();
    $ok = true;
} catch (Throwable $e) {
    $ok = false;
}

echo json_encode([
    'ok'      => $ok,
    'module'  => 'correduria_seguros',
    'version' => $version,
    'counts'  => $counts,
    'ts'      => date('c'),
], JSON_UNESCAPED_UNICODE);
exit;
