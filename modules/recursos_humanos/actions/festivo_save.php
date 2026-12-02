<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/actions/festivo_save.php — alta de día festivo.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ajustes.gestionar'], ['POST']);
if (!$g['ok']) return $g;

global $pdo;

$fecha  = trim((string)($_POST['fecha'] ?? ''));
$nombre = trim((string)($_POST['nombre'] ?? ''));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    return ['ok' => false, 'msg' => 'Fecha no válida.', 'errors' => ['fecha' => 'Formato AAAA-MM-DD'], 'old' => $_POST];
}
if ($nombre === '') {
    return ['ok' => false, 'msg' => 'El nombre del festivo es obligatorio.', 'errors' => ['nombre' => 'Obligatorio'], 'old' => $_POST];
}

$chk = $pdo->prepare('SELECT id FROM rrhh_festivos WHERE fecha = ?');
$chk->execute([$fecha]);
if ($chk->fetchColumn()) {
    return ['ok' => false, 'msg' => 'Ya hay un festivo en esa fecha.', 'errors' => ['fecha' => 'Duplicado'], 'old' => $_POST];
}

$pdo->prepare('INSERT INTO rrhh_festivos (fecha, nombre) VALUES (?, ?)')->execute([$fecha, $nombre]);
return ['ok' => true, 'msg' => 'Festivo añadido: ' . $nombre . ' (' . $fecha . ').'];
