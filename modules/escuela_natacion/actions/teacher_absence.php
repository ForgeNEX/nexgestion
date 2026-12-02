<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/teacher_absence.php
// Ausencias temporales de profesor (ids teacher_absence en Horario curso y daily_teacher_absence en
// Horario de uso diario). POST: op=save|delete, user_id, date_from, date_to (opcional = date_from),
// reason, id (para editar o borrar).

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/horario_curso_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
try {
    $op = strtolower(swim_hc_post('op')) ?: 'save';
    $id = swim_hc_post_int('id');

    if ($op === 'delete') {
        $st = $pdo->prepare('SELECT a.id, a.user_id, a.date_from, a.date_to FROM mod_swim_teacher_absences a WHERE a.id = :id');
        $st->execute([':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'La ausencia no existe.'];
        }
        $pdo->prepare('DELETE FROM mod_swim_teacher_absences WHERE id = :id')->execute([':id' => $id]);
        return swim_logged($pdo, 'profesor_ausencia', ['ok' => true, 'message' => swim_hc_teacher_name($pdo, (int) $row['user_id']) . ' vuelve a estar disponible (' . swim_hc_fmt_date((string) $row['date_from']) . ' – ' . swim_hc_fmt_date((string) $row['date_to']) . ').', 'id' => $id]);
    }
    if ($op === 'clear_day') {
        $userId = swim_hc_post_int('user_id');
        $date = swim_valid_date(swim_hc_post('date'));
        if ($userId <= 0 || $date === null) {
            return ['ok' => false, 'error' => 'Indica el profesor y la fecha.'];
        }
        $st = $pdo->prepare('SELECT id, date_from, date_to, reason FROM mod_swim_teacher_absences WHERE user_id = :u AND date_from <= :d1 AND date_to >= :d2 ORDER BY id');
        $st->execute([':u' => $userId, ':d1' => $date, ':d2' => $date]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            return ['ok' => false, 'error' => swim_hc_teacher_name($pdo, $userId) . ' no tiene ninguna ausencia ese día.'];
        }
        $prev = date('Y-m-d', (int) strtotime($date . ' -1 day'));
        $next = date('Y-m-d', (int) strtotime($date . ' +1 day'));
        $pdo->beginTransaction();
        foreach ($rows as $row) {
            $rid = (int) $row['id'];
            $from = (string) $row['date_from'];
            $to = (string) $row['date_to'];
            if ($from === $date && $to === $date) {
                $pdo->prepare('DELETE FROM mod_swim_teacher_absences WHERE id = :id')->execute([':id' => $rid]);
            } elseif ($from === $date) {
                $pdo->prepare('UPDATE mod_swim_teacher_absences SET date_from = :f WHERE id = :id')->execute([':f' => $next, ':id' => $rid]);
            } elseif ($to === $date) {
                $pdo->prepare('UPDATE mod_swim_teacher_absences SET date_to = :t WHERE id = :id')->execute([':t' => $prev, ':id' => $rid]);
            } else {
                $pdo->prepare('UPDATE mod_swim_teacher_absences SET date_to = :t WHERE id = :id')->execute([':t' => $prev, ':id' => $rid]);
                $pdo->prepare('INSERT INTO mod_swim_teacher_absences (user_id, date_from, date_to, reason, created_by_user_id, created_at) VALUES (:u, :f, :t, :r, :by, :now)')
                    ->execute([':u' => $userId, ':f' => $next, ':t' => $to, ':r' => $row['reason'], ':by' => swim_user_id() ?: null, ':now' => swim_now()]);
            }
        }
        $pdo->commit();
        return swim_logged($pdo, 'profesor_ausencia', ['ok' => true, 'message' => swim_hc_teacher_name($pdo, $userId) . ' disponible el ' . swim_hc_fmt_date($date) . '.', 'user_id' => $userId, 'date' => $date]);
    }
    if ($op !== 'save') {
        return ['ok' => false, 'error' => 'Operación no válida.'];
    }

    $userId = swim_hc_post_int('user_id');
    $user = null;
    if ($userId > 0) {
        $st = $pdo->prepare("SELECT id, name FROM users WHERE id = :id AND status = 'active'");
        $st->execute([':id' => $userId]);
        $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$user) {
        return ['ok' => false, 'error' => 'Selecciona un profesor activo.'];
    }
    $dateFrom = swim_valid_date(swim_hc_post('date_from'));
    if ($dateFrom === null) {
        return ['ok' => false, 'error' => 'Indica la fecha de inicio de la ausencia.'];
    }
    $rawTo = swim_hc_post('date_to');
    $dateTo = $rawTo === '' ? $dateFrom : swim_valid_date($rawTo);
    if ($dateTo === null) {
        return ['ok' => false, 'error' => 'La fecha de fin no es válida.'];
    }
    if ($dateTo < $dateFrom) {
        return ['ok' => false, 'error' => 'La fecha de fin no puede ser anterior a la de inicio.'];
    }
    $reason = mb_substr(swim_hc_post('reason'), 0, 255, 'UTF-8');

    $overlap = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_teacher_absences WHERE user_id = :u AND id <> :id AND date_from <= :to AND date_to >= :from');
    $overlap->execute([':u' => $userId, ':id' => $id, ':to' => $dateTo, ':from' => $dateFrom]);
    if ((int) $overlap->fetchColumn() > 0) {
        return ['ok' => false, 'error' => (string) $user['name'] . ' ya tiene una ausencia que se solapa con esas fechas.'];
    }

    if ($id > 0) {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_teacher_absences WHERE id = :id AND user_id = :u');
        $exists->execute([':id' => $id, ':u' => $userId]);
        if ((int) $exists->fetchColumn() === 0) {
            return ['ok' => false, 'error' => 'La ausencia no existe.'];
        }
        $pdo->prepare('UPDATE mod_swim_teacher_absences SET date_from = :f, date_to = :t, reason = :r WHERE id = :id')
            ->execute([':f' => $dateFrom, ':t' => $dateTo, ':r' => $reason !== '' ? $reason : null, ':id' => $id]);
    } else {
        $pdo->prepare('INSERT INTO mod_swim_teacher_absences (user_id, date_from, date_to, reason, created_by_user_id, created_at) VALUES (:u, :f, :t, :r, :by, :now)')
            ->execute([':u' => $userId, ':f' => $dateFrom, ':t' => $dateTo, ':r' => $reason !== '' ? $reason : null, ':by' => swim_user_id() ?: null, ':now' => swim_now()]);
        $id = (int) $pdo->lastInsertId();
    }

    $range = $dateFrom === $dateTo ? 'el ' . swim_hc_fmt_date($dateFrom) : 'del ' . swim_hc_fmt_date($dateFrom) . ' al ' . swim_hc_fmt_date($dateTo);
    return swim_logged($pdo, 'profesor_ausencia', ['ok' => true, 'message' => (string) $user['name'] . ' marcado ausente ' . $range . '.', 'id' => $id, 'user_id' => $userId, 'date_from' => $dateFrom, 'date_to' => $dateTo]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion teacher_absence: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la ausencia del profesor.'];
}
