<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

use App\Auth\SessionTracker;

$security_action_result = ['ok' => false, 'error' => 'No se pudo cerrar la sesión remota.'];

$groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
if (!$isAdminGroup) {
    $security_action_result = ['ok' => false, 'error' => 'Solo administradores pueden cerrar sesiones remotas.'];
    return $security_action_result;
}

$targetSessionId = trim((string) ($_POST['session_id'] ?? ''));
if ($targetSessionId === '') {
    $security_action_result = ['ok' => false, 'error' => 'Debes indicar una sesión válida.'];
    return $security_action_result;
}

$currentSessionId = session_id();
if ($currentSessionId !== '' && hash_equals($currentSessionId, $targetSessionId)) {
    $security_action_result = ['ok' => false, 'error' => 'No puedes cerrar tu sesión actual desde esta vista.'];
    return $security_action_result;
}

$closed = SessionTracker::terminate($pdo, $targetSessionId, true);
if ($closed) {
    $security_action_result = ['ok' => true, 'message' => 'Sesión remota cerrada correctamente.'];
} else {
    $security_action_result = ['ok' => false, 'error' => 'La sesión indicada ya no está activa.'];
}

return $security_action_result;
