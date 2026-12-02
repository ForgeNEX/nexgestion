<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/notas/create.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';
require_once __DIR__ . '/../media/_media_link_utils.php';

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
$createdBy = isset($current_user_id) ? (int) $current_user_id : 0;
$rawMediaId = (int) ($_POST['media_id'] ?? 0);
$groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$mediaId = media_link_resolve_id($pdo, $rawMediaId, $createdBy, $isAdminGroup);
$extraMediaIds = notas_parse_media_ids($_POST['media_ids'] ?? '');
$tags = notas_parse_tags($_POST['tags'] ?? '');
if ($mediaId > 0) {
    $extraMediaIds[] = $mediaId;
}
$extraMediaIds = array_values(array_unique(array_filter(array_map('intval', $extraMediaIds), static fn (int $v): bool => $v > 0)));

if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la nota es obligatorio.'];
}
if ($rawCategory === '') {
    return ['ok' => false, 'error' => 'Debes elegir una categoría para la nota.'];
}
if ($content === '') {
    return ['ok' => false, 'error' => 'El contenido de la nota es obligatorio.'];
}

try {
    $validationError = notas_validar_relaciones($pdo, $clientId, $prospectId, $taskId, $assigneeIds);
    if ($validationError !== null) {
        return ['ok' => false, 'error' => $validationError];
    }
    if (!notas_categoria_es_color($category)) {
        notas_upsert_categoria($pdo, $category);
    }

    $pdo->beginTransaction();
    $hasContentJsonColumn = notas_column_exists($pdo, 'core_notes', 'content_json');
    if ($hasContentJsonColumn) {
        $stmt = $pdo->prepare("
            INSERT INTO core_notes (
                title, content, content_json, category, source_type, source_module, source_ref, is_editable,
                client_id, prospect_id, task_id, media_id, created_by_user_id
            )
            VALUES (
                :title, :content, :content_json, :category, 'manual', 'crm_core', NULL, 1,
                :client_id, :prospect_id, :task_id, :media_id, :created_by_user_id
            )
        ");
        $stmt->execute([
            ':title' => $title,
            ':content' => $content,
            ':content_json' => $contentJson !== null && trim($contentJson) !== '' ? $contentJson : null,
            ':category' => $category,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
            ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO core_notes (
                title, content, category, source_type, source_module, source_ref, is_editable,
                client_id, prospect_id, task_id, media_id, created_by_user_id
            )
            VALUES (
                :title, :content, :category, 'manual', 'crm_core', NULL, 1,
                :client_id, :prospect_id, :task_id, :media_id, :created_by_user_id
            )
        ");
        $stmt->execute([
            ':title' => $title,
            ':content' => $content,
            ':category' => $category,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
            ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ]);
    }

    $noteId = (int) $pdo->lastInsertId();
    notas_sync_asignados($pdo, $noteId, $assigneeIds);
    notas_sync_media_links($pdo, $noteId, $extraMediaIds);
    notas_sync_tags($pdo, $noteId, $tags);
    $pdo->commit();

    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? ''));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    notas_push_notificaciones(
        $pdo,
        notas_recopilar_usuarios_relacionados($pdo, $noteId),
        'note_created',
        'Nueva nota',
        $actorName . ' creó la nota "' . mb_substr($title, 0, 100, 'UTF-8') . '"',
        'router.php?view=notas&note_id=' . $noteId,
        $noteId,
        $createdBy
    );

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('after_note_create', [
            'id' => $noteId,
            'title' => $title,
            'content' => $content,
            'category' => $category,
            'client_id' => $clientId > 0 ? $clientId : null,
            'prospect_id' => $prospectId > 0 ? $prospectId : null,
            'task_id' => $taskId > 0 ? $taskId : null,
            'media_id' => $mediaId > 0 ? $mediaId : null,
            'created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al crear nota core: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la nota.'];
}
