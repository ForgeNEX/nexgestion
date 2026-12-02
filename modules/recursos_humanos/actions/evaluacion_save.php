<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/evaluacion_save.php — alta/edición de evaluación + objetivos.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_evaluaciones.crear'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$id         = (int)($_POST['id'] ?? 0);
$empleadoId = (int)($_POST['empleado_id'] ?? 0);
$evaluador  = (int)($_POST['evaluador_id'] ?? 0);
$fecha      = trim((string)($_POST['fecha'] ?? ''));
$periodo    = trim((string)($_POST['periodo'] ?? ''));
$punt       = (int)($_POST['puntuacion'] ?? 0);
$coment     = trim((string)($_POST['comentarios'] ?? ''));
$plan       = trim((string)($_POST['plan_mejora'] ?? ''));

$errors = [];
$emp = null;
if ($empleadoId > 0) {
    $st = $pdo->prepare('SELECT id, nombre, user_id FROM rrhh_empleados WHERE id = ?');
    $st->execute([$empleadoId]);
    $emp = $st->fetch(PDO::FETCH_ASSOC);
}
if (!$emp) $errors['empleado_id'] = 'Selecciona un empleado válido.';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['fecha'] = 'Fecha no válida.';
if ($periodo === '') $errors['periodo'] = 'Indica el periodo evaluado.';
if ($punt < 1 || $punt > 10) $errors['puntuacion'] = 'La puntuación debe estar entre 1 y 10.';

if ($errors) {
    return ['ok' => false, 'msg' => 'Revisa los campos marcados.', 'errors' => $errors, 'old' => $_POST];
}

// Objetivos (arrays paralelos; se ignoran títulos vacíos)
$titulos = $_POST['objetivo_titulo'] ?? [];
$estados = $_POST['objetivo_estado'] ?? [];
if (!is_array($titulos)) $titulos = [];
if (!is_array($estados)) $estados = [];
$estadosOk = ['cumplido', 'parcial', 'no_cumplido'];

$user = rrhh_current_user($pdo);

if ($id > 0) {
    $pdo->prepare('UPDATE rrhh_evaluaciones SET empleado_id = ?, evaluador_id = ?, fecha = ?, periodo = ?, puntuacion = ?, comentarios = ?, plan_mejora = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$empleadoId, $evaluador ?: null, $fecha, $periodo, $punt, $coment ?: null, $plan ?: null, $id]);
    $pdo->prepare('DELETE FROM rrhh_evaluacion_objetivos WHERE evaluacion_id = ?')->execute([$id]);
    $evalId = $id;
    $msg = 'Evaluación actualizada.';
} else {
    $pdo->prepare('INSERT INTO rrhh_evaluaciones (empleado_id, evaluador_id, fecha, periodo, puntuacion, comentarios, plan_mejora) VALUES (?,?,?,?,?,?,?)')
        ->execute([$empleadoId, $evaluador ?: null, $fecha, $periodo, $punt, $coment ?: null, $plan ?: null]);
    $evalId = (int)$pdo->lastInsertId();
    $msg = 'Evaluación registrada.';
}

$insObj = $pdo->prepare('INSERT INTO rrhh_evaluacion_objetivos (evaluacion_id, titulo, estado, orden) VALUES (?,?,?,?)');
$orden = 0;
foreach ($titulos as $i => $t) {
    $t = trim((string)$t);
    if ($t === '') continue;
    $e = (string)($estados[$i] ?? 'parcial');
    if (!in_array($e, $estadosOk, true)) $e = 'parcial';
    $insObj->execute([$evalId, $t, $e, $orden++]);
}

rrhh_audit($pdo, $empleadoId, 'evaluacion', '', 'Evaluación ' . $periodo . ' · ' . $punt . '/10', $user['name']);

if (!empty($emp['user_id'])) {
    rrhh_notify((int)$emp['user_id'], 'Tienes una nueva evaluación de desempeño (' . $periodo . ', ' . $punt . '/10).', 'info',
        'router.php?view=rrhh_empleado_detalle&id=' . $empleadoId . '&tab=evaluaciones',
        ['entity_type' => 'evaluacion', 'entity_id' => $evalId]);
}

return ['ok' => true, 'msg' => $msg];
