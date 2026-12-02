<?php
/**
 * whatsapp · acción dashboard_ai_report (POST, wa_dashboard.ver)
 * Calcula los KPIs del periodo/filtros (misma función que dashboard_data) y pide a la IA
 * un informe narrativo. Sin IA en el entorno degrada a heurística (origen = 'heuristica').
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai_helper.php';
require_once __DIR__ . '/../includes/dashboard_stats.php';
$boot = wa_action_bootstrap(['wa_dashboard.ver'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$q = $_POST + $_GET;
$rango = wa_dashboard_rango($q);
$agenteId = max(0, (int) ($q['agente_id'] ?? 0));
$etiquetaId = max(0, (int) ($q['etiqueta_id'] ?? 0));

try {
    $stats = wa_dashboard_stats($pdo, $rango['desde'], $rango['hasta'], $agenteId, $etiquetaId);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se han podido calcular las métricas: ' . $e->getMessage()];
}

// KPIs planos (claves que espera wa_ai_informe_periodo) + contexto extra para la IA.
$kpis = $stats['kpis'];
$kpis['por_agente'] = array_map(static fn($a) => [
    'agente' => $a['nombre'], 'atendidas' => $a['atendidas'], 'resueltas' => $a['resueltas'], 'tiempo_primera_respuesta' => $a['t_primera_fmt'],
], $stats['ranking_agentes']);
$kpis['por_etiqueta'] = array_map(static fn($e) => ['etiqueta' => $e['nombre'], 'conversaciones' => $e['total']], $stats['etiquetas_top']);
$kpis['sin_resolver_mas_antiguas'] = array_map(static fn($c) => ['contacto' => $c['nombre'], 'antiguedad' => $c['antiguedad_fmt'], 'agente' => $c['agente']], array_slice($stats['sin_resolver'], 0, 5));
$kpis['filtro_agente'] = $agenteId > 0 ? wa_dashboard_nombre_usuario($pdo, $agenteId) : null;
$kpis['filtro_etiqueta_id'] = $etiquetaId > 0 ? $etiquetaId : null;

$iaDisponible = false;
try { $iaDisponible = wa_ai_available($pdo); } catch (Throwable $e) { $iaDisponible = false; }

try {
    $res = wa_ai_informe_periodo($pdo, $kpis);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se ha podido generar el informe: ' . $e->getMessage()];
}
$informe = trim((string) ($res['content'] ?? ''));
if (empty($res['ok']) || $informe === '') {
    return ['ok' => false, 'error' => (string) ($res['error'] ?? 'La IA no ha devuelto ningún informe.')];
}
// El helper firma la heurística con "(Informe generado sin IA…)": detectamos el origen real.
$origen = ($iaDisponible && stripos($informe, 'Informe generado sin IA') === false) ? 'ia' : 'heuristica';

return [
    'ok' => true,
    'informe' => $informe,
    'origen' => $origen,
    'periodo' => ['desde' => $rango['desde'], 'hasta' => $rango['hasta']],
];
