<?php
require_once __DIR__ . '/_guard.php';
$guard = wp_connector_action_bootstrap(__FILE__, ['wp_connector_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/client.php';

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

    $wp = wp_connector_api_request($site, '/wp-json');
    if (!wp_connector_api_ok($wp)) {
        return ['ok' => false, 'error' => 'WordPress no responde correctamente. HTTP ' . (int) ($wp['status'] ?? 0)];
    }

    $woo = wp_connector_api_request($site, '/wp-json/wc/v3/system_status');
    if (!wp_connector_api_ok($woo)) {
        return ['ok' => false, 'error' => 'WordPress responde, pero WooCommerce API falla. HTTP ' . (int) ($woo['status'] ?? 0)];
    }

    return ['ok' => true, 'message' => 'Conexión OK con WordPress y WooCommerce para ' . $siteKey . '.'];
} catch (Throwable $e) {
    error_log('wp_connector test_connection error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo ejecutar test: ' . $e->getMessage()];
}
