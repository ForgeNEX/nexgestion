<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/departamento_delete.php
// Borra un departamento; los empleados asignados quedan con departamento_id = NULL.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ajustes.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Departamento no válido.'];
}

$n = (int)$pdo->query('SELECT COUNT(*) FROM rrhh_empleados WHERE departamento_id = ' . $id)->fetchColumn();
$pdo->prepare('UPDATE rrhh_empleados SET departamento_id = NULL WHERE departamento_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM rrhh_departamentos WHERE id = ?')->execute([$id]);

return ['ok' => true, 'msg' => 'Departamento eliminado.' . ($n > 0 ? ' ' . $n . ' empleado(s) quedaron sin departamento.' : '')];
