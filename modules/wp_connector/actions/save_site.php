<?php
require_once __DIR__ . '/_guard.php';
$guard = wp_connector_action_bootstrap(__FILE__, ['wp_connector_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/../lib/sync.php';

$siteKey = strtolower(trim((string) ($_POST['site_key'] ?? '')));
$siteName = trim((string) ($_POST['site_name'] ?? ''));
$baseUrl = trim((string) ($_POST['base_url'] ?? ''));
$mode = strtolower(trim((string) ($_POST['mode'] ?? 'pull')));
$authUser = trim((string) ($_POST['auth_user'] ?? ''));
$authSecret = trim((string) ($_POST['auth_secret'] ?? ''));
$webhookSecret = trim((string) ($_POST['webhook_secret'] ?? ''));
$isActive = (int) ($_POST['is_active'] ?? 1) === 1 ? 1 : 0;

if (!preg_match('/^[a-z0-9_\-]{3,80}$/', $siteKey)) {
    return ['ok' => false, 'error' => 'site_key inválido.'];
}
if ($siteName === '') {
    return ['ok' => false, 'error' => 'El nombre del sitio es obligatorio.'];
}
if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
    return ['ok' => false, 'error' => 'base_url inválida.'];
}
if (!in_array($mode, ['pull', 'push', 'hybrid'], true)) {
    $mode = 'pull';
}

$userId = (int) ($_SESSION['user_id'] ?? 0);

try {
    wp_connector_ensure_schema($pdo);
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT INTO wp_connector_sites (site_key, site_name, base_url, mode, auth_user, auth_secret, webhook_secret, is_active, created_by_user_id, created_at, updated_at) VALUES (:site_key, :site_name, :base_url, :mode, :auth_user, :auth_secret, :webhook_secret, :is_active, :created_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(site_key) DO UPDATE SET site_name = excluded.site_name, base_url = excluded.base_url, mode = excluded.mode, auth_user = excluded.auth_user, auth_secret = excluded.auth_secret, webhook_secret = excluded.webhook_secret, is_active = excluded.is_active, updated_at = CURRENT_TIMESTAMP');
    } else {
        $stmt = $pdo->prepare('INSERT INTO wp_connector_sites (site_key, site_name, base_url, mode, auth_user, auth_secret, webhook_secret, is_active, created_by_user_id, created_at, updated_at) VALUES (:site_key, :site_name, :base_url, :mode, :auth_user, :auth_secret, :webhook_secret, :is_active, :created_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE site_name = VALUES(site_name), base_url = VALUES(base_url), mode = VALUES(mode), auth_user = VALUES(auth_user), auth_secret = VALUES(auth_secret), webhook_secret = VALUES(webhook_secret), is_active = VALUES(is_active), updated_at = CURRENT_TIMESTAMP');
    }
    $stmt->execute([
        ':site_key' => $siteKey,
        ':site_name' => $siteName,
        ':base_url' => rtrim($baseUrl, '/'),
        ':mode' => $mode,
        ':auth_user' => $authUser !== '' ? $authUser : null,
        ':auth_secret' => $authSecret !== '' ? $authSecret : null,
        ':webhook_secret' => $webhookSecret !== '' ? $webhookSecret : null,
        ':is_active' => $isActive,
        ':created_by_user_id' => $userId > 0 ? $userId : null,
    ]);

    wp_connector_enqueue_scheduler_job($pdo, 10);

    return ['ok' => true, 'message' => 'Sitio guardado: ' . $siteKey];
} catch (Throwable $e) {
    error_log('wp_connector save_site error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el sitio.'];
}
