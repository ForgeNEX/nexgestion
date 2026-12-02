<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/uninstall.php - Desinstala módulo externo y limpia sus rastros de datos

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$purge_data = !isset($_POST['purge_data']) || (int) ($_POST['purge_data'] ?? 1) === 1;

if ($slug === '') {
    return ['ok' => false, 'error' => 'Módulo no especificado.'];
}

if (!$gestor_modulos->tieneDerechoComercialModulo($slug)) {
    return ['ok' => false, 'error' => 'Este módulo ya no pertenece al tenant. Debe volver a adquirirse antes de poder desinstalarlo o purgar sus datos.'];
}

if (method_exists($gestor_modulos, 'do_hook')) {
    $gestor_modulos->do_hook('before_module_uninstall', $slug, $purge_data);
}

return $gestor_modulos->desinstalarModulo($slug, $purge_data);
