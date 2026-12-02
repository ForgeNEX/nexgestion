<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/festivo_delete.php — borra un día festivo.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ajustes.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Festivo no válido.'];
}
$pdo->prepare('DELETE FROM rrhh_festivos WHERE id = ?')->execute([$id]);
return ['ok' => true, 'msg' => 'Festivo eliminado.'];
