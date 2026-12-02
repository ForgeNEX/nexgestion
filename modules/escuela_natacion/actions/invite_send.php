<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/invite_send.php
// «Invitar por correo» de Matrículas: envía a la familia un enlace personal (un solo uso, caduca) a la
// ficha de inscripción pública (public/inscripcion.php) con el correo transaccional del core.
// POST: email*, name (opcional), period_id*, days (validez en días, 1..60; por defecto 7),
//       theme (JSON con los colores del tema vigente en el navegador; la página pública los usa).

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/matriculas_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

if (isset($_POST['theme'])) {
    swim_mt_theme_save($pdo, (string) $_POST['theme']);
}
return swim_mt_invite_send($pdo, (string) ($_POST['email'] ?? ''), (string) ($_POST['name'] ?? ''), (int) ($_POST['period_id'] ?? 0), (int) ($_POST['days'] ?? 7));
