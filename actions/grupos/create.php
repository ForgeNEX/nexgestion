<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/grupos/create.php - Crear grupo

require_once __DIR__ . '/../_guard.php';
core_action_require_permission($pdo, 'crm_core.grupos.crear');

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$name = trim($_POST['name'] ?? '');
$description = trim($_POST['description'] ?? '');
$sourceGroupId = (int) ($_POST['permission_source_group_id'] ?? 0);

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre del grupo es obligatorio.'];
}
if ($sourceGroupId <= 0) {
    return ['ok' => false, 'error' => 'Debes seleccionar un grupo para copiar sus permisos.'];
}

try {
    $check = $pdo->prepare("SELECT COUNT(*) FROM groups WHERE name = ?");
    $check->execute([$name]);
    if ((int) $check->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe un grupo con ese nombre.'];
    }

    $sourceStmt = $pdo->prepare('SELECT id, name FROM groups WHERE id = ? LIMIT 1');
    $sourceStmt->execute([$sourceGroupId]);
    $sourceGroup = $sourceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $sourceName = strtolower(trim((string) ($sourceGroup['name'] ?? '')));
    if (!is_array($sourceGroup) || $sourceName === 'clientes') {
        return ['ok' => false, 'error' => 'El origen seleccionado no es un grupo configurable válido.'];
    }

    $transactionStarted = !$pdo->inTransaction() && $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO groups (name, description) VALUES (?, ?)");
    $stmt->execute([$name, $description !== '' ? $description : null]);
    $targetGroupId = (int) $pdo->lastInsertId();
    if ($targetGroupId <= 0) {
        throw new RuntimeException('No se pudo identificar el grupo creado.');
    }

    $manager = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__, 2));
    $copyResult = $manager->copiarConfiguracionAccesoGrupo($sourceGroupId, $targetGroupId);
    if (($copyResult['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($copyResult['error'] ?? 'No se pudo copiar la base de permisos.'));
    }

    $baselineResult = $manager->registrarBaselinePermisosGrupo($targetGroupId, $sourceGroupId, 'initial_copy');
    if (($baselineResult['ok'] ?? false) !== true) {
        throw new RuntimeException((string) ($baselineResult['error'] ?? 'No se pudo guardar la base inicial de permisos.'));
    }

    if ($transactionStarted && $pdo->inTransaction()) {
        $pdo->commit();
    }

    return ['ok' => true, 'error' => null, 'group_id' => $targetGroupId, 'permission_source_group_id' => $sourceGroupId];
} catch (Throwable $e) {
    if (isset($transactionStarted) && $transactionStarted && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error al crear grupo: " . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el grupo.'];
}
