<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/modulos/save_sidebar_menu.php - Guarda la estructura global del menu
// lateral: orden, jerarquia padre/hijo, icono, renombre, URL y visibilidad.
// Desde CRMUI-061 la consumen las DOS superficies del arbol legacy -el cajon
// movil y el carril de escritorio-, asi que ya no es una configuracion movil.
// Ocultar una entrada es organizacion de menu, no un permiso: su ruta y su
// permiso siguen intactos.

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$items = $_POST['items'] ?? [];
if (!is_array($items)) {
    return ['ok' => false, 'error' => 'Formato de configuración inválido.'];
}

return $gestor_modulos->guardarConfiguracionSidebar($items, isset($current_group_id) ? (int) $current_group_id : null);

