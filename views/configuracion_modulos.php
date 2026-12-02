<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_modulos.php

require_once __DIR__ . '/partials/config_ui.php';

$modulos_hx_target = '#config-seccion';
$modulos_action_view = 'configuracion_modulos';
$modulos_show_intro = false;
$modulos_show_lifecycle = true;
$modulos_show_access = false;
$modulos_show_permissions = false;
$modulos_show_public_routes = true;
$moduleHeroTitle = 'MÓDULOS';
$moduleHeroDescription = 'Orquesta catálogo, tienda y exposición pública de extensiones sin salir de la shell de Configuración.';
$moduleHeroActionsHtml = '';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
include __DIR__ . '/modulos.php';
