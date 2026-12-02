<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/dashboard_data.php
// Devuelve las series/KPIs del dashboard como array (el router lo emite JSON con &ajax=1).

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_dashboard.ver'], ['GET']);
if (!$g['ok']) return $g;

global $pdo;

// Periodo: day | week | month | year | range (default month actual).
$periodo = (string)($_GET['periodo'] ?? 'month');
$hoy = date('Y-m-d');
switch ($periodo) {
    case 'day':   $desde = $hoy; $hasta = $hoy; break;
    case 'week':  $desde = date('Y-m-d', strtotime('monday this week')); $hasta = date('Y-m-d', strtotime('sunday this week')); break;
    case 'year':  $desde = date('Y') . '-01-01'; $hasta = date('Y') . '-12-31'; break;
    case 'range':
        $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['desde'] ?? '')) ? (string)$_GET['desde'] : date('Y-m-01');
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['hasta'] ?? '')) ? (string)$_GET['hasta'] : $hoy;
        break;
    case 'month':
    default:      $desde = date('Y-m-01'); $hasta = date('Y-m-t'); $periodo = 'month'; break;
}

$out = ['ok' => true, 'periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta];

// KPIs
$out['kpi'] = [
    'activos'        => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'activo'")->fetchColumn(),
    'baja'           => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'baja'")->fetchColumn(),
    'inactivos'      => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'inactivo'")->fetchColumn(),
    'departamentos'  => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_departamentos WHERE activo = 1")->fetchColumn(),
];
$st = $pdo->prepare("SELECT COUNT(*) FROM rrhh_ausencias WHERE estado = 'aprobada' AND fecha_inicio <= ? AND fecha_fin >= ?");
$st->execute([$hasta, $desde]);
$out['kpi']['ausencias_periodo'] = (int)$st->fetchColumn();
$out['kpi']['ausentes_hoy'] = (int)$pdo->query("SELECT COUNT(DISTINCT empleado_id) FROM rrhh_ausencias WHERE estado = 'aprobada' AND '{$hoy}' BETWEEN fecha_inicio AND fecha_fin")->fetchColumn();
$out['kpi']['pendientes'] = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_ausencias WHERE estado = 'pendiente'")->fetchColumn();

$mediaAnio = $pdo->query("SELECT AVG(puntuacion) FROM rrhh_evaluaciones WHERE substr(fecha,1,4) = '" . date('Y') . "'")->fetchColumn();
$out['kpi']['media_desempeno'] = $mediaAnio !== null ? round((float)$mediaAnio, 1) : null;

// Overtime del mes desde el fichador (minutos → horas)
$out['kpi']['horas_extra_mes'] = null;
if (rrhh_fichador_activo($pdo)) {
    $res = rrhh_fichador_resumen_mensual($pdo, null, date('Y-m-01'), $hoy);
    $extra = 0;
    foreach ($res as $r) { $extra += (int)$r['extra']; }
    $out['kpi']['horas_extra_mes'] = round($extra / 60, 1);
}

// Chart: empleados por departamento
$out['chart_departamentos'] = $pdo->query("SELECT COALESCE(d.nombre,'Sin asignar') AS nombre, COALESCE(d.color,'#94a3b8') AS color, COUNT(e.id) AS n
    FROM rrhh_empleados e LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
    WHERE e.estado = 'activo' GROUP BY d.id ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);

// Chart: tipos de contrato (pie)
$labelsContrato = rrhh_tipos_contrato();
$rowsContrato = $pdo->query("SELECT tipo_contrato, COUNT(*) AS n FROM rrhh_empleados WHERE estado = 'activo' GROUP BY tipo_contrato")->fetchAll(PDO::FETCH_ASSOC);
$out['chart_contratos'] = array_map(static fn($r) => ['nombre' => $labelsContrato[$r['tipo_contrato']] ?? $r['tipo_contrato'], 'n' => (int)$r['n']], $rowsContrato);

// Chart: horas trabajadas / extra por mes (últimos 6 meses) desde el fichador
$out['chart_horas'] = [];
if (rrhh_fichador_activo($pdo)) {
    $inicio6 = date('Y-m-01', strtotime('-5 months'));
    $res = rrhh_fichador_resumen_mensual($pdo, null, $inicio6, $hoy);
    $out['chart_horas'] = array_map(static fn($r) => [
        'mes' => $r['mes'], 'trabajadas' => round(((int)$r['worked']) / 60, 1), 'extra' => round(((int)$r['extra']) / 60, 1),
    ], $res);
}

// Alertas activas (ya ordenadas por tipo)
$out['alertas'] = rrhh_alertas($pdo);

// Riesgo de absentismo (top 5)
$out['absentismo'] = array_slice(rrhh_absentismo_analisis($pdo), 0, 5);

return $out;
