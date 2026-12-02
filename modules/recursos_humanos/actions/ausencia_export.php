<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/ausencia_export.php — export CSV/XLS/PDF de ausencias.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ausencias.ver'], ['GET', 'POST']);
if (!$g['ok']) return $g;

global $pdo;

$in = $_POST + $_GET;
[$desde, $hasta, $etiqueta] = rrhh_export_periodo($in);
$formato = in_array(($in['formato'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)$in['formato'] : 'csv';

$tipos = rrhh_tipos_ausencia();
$estadosCat = rrhh_estados_ausencia();

$where = ['1=1']; $params = [];
$fq = trim((string)($in['q'] ?? ''));
if ($fq !== '') { $where[] = '(e.nombre LIKE :q1 OR a.motivo LIKE :q2)'; $params[':q1'] = "%{$fq}%"; $params[':q2'] = "%{$fq}%"; }
if ((int)($in['emp'] ?? 0) > 0) { $where[] = 'a.empleado_id = :emp';     $params[':emp'] = (int)$in['emp']; }
if ((int)($in['dep'] ?? 0) > 0) { $where[] = 'e.departamento_id = :dep'; $params[':dep'] = (int)$in['dep']; }
if (isset($tipos[(string)($in['tipo'] ?? '')]))        { $where[] = 'a.tipo = :tipo';     $params[':tipo'] = (string)$in['tipo']; }
if (isset($estadosCat[(string)($in['estado'] ?? '')])) { $where[] = 'a.estado = :estado'; $params[':estado'] = (string)$in['estado']; }

// Periodo (mes/año/rango) por solapamiento con el rango de fechas de la ausencia
if ($desde !== null) { $where[] = 'a.fecha_fin >= :pd';    $params[':pd'] = $desde; }
if ($hasta !== null) { $where[] = 'a.fecha_inicio <= :ph'; $params[':ph'] = $hasta; }

$sql = "SELECT a.*, e.nombre AS empleado, d.nombre AS departamento
        FROM rrhh_ausencias a
        JOIN rrhh_empleados e ON e.id = a.empleado_id
        LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY a.fecha_inicio DESC, a.id DESC";
$st = $pdo->prepare($sql);
$st->execute($params);

$headers = ['Empleado', 'Departamento', 'Tipo', 'Fecha inicio', 'Fecha fin', 'Días', 'Estado', 'Motivo', 'Revisado por', 'Fecha revisión'];
$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rows[] = [
        (string)$r['empleado'],
        (string)($r['departamento'] ?? '—'),
        $tipos[$r['tipo']] ?? (string)$r['tipo'],
        (string)$r['fecha_inicio'],
        (string)$r['fecha_fin'],
        (string)$r['dias_solicitados'],
        $estadosCat[$r['estado']] ?? (string)$r['estado'],
        (string)($r['motivo'] ?? ''),
        (string)($r['revisado_por'] ?? ''),
        (string)($r['revisado_en'] ?? ''),
    ];
}

rrhh_export_emit('ausencias_' . date('Ymd_His'), $formato, $headers, $rows, 'Ausencias y vacaciones · ' . $etiqueta);
exit;
