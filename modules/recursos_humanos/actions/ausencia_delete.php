<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/ausencia_delete.php — borra una ausencia y su espejo en fichador.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ausencias.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Ausencia no válida.'];
}

$st = $pdo->prepare('SELECT a.*, e.user_id FROM rrhh_ausencias a JOIN rrhh_empleados e ON e.id = a.empleado_id WHERE a.id = ?');
$st->execute([$id]);
$aus = $st->fetch(PDO::FETCH_ASSOC);
if (!$aus) {
    return ['ok' => false, 'msg' => 'La ausencia ya no existe.'];
}

// Quitar el espejo en el módulo fichador (esos días vuelven a contar como jornada normal)
if (!empty($aus['fichador_absence_id'])) {
    rrhh_sync_ausencia_fichador($pdo, $aus, ['user_id' => (int)($aus['user_id'] ?? 0), 'id' => (int)$aus['empleado_id']], '', true);
}

// Justificante físico
if (!empty($aus['documento_path'])) {
    rrhh_upload_delete((string)$aus['documento_path']);
}

$pdo->prepare('DELETE FROM rrhh_ausencias WHERE id = ?')->execute([$id]);

$user = rrhh_current_user($pdo);
rrhh_audit($pdo, (int)$aus['empleado_id'], 'ausencia', 'Ausencia ' . (string)$aus['fecha_inicio'] . '→' . (string)$aus['fecha_fin'], 'eliminada', $user['name']);

return ['ok' => true, 'msg' => 'Ausencia eliminada.'];
