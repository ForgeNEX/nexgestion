<?php
/**
 * whatsapp · acción dashboard_data (GET, wa_dashboard.ver)
 * Devuelve todos los KPIs/series/tablas del dashboard para el periodo y filtros
 * (?periodo=dia|semana|mes|anyo|rango&desde=&hasta=&agente_id=&etiqueta_id=).
 * El core lo emite como JSON con ajax=1.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/dashboard_stats.php';
$boot = wa_action_bootstrap(['wa_dashboard.ver'], ['GET']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$rango = wa_dashboard_rango($_GET);
$agenteId = max(0, (int) ($_GET['agente_id'] ?? 0));
$etiquetaId = max(0, (int) ($_GET['etiqueta_id'] ?? 0));

try {
    $stats = wa_dashboard_stats($pdo, $rango['desde'], $rango['hasta'], $agenteId, $etiquetaId);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se han podido calcular las métricas: ' . $e->getMessage()];
}
$stats['filtros']['periodo'] = $rango['periodo'];
return $stats;
