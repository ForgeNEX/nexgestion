<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/toggle_permission.php - Cambia permiso específico por grupo

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$group_id = (int) ($_POST['group_id'] ?? 0);
$permission_key = strtolower(trim((string) ($_POST['permission_key'] ?? '')));
$is_allowed = (int) ($_POST['is_allowed'] ?? 0) === 1;

if ($slug === '' || $group_id <= 0 || $permission_key === '') {
    return ['ok' => false, 'error' => 'Parámetros de permiso inválidos.'];
}

return $gestor_modulos->actualizarPermisoGrupo($slug, $group_id, $permission_key, $is_allowed);

