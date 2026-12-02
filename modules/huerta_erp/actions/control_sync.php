<?php
/**
 * Centro de control · "Sincronizar ahora": lanza los conectores de las operadoras con API
 * para la fecha elegida y vuelca las posiciones del fichador del core.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_control.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_conectores.php';

try {
    $fecha = tec_date((string) ($_POST['fecha'] ?? '')) ?: tec_today();
    $linea = (string) ($_POST['linea'] ?? '');
    $linea = in_array($linea, ['fibra', 'reformas'], true) ? $linea : '';
    if ($fecha === tec_today()) {
        tec_fichador_volcar_posiciones($pdo, tec_tecnicos($pdo));
    }
    $r = tec_conector_sync_todas($pdo, $fecha, 'control', false, (int) ($_POST['operadora_id'] ?? 0), $linea);
    return $r['ok'] ? ['ok' => true, 'message' => $r['mensaje'], 'resultados' => $r['resultados']] : ['ok' => false, 'error' => $r['mensaje'], 'resultados' => $r['resultados']];
} catch (Throwable $e) {
    error_log('[huerta_erp] control_sync: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'La sincronización falló: ' . $e->getMessage()];
}
