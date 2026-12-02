<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/support_save.php
// POST: id? (editar), title, category_code, objective, tutor_user_id, notes, student_ids[].
// Alta: código PROP-xx secuencial y estado 'pendiente'. Edición: sincroniza alumnos (no quita asignados).

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/diario_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
$pdo = swimd_action_pdo($pdo ?? null);
if (!$pdo) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $id = (int) ($_POST['id'] ?? 0);
    $isNewProposal = $id <= 0;
    $title = trim((string) ($_POST['title'] ?? ''));
    $category = trim((string) ($_POST['category_code'] ?? ''));
    $objective = trim((string) ($_POST['objective'] ?? ''));
    $tutorId = (int) ($_POST['tutor_user_id'] ?? 0);
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $rawIds = $_POST['student_ids'] ?? [];
    if (is_string($rawIds)) {
        $decoded = json_decode($rawIds, true);
        $rawIds = is_array($decoded) ? $decoded : preg_split('/[,\s]+/', $rawIds);
    }
    $studentIds = array_values(array_unique(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : []), static fn($v) => $v > 0)));

    if ($title === '' || mb_strlen($title) > 160) {
        return ['ok' => false, 'error' => 'El título es obligatorio (máx. 160 caracteres).'];
    }
    if (mb_strlen($objective) > 160) {
        return ['ok' => false, 'error' => 'El objetivo admite como máximo 160 caracteres.'];
    }
    if (mb_strlen($notes) > 1000) {
        return ['ok' => false, 'error' => 'Las notas admiten como máximo 1000 caracteres.'];
    }
    $categories = swim_categories($pdo);
    if ($category === '' || !isset($categories[$category])) {
        return ['ok' => false, 'error' => 'Elige una categoría válida.'];
    }
    $catLabel = swim_category_label($categories, $category);

    if ($tutorId > 0) {
        $u = $pdo->prepare("SELECT name FROM users WHERE id = :id AND status = 'active'");
        $u->execute([':id' => $tutorId]);
        $tutorName = $u->fetchColumn();
        if ($tutorName === false) {
            return ['ok' => false, 'error' => 'El tutor no es un usuario activo del CRM.'];
        }
        $period = swim_period_for_date($pdo, swim_today()) ?? swim_selected_period($pdo);
        if ($period) {
            foreach (swim_period_teachers($pdo, (int) $period['id']) as $t) {
                if ($t['user_id'] === $tutorId && $t['specialties'] !== [] && !in_array($category, $t['specialties'], true)) {
                    return ['ok' => false, 'error' => $t['name'] . ' no da clases de ' . $catLabel . ' (especialidades del periodo).'];
                }
            }
        }
    }

    $students = swim_students_brief($pdo, $studentIds);
    $missing = array_diff($studentIds, array_keys($students));
    if ($missing !== []) {
        return ['ok' => false, 'error' => 'Hay alumnos que no existen (' . implode(', ', $missing) . ').'];
    }
    $wrong = [];
    foreach ($students as $s) {
        if ($s['category'] !== $category) {
            $wrong[] = $s['name'] . ' (' . swim_category_label($categories, $s['category']) . ')';
        }
    }
    if ($wrong !== []) {
        return ['ok' => false, 'error' => 'Solo alumnos de ' . $catLabel . ': ' . implode(', ', array_slice($wrong, 0, 4)) . (count($wrong) > 4 ? '…' : '') . '.'];
    }

    $pdo->beginTransaction();
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT id, code, status, category_code FROM mod_swim_support_proposals WHERE id = :id');
        $cur->execute([':id' => $id]);
        $proposal = $cur->fetch(PDO::FETCH_ASSOC);
        if (!$proposal) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'La propuesta no existe.'];
        }
        $existing = $pdo->prepare('SELECT student_id, status FROM mod_swim_support_students WHERE proposal_id = :p');
        $existing->execute([':p' => $id]);
        $have = [];
        foreach ($existing->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $have[(int) $row['student_id']] = (string) $row['status'];
        }
        foreach ($have as $sid => $st) {
            if ($st !== 'pendiente' && !in_array($sid, $studentIds, true)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No se puede quitar a un alumno con la clase ya asignada o realizada: deshaz antes su asignación.'];
            }
        }
        if ($proposal['category_code'] !== $category) {
            foreach ($have as $sid => $st) {
                if ($st !== 'pendiente') {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'No se puede cambiar la categoría con alumnos ya asignados.'];
                }
            }
        }
        $pdo->prepare('UPDATE mod_swim_support_proposals SET title = :t, category_code = :c, objective = :o, tutor_user_id = :tu, notes = :n, updated_at = :now WHERE id = :id')
            ->execute([':t' => $title, ':c' => $category, ':o' => $objective !== '' ? $objective : null, ':tu' => $tutorId > 0 ? $tutorId : null, ':n' => $notes !== '' ? $notes : null, ':now' => swim_now(), ':id' => $id]);
        $del = $pdo->prepare("DELETE FROM mod_swim_support_students WHERE proposal_id = :p AND student_id = :s AND status = 'pendiente'");
        foreach ($have as $sid => $st) {
            if (!in_array($sid, $studentIds, true)) {
                $del->execute([':p' => $id, ':s' => $sid]);
            }
        }
        $code = (string) $proposal['code'];
    } else {
        $codes = $pdo->query("SELECT code FROM mod_swim_support_proposals WHERE code LIKE 'PROP-%'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $max = 0;
        foreach ($codes as $c) {
            if (preg_match('/^PROP-(\d+)$/', (string) $c, $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }
        $code = sprintf('PROP-%02d', $max + 1);
        $pdo->prepare("INSERT INTO mod_swim_support_proposals (code, title, category_code, objective, tutor_user_id, status, notes, created_by_user_id, created_at, updated_at) VALUES (:code, :t, :c, :o, :tu, 'pendiente', :n, :u, :now1, :now2)")
            ->execute([':code' => $code, ':t' => $title, ':c' => $category, ':o' => $objective !== '' ? $objective : null, ':tu' => $tutorId > 0 ? $tutorId : null, ':n' => $notes !== '' ? $notes : null, ':u' => swim_user_id() ?: null, ':now1' => swim_now(), ':now2' => swim_now()]);
        $id = (int) $pdo->lastInsertId();
        $have = [];
    }
    $ins = $pdo->prepare("INSERT INTO mod_swim_support_students (proposal_id, student_id, status, created_at) VALUES (:p, :s, 'pendiente', :now)");
    foreach ($studentIds as $sid) {
        if (!isset($have[$sid])) {
            $ins->execute([':p' => $id, ':s' => $sid, ':now' => swim_now()]);
        }
    }
    swimd_refresh_proposal($pdo, $id);
    $pdo->commit();
    $nSt = count($studentIds);
    $nLabel = $nSt . ' alumno' . ($nSt === 1 ? '' : 's');
    return swim_logged($pdo, 'apoyo_propuesta', ['ok' => true, 'message' => ($isNewProposal ? "Propuesta '" . $title . "' registrada" : "Propuesta '" . $title . "' actualizada") . ' (' . $code . ' · ' . $nLabel . ').', 'id' => $id, 'code' => $code, 'created' => $isNewProposal]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion support_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la propuesta.'];
}
