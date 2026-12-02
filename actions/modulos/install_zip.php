<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/install_zip.php - Instala o actualiza módulo a partir de un ZIP subido

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

if (!method_exists($gestor_modulos, 'instalarModuloDesdeZip')) {
    return ['ok' => false, 'error' => 'El gestor de módulos no soporta instalación desde ZIP en esta instancia.'];
}

if (!isset($_FILES['module_zip']) || !is_array($_FILES['module_zip'])) {
    return ['ok' => false, 'error' => 'No se recibió el archivo ZIP del módulo.'];
}

try {
    return $gestor_modulos->instalarModuloDesdeZip($_FILES['module_zip']);
} catch (Throwable $e) {
    error_log('[modulos.install_zip] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo instalar o actualizar el ZIP: ' . $e->getMessage()];
}
