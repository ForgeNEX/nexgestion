<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/notas/update.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';
require_once __DIR__ . '/../media/_media_link_utils.php';

$itemType = strtolower(trim((string) ($_POST['item_type'] ?? 'core')));
$itemId = (int) ($_POST['item_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$rawContent = $_POST['content'] ?? '';
$rawContentJson = $_POST['content_json'] ?? '';
$contentPayload = notas_normalize_content_payload($rawContent, $rawContentJson);
$content = trim((string) ($contentPayload['content'] ?? ''));
$contentJson = isset($contentPayload['content_json']) ? (string) $contentPayload['content_json'] : null;
$rawCategory = trim((string) ($_POST['category'] ?? ''));
$category = notas_categoria_normalizada($rawCategory);
$clientId = (int) ($_POST['client_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$taskId = (int) ($_POST['task_id'] ?? 0);
$assigneeIds = notas_parse_int_list($_POST['assignee_ids'] ?? []);
$viewerUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$groupName = strtolower(trim((string) (($current_user['group_name'] ?? '') ?: ($_SESSION['group_name'] ?? ''))));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$rawMediaId = (int) ($_POST['media_id'] ?? 0);
$mediaId = media_link_resolve_id($pdo, $rawMediaId, $viewerUserId, $isAdminGroup);
$extraMediaIds = notas_parse_media_ids($_POST['media_ids'] ?? '');
$tags = notas_parse_tags($_POST['tags'] ?? '');
if ($mediaId > 0) {
    $extraMediaIds[] = $mediaId;
}
$extraMediaIds = array_values(array_unique(array_filter(array_map('intval', $extraMediaIds), static fn (int $v): bool => $v > 0)));

if (!in_array($itemType, ['core', 'task', 'client_note', 'prospect_note'], true) || $itemId <= 0) {
    return ['ok' => false, 'error' => 'Referencia de nota no válida.'];
}
if ($itemType === 'core' && $rawCategory === '') {
    return ['ok' => false, 'error' => 'Debes elegir una categoría para la nota.'];
}
if ($content === '') {
    return ['ok' => false, 'error' => 'El contenido de la nota es obligatorio.'];
}

try {
    if ($itemType === 'task') {
        if (!notas_entity_exists($pdo, 'tasks', $itemId)) {
            return ['ok' => false, 'error' => 'La tarea asociada ya no existe.'];
        }
        $taskTitle = $title !== '' ? $title : 'Tarea';
        $stmt = $pdo->prepare('UPDATE tasks SET title = :title, description = :description, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            ':id' => $itemId,
            ':title' => $taskTitle,
            ':description' => $content,
        ]);
        $pdo->prepare('UPDATE tasks SET media_id = :media_id WHERE id = :id')
            ->execute([
                ':id' => $itemId,
                ':media_id' => $mediaId > 0 ? $mediaId : null,
            ]);
        return ['ok' => true, 'error' => null];
    }

    if ($itemType === 'client_note') {
        if (!notas_entity_exists($pdo, 'client_notes', $itemId)) {
            return ['ok' => false, 'error' => 'La nota de cliente ya no existe.'];
        }
        $stmt = $pdo->prepare('UPDATE client_notes SET note = :note WHERE id = :id');
        $stmt->execute([
            ':id' => $itemId,
            ':note' => $content,
        ]);
        $pdo->prepare('UPDATE client_notes SET media_id = :media_id WHERE id = :id')
            ->execute([
                ':id' => $itemId,
                ':media_id' => $mediaId > 0 ? $mediaId : null,
            ]);
        return ['ok' => true, 'error' => null];
    }

    if ($itemType === 'prospect_note') {
        if (!notas_entity_exists($pdo, 'prospects', $itemId)) {
            return ['ok' => false, 'error' => 'La nota de prospecto ya no existe.'];
        }
        $stmt = $pdo->prepare('UPDATE prospects SET notes = :notes WHERE id = :id');
        $stmt->execute([
            ':id' => $itemId,
            ':notes' => $content,
        ]);
        return ['ok' => true, 'error' => null];
    }

    if (!notas_entity_exists($pdo, 'core_notes', $itemId)) {
        return ['ok' => false, 'error' => 'La nota ya no existe.'];
    }

    $validationError = notas_validar_relaciones($pdo, $clientId, $prospectId, $taskId, $assigneeIds);
    if ($validationError !== null) {
        return ['ok' => false, 'error' => $validationError];
    }
    if (!notas_categoria_es_color($category)) {
        notas_upsert_categoria($pdo, $category);
    }

    $editableStmt = $pdo->prepare('SELECT is_editable FROM core_notes WHERE id = :id LIMIT 1');
    $editableStmt->execute([':id' => $itemId]);
    $editable = (int) ($editableStmt->fetchColumn() ?: 0) === 1;
    if (!$editable) {
        return ['ok' => false, 'error' => 'Esta nota externa está bloqueada para edición.'];
    }

    $pdo->beginTransaction();
    $hasContentJsonColumn = notas_column_exists($pdo, 'core_notes', 'content_json');
    if ($hasContentJsonColumn) {
        $stmt = $pdo->prepare("
            UPDATE core_notes
            SET title = :title,
                content = :content,
                content_json = :content_json,
                category = :category,
                client_id = :client_id,
                prospect_id = :prospect_id,
                task_id = :task_id,
                media_id = :media_id,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $itemId,
            ':title' => ($title !== '' ? $title : 'Nota'),
            ':content' => $content,
            ':content_json' => $contentJson !== null && trim($contentJson) !== '' ? $contentJson : null,
            ':category' => $category,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
        ]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE core_notes
            SET title = :title,
                content = :content,
                category = :category,
                client_id = :client_id,
                prospect_id = :prospect_id,
                task_id = :task_id,
                media_id = :media_id,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $itemId,
            ':title' => ($title !== '' ? $title : 'Nota'),
            ':content' => $content,
            ':category' => $category,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
        ]);
    }

    notas_sync_asignados($pdo, $itemId, $assigneeIds);
    notas_sync_media_links($pdo, $itemId, $extraMediaIds);
    notas_sync_tags($pdo, $itemId, $tags);
    $pdo->commit();
    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? ''));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    notas_push_notificaciones(
        $pdo,
        notas_recopilar_usuarios_relacionados($pdo, $itemId),
        'note_updated',
        'Nota actualizada',
        $actorName . ' actualizó la nota "' . mb_substr(($title !== '' ? $title : 'Nota'), 0, 100, 'UTF-8') . '"',
        'router.php?view=notas&note_id=' . $itemId,
        $itemId,
        $viewerUserId
    );
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al actualizar nota: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la nota.'];
}
