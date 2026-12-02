<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/toggle.php - Activa o desactiva módulos no-core

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$enabled = (int) ($_POST['enabled'] ?? 0) === 1;

if ($slug === '') {
    return ['ok' => false, 'error' => 'Módulo no especificado.'];
}

return $gestor_modulos->alternarModulo($slug, $enabled);

