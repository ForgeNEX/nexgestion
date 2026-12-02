<?php
/**
 * Centro de control · datos en JSON para el refresco casi en tiempo real (GET).
 * Parámetros: fecha, operadora_id, comercializadora_id, zona_id, linea, since (Y-m-d H:i:s).
 * Devuelve técnicos (fichaje, posición, progreso, puntos), órdenes del día, KPIs, feed de
 * últimos cierres e ids de órdenes cambiadas desde `since`.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_control.ver', 'tec_control.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';

try {
    $f = tec_fib_control_filtros($_GET);
    $since = (string) ($_GET['since'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since)) {
        $since = '';
    }
    return tec_fib_control_datos($pdo, $f, $since) + ['message' => 'Datos actualizados.'];
} catch (Throwable $e) {
    error_log('[huerta_erp] control_datos: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar los datos del centro de control.'];
}
