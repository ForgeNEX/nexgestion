<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/invite_revoke.php
// Anula una invitación de inscripción que aún no se ha usado: su enlace deja de funcionar.
// POST: id.

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/matriculas_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

try {
    if (!swim_mt_invites_ready($pdo)) {
        return ['ok' => false, 'error' => 'No hay invitaciones.'];
    }
    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare("UPDATE mod_swim_invitations SET status = 'anulada', updated_at = :now WHERE id = :id AND status = 'enviada'");
    $st->execute([':now' => swim_now(), ':id' => $id]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'error' => 'La invitación ya no estaba pendiente (usada, anulada o inexistente).'];
    }
    return ['ok' => true, 'message' => 'Invitación anulada: su enlace ya no funciona.'];
} catch (Throwable $e) {
    error_log('escuela_natacion invite_revoke: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo anular la invitación.'];
}
