<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/notas/upsert_external.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';

$sourceModule = trim((string) ($_POST['source_module'] ?? ''));
$sourceRef = trim((string) ($_POST['source_ref'] ?? ''));
$title = trim((string) ($_POST['title'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
$category = notas_categoria_normalizada($_POST['category'] ?? 'Integraciones');
$clientId = (int) ($_POST['client_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$taskId = (int) ($_POST['task_id'] ?? 0);
$assigneeIds = notas_parse_int_list($_POST['assignee_ids'] ?? []);
$isEditable = ((string) ($_POST['is_editable'] ?? '1')) === '1' ? 1 : 0;
$createdBy = isset($current_user_id) ? (int) $current_user_id : 0;

if ($sourceModule === '' || $sourceRef === '') {
    return ['ok' => false, 'error' => 'source_module y source_ref son obligatorios para notas externas.'];
}
if ($title === '' || $content === '') {
    return ['ok' => false, 'error' => 'title y content son obligatorios para notas externas.'];
}

try {
    $validationError = notas_validar_relaciones($pdo, $clientId, $prospectId, $taskId, $assigneeIds);
    if ($validationError !== null) {
        return ['ok' => false, 'error' => $validationError];
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $hasAutomationKey = function_exists('column_exists')
        ? column_exists($pdo, $driver, 'core_notes', 'automation_key')
        : false;
    $automationKey = 'external:' . hash('sha256', $sourceModule . '|' . $sourceRef);

    $pdo->beginTransaction();
    $findStmt = $hasAutomationKey
        ? $pdo->prepare('SELECT id FROM core_notes WHERE automation_key = :automation_key LIMIT 1')
        : $pdo->prepare("SELECT id FROM core_notes WHERE source_type = 'external' AND source_module = :source_module AND source_ref = :source_ref ORDER BY id DESC LIMIT 1");
    $findStmt->execute($hasAutomationKey ? [':automation_key' => $automationKey] : [
        ':source_module' => $sourceModule,
        ':source_ref' => $sourceRef,
    ]);
    $existingId = (int) ($findStmt->fetchColumn() ?: 0);

    if ($existingId <= 0) {
        $sameDayWhere = $driver === 'sqlite'
            ? "DATE(created_at) = DATE('now', 'localtime')"
            : "DATE(created_at) = CURRENT_DATE()";
        $dedupeStmt = $pdo->prepare("
            SELECT id
            FROM core_notes
            WHERE source_type = 'external'
              AND source_module = :source_module
              AND title = :title
              AND COALESCE(client_id, 0) = :client_id
              AND COALESCE(prospect_id, 0) = :prospect_id
              AND COALESCE(task_id, 0) = :task_id
              AND {$sameDayWhere}
            ORDER BY id DESC
            LIMIT 1
        ");
        $dedupeStmt->execute([
            ':source_module' => $sourceModule,
            ':title' => $title,
            ':client_id' => $clientId > 0 ? $clientId : 0,
            ':prospect_id' => $prospectId > 0 ? $prospectId : 0,
            ':task_id' => $taskId > 0 ? $taskId : 0,
        ]);
        $existingId = (int) ($dedupeStmt->fetchColumn() ?: 0);
    }

    if ($existingId > 0) {
        $updateFields = [
            'title = :title', 'content = :content', 'category = :category',
            'is_editable = :is_editable', 'client_id = :client_id',
            'prospect_id = :prospect_id', 'task_id = :task_id',
            'updated_at = CURRENT_TIMESTAMP',
        ];
        $updateParams = [
            ':id' => $existingId,
            ':title' => $title,
            ':content' => $content,
            ':category' => $category,
            ':is_editable' => $isEditable,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
        ];
        if ($hasAutomationKey) {
            $updateFields[] = 'automation_key = :automation_key';
            $updateParams[':automation_key'] = $automationKey;
        }
        $updateStmt = $pdo->prepare('UPDATE core_notes SET ' . implode(', ', $updateFields) . ' WHERE id = :id');
        $updateStmt->execute($updateParams);
        notas_sync_asignados($pdo, $existingId, $assigneeIds);
        $pdo->commit();
        notas_push_notificaciones(
            $pdo,
            notas_recopilar_usuarios_relacionados($pdo, $existingId),
            'note_external_updated',
            'Nota externa actualizada',
            'El módulo ' . $sourceModule . ' actualizó "' . mb_substr($title, 0, 100, 'UTF-8') . '"',
            'router.php?view=notas&note_id=' . $existingId,
            $existingId,
            $createdBy
        );
        return ['ok' => true, 'error' => null];
    }

    $insertColumns = [
        'title', 'content', 'category', 'source_type', 'source_module', 'source_ref', 'is_editable',
        'client_id', 'prospect_id', 'task_id', 'created_by_user_id',
    ];
    $insertValues = [
        ':title', ':content', ':category', "'external'", ':source_module', ':source_ref', ':is_editable',
        ':client_id', ':prospect_id', ':task_id', ':created_by_user_id',
    ];
    $insertParams = [
        ':title' => $title,
        ':content' => $content,
        ':category' => $category,
        ':source_module' => $sourceModule,
        ':source_ref' => $sourceRef,
        ':is_editable' => $isEditable,
        ':client_id' => $clientId > 0 ? $clientId : null,
        ':prospect_id' => $prospectId > 0 ? $prospectId : null,
        ':task_id' => $taskId > 0 ? $taskId : null,
        ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
    ];
    if ($hasAutomationKey) {
        $insertColumns[] = 'automation_key';
        $insertValues[] = ':automation_key';
        $insertParams[':automation_key'] = $automationKey;
    }
    $insertStmt = $pdo->prepare('INSERT INTO core_notes (' . implode(', ', $insertColumns) . ') VALUES (' . implode(', ', $insertValues) . ')');
    $insertStmt->execute($insertParams);

    $noteId = (int) $pdo->lastInsertId();
    notas_sync_asignados($pdo, $noteId, $assigneeIds);
    $pdo->commit();
    notas_push_notificaciones(
        $pdo,
        notas_recopilar_usuarios_relacionados($pdo, $noteId),
        'note_external_created',
        'Nueva nota externa',
        'El módulo ' . $sourceModule . ' creó "' . mb_substr($title, 0, 100, 'UTF-8') . '"',
        'router.php?view=notas&note_id=' . $noteId,
        $noteId,
        $createdBy
    );
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error en upsert external note: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo sincronizar la nota externa.'];
}
