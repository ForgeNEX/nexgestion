<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/toggle_access.php - Cambia acceso por grupo a un módulo

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$group_id = (int) ($_POST['group_id'] ?? 0);
$can_access = (int) ($_POST['can_access'] ?? 0) === 1;

if ($slug === '' || $group_id <= 0) {
    return ['ok' => false, 'error' => 'Parámetros de acceso inválidos.'];
}

return $gestor_modulos->actualizarAccesoGrupo($slug, $group_id, $can_access);

