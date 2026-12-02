<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/playoff_apply.php
// Sincronizador BD Playoff · paso 2: aplica una previsualización (import_id) en una transacción.
// Altas → alta/inscripción (source playoff). Cambios → actualiza el alumno y, si cambian días, hora o
// categoría, cierra sus franjas del horario curso desde hoy y lo devuelve al cribado (pendiente).
// Bajas (por periodo) → marca la inscripción del periodo como 'baja' y cierra sus franjas de ESE
// periodo desde hoy; solo pone is_active=0 si el alumno no tiene otra inscripción viva en un
// periodo no cerrado. Si la edad del fichero viene en años enteros y coincide con los años de la
// edad en meses de la BD, no se pisa age_months.
// Después ejecuta la autoasignación del cribado para los pendientes. No se aplica dos veces.

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;

/** @var PDO $pdo */
try {
    $importId = (int) ($_POST['import_id'] ?? 0);
    if ($importId <= 0) {
        return ['ok' => false, 'error' => 'Falta la previsualización que se quiere aplicar.'];
    }
    $st = $pdo->prepare('SELECT * FROM mod_swim_playoff_imports WHERE id = :id');
    $st->execute([':id' => $importId]);
    $import = $st->fetch(PDO::FETCH_ASSOC);
    if (!$import) {
        return ['ok' => false, 'error' => 'La previsualización no existe.'];
    }
    if ((string) $import['status'] !== 'previsualizado') {
        return ['ok' => false, 'error' => 'Esta sincronización ya se aplicó' . (!empty($import['applied_at']) ? ' el ' . date('d/m/Y H:i', (int) strtotime((string) $import['applied_at'])) : '') . '. Sube de nuevo el fichero para otra sincronización.'];
    }
    $period = swim_period($pdo, (int) $import['period_id']);
    if (!$period) {
        return ['ok' => false, 'error' => 'El periodo de la sincronización ya no existe.'];
    }
    $today = swim_today();
    $fromDate = max($today, (string) $period['starts_on']);

    $pdo->beginTransaction();
    // Reserva atómica: solo una petición puede pasar de previsualizado a aplicando.
    $claim = $pdo->prepare("UPDATE mod_swim_playoff_imports SET status = 'aplicando' WHERE id = :id AND status = 'previsualizado'");
    $claim->execute([':id' => $importId]);
    if ($claim->rowCount() !== 1) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'Esta sincronización ya se está aplicando o ya se aplicó.'];
    }

    $rowsSt = $pdo->prepare("SELECT * FROM mod_swim_playoff_import_rows WHERE import_id = :id AND row_kind IN ('alta','cambio','baja') ORDER BY id");
    $rowsSt->execute([':id' => $importId]);
    $rows = $rowsSt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Franjas vigentes (desde $fromDate) de un alumno en el horario curso del periodo.
    $slotsOf = $pdo->prepare('SELECT DISTINCT ss.slot_id FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE ss.student_id = :s AND cs.period_id = :p AND (ss.valid_until IS NULL OR ss.valid_until >= :d)');
    $dropAssign = $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s');
    $toPending = $pdo->prepare("UPDATE mod_swim_period_students SET status = 'pendiente', reject_reason = NULL, updated_at = :now WHERE period_id = :p AND student_id = :s");
    $toBaja = $pdo->prepare("UPDATE mod_swim_period_students SET status = 'baja', reject_reason = :r, updated_at = :now WHERE period_id = :p AND student_id = :s");
    $deactivate = $pdo->prepare('UPDATE mod_swim_students SET is_active = 0, updated_at = :now WHERE id = :id');
    $otherLive = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_period_students ps INNER JOIN mod_swim_periods p ON p.id = ps.period_id WHERE ps.student_id = :s AND ps.period_id <> :p AND ps.status <> 'baja' AND p.status <> 'cerrado' AND p.ends_on >= :d");
    $ageOf = $pdo->prepare('SELECT age_months, age_years FROM mod_swim_students WHERE id = :id');
    $findByRef = $pdo->prepare('SELECT id FROM mod_swim_students WHERE playoff_ref = :r LIMIT 1');
    $closeSlots = static function (int $studentId) use ($pdo, $period, $slotsOf, $fromDate): int {
        $slotsOf->execute([':s' => $studentId, ':p' => $period['id'], ':d' => $fromDate]);
        $ids = array_map('intval', $slotsOf->fetchAll(PDO::FETCH_COLUMN) ?: []);
        foreach ($ids as $slotId) {
            swim_remove_student($pdo, $period, $slotId, $studentId, $fromDate);
        }
        return count($ids);
    };

    $done = ['altas' => 0, 'cambios' => 0, 'rehorario' => 0, 'bajas' => 0, 'franjas_cerradas' => 0, 'omitidas' => 0, 'desactivados' => 0];
    foreach ($rows as $row) {
        $kind = (string) $row['row_kind'];
        $payload = swim_json_decode((string) ($row['payload_json'] ?? ''), []);
        if ($kind === 'alta' || $kind === 'cambio') {
            if (!is_array($payload) || trim((string) ($payload['first_name'] ?? '')) === '') {
                $done['omitidas']++;
                continue;
            }
            $mapped = [
                'ref' => trim((string) ($payload['ref'] ?? '')),
                'first_name' => trim((string) $payload['first_name']),
                'last_name' => trim((string) ($payload['last_name'] ?? '')),
                'age_years' => isset($payload['age_years']) && $payload['age_years'] !== null ? (int) $payload['age_years'] : null,
                'age_months' => isset($payload['age_months']) && $payload['age_months'] !== null ? (int) $payload['age_months'] : null,
                'category_text' => (string) ($payload['category_text'] ?? ''),
                'days' => array_values(array_intersect(array_map('strval', (array) ($payload['days'] ?? [])), array_keys(swim_days()))),
                'time_start' => swim_valid_time((string) ($payload['time_start'] ?? '')),
                'time_end' => swim_valid_time((string) ($payload['time_end'] ?? '')),
                'experience' => (string) ($payload['experience'] ?? 'iniciacion'),
                'special_need' => (string) ($payload['special_need'] ?? ''),
                'phone' => (string) ($payload['phone'] ?? ''),
                'email' => (string) ($payload['email'] ?? ''),
                'tutor' => (string) ($payload['tutor'] ?? ''),
                'extra' => is_array($payload['extra'] ?? null) ? $payload['extra'] : [],
            ];
            // Edad en años enteros: si intdiv(meses de la BD, 12) coincide, se conservan los meses de la BD.
            if (!empty($payload['age_whole_years']) && $mapped['age_years'] !== null) {
                $existing = (int) ($row['student_id'] ?? 0);
                if ($existing <= 0 && $mapped['ref'] !== '') {
                    $findByRef->execute([':r' => $mapped['ref']]);
                    $existing = (int) ($findByRef->fetchColumn() ?: 0);
                }
                if ($existing > 0) {
                    $ageOf->execute([':id' => $existing]);
                    $cur = $ageOf->fetch(PDO::FETCH_ASSOC) ?: [];
                    $curMonths = isset($cur['age_months']) && $cur['age_months'] !== null ? (int) $cur['age_months'] : null;
                    if ($curMonths !== null && intdiv($curMonths, 12) === $mapped['age_years']) {
                        $mapped['age_months'] = $curMonths; // se reescribe el mismo valor (y la categoría se calcula con él)
                    }
                }
            }
            $res = swim_upsert_student_from_row($pdo, $period, $mapped, 'playoff');
            $sid = (int) $res['student_id'];
            if ($kind === 'alta') {
                $done['altas']++;
                continue;
            }
            $done['cambios']++;
            $diff = swim_json_decode((string) ($row['diff_json'] ?? ''), []);
            if (is_array($diff) && (isset($diff['dias']) || isset($diff['hora']) || isset($diff['categoria']))) {
                $done['franjas_cerradas'] += $closeSlots($sid);
                $dropAssign->execute([':p' => $period['id'], ':s' => $sid]);
                $toPending->execute([':now' => swim_now(), ':p' => $period['id'], ':s' => $sid]);
                $done['rehorario']++;
            }
            continue;
        }
        // baja
        $sid = (int) ($row['student_id'] ?? 0);
        if ($sid <= 0) {
            $done['omitidas']++;
            continue;
        }
        $done['franjas_cerradas'] += $closeSlots($sid);
        $dropAssign->execute([':p' => $period['id'], ':s' => $sid]);
        $toBaja->execute([':r' => 'Baja en la DB (' . date('d/m/Y') . ')', ':now' => swim_now(), ':p' => $period['id'], ':s' => $sid]);
        $pdo->prepare('DELETE FROM mod_swim_daily_marks WHERE student_id = :s AND is_extra = 1 AND mark_date >= :d')->execute([':s' => $sid, ':d' => swim_today()]);
        $pdo->prepare("UPDATE mod_swim_support_students SET status = 'pendiente', assigned_date = NULL, assigned_slot_id = NULL WHERE student_id = :s AND status = 'asignado' AND assigned_date >= :d")->execute([':s' => $sid, ':d' => swim_today()]);
        $otherLive->execute([':s' => $sid, ':p' => $period['id'], ':d' => $today]);
        if ((int) $otherLive->fetchColumn() === 0) {
            $deactivate->execute([':now' => swim_now(), ':id' => $sid]);
            $done['desactivados']++;
        }
        $done['bajas']++;
    }

    $auto = swim_cribado_autoassign($pdo, $period);

    $pdo->prepare("UPDATE mod_swim_playoff_imports SET status = 'aplicado', applied_at = :now WHERE id = :id")->execute([':now' => swim_now(), ':id' => $importId]);
    $pdo->commit();

    $pendSt = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_period_students WHERE period_id = :p AND status IN ('pendiente','excedente')");
    $pendSt->execute([':p' => $period['id']]);
    $stillPending = (int) $pendSt->fetchColumn();

    return swim_logged($pdo, 'playoff_sync', [
        'ok' => true,
        'message' => 'Sincronización aplicada: +' . $done['altas'] . ' altas, −' . $done['bajas'] . ' bajas y ' . $done['cambios'] . ' cambios. Cribado: ' . $auto['assigned'] . ' días asignados. Revisa y confirma en el Cribado.',
        'import_id' => $importId,
        'period_id' => $period['id'],
        'applied' => $done,
        'cribado' => $auto,
        'pending' => $stillPending,
        'cribado_url' => swim_view_url('natacion_cribado', ['period_id' => $period['id']]),
        'diario_url' => swim_view_url('natacion_horario_diario', ['date' => $today]),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion playoff_apply: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo aplicar la sincronización con la DB.'];
}
