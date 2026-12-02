<?php
require_once __DIR__ . '/_guard.php';
$guard = wp_connector_action_bootstrap(__FILE__, ['wp_connector_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

require_once __DIR__ . '/../lib/sync.php';

$siteKey = strtolower(trim((string) ($_POST['site_key'] ?? '')));
if ($siteKey === '') {
    return ['ok' => false, 'error' => 'Indica site_key.'];
}

try {
    wp_connector_ensure_schema($pdo);
    $site = wp_connector_get_site($pdo, $siteKey);
    if (!$site) {
        return ['ok' => false, 'error' => 'site_key no encontrado.'];
    }
    if ((int) ($site['is_active'] ?? 0) !== 1) {
        return ['ok' => false, 'error' => 'El sitio está inactivo.'];
    }

    $stats = wp_connector_pull_site($pdo, $site);
    wp_connector_insert_run($pdo, (int) $site['id'], 'success', 'all', $stats, null);
    wp_connector_enqueue_scheduler_job($pdo, 300);

    return ['ok' => true, 'message' => 'Pull completado en ' . $siteKey . ' (' . (int) $stats['customers_processed'] . ' clientes, ' . (int) $stats['orders_processed'] . ' pedidos).'];
} catch (Throwable $e) {
    error_log('wp_connector pull_now error: ' . $e->getMessage());
    if (isset($site['id'])) {
        try {
            wp_connector_insert_run($pdo, (int) $site['id'], 'failed', 'all', null, $e->getMessage());
        } catch (Throwable $ignored) {
        }
    }
    return ['ok' => false, 'error' => 'No se pudo ejecutar pull: ' . $e->getMessage()];
}
