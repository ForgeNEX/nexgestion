<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/grupos/delete.php - Eliminar grupo

/** @var PDO $pdo */
require_once __DIR__ . '/../_guard.php';
core_action_require_permission($pdo, 'crm_core.grupos.eliminar');
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$requestedReassignGroupId = (int) ($_POST['reassign_group_id'] ?? 0);

if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de grupo no válido.'];
}

try {
    $settingKey = 'core_protected_group_ids_v1';
    $protectedIds = [];
    $settingStmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
    $settingStmt->execute([':key' => $settingKey]);
    $rawProtected = $settingStmt->fetchColumn();
    if (is_string($rawProtected) && trim($rawProtected) !== '') {
        $decoded = json_decode($rawProtected, true);
        if (is_array($decoded)) {
            foreach ($decoded as $value) {
                $candidate = (int) $value;
                if ($candidate > 0) {
                    $protectedIds[] = $candidate;
                }
            }
        }
    }

    if ($protectedIds === []) {
        $nameStmt = $pdo->query("SELECT id, name FROM groups");
        $nameRows = $nameStmt ? $nameStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($nameRows as $nameRow) {
            $nameId = (int) ($nameRow['id'] ?? 0);
            $name = strtolower(trim((string) ($nameRow['name'] ?? '')));
            if ($nameId > 0 && in_array($name, ['administrador', 'admin', 'administrator', 'usuarios', 'clientes'], true)) {
                $protectedIds[] = $nameId;
            }
        }

        $protectedIds = array_values(array_unique(array_filter($protectedIds, static fn ($v) => (int) $v > 0)));
        if ($protectedIds !== []) {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $saveStmt = $pdo->prepare("
                    INSERT INTO settings (`key`, `value`)
                    VALUES (:key, :value)
                    ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
                ");
            } else {
                $saveStmt = $pdo->prepare("
                    INSERT INTO settings (`key`, `value`)
                    VALUES (:key, :value)
                    ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
                ");
            }
            $saveStmt->execute([
                ':key' => $settingKey,
                ':value' => json_encode($protectedIds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }
    }

    if (in_array($id, $protectedIds, true)) {
        return ['ok' => false, 'error' => 'Los grupos base del sistema no se pueden eliminar.'];
    }

    $protectStmt = $pdo->prepare("SELECT id, name FROM groups WHERE id = ? LIMIT 1");
    $protectStmt->execute([$id]);
    $groupRow = $protectStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$groupRow) {
        return ['ok' => false, 'error' => 'El grupo no existe o ya fue eliminado.'];
    }

    $targetGroupId = $requestedReassignGroupId;
    if ($targetGroupId <= 0) {
        $defaultTargetStmt = $pdo->query("SELECT id FROM groups WHERE LOWER(name) = 'usuarios' ORDER BY id ASC LIMIT 1");
        $targetGroupId = (int) ($defaultTargetStmt ? ($defaultTargetStmt->fetchColumn() ?: 0) : 0);
    }
    if ($targetGroupId <= 0 || $targetGroupId === $id) {
        return ['ok' => false, 'error' => 'Debes seleccionar un grupo de destino válido para sus miembros.'];
    }

    $targetGroupStmt = $pdo->prepare('SELECT id, name FROM groups WHERE id = ? LIMIT 1');
    $targetGroupStmt->execute([$targetGroupId]);
    $targetGroup = $targetGroupStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$targetGroup) {
        return ['ok' => false, 'error' => 'El grupo de destino no existe.'];
    }
    if (strtolower(trim((string) ($targetGroup['name'] ?? ''))) === 'clientes') {
        return ['ok' => false, 'error' => 'Clientes es un grupo del sistema y no puede recibir usuarios internos.'];
    }

    $transactionStarted = !$pdo->inTransaction() && $pdo->beginTransaction();
    $usersStmt = $pdo->prepare('UPDATE users SET group_id = ? WHERE group_id = ?');
    $usersStmt->execute([$targetGroupId, $id]);

    $stmt = $pdo->prepare('DELETE FROM groups WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        if ($transactionStarted && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'El grupo no existe o ya fue eliminado.'];
    }

    if ($transactionStarted && $pdo->inTransaction()) {
        $pdo->commit();
    }

    return ['ok' => true, 'error' => null, 'reassigned_to_group_id' => $targetGroupId, 'reassigned_users' => $usersStmt->rowCount()];
} catch (Throwable $e) {
    if (isset($transactionStarted) && $transactionStarted && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error al eliminar grupo: " . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el grupo.'];
}
