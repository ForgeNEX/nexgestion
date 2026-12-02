<?php
/**
 * PROYECTOS · actions/equipo_export.php — export de la distribución de carga del
 * equipo (una fila por persona: tareas total/completadas/pendientes/en curso/
 * por hacer/vencidas, % de carga, horas asignadas y capacidad estimada).
 * Respeta los filtros de la vista (proyecto/cliente/estado) + período
 * (pj_export_period, que además fija el rango para capacidad y horas).
 * Emite CSV/XLS/PDF con pj_export_emit y hace return (body ya emitido).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_equipo.ver'], ['POST', 'GET']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
$fmt = (string)($src['format'] ?? 'csv');

// Período: prioriza el selector del menú Exportar; si no, usa los campos
// desde/hasta de los filtros de la vista.
[$pDesde, $pHasta, $periodo] = pj_export_period($src);
$vDesde = trim((string)($src['desde'] ?? ''));
$vHasta = trim((string)($src['hasta'] ?? ''));
$desde = $pDesde ?? (($vDesde !== '' && strtotime($vDesde)) ? date('Y-m-d', strtotime($vDesde)) : null);
$hasta = $pHasta ?? (($vHasta !== '' && strtotime($vHasta)) ? date('Y-m-d', strtotime($vHasta)) : null);

$fProyecto = (int)($src['proyecto'] ?? 0);
$fCliente  = (int)($src['cliente'] ?? 0);
$fEstado   = (string)($src['estado'] ?? '');

$filtros = array_filter([
    'proyecto_id' => $fProyecto ?: null,
    'client_id'   => $fCliente ?: null,
    'desde'       => $desde,
    'hasta'       => $hasta,
    'estado'      => $fEstado === 'hecho' ? 'hecho' : null,
]);
$carga = pj_carga_equipo($pdo, $filtros);
if ($fEstado === 'pendiente') {
    $carga = array_values(array_filter($carga, fn($c) => $c['pendientes'] > 0));
}
$carga = array_values(array_filter($carga, fn($c) => $c['total'] > 0 || $c['pct_carga'] > 0));

// Capacidad estimada = capacidad_semanal_horas × semanas del rango (4 por defecto)
$capSemanal = (float)pj_setting_get('capacidad_semanal_horas', 35);
$semanas = 4.0;
if ($desde !== null && $hasta !== null) {
    $dias = (strtotime($hasta) - strtotime($desde)) / 86400 + 1;
    $semanas = max(1.0, round($dias / 7, 1));
}
$capacidad = round($capSemanal * $semanas, 1);

$filtrosTxt = [];
if ($fProyecto > 0) { $prj = pj_fetch('pj_proyectos', $fProyecto); $filtrosTxt[] = 'Proyecto: ' . ($prj ? (string)$prj['nombre'] : ('#' . $fProyecto)); }
if ($fCliente > 0)  { $filtrosTxt[] = 'Cliente: ' . pj_client_name($fCliente); }
if ($fEstado === 'hecho')     { $filtrosTxt[] = 'Solo completadas'; }
if ($fEstado === 'pendiente') { $filtrosTxt[] = 'Solo no completadas'; }
$filtrosTxt[] = $periodo;

$rows = [];
$totTareas = 0; $totHoras = 0.0;
foreach ($carga as $c) {
    $totTareas += (int)$c['total'];
    $totHoras  += (float)$c['horas_asignadas'];
    $rows[] = [
        (string)$c['nombre'],
        (string)(int)$c['total'],
        (string)(int)$c['hechas'],
        (string)(int)$c['pendientes'],
        (string)(int)$c['en_curso'],
        (string)(int)$c['por_hacer'],
        (string)(int)$c['vencidas'],
        number_format((float)$c['pct_carga'], 1, ',', '.') . '%',
        str_replace('.', ',', (string)round((float)$c['horas_asignadas'], 2)),
        str_replace('.', ',', (string)round($capacidad, 2)),
    ];
}
$rows[] = ['TOTAL', (string)$totTareas, '', '', '', '', '', '100,0%',
    str_replace('.', ',', (string)round($totHoras, 2)), ''];

pj_export_emit($fmt, 'carga_equipo_' . date('Ymd'),
    ['Persona', 'Tareas', 'Completadas', 'Pendientes', 'En curso', 'Por hacer', 'Vencidas', '% carga', 'Horas asignadas', 'Capacidad'],
    $rows,
    ['title'       => 'Distribución de carga del equipo · ' . $periodo,
     'filters'     => implode(' · ', $filtrosTxt),
     'orientation' => 'landscape']);
return;
