<?php
/** Órdenes · sincroniza con la API de una operadora (o de todas las que la tengan) para una fecha. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.gestionar', 'tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_conectores.php';

try {
    $fecha = tec_date((string) ($_POST['fecha'] ?? '')) ?: tec_today();
    $linea = (string) ($_GET['view'] ?? '') === 'tec_reformas' ? 'reformas' : 'fibra';
    $r = tec_conector_sync_todas($pdo, $fecha, 'manual', false, (int) ($_POST['operadora_id'] ?? 0), $linea);
    return $r['ok'] ? ['ok' => true, 'message' => $r['mensaje']] : ['ok' => false, 'error' => $r['mensaje']];
} catch (Throwable $e) {
    error_log('[huerta_erp] ordenes_sync: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'La sincronización falló: ' . $e->getMessage()];
}
