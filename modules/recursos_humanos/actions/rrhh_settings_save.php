<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/rrhh_settings_save.php — guarda ajustes generales.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ajustes.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$vac      = (int)($_POST['dias_vacaciones_default'] ?? 23);
$alContr  = (int)($_POST['alerta_dias_contrato'] ?? 30);
$alPrueba = (int)($_POST['alerta_dias_prueba'] ?? 15);

if ($vac < 0 || $vac > 366)      $vac = 23;
if ($alContr < 0 || $alContr > 365)  $alContr = 30;
if ($alPrueba < 0 || $alPrueba > 365) $alPrueba = 15;

rrhh_setting_set($pdo, 'dias_vacaciones_default', (string)$vac);
rrhh_setting_set($pdo, 'alerta_dias_contrato', (string)$alContr);
rrhh_setting_set($pdo, 'alerta_dias_prueba', (string)$alPrueba);

return ['ok' => true, 'msg' => 'Ajustes guardados.'];
