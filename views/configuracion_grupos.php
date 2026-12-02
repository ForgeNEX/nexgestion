<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_grupos.php - Grupos dentro de configuración

$grupos_hx_target = $grupos_hx_target_override ?? '#config-seccion';
$grupos_action_view = 'configuracion_grupos';
$grupos_embed_mode = 'config';
include __DIR__ . '/grupos.php';

