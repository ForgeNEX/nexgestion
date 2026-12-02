<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/departamento_save.php — alta/edición de departamento.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ajustes.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$id          = (int)($_POST['id'] ?? 0);
$nombre      = trim((string)($_POST['nombre'] ?? ''));
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$color       = trim((string)($_POST['color'] ?? '#6366f1'));
$responsable = (int)($_POST['responsable_empleado_id'] ?? 0);
$activo      = isset($_POST['activo']) ? (int)((bool)$_POST['activo']) : 1;

if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#6366f1';

if ($nombre === '') {
    return ['ok' => false, 'msg' => 'El nombre del departamento es obligatorio.', 'errors' => ['nombre' => 'Obligatorio'], 'old' => $_POST];
}

// Unicidad de nombre (excluyendo el propio id en edición)
$chk = $pdo->prepare('SELECT id FROM rrhh_departamentos WHERE nombre = ? AND id != ?');
$chk->execute([$nombre, $id]);
if ($chk->fetchColumn()) {
    return ['ok' => false, 'msg' => 'Ya existe un departamento con ese nombre.', 'errors' => ['nombre' => 'Duplicado'], 'old' => $_POST];
}

if ($id > 0) {
    $pdo->prepare('UPDATE rrhh_departamentos SET nombre = ?, descripcion = ?, color = ?, responsable_empleado_id = ?, activo = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$nombre, $descripcion ?: null, $color, $responsable ?: null, $activo, $id]);
    return ['ok' => true, 'msg' => 'Departamento actualizado.'];
}

$pdo->prepare('INSERT INTO rrhh_departamentos (nombre, descripcion, color, responsable_empleado_id, activo) VALUES (?,?,?,?,?)')
    ->execute([$nombre, $descripcion ?: null, $color, $responsable ?: null, $activo]);
return ['ok' => true, 'msg' => 'Departamento creado.'];
