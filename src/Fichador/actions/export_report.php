<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/actions/export_report.php - Exportación CSV del registro de jornada
// (RD-ley 8/2019: el registro debe estar a disposición de trabajadores, RLT e ITSS;
// el empleado descarga SIEMPRE solo lo suyo; scope=all exige permiso de gestión).

/** @var PDO $pdo */
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_validation.php';
require_once __DIR__ . '/_csv.php';
require_once __DIR__ . '/_monthly.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_panel.ver', 'fichador_panel.fichar', 'fichador_exportar.ver', 'fichador_admin.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}

fichador_ensure_schema($pdo);

$userId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'No hay sesión de usuario activa.'];
}

$req = static fn (string $key, string $default = ''): string => trim((string) ($_POST[$key] ?? $_GET[$key] ?? $default));

$dataset = strtolower($req('dataset', 'entries'));
if (!in_array($dataset, ['entries', 'summary', 'shifts', 'absences', 'monthly'], true)) {
    return ['ok' => false, 'error' => 'Conjunto de datos de exportación inválido.'];
}

$from = $req('from');
$to = $req('to');
if ($from === '') {
    $from = $dataset === 'shifts' ? date('Y-m-d') : date('Y-m-d', strtotime('-3 months'));
} elseif (!fichador_valid_date($from)) {
    return ['ok' => false, 'error' => 'La fecha inicial de exportación no es válida.'];
}
if ($to === '') {
    $to = $dataset === 'shifts' ? date('Y-m-d', strtotime('+2 months')) : date('Y-m-d');
} elseif (!fichador_valid_date($to)) {
    return ['ok' => false, 'error' => 'La fecha final de exportación no es válida.'];
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}

// scope=all (todos los empleados, o un empleado concreto vía employee_id) solo para quien pueda gestionar el módulo.
$scopeAll = strtolower($req('scope')) === 'all';
$employeeId = 0;
if ($scopeAll) {
    $canAll = false;
    $basePath = realpath(__DIR__ . '/../../../');
    if ($basePath && is_file($basePath . '/db.php') && is_file($basePath . '/auth.php')) {
        require_once $basePath . '/src/Modulos/GestorModulos.php';
        $groupId = isset($current_group_id) ? (int) $current_group_id : (int) ($_SESSION['group_id'] ?? 0);
        $gm = new \App\Modulos\GestorModulos($pdo, $basePath);
        $canAll = $gm->tienePermiso('fichador', 'fichador_admin.gestionar', $groupId);
    } else {
        $canAll = true; // preview standalone sin core
    }
    if (!$canAll) {
        return ['ok' => false, 'error' => 'No tienes permisos para exportar datos de otros empleados.'];
    }
    $employeeId = (int) ($_POST['employee_id'] ?? $_GET['employee_id'] ?? 0);
}
// Empleado concreto dentro del scope "todos": filtra como si fuera scope propio de ese usuario.
$filterUserId = $employeeId > 0 ? $employeeId : ($scopeAll ? 0 : $userId);
$applyUserFilter = !$scopeAll || $employeeId > 0;

try {
    $rows = [];
    $header = [];
    if ($dataset === 'entries') {
        $header = ['ID', 'Empleado', 'Email', 'Fecha y hora efectiva', 'Registrado en', 'Tipo', 'Origen', 'Tablet ID', 'Corregido por', 'Zona horaria', 'Latitud', 'Longitud', 'Precisión (m)', 'Nota', 'Hash anterior', 'Hash'];
        $sql = '
            SELECT e.id, e.clocked_at, e.created_at, e.clock_type, e.entry_source, e.kiosk_device_id, e.recorded_by, e.timezone, e.latitude, e.longitude, e.accuracy_meters, e.notes, e.chain_prev_hash, e.chain_hash,
                   e.legal_name_snapshot, e.legal_document_snapshot,
                   u.name AS user_name, u.email AS user_email
            FROM time_clock_entries e
            LEFT JOIN users u ON u.id = e.user_id
            WHERE DATE(e.clocked_at) >= :from_date AND DATE(e.clocked_at) <= :to_date
        ' . ($applyUserFilter ? ' AND e.user_id = :user_id' : '') . '
            ORDER BY e.clocked_at ASC, e.id ASC
        ';
        $stmt = $pdo->prepare($sql);
        $params = [':from_date' => $from, ':to_date' => $to];
        if ($applyUserFilter) {
            $params[':user_id'] = $filterUserId;
        }
        $stmt->execute($params);
        $typeLabels = ['in' => 'Entrada', 'out' => 'Salida', 'break_start' => 'Inicio pausa', 'break_end' => 'Fin pausa'];
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $rows[] = [
                (string) (int) ($r['id'] ?? 0),
                fichador_csv_safe_text((string) ($r['legal_name_snapshot'] ?? $r['user_name'] ?? '')),
                fichador_csv_safe_text((string) ($r['user_email'] ?? '')),
                (string) ($r['clocked_at'] ?? ''),
                (string) ($r['created_at'] ?? ''),
                $typeLabels[(string) ($r['clock_type'] ?? '')] ?? (string) ($r['clock_type'] ?? ''),
                (string) ($r['entry_source'] ?? ''),
                (string) ($r['kiosk_device_id'] ?? ''),
                (string) ($r['recorded_by'] ?? ''),
                fichador_csv_safe_text((string) ($r['timezone'] ?? '')),
                $r['latitude'] !== null ? (string) $r['latitude'] : '',
                $r['longitude'] !== null ? (string) $r['longitude'] : '',
                $r['accuracy_meters'] !== null ? (string) $r['accuracy_meters'] : '',
                fichador_csv_safe_text((string) ($r['notes'] ?? '')),
                (string) ($r['chain_prev_hash'] ?? ''),
                (string) ($r['chain_hash'] ?? ''),
            ];
        }
    } elseif ($dataset === 'summary') {
        $header = ['Empleado', 'Fecha', 'Planificado (min)', 'Trabajado observado (min)', 'Retraso (min)', 'Exceso sobre plan (min)', 'Nocturnas (min)', 'Fichaje incompleto', 'Estado turno', 'Calculado en'];
        $sql = '
            SELECT ds.work_date, ds.planned_minutes, ds.worked_minutes, ds.late_minutes, ds.extra_minutes, ds.night_minutes, ds.is_incomplete, ds.shift_status, ds.closed_at,
                   u.name AS user_name
            FROM time_clock_daily_summary ds
            LEFT JOIN users u ON u.id = ds.user_id
            WHERE ds.work_date >= :from_date AND ds.work_date <= :to_date
        ' . ($applyUserFilter ? ' AND ds.user_id = :user_id' : '') . '
            ORDER BY ds.work_date ASC, ds.user_id ASC
        ';
        $stmt = $pdo->prepare($sql);
        $params = [':from_date' => $from, ':to_date' => $to];
        if ($applyUserFilter) {
            $params[':user_id'] = $filterUserId;
        }
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $rows[] = [
                fichador_csv_safe_text((string) ($r['user_name'] ?? '')),
                (string) ($r['work_date'] ?? ''),
                (string) (int) ($r['planned_minutes'] ?? 0),
                (string) (int) ($r['worked_minutes'] ?? 0),
                (string) (int) ($r['late_minutes'] ?? 0),
                (string) (int) ($r['extra_minutes'] ?? 0),
                (string) (int) ($r['night_minutes'] ?? 0),
                (int) ($r['is_incomplete'] ?? 0) === 1 ? 'Sí' : 'No',
                fichador_csv_safe_text((string) ($r['shift_status'] ?? '')),
                (string) ($r['closed_at'] ?? ''),
            ];
        }
    } elseif ($dataset === 'monthly') {
        $header = ['Empleado', 'Mes', 'Observado (min)', 'Ordinarias (min)', 'Complementarias (min)', 'Revisado por', 'Revisado en', 'Recepción confirmada en', 'Estado'];
        $sql = 'SELECT m.*, s.legal_first_name, s.legal_surnames FROM time_clock_monthly_statement m JOIN time_clock_staff s ON s.user_id = m.user_id WHERE m.work_month >= :from_month AND m.work_month <= :to_month'
            . ($applyUserFilter ? ' AND m.user_id = :user_id' : '') . ' ORDER BY m.work_month, m.user_id';
        $stmt = $pdo->prepare($sql);
        $params = [':from_month' => substr($from, 0, 7), ':to_month' => substr($to, 0, 7)];
        if ($applyUserFilter) {
            $params[':user_id'] = $filterUserId;
        }
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $basis = fichador_month_basis($pdo, (int) $r['user_id'], (string) $r['work_month']);
            $current = $basis['source_hash'] === (string) $r['source_hash'] && $basis['incomplete'] === 0;
            $rows[] = [
                fichador_csv_safe_text(trim((string) $r['legal_first_name'] . ' ' . (string) $r['legal_surnames'])),
                (string) $r['work_month'], (string) $r['observed_minutes'], (string) $r['ordinary_minutes'],
                (string) $r['complementary_minutes'], (string) $r['reviewed_by'], (string) $r['reviewed_at'],
                (string) ($r['acknowledged_at'] ?? ''), $current ? 'Vigente' : 'REVISIÓN NECESARIA',
            ];
        }
    } elseif ($dataset === 'absences') {
        $header = ['Empleado', 'Tipo', 'Inicio', 'Fin', 'Estado', 'Observación'];
        $sql = '
            SELECT a.absence_type, a.start_date, a.start_time, a.end_date, a.end_time, a.status, a.notes,
                   COALESCE(CONCAT(s.legal_first_name, " ", s.legal_surnames), u.name) AS employee_name
            FROM time_clock_absences a
            LEFT JOIN time_clock_staff s ON s.user_id = a.user_id
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.start_date <= :to_date AND a.end_date >= :from_date
        ' . ($applyUserFilter ? ' AND a.user_id = :user_id' : '') . '
            ORDER BY a.start_date ASC, a.id ASC
        ';
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = str_replace('CONCAT(s.legal_first_name, " ", s.legal_surnames)', '(s.legal_first_name || " " || s.legal_surnames)', $sql);
        }
        $stmt = $pdo->prepare($sql);
        $params = [':from_date' => $from, ':to_date' => $to];
        if ($applyUserFilter) {
            $params[':user_id'] = $filterUserId;
        }
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $rows[] = [
                fichador_csv_safe_text((string) ($r['employee_name'] ?? '')),
                fichador_csv_safe_text((string) ($r['absence_type'] ?? '')),
                trim((string) ($r['start_date'] ?? '') . ' ' . (string) ($r['start_time'] ?? '')),
                trim((string) ($r['end_date'] ?? '') . ' ' . (string) ($r['end_time'] ?? '')),
                fichador_csv_safe_text((string) ($r['status'] ?? '')),
                fichador_csv_safe_text((string) ($r['notes'] ?? '')),
            ];
        }
    } else { // shifts
        $header = ['Empleado', 'Fecha', 'Horario', 'Inicio', 'Fin', 'Estado', 'Nota'];
        $sql = '
            SELECT sh.work_date, sh.planned_start, sh.planned_end, sh.status, sh.notes,
                   u.name AS user_name, sc.name AS schedule_name
            FROM time_clock_shifts sh
            LEFT JOIN users u ON u.id = sh.user_id
            LEFT JOIN time_clock_schedules sc ON sc.id = sh.schedule_id
            WHERE sh.work_date >= :from_date AND sh.work_date <= :to_date
        ' . ($applyUserFilter ? ' AND sh.user_id = :user_id' : '') . '
            ORDER BY sh.work_date ASC, sh.user_id ASC
        ';
        $stmt = $pdo->prepare($sql);
        $params = [':from_date' => $from, ':to_date' => $to];
        if ($applyUserFilter) {
            $params[':user_id'] = $filterUserId;
        }
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $rows[] = [
                fichador_csv_safe_text((string) ($r['user_name'] ?? '')),
                (string) ($r['work_date'] ?? ''),
                fichador_csv_safe_text((string) ($r['schedule_name'] ?? '')),
                (string) ($r['planned_start'] ?? ''),
                (string) ($r['planned_end'] ?? ''),
                fichador_csv_safe_text((string) ($r['status'] ?? '')),
                fichador_csv_safe_text((string) ($r['notes'] ?? '')),
            ];
        }
    }
} catch (PDOException $e) {
    error_log('fichador export_report error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar la exportación.'];
}

// Si el empleado exporta solo lo suyo, la primera columna (Empleado/Email) sobra
// en entries pero se mantiene para que el fichero sea autoexplicativo (normativa).
$scopeSuffix = $employeeId > 0 ? ('_empleado' . $employeeId) : ($scopeAll ? '_todos' : '_propio');
$filename = 'fichador_' . $dataset . $scopeSuffix . '_' . $from . '_' . $to . '.csv';
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel en español
fputcsv($out, $header, ';');
foreach ($rows as $row) {
    fputcsv($out, $row, ';');
}
fclose($out);
exit;
