<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/evaluacion_export.php — export CSV/XLS/PDF de evaluaciones.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_evaluaciones.ver'], ['GET', 'POST']);
if (!$g['ok']) return $g;

global $pdo;

$in = $_POST + $_GET;
[$desde, $hasta, $etiqueta] = rrhh_export_periodo($in);
$formato = in_array(($in['formato'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)$in['formato'] : 'csv';

// Mismos filtros que la lista (rrhh_evaluaciones)
$where = '1=1';
$params = [];
$fQ    = trim((string)($in['q'] ?? ''));
$fEmp  = (int)($in['empleado_id'] ?? 0);
$fDep  = (int)($in['dep'] ?? 0);
$fPer  = trim((string)($in['per'] ?? ''));
$fRmin = (int)($in['rmin'] ?? 0);
$fRmax = (int)($in['rmax'] ?? 0);
$fFd   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['fd'] ?? '')) ? (string)$in['fd'] : '';
$fFh   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['fh'] ?? '')) ? (string)$in['fh'] : '';

if ($fQ !== '')  { $where .= ' AND (emp.nombre LIKE :q OR ev.periodo LIKE :q OR eva.nombre LIKE :q OR ev.comentarios LIKE :q)'; $params[':q'] = '%' . $fQ . '%'; }
if ($fEmp > 0)   { $where .= ' AND ev.empleado_id = :emp';      $params[':emp'] = $fEmp; }
if ($fDep > 0)   { $where .= ' AND emp.departamento_id = :dep'; $params[':dep'] = $fDep; }
if ($fPer !== ''){ $where .= ' AND ev.periodo LIKE :per';       $params[':per'] = '%' . $fPer . '%'; }
if ($fRmin >= 1) { $where .= ' AND ev.puntuacion >= :rmin';     $params[':rmin'] = $fRmin; }
if ($fRmax >= 1) { $where .= ' AND ev.puntuacion <= :rmax';     $params[':rmax'] = $fRmax; }
if ($fFd !== '') { $where .= ' AND ev.fecha >= :fd';            $params[':fd'] = $fFd; }
if ($fFh !== '') { $where .= ' AND ev.fecha <= :fh';            $params[':fh'] = $fFh; }

// Rango del periodo (mes/año/rango) sobre la fecha de evaluación
if ($desde !== null) { $where .= ' AND ev.fecha >= :pd'; $params[':pd'] = $desde; }
if ($hasta !== null) { $where .= ' AND ev.fecha <= :ph'; $params[':ph'] = $hasta; }

$sql = "SELECT ev.*, emp.nombre AS empleado, d.nombre AS departamento, eva.nombre AS evaluador,
               (SELECT COUNT(*) FROM rrhh_evaluacion_objetivos o WHERE o.evaluacion_id = ev.id) AS obj_total,
               (SELECT COUNT(*) FROM rrhh_evaluacion_objetivos o WHERE o.evaluacion_id = ev.id AND o.estado = 'cumplido') AS obj_cumplidos
        FROM rrhh_evaluaciones ev
        JOIN rrhh_empleados emp ON emp.id = ev.empleado_id
        LEFT JOIN rrhh_departamentos d ON d.id = emp.departamento_id
        LEFT JOIN rrhh_empleados eva ON eva.id = ev.evaluador_id
        WHERE {$where} ORDER BY ev.fecha DESC, ev.id DESC";
$st = $pdo->prepare($sql);
$st->execute($params);

$headers = ['Empleado', 'Departamento', 'Periodo', 'Evaluador', 'Fecha', 'Puntuación', 'Objetivos cumplidos', 'Objetivos totales', 'Comentarios', 'Plan de mejora'];
$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rows[] = [
        (string)$r['empleado'],
        (string)($r['departamento'] ?? '—'),
        (string)$r['periodo'],
        (string)($r['evaluador'] ?? '—'),
        (string)$r['fecha'],
        (string)$r['puntuacion'] . '/10',
        (string)$r['obj_cumplidos'],
        (string)$r['obj_total'],
        (string)($r['comentarios'] ?? ''),
        (string)($r['plan_mejora'] ?? ''),
    ];
}

rrhh_export_emit('evaluaciones_' . date('Ymd_His'), $formato, $headers, $rows, 'Evaluaciones de desempeño · ' . $etiqueta);
exit;
