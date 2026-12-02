<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/install.php - Instala un módulo externo opcional

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$enable = !isset($_POST['enable']) || (int) ($_POST['enable'] ?? 1) === 1;
$actor_group_id = isset($current_group_id) ? (int) $current_group_id : null;

if ($slug === '') {
    return ['ok' => false, 'error' => 'Módulo no especificado.'];
}

return $gestor_modulos->instalarModulo($slug, $enable, $actor_group_id);
