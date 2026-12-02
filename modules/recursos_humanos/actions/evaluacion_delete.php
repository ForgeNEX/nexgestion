<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/evaluacion_delete.php — borra evaluación + objetivos.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_evaluaciones.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Evaluación no válida.'];
}

$st = $pdo->prepare('SELECT empleado_id, periodo FROM rrhh_evaluaciones WHERE id = ?');
$st->execute([$id]);
$ev = $st->fetch(PDO::FETCH_ASSOC);
if (!$ev) {
    return ['ok' => false, 'msg' => 'La evaluación ya no existe.'];
}

$pdo->prepare('DELETE FROM rrhh_evaluacion_objetivos WHERE evaluacion_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM rrhh_evaluaciones WHERE id = ?')->execute([$id]);

$user = rrhh_current_user($pdo);
rrhh_audit($pdo, (int)$ev['empleado_id'], 'evaluacion', 'Evaluación ' . (string)$ev['periodo'], 'eliminada', $user['name']);

return ['ok' => true, 'msg' => 'Evaluación eliminada.'];
