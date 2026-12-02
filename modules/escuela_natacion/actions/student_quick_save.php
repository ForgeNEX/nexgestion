<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/student_quick_save.php  (ids attendance_student_save | alumnos_student_save)
// Alta / edición rápida de alumno desde «Base de Datos de Alumnos» y desde la vista «Alumnos».
// POST: student_id (vacío = nuevo), period_id, first_name*, last_name*, category, payment_status
// (pagado|pendiente|fallido|validacion), phone*, email, tutor, days[] (L..S), time_start, time_end.
// Opcionales (solo se tocan si llegan en el POST): birth_date (Y-m-d o vacío), experience_level
// (sin_experiencia|iniciacion|intermedio|avanzado), monthly_fee (euros, «65» o «65,50») y
// special_need (solo con permiso de datos sensibles; sin él se ignora).
// Crea o edita el alumno, su contacto principal y su código STU, y lo inscribe en el periodo
// (pendiente de cribado). Los datos de contacto de un alumno existente solo se cambian con permiso sensible.

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/asistencia_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$pdo = swim_as_pdo($pdo ?? null);
if (!$pdo) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $period = swim_as_period($pdo);
    if (!$period) {
        return ['ok' => false, 'error' => 'No hay ningún periodo configurado (Temporadas y parámetros).'];
    }
    $first = trim((string) ($_POST['first_name'] ?? ''));
    $last = trim((string) ($_POST['last_name'] ?? ''));
    if ($first === '' || $last === '') {
        return ['ok' => false, 'error' => 'Nombre y apellidos son obligatorios.'];
    }
    $first = mb_substr($first, 0, 120, 'UTF-8');
    $last = mb_substr($last, 0, 160, 'UTF-8');
    $categories = swim_categories($pdo, (int) $period['id']);
    $category = trim((string) ($_POST['category'] ?? ''));
    if (!isset($categories[$category])) {
        return ['ok' => false, 'error' => 'Categoría no válida.'];
    }
    $payment = strtolower(trim((string) ($_POST['payment_status'] ?? 'pendiente')));
    if (!in_array($payment, ['pagado', 'pendiente', 'fallido', 'validacion'], true)) {
        return ['ok' => false, 'error' => 'Estado de mensualidad no válido.'];
    }
    // Campos opcionales: [columna => valor] solo para los que llegan en el POST.
    $optional = [];
    if (array_key_exists('birth_date', $_POST)) {
        $bdRaw = trim((string) $_POST['birth_date']);
        $birth = $bdRaw === '' ? null : swim_valid_date($bdRaw);
        if ($bdRaw !== '' && ($birth === null || $birth > swim_today() || $birth < '1900-01-01')) {
            return ['ok' => false, 'error' => 'Fecha de nacimiento no válida.'];
        }
        $optional['birth_date'] = $birth;
        if ($birth !== null) {
            $diff = (new DateTimeImmutable($birth))->diff(new DateTimeImmutable(swim_today()));
            $optional['age_years'] = $diff->y;
            $optional['age_months'] = $diff->y * 12 + $diff->m;
        }
    }
    if (array_key_exists('experience_level', $_POST)) {
        $exp = strtolower(trim((string) $_POST['experience_level']));
        if (!in_array($exp, ['sin_experiencia', 'iniciacion', 'intermedio', 'avanzado'], true)) {
            return ['ok' => false, 'error' => 'Nivel no válido.'];
        }
        $optional['experience_level'] = $exp;
    }
    if (array_key_exists('monthly_fee', $_POST)) {
        $feeRaw = str_replace([' ', '€'], '', trim((string) $_POST['monthly_fee']));
        $feeRaw = str_contains($feeRaw, ',') ? str_replace(['.', ','], ['', '.'], $feeRaw) : $feeRaw;
        if ($feeRaw !== '' && (!is_numeric($feeRaw) || (float) $feeRaw < 0 || (float) $feeRaw > 10000)) {
            return ['ok' => false, 'error' => 'Mensualidad no válida (euros entre 0 y 10.000).'];
        }
        $optional['monthly_fee_cents'] = $feeRaw === '' ? 0 : (int) round((float) $feeRaw * 100);
    }
    if (array_key_exists('special_need', $_POST) && swim_can_sensitive()) {
        $need = trim((string) $_POST['special_need']);
        $optional['special_need'] = $need === '' ? null : mb_substr($need, 0, 500, 'UTF-8');
    }
    $rawDays = $_POST['days'] ?? [];
    if (is_string($rawDays)) {
        $rawDays = str_split(strtoupper(preg_replace('/[^A-Za-z]/', '', $rawDays) ?? ''));
    }
    $days = [];
    foreach ((array) $rawDays as $d) {
        $d = strtoupper(trim((string) $d));
        if (isset(swim_days()[$d]) && !in_array($d, $days, true)) {
            $days[] = $d;
        }
    }
    $days = array_values(array_filter(array_keys(swim_days()), static fn($d) => in_array($d, $days, true)));
    $tsRaw = trim((string) ($_POST['time_start'] ?? ''));
    $teRaw = trim((string) ($_POST['time_end'] ?? ''));
    $timeStart = $tsRaw === '' ? null : swim_valid_time($tsRaw);
    $timeEnd = $teRaw === '' ? null : swim_valid_time($teRaw);
    if (($tsRaw !== '' && $timeStart === null) || ($teRaw !== '' && $timeEnd === null)) {
        return ['ok' => false, 'error' => 'Hora no válida (HH:MM).'];
    }
    if ($timeStart !== null && $timeEnd === null) {
        $timeEnd = swim_time_add($timeStart, 60);
    }
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $tutor = trim((string) ($_POST['tutor'] ?? ''));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'error' => 'El email no es válido.'];
    }
    if ($phone !== '' && preg_match('/^[0-9+ ().-]{6,20}$/', $phone) !== 1) {
        return ['ok' => false, 'error' => 'El teléfono no es válido.'];
    }
    $sensitive = swim_can_sensitive();
    $isNew = $studentId <= 0;
    $touchContact = $isNew || $sensitive;
    if ($touchContact && $phone === '') {
        return ['ok' => false, 'error' => 'El teléfono de contacto es obligatorio.'];
    }
    $now = swim_now();

    $pdo->beginTransaction();
    if ($isNew) {
        $pdo->prepare("INSERT INTO mod_swim_students (first_name, last_name, category, experience_level, requested_days_json, requested_time_start, requested_time_end, payment_status, monthly_fee_cents, is_active, created_by_user_id, created_at, updated_at) VALUES (:f, :l, :c, 'iniciacion', :days, :ts, :te, :pay, 0, 1, :u, :now, :now2)")
            ->execute([':f' => $first, ':l' => $last, ':c' => $category, ':days' => swim_json($days), ':ts' => $timeStart, ':te' => $timeEnd, ':pay' => $payment, ':u' => swim_user_id() ?: null, ':now' => $now, ':now2' => $now]);
        $studentId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE mod_swim_students SET student_code = :code WHERE id = :id')->execute([':code' => swim_next_student_code($pdo, $studentId), ':id' => $studentId]);
    } else {
        $st = $pdo->prepare('SELECT id, student_code FROM mod_swim_students WHERE id = :id');
        $st->execute([':id' => $studentId]);
        $existing = $st->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'El alumno no existe.'];
        }
        $pdo->prepare('UPDATE mod_swim_students SET first_name = :f, last_name = :l, category = :c, requested_days_json = :days, requested_time_start = :ts, requested_time_end = :te, payment_status = :pay, is_active = 1, updated_at = :now WHERE id = :id')
            ->execute([':f' => $first, ':l' => $last, ':c' => $category, ':days' => swim_json($days), ':ts' => $timeStart, ':te' => $timeEnd, ':pay' => $payment, ':now' => $now, ':id' => $studentId]);
        if (trim((string) ($existing['student_code'] ?? '')) === '') {
            $pdo->prepare('UPDATE mod_swim_students SET student_code = :code WHERE id = :id')->execute([':code' => swim_next_student_code($pdo, $studentId), ':id' => $studentId]);
        }
    }
    if ($optional !== []) {
        // Columnas fijas (lista blanca de arriba), un placeholder por columna.
        $sets = [];
        $params = [':oid' => $studentId];
        $i = 0;
        foreach ($optional as $col => $val) {
            $sets[] = $col . ' = :o' . $i;
            $params[':o' . $i] = $val;
            $i++;
        }
        $pdo->prepare('UPDATE mod_swim_students SET ' . implode(', ', $sets) . ' WHERE id = :oid')->execute($params);
    }
    if ($touchContact) {
        $c = $pdo->prepare('SELECT id FROM mod_swim_student_contacts WHERE student_id = :s ORDER BY is_primary DESC, id LIMIT 1');
        $c->execute([':s' => $studentId]);
        $contactId = (int) ($c->fetchColumn() ?: 0);
        $contactName = $tutor !== '' ? mb_substr($tutor, 0, 160, 'UTF-8') : 'Tutor';
        if ($contactId > 0) {
            $pdo->prepare('UPDATE mod_swim_student_contacts SET contact_name = :n, phone = :p, email = :e, is_primary = 1, updated_at = :now WHERE id = :id')
                ->execute([':n' => $contactName, ':p' => $phone, ':e' => $email !== '' ? $email : null, ':now' => $now, ':id' => $contactId]);
        } else {
            $pdo->prepare("INSERT INTO mod_swim_student_contacts (student_id, role, contact_name, phone, email, is_primary, created_at, updated_at) VALUES (:s, 'tutor', :n, :p, :e, 1, :now, :now2)")
                ->execute([':s' => $studentId, ':n' => $contactName, ':p' => $phone, ':e' => $email !== '' ? $email : null, ':now' => $now, ':now2' => $now]);
        }
    }
    // Inscripción en el periodo (bandeja del cribado). Si estaba de baja en el periodo, vuelve a pendiente.
    $pdo->prepare("UPDATE mod_swim_period_students SET status = 'pendiente', updated_at = :now WHERE period_id = :p AND student_id = :s AND status = 'baja'")
        ->execute([':now' => $now, ':p' => (int) $period['id'], ':s' => $studentId]);
    swim_enroll_in_period($pdo, $period, $studentId, $days, $timeStart, $timeEnd, 'manual');
    $pdo->commit();

    $code = swim_next_student_code($pdo, $studentId);
    $cs = $pdo->prepare('SELECT student_code FROM mod_swim_students WHERE id = :id');
    $cs->execute([':id' => $studentId]);
    $code = (string) ($cs->fetchColumn() ?: $code);
    // Textos exactos del prototipo; el detalle va aparte (note) para quien lo quiera mostrar.
    return swim_logged($pdo, 'alumno', ['ok' => true, 'message' => $isNew ? 'Nuevo alumno registrado con éxito' : 'Datos del alumno actualizados',
        'note' => $isNew
            ? ($first . ' ' . $last . ' (' . $code . ') queda pendiente de cribado en ' . $period['name'] . '.')
            : ($touchContact ? '' : 'Contacto sin cambios: requiere permiso de datos sensibles.'),
        'student_id' => $studentId, 'code' => $code, 'created' => $isNew], (int) $period['id']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion student_quick_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el alumno.'];
}
