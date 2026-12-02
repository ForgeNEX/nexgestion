<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/grupos/update.php - Actualizar grupo

require_once __DIR__ . '/../_guard.php';
core_action_require_permission($pdo, 'crm_core.grupos.editar');

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim($_POST['name'] ?? '');
$description = trim($_POST['description'] ?? '');

if ($id <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Datos incompletos para actualizar el grupo.'];
}

try {
    $currentGroupStmt = $pdo->prepare('SELECT name FROM groups WHERE id = ? LIMIT 1');
    $currentGroupStmt->execute([$id]);
    $currentGroupName = strtolower(trim((string) ($currentGroupStmt->fetchColumn() ?: '')));
    if ($currentGroupName === 'clientes') {
        return ['ok' => false, 'error' => 'El grupo Clientes pertenece al sistema y no es configurable.'];
    }
    $isProtectedAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'esGrupoAdministradorProtegido')
        ? $gestor_modulos->esGrupoAdministradorProtegido($id)
        : in_array($currentGroupName, ['administrador', 'admin', 'administrator'], true);
    if ($isProtectedAdmin) {
        return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida y no se puede editar.'];
    }

    $check = $pdo->prepare("SELECT COUNT(*) FROM groups WHERE name = ? AND id != ?");
    $check->execute([$name, $id]);
    if ((int) $check->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'El nombre del grupo ya está en uso.'];
    }

    $stmt = $pdo->prepare("UPDATE groups SET name = ?, description = ? WHERE id = ?");
    $stmt->execute([$name, $description !== '' ? $description : null, $id]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log("Error al actualizar grupo: " . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el grupo.'];
}
