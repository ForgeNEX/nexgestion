<?php
// gestor_rrss/actions/cuentas_refresh.php — Sincroniza métricas diarias e
// interacciones de la bandeja de la marca activa (simulado en preview).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_cuentas', 'permission' => 'rrss_cuentas.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $marcaId = (int) $marca['id'];

    $metricas = gr_api_sync_metrics($pdo, $marcaId);
    $inbox = gr_api_sync_inbox($pdo, $marcaId);

    return [
        'ok'       => true,
        'message'  => 'Datos actualizados: ' . $metricas . ' registro(s) de métricas y ' . $inbox . ' interacción(es) nueva(s).',
        'metricas' => $metricas,
        'inbox'    => $inbox,
    ];
} catch (Throwable $e) {
    error_log('[gestor_rrss cuentas_refresh] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron actualizar los datos: ' . $e->getMessage()];
}
