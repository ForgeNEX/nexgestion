<?php
require_once __DIR__ . '/_guard.php';
$guard = wp_connector_action_bootstrap(__FILE__, ['wp_connector_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

require_once __DIR__ . '/../lib/sync.php';

$siteKey = strtolower(trim((string) ($_POST['site_key'] ?? '')));
$limit = (int) ($_POST['limit'] ?? 50);

try {
    wp_connector_ensure_schema($pdo);
    $siteId = null;
    if ($siteKey !== '') {
        $site = wp_connector_get_site($pdo, $siteKey);
        if (!$site) {
            return ['ok' => false, 'error' => 'site_key no encontrado.'];
        }
        $siteId = (int) ($site['id'] ?? 0);
    }

    $result = wp_connector_process_pending_webhooks($pdo, $siteId, $limit);
    wp_connector_enqueue_scheduler_job($pdo, 300);

    return ['ok' => true, 'message' => 'Webhook processor: ' . (int) $result['processed'] . ' procesados, ' . (int) $result['failed'] . ' fallidos.'];
} catch (Throwable $e) {
    error_log('wp_connector receive_webhook error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo procesar webhook: ' . $e->getMessage()];
}
