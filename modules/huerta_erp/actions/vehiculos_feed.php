<?php
/** Feed JSON del calendario de vehículos (GET start/end [vehiculo_id, todas]). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.ver', 'tec_vehiculos.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $desde = tec_date(substr((string) ($_GET['start'] ?? ''), 0, 10)) ?: date('Y-m-01');
    $hasta = tec_date(substr((string) ($_GET['end'] ?? ''), 0, 10)) ?: date('Y-m-t');
    if ($hasta < $desde) {
        [$desde, $hasta] = [$hasta, $desde];
    }
    if ((strtotime($hasta) - strtotime($desde)) > 400 * 86400) {
        return ['ok' => false, 'error' => 'Rango demasiado amplio.', 'events' => []];
    }
    $ev = tec_veh_eventos($pdo, $desde, $hasta, ['vehiculo_id' => (int) ($_GET['vehiculo_id'] ?? 0), 'todas_asignaciones' => ($_GET['todas'] ?? '') === '1']);
    return ['ok' => true, 'events' => $ev];
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculos_feed: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cargar el calendario.', 'events' => []];
}
