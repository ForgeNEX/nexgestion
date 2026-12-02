<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/absentismo_scan.php
// Ejecuta el análisis de absentismo (code-only) y devuelve el listado como array.
// Con &empleado_id=N limita a un empleado (para la ficha).

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_dashboard.ver'], ['GET', 'POST']);
if (!$g['ok']) return $g;

global $pdo;

$empId = isset($_REQUEST['empleado_id']) ? (int)$_REQUEST['empleado_id'] : null;
$analisis = rrhh_absentismo_analisis($pdo, $empId ?: null);

return ['ok' => true, 'total' => count($analisis), 'items' => $analisis];
