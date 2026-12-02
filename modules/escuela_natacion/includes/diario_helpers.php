<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/diario_helpers.php
// Lógica compartida del Horario de uso diario y de las Clases de apoyo:
// reasignación de huecos (apoyo, cambio puntual, recuperación), retirada de extras
// y estado de las propuestas de apoyo. Prefijo swimd_. Sin salida.

declare(strict_types=1);

require_once __DIR__ . '/playoff.php';

if (!function_exists('swimd_extra_kinds')) {
    /** @return array<string,string> */
    function swimd_extra_kinds(): array
    {
        return ['apoyo' => 'Apoyo', 'cambio_puntual' => 'Cambio puntual', 'recuperacion' => 'Recuperación'];
    }
}

if (!function_exists('swimd_proposal_statuses')) {
    /** @return array<string,string> */
    function swimd_proposal_statuses(): array
    {
        return ['pendiente' => 'Pendiente', 'en_revision' => 'En revisión', 'aprobada' => 'Aprobada', 'asignada' => 'Asignada', 'realizada' => 'Realizada', 'cancelada' => 'Cancelada'];
    }
}

if (!function_exists('swimd_err')) {
    function swimd_err(string $message): array
    {
        return ['ok' => false, 'error' => $message];
    }
}

if (!function_exists('swimd_fmt_date')) {
    /** "vie 25/09" */
    function swimd_fmt_date(string $date): string
    {
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }
        $names = [1 => 'lun', 2 => 'mar', 3 => 'mié', 4 => 'jue', 5 => 'vie', 6 => 'sáb', 7 => 'dom'];
        return $names[(int) date('N', $ts)] . ' ' . date('d/m', $ts);
    }
}

if (!function_exists('swimd_find_slot')) {
    /**
     * Busca una franja en la proyección de un día.
     * @return array{col:array<string,mixed>,slot:array<string,mixed>}|null
     */
    function swimd_find_slot(array $projection, int $slotId): ?array
    {
        foreach ($projection['teachers'] as $col) {
            foreach ($col['slots'] as $slot) {
                if ((int) $slot['id'] === $slotId) {
                    return ['col' => $col, 'slot' => $slot];
                }
            }
        }
        return null;
    }
}

if (!function_exists('swimd_non_lective_reason')) {
    /** Motivo legible por el que una fecha no tiene horario (null si es lectiva). */
    function swimd_non_lective_reason(array $projection): ?string
    {
        $period = $projection['period'];
        if (!$period) {
            return 'no pertenece a ningún periodo activo (curso o intensivo).';
        }
        if ($projection['day'] === null) {
            return 'es domingo.';
        }
        if (!in_array($projection['day'], $period['weekdays_list'], true)) {
            return 'no es día de clase en «' . $period['name'] . '» (' . implode(', ', array_map(static fn($d) => swim_days()[$d] ?? $d, $period['weekdays_list'])) . ').';
        }
        if (isset($projection['closed'])) {
            return 'es día no lectivo: ' . $projection['closed'] . '.';
        }
        return null;
    }
}

if (!function_exists('swimd_refresh_proposal')) {
    /** Ajusta el estado de la propuesta aprobada: todos asignados ⇒ 'asignada'; si vuelve a haber pendientes ⇒ 'aprobada'. */
    function swimd_refresh_proposal(PDO $pdo, int $proposalId): void
    {
        $st = $pdo->prepare('SELECT status FROM mod_swim_support_proposals WHERE id = :id');
        $st->execute([':id' => $proposalId]);
        $status = $st->fetchColumn();
        if ($status === false) {
            return;
        }
        $c = $pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'pendiente' THEN 1 ELSE 0 END) AS pend, SUM(CASE WHEN status = 'realizado' THEN 1 ELSE 0 END) AS done FROM mod_swim_support_students WHERE proposal_id = :id");
        $c->execute([':id' => $proposalId]);
        $row = $c->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'pend' => 0, 'done' => 0];
        $total = (int) $row['total'];
        $pending = (int) ($row['pend'] ?? 0);
        $done = (int) ($row['done'] ?? 0);
        $new = (string) $status;
        if ($total > 0 && $done === $total && in_array($status, ['aprobada', 'asignada'], true)) {
            $new = 'realizada'; // todas las clases de apoyo impartidas
        } elseif ($total > 0 && $pending === 0 && $status === 'aprobada') {
            $new = 'asignada';
        } elseif ($pending > 0 && in_array($status, ['asignada', 'realizada'], true)) {
            $new = 'aprobada';
        } elseif ($pending === 0 && $done < $total && $status === 'realizada') {
            $new = 'asignada';
        }
        if ($new !== $status) {
            $pdo->prepare('UPDATE mod_swim_support_proposals SET status = :st, updated_at = :now WHERE id = :id')->execute([':st' => $new, ':now' => swim_now(), ':id' => $proposalId]);
        }
    }
}

if (!function_exists('swimd_overlaps')) {
    function swimd_overlaps(array $a, array $b): bool
    {
        return swim_minutes((string) $a['start_time']) < swim_minutes((string) $b['end_time'])
            && swim_minutes((string) $b['start_time']) < swim_minutes((string) $a['end_time']);
    }
}

if (!function_exists('swimd_reassign')) {
    /**
     * Ocupa una plaza libre de una franja en una fecha con un alumno extra.
     * Valida fecha lectiva, profesor presente, plaza libre, categoría, especialidad, duplicados y solapes.
     * En un cambio puntual marca su franja habitual como 'cambio'. Con propuesta, marca al alumno 'asignado'.
     * @return array{ok:bool,message?:string,error?:string}
     */
    function swimd_reassign(PDO $pdo, string $date, int $slotId, int $studentId, string $kind, ?int $proposalId = null, ?int $originSlotId = null, string $notes = ''): array
    {
        $kinds = swimd_extra_kinds();
        if (!isset($kinds[$kind])) {
            return swimd_err('Tipo de reasignación no válido (apoyo, cambio puntual o recuperación).');
        }
        if ($slotId <= 0 || $studentId <= 0) {
            return swimd_err('Faltan la franja o el alumno.');
        }
        if ($proposalId !== null && $proposalId > 0) {
            // Solo las propuestas aprobadas (o ya en asignación) reparten huecos.
            $pst = $pdo->prepare('SELECT code, status FROM mod_swim_support_proposals WHERE id = :id');
            $pst->execute([':id' => $proposalId]);
            $prow = $pst->fetch(PDO::FETCH_ASSOC);
            if ($prow && in_array((string) $prow['status'], ['pendiente', 'en_revision'], true)) {
                return swimd_err('Aprueba la propuesta antes de asignar huecos (' . $prow['code'] . ' está ' . mb_strtolower(swimd_proposal_statuses()[$prow['status']], 'UTF-8') . ').');
            }
        }
        $projection = swim_day_projection($pdo, $date);
        if (($why = swimd_non_lective_reason($projection)) !== null) {
            return swimd_err('El ' . swimd_fmt_date($date) . ' ' . $why);
        }
        $found = swimd_find_slot($projection, $slotId);
        if (!$found) {
            return swimd_err('La franja no pertenece al horario de ese día.');
        }
        $col = $found['col'];
        $slot = $found['slot'];
        $teacher = $col['teacher'];
        if ($col['absent']) {
            return swimd_err($teacher['name'] . ' está ausente ese día: su franja no admite reasignaciones.');
        }
        $student = swim_students_brief($pdo, [$studentId])[$studentId] ?? null;
        if (!$student) {
            return swimd_err('El alumno no existe.');
        }
        if (!$student['is_active']) {
            return swimd_err($student['name'] . ' está dado de baja.');
        }
        foreach ($slot['regular'] as $r) {
            if ((int) $r['student_id'] === $studentId) {
                return swimd_err($student['name'] . ' ya tiene plaza habitual en esa franja.');
            }
        }
        foreach ($slot['extras'] as $x) {
            if ((int) $x['student_id'] === $studentId) {
                return swimd_err($student['name'] . ' ya ocupa una plaza en esa franja ese día.');
            }
        }
        // Una franja vacía (sin clase ese día) también admite reubicar o dar apoyo, como en el «Horario del Día» de Vercel.
        $emptySlot = $slot['regular'] === [] && $slot['extras'] === [] && empty($slot['outside_week_hours']);
        if ((int) $slot['free'] <= 0 && !$emptySlot) {
            return swimd_err('No quedan plazas libres en esa franja (' . $slot['start_time'] . '-' . $slot['end_time'] . ').');
        }
        $categories = swim_categories($pdo, (int) $projection['period']['id']);
        $cat = (string) $student['category'];
        $slotCat = (string) ($slot['category_code'] ?? '');
        if ($slotCat !== '' && $slotCat !== $cat) {
            return swimd_err('La franja es de ' . swim_category_label($categories, $slotCat) . ' y ' . $student['name'] . ' es de ' . swim_category_label($categories, $cat) . ': no se mezclan categorías.');
        }
        if ($teacher['specialties'] !== [] && !in_array($cat, $teacher['specialties'], true)) {
            return swimd_err($teacher['name'] . ' no da clases de ' . swim_category_label($categories, $cat) . '.');
        }

        // Franja de origen (cambio puntual): la habitual del alumno ese día.
        $origin = null;
        if ($kind === 'cambio_puntual') {
            foreach ($projection['teachers'] as $c) {
                foreach ($c['slots'] as $s) {
                    foreach ($s['regular'] as $r) {
                        if ((int) $r['student_id'] === $studentId && ($originSlotId === null || $originSlotId <= 0 || (int) $s['id'] === $originSlotId)) {
                            $origin = ['slot' => $s, 'teacher' => $c['teacher'], 'status' => (string) $r['status']];
                            break 3;
                        }
                    }
                }
            }
            if (!$origin) {
                return swimd_err($originSlotId ? 'La franja de origen no es la habitual del alumno ese día.' : $student['name'] . ' no tiene clase habitual ese día: usa Apoyo o Recuperación.');
            }
            if ((int) $origin['slot']['id'] === $slotId) {
                return swimd_err('El destino es la misma franja habitual del alumno.');
            }
            if ($origin['status'] === 'cambio') {
                return swimd_err($student['name'] . ' ya tiene un cambio puntual ese día.');
            }
            if (in_array($origin['status'], ['presente', 'retraso'], true)) {
                return swimd_err($student['name'] . ' ya consta como presente en su clase habitual ese día.');
            }
        } elseif ($originSlotId !== null && $originSlotId > 0) {
            $chk = $pdo->prepare('SELECT id FROM mod_swim_course_slots WHERE id = :id');
            $chk->execute([':id' => $originSlotId]);
            if (!$chk->fetchColumn()) {
                return swimd_err('La franja de origen no existe.');
            }
        }

        // Solapes con otras clases del alumno ese día.
        foreach ($projection['teachers'] as $c) {
            foreach ($c['slots'] as $s) {
                if ((int) $s['id'] === $slotId || ($origin && (int) $s['id'] === (int) $origin['slot']['id']) || !swimd_overlaps($s, $slot)) {
                    continue;
                }
                $busy = false;
                foreach ($s['regular'] as $r) {
                    if ((int) $r['student_id'] === $studentId && !in_array($r['status'], swim_freeing_statuses(), true)) {
                        $busy = true;
                    }
                }
                foreach ($s['extras'] as $x) {
                    if ((int) $x['student_id'] === $studentId) {
                        $busy = true;
                    }
                }
                if ($busy) {
                    return swimd_err('Coincide con otra clase de ' . $student['name'] . ' ese día (' . $c['teacher']['name'] . ' · ' . $s['start_time'] . '-' . $s['end_time'] . ').');
                }
            }
        }

        // Propuesta de apoyo.
        $proposal = null;
        if ($proposalId !== null && $proposalId > 0) {
            $p = $pdo->prepare('SELECT id, code, status, category_code FROM mod_swim_support_proposals WHERE id = :id');
            $p->execute([':id' => $proposalId]);
            $proposal = $p->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$proposal) {
                return swimd_err('La propuesta de apoyo no existe.');
            }
            if (in_array($proposal['status'], ['cancelada', 'realizada'], true)) {
                return swimd_err('La propuesta ' . $proposal['code'] . ' está ' . strtolower(swimd_proposal_statuses()[$proposal['status']]) . '.');
            }
            if (!in_array($proposal['status'], ['aprobada', 'asignada'], true)) {
                return swimd_err('Aprueba la propuesta antes de asignar huecos (' . $proposal['code'] . ' está ' . mb_strtolower(swimd_proposal_statuses()[$proposal['status']] ?? (string) $proposal['status'], 'UTF-8') . ').');
            }
            $ps = $pdo->prepare('SELECT status FROM mod_swim_support_students WHERE proposal_id = :p AND student_id = :s');
            $ps->execute([':p' => $proposalId, ':s' => $studentId]);
            $psStatus = $ps->fetchColumn();
            if ($psStatus === false) {
                return swimd_err($student['name'] . ' no está en la propuesta ' . $proposal['code'] . '.');
            }
            if ($psStatus !== 'pendiente') {
                return swimd_err($student['name'] . ' ya tiene asignada su clase de apoyo de ' . $proposal['code'] . '. Deshazla antes de reasignar.');
            }
        }

        $past = $date < swim_today();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            swim_mark_set($pdo, $date, $slotId, $studentId, $past ? 'presente' : 'reservado', [
                'is_extra' => 1,
                'extra_kind' => $kind,
                'proposal_id' => $proposal ? (int) $proposal['id'] : null,
                'origin_slot_id' => $origin ? (int) $origin['slot']['id'] : (($originSlotId ?? 0) > 0 ? $originSlotId : null),
                'notes' => $notes !== '' ? $notes : null,
            ]);
            if ($origin) {
                swim_mark_set($pdo, $date, (int) $origin['slot']['id'], $studentId, 'cambio', ['notes' => 'Cambio puntual a ' . $teacher['name'] . ' ' . $slot['start_time']]);
            }
            if ($proposal) {
                $pdo->prepare('UPDATE mod_swim_support_students SET status = :st, assigned_date = :d, assigned_slot_id = :s WHERE proposal_id = :p AND student_id = :stu')
                    ->execute([':st' => $past ? 'realizado' : 'asignado', ':d' => $date, ':s' => $slotId, ':p' => (int) $proposal['id'], ':stu' => $studentId]);
                swimd_refresh_proposal($pdo, (int) $proposal['id']);
            }
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'message' => $student['name'] . ' → ' . $teacher['name'] . ' · ' . $slot['start_time'] . '-' . $slot['end_time'] . ' (' . $kinds[$kind] . ', ' . swimd_fmt_date($date) . ').'];
    }
}

if (!function_exists('swimd_remove_extra')) {
    /**
     * Borra la marca extra de un alumno en una franja y fecha. Si era un cambio puntual borra también la
     * marca 'cambio' de su franja habitual; si venía de una propuesta, devuelve al alumno a 'pendiente'.
     */
    function swimd_remove_extra(PDO $pdo, string $date, int $slotId, int $studentId): array
    {
        $st = $pdo->prepare('SELECT * FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id = :s AND student_id = :st');
        $st->execute([':d' => $date, ':s' => $slotId, ':st' => $studentId]);
        $mark = $st->fetch(PDO::FETCH_ASSOC);
        if (!$mark || (int) $mark['is_extra'] !== 1) {
            return swimd_err('No hay ninguna reasignación de ese alumno en esa franja ese día.');
        }
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            swim_mark_delete($pdo, $date, $slotId, $studentId);
            if ((string) $mark['extra_kind'] === 'cambio_puntual') {
                if ($mark['origin_slot_id'] !== null) {
                    $pdo->prepare("DELETE FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id = :s AND student_id = :st AND status = 'cambio'")
                        ->execute([':d' => $date, ':s' => (int) $mark['origin_slot_id'], ':st' => $studentId]);
                } else {
                    $pdo->prepare("DELETE FROM mod_swim_daily_marks WHERE mark_date = :d AND student_id = :st AND status = 'cambio' AND is_extra = 0")
                        ->execute([':d' => $date, ':st' => $studentId]);
                }
            }
            if ($mark['proposal_id'] !== null) {
                $pid = (int) $mark['proposal_id'];
                $pdo->prepare("UPDATE mod_swim_support_students SET status = 'pendiente', assigned_date = NULL, assigned_slot_id = NULL WHERE proposal_id = :p AND student_id = :st AND assigned_date = :d AND assigned_slot_id = :s")
                    ->execute([':p' => $pid, ':st' => $studentId, ':d' => $date, ':s' => $slotId]);
                swimd_refresh_proposal($pdo, $pid);
            }
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'message' => (string) $mark['extra_kind'] === 'cambio_puntual' ? 'Cambio puntual deshecho: el alumno vuelve a su franja habitual.' : 'Reasignación retirada: la plaza vuelve a quedar libre.'];
    }
}

if (!function_exists('swimd_action_pdo')) {
    /** PDO de la acción: el del ámbito del router o el global. */
    function swimd_action_pdo(mixed $scoped): ?PDO
    {
        if ($scoped instanceof PDO) {
            return $scoped;
        }
        return ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null;
    }
}
