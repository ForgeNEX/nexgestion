<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/usuarios/delete.php - Transferir referencias y eliminar usuario

/** @var PDO $pdo */
require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/UserLifecycleService.php';

$permission = (string) ($_GET['view'] ?? '') === 'configuracion_usuarios'
    ? 'crm_core.configuracion_usuarios.eliminar'
    : 'crm_core.usuarios.eliminar';
core_action_require_permission($pdo, $permission);

$sourceUserId = (int) ($_POST['id'] ?? 0);
$targetUserId = (int) ($_POST['transfer_to_user_id'] ?? 0);
$actor = auth_get_current_user($pdo);
$actorUserId = (int) ($actor['id'] ?? 0);

$manager = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__, 2));
$service = new \App\Application\Service\UserLifecycleService($pdo, $manager);

return $service->deleteAndTransfer($sourceUserId, $targetUserId, $actorUserId);
