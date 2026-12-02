<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/playoff_preview.php
// Sincronizador BD Playoff · paso 1: lee el fichero exportado por Playoff (xlsx, csv, json o xml),
// lo compara con la BD por playoff_ref (o nombre + apellidos) y guarda una previsualización
// (mod_swim_playoff_imports + rows) con altas, cambios, iguales, bajas (modo completo) y errores.

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
try {
    $period = swim_period($pdo, (int) ($_POST['period_id'] ?? 0));
    if (!$period) {
        return ['ok' => false, 'error' => 'Elige el periodo destino (curso o intensivo).'];
    }
    $mode = in_array((string) ($_POST['mode'] ?? ''), ['completo', '1', 'true', 'on'], true) || (string) ($_POST['full'] ?? '') === '1' ? 'completo' : 'parcial';

    $upload = swim_uploaded_file('file');
    if ($upload['error'] !== null) {
        return ['ok' => false, 'error' => $upload['error']];
    }
    $parsed = swim_parse_file((string) $upload['path'], (string) $upload['name']);
    if ($parsed['error'] !== null) {
        return ['ok' => false, 'error' => $parsed['error']];
    }
    if ($parsed['rows'] === []) {
        return ['ok' => false, 'error' => 'El fichero no tiene filas de alumnos (revisa que la primera fila sea la cabecera).'];
    }
    if (count($parsed['rows']) > 5000) {
        return ['ok' => false, 'error' => 'El fichero tiene más de 5.000 filas: divídelo en varios.'];
    }

    $categories = swim_categories($pdo, $period['id']);
    $lower = static fn(string $v): string => mb_strtolower(trim($v), 'UTF-8');

    // Índices de alumnos existentes (toda la BD) por ref y por nombre completo.
    $byRef = [];
    $byName = [];
    $students = [];
    foreach ($pdo->query('SELECT id, first_name, last_name, category, age_years, age_months, playoff_ref, is_active FROM mod_swim_students')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $id = (int) $row['id'];
        $students[$id] = $row;
        $ref = trim((string) ($row['playoff_ref'] ?? ''));
        if ($ref !== '' && !isset($byRef[$ref])) {
            $byRef[$ref] = $id;
        }
        $key = $lower((string) $row['first_name']) . '|' . $lower((string) $row['last_name']);
        if (!isset($byName[$key])) {
            $byName[$key] = $id;
        }
    }
    // Inscripciones del periodo destino.
    $enrolled = [];
    $st = $pdo->prepare('SELECT student_id, requested_days, requested_time_start, requested_time_end, status FROM mod_swim_period_students WHERE period_id = :p');
    $st->execute([':p' => $period['id']]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $enrolled[(int) $row['student_id']] = $row;
    }

    // Avisos por fila: días no lectivos del periodo (días de la semana sin clase y festivos o
    // cierres que caen en los días pedidos) y categorías deshabilitadas en el periodo.
    $dayNames = swim_days();
    $closedByDay = [];
    foreach (swim_period_closed_dates($period) as $cd => $reason) {
        $letter = swim_day_letter_for_date($cd);
        if ($letter !== null && $cd >= swim_today()) {
            $closedByDay[$letter][] = date('d/m', (int) strtotime($cd)) . ($reason !== '' ? ' ' . $reason : '');
        }
    }
    $rowWarnings = static function (array $mapped, string $category) use ($period, $categories, $dayNames, $closedByDay): array {
        $w = [];
        $out = array_values(array_diff($mapped['days'], $period['weekdays_list']));
        if ($out !== []) {
            $w[] = '⚠ Día no lectivo en ' . $period['name'] . ': ' . implode(', ', array_map(static fn($d) => $dayNames[$d] ?? $d, $out));
        }
        $closed = [];
        foreach ($mapped['days'] as $d) {
            foreach ($closedByDay[$d] ?? [] as $label) {
                $closed[] = $label;
            }
        }
        if ($closed !== []) {
            sort($closed);
            $w[] = 'ⓘ Días no lectivos en sus días: ' . implode(', ', array_slice($closed, 0, 4)) . (count($closed) > 4 ? ' y ' . (count($closed) - 4) . ' más' : '');
        }
        if (isset($categories[$category]) && empty($categories[$category]['enabled'])) {
            $w[] = '⚠ Categoría ' . $categories[$category]['label'] . ' deshabilitada en ' . $period['name'] . ': quedará como excedente del cribado';
        }
        return $w;
    };
    $withWarnings = static fn(string $msg, array $w): string => $w !== [] ? $msg . ' · ' . implode(' · ', $w) : $msg;

    $rowsOut = [];
    $counts = ['alta' => 0, 'cambio' => 0, 'igual' => 0, 'baja' => 0, 'error' => 0];
    $seen = [];
    $line = 1;
    foreach ($parsed['rows'] as $raw) {
        $line++;
        $mapped = swim_map_student_row($raw);
        $name = trim($mapped['first_name'] . ' ' . $mapped['last_name']);
        if ($mapped['first_name'] === '') {
            $counts['error']++;
            $rowsOut[] = ['kind' => 'error', 'ref' => $mapped['ref'], 'student_id' => null, 'name' => $name !== '' ? $name : ('Fila ' . $line), 'payload' => $mapped, 'diff' => null, 'message' => 'Fila ' . $line . ': sin nombre del alumno.'];
            continue;
        }
        $studentId = 0;
        $nameKey = $lower($mapped['first_name']) . '|' . $lower($mapped['last_name']);
        if ($mapped['ref'] !== '' && isset($byRef[$mapped['ref']])) {
            $studentId = $byRef[$mapped['ref']];
        } elseif (isset($byName[$nameKey])) {
            $studentId = $byName[$nameKey];
        }
        $dupKey = $studentId > 0 ? 'id' . $studentId : ('n' . $lower($name) . '|' . $mapped['ref']);
        if (isset($seen[$dupKey])) {
            $counts['error']++;
            $rowsOut[] = ['kind' => 'error', 'ref' => $mapped['ref'], 'student_id' => $studentId ?: null, 'name' => $name, 'payload' => $mapped, 'diff' => null, 'message' => 'Fila ' . $line . ': alumno repetido en el fichero (ya viene en la fila ' . $seen[$dupKey] . ').'];
            continue;
        }
        $seen[$dupKey] = $line;
        $newCategory = swim_category_from_text($categories, $mapped['category_text'], $mapped['age_months']) ?? 'nino';
        $newDays = implode('', array_values(array_intersect($mapped['days'], array_keys(swim_days()))));
        // Edad en años enteros en el fichero (p. ej. «8»): se compara por años y no se pisan los meses de la BD.
        $wholeYears = $mapped['age_years'] !== null && $mapped['age_months'] !== null && (int) $mapped['age_months'] === (int) $mapped['age_years'] * 12;
        $mapped['age_whole_years'] = $wholeYears;

        // Fila con Estado = Baja en Playoff: cuenta como baja aunque el modo no sea «listado completo».
        if (!empty($mapped['is_baja'])) {
            $live = $studentId > 0 && isset($enrolled[$studentId]) && (string) $enrolled[$studentId]['status'] !== 'baja';
            if ($live) {
                $counts['baja']++;
                $rowsOut[] = ['kind' => 'baja', 'ref' => $mapped['ref'], 'student_id' => $studentId, 'name' => $name, 'payload' => $mapped, 'diff' => null,
                    'message' => 'Estado en la DB: ' . ($mapped['estado'] !== '' ? $mapped['estado'] : 'Baja') . ' · baja en ' . $period['name']];
            } else {
                $counts['igual']++;
                $rowsOut[] = ['kind' => 'igual', 'ref' => $mapped['ref'], 'student_id' => $studentId ?: null, 'name' => $name, 'payload' => $mapped, 'diff' => null,
                    'message' => 'Estado en la DB: baja · no tiene inscripción viva en ' . $period['name'] . ' (se ignora)'];
            }
            continue;
        }
        $warn = $rowWarnings($mapped, $newCategory);

        if ($studentId === 0 || !isset($enrolled[$studentId]) || (string) $enrolled[$studentId]['status'] === 'baja' || (int) $students[$studentId]['is_active'] !== 1) {
            $counts['alta']++;
            $why = $studentId === 0 ? 'Alumno nuevo' : ((int) $students[$studentId]['is_active'] !== 1 ? 'Alumno dado de baja: se reactiva' : 'No inscrito en ' . $period['name']);
            $rowsOut[] = ['kind' => 'alta', 'ref' => $mapped['ref'], 'student_id' => $studentId ?: null, 'name' => $name, 'payload' => $mapped, 'diff' => null,
                'message' => $withWarnings($why . ' · ' . swim_category_label($categories, $newCategory) . ($newDays !== '' ? ' · ' . $newDays : '') . ($mapped['time_start'] ? ' · ' . $mapped['time_start'] : ''), $warn), 'warnings' => $warn];
            continue;
        }

        $cur = $students[$studentId];
        $enr = $enrolled[$studentId];
        $diff = [];
        if ((string) $cur['category'] !== $newCategory) {
            $diff['categoria'] = ['antes' => swim_category_label($categories, (string) $cur['category']), 'despues' => swim_category_label($categories, $newCategory)];
        }
        $oldDays = implode('', swim_parse_days((string) $enr['requested_days']));
        if ($oldDays !== $newDays) {
            $diff['dias'] = ['antes' => $oldDays !== '' ? $oldDays : '—', 'despues' => $newDays !== '' ? $newDays : '—'];
        }
        $oldTime = swim_valid_time((string) ($enr['requested_time_start'] ?? '')) ?? '';
        $newTime = (string) ($mapped['time_start'] ?? '');
        if ($oldTime !== $newTime) {
            $diff['hora'] = ['antes' => $oldTime !== '' ? $oldTime : '—', 'despues' => $newTime !== '' ? $newTime : '—'];
        }
        if ($mapped['age_years'] !== null) {
            $oldMonths = $cur['age_months'] !== null ? (int) $cur['age_months'] : ($cur['age_years'] !== null ? (int) $cur['age_years'] * 12 : null);
            $oldYears = $oldMonths !== null ? intdiv($oldMonths, 12) : null;
            if ($wholeYears) {
                // «8» en el fichero y 101 meses en la BD son la misma edad: intdiv(101, 12) = 8.
                $ageChanged = $oldYears !== (int) $mapped['age_years'];
            } else {
                $ageChanged = $mapped['age_months'] !== null && $mapped['age_months'] < 36
                    ? $oldMonths !== (int) $mapped['age_months']
                    : $oldYears !== (int) $mapped['age_years'];
            }
            if ($ageChanged) {
                $fmt = static fn(?int $m, ?int $y): string => $m !== null && $m > 0 && $m < 36 ? $m . ' meses' : ($y !== null ? $y . ' años' : '—');
                $diff['edad'] = ['antes' => $fmt($oldMonths, $oldYears), 'despues' => $fmt($mapped['age_months'], $mapped['age_years'])];
            }
        }
        if ($diff === []) {
            $counts['igual']++;
            $rowsOut[] = ['kind' => 'igual', 'ref' => $mapped['ref'], 'student_id' => $studentId, 'name' => $name, 'payload' => $mapped, 'diff' => null, 'message' => $withWarnings('Sin cambios', $warn), 'warnings' => $warn];
            continue;
        }
        $counts['cambio']++;
        $labels = ['categoria' => 'Categoría', 'dias' => 'Días', 'hora' => 'Hora', 'edad' => 'Edad'];
        $parts = [];
        foreach ($diff as $field => $d) {
            $parts[] = $labels[$field] . ': ' . $d['antes'] . ' ➔ ' . $d['despues'];
        }
        $rowsOut[] = ['kind' => 'cambio', 'ref' => $mapped['ref'], 'student_id' => $studentId, 'name' => $name, 'payload' => $mapped, 'diff' => $diff, 'message' => $withWarnings(implode(' · ', $parts), $warn), 'warnings' => $warn];
    }

    if ($mode === 'completo') {
        $matched = [];
        foreach ($rowsOut as $r) {
            if ($r['student_id']) {
                $matched[(int) $r['student_id']] = true;
            }
        }
        foreach ($enrolled as $sid => $enr) {
            if (isset($matched[$sid]) || (string) $enr['status'] === 'baja' || !isset($students[$sid])) {
                continue;
            }
            $ref = trim((string) ($students[$sid]['playoff_ref'] ?? ''));
            if ($ref === '' || (int) $students[$sid]['is_active'] !== 1) {
                continue;
            }
            $counts['baja']++;
            $rowsOut[] = ['kind' => 'baja', 'ref' => $ref, 'student_id' => $sid, 'name' => trim($students[$sid]['first_name'] . ' ' . $students[$sid]['last_name']), 'payload' => null, 'diff' => null, 'message' => 'No viene en el fichero de la DB: baja en ' . $period['name']];
        }
    }

    $pdo->beginTransaction();
    $pdo->prepare("UPDATE mod_swim_playoff_imports SET status = 'descartado' WHERE status = 'previsualizado' AND period_id = :p")->execute([':p' => $period['id']]);
    $ins = $pdo->prepare('INSERT INTO mod_swim_playoff_imports (period_id, file_name, total_rows, altas, bajas, cambios, iguales, errores, mode, status, created_by_user_id, created_at) VALUES (:p, :f, :t, :a, :b, :c, :i, :e, :m, :s, :u, :now)');
    $ins->execute([
        ':p' => $period['id'], ':f' => mb_substr((string) $upload['name'], 0, 200), ':t' => count($parsed['rows']),
        ':a' => $counts['alta'], ':b' => $counts['baja'], ':c' => $counts['cambio'], ':i' => $counts['igual'], ':e' => $counts['error'],
        ':m' => $mode, ':s' => 'previsualizado', ':u' => swim_user_id() ?: null, ':now' => swim_now(),
    ]);
    $importId = (int) $pdo->lastInsertId();
    $insRow = $pdo->prepare('INSERT INTO mod_swim_playoff_import_rows (import_id, row_kind, playoff_ref, student_id, payload_json, diff_json, message) VALUES (:imp, :k, :r, :s, :pl, :d, :msg)');
    foreach ($rowsOut as $r) {
        $insRow->execute([
            ':imp' => $importId, ':k' => $r['kind'], ':r' => $r['ref'] !== '' ? mb_substr((string) $r['ref'], 0, 120) : null, ':s' => $r['student_id'] ?: null,
            ':pl' => $r['payload'] !== null ? swim_json($r['payload'] + ['display_name' => $r['name']]) : swim_json(['display_name' => $r['name']]),
            ':d' => $r['diff'] !== null ? swim_json($r['diff']) : null, ':msg' => mb_substr((string) $r['message'], 0, 500),
        ]);
    }
    $pdo->commit();

    // Detalle para la lista desplegable (sin las filas iguales, que se resumen en el recuento).
    $order = ['alta' => 0, 'baja' => 1, 'cambio' => 2, 'error' => 3, 'igual' => 4];
    usort($rowsOut, static fn($a, $b) => $order[$a['kind']] <=> $order[$b['kind']]);
    $detail = [];
    foreach ($rowsOut as $r) {
        if ($r['kind'] === 'igual' || count($detail) >= 400) {
            continue;
        }
        $detail[] = ['kind' => $r['kind'], 'name' => $r['name'], 'ref' => $r['ref'], 'message' => $r['message'], 'diff' => $r['diff'], 'warnings' => $r['warnings'] ?? []];
    }
    $pending = $counts['alta'] + $counts['baja'] + $counts['cambio'];
    $nWarn = count(array_filter($rowsOut, static fn($r) => $r['kind'] !== 'igual' && !empty($r['warnings'])));
    return [
        'ok' => true,
        'message' => $pending > 0
            ? 'Previsualización lista: +' . $counts['alta'] . ' altas, −' . $counts['baja'] . ' bajas y ' . $counts['cambio'] . ' cambios pendientes de cribado.'
            : 'Previsualización lista: no hay cambios respecto a la base de datos.',
        'import_id' => $importId,
        'period_id' => $period['id'],
        'period_name' => (string) $period['name'],
        'mode' => $mode,
        'file_name' => (string) $upload['name'],
        'total_rows' => count($parsed['rows']),
        'counts' => $counts,
        'warnings' => $nWarn,
        'rows' => $detail,
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion playoff_preview: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo analizar el fichero de la DB.'];
}
