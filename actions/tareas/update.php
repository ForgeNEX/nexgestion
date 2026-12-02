<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/update.php - Actualizar tarea

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/_task_utils.php';
require_once __DIR__ . '/../media/_media_link_utils.php';
require_once __DIR__ . '/../../src/Webhook/CoreWebhookService.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de tarea no válido.'];
}

$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$status = tareas_normalizar_estado($_POST['status'] ?? 'por_hacer');
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'media')));
$startAt = tareas_parse_datetime($_POST['start_at'] ?? null);
$dueAt = tareas_parse_datetime($_POST['due_at'] ?? null);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$relatedProspectName = trim((string) ($_POST['related_prospect_name'] ?? ''));
$relatedClientName = trim((string) ($_POST['related_client_name'] ?? ''));
$categoryId = (int) ($_POST['category_id'] ?? 0);
$taskKind = tareas_normalizar_tipo((string) ($_POST['task_kind'] ?? 'standard'));
$reminderPolicy = tareas_normalizar_recordatorio_politica($_POST['reminder_policy'] ?? 'inherit');
$reminderWindows = tareas_normalizar_recordatorio_ventanas($_POST['reminder_windows'] ?? '');
$reminderTargets = tareas_normalizar_recordatorio_destinatarios($_POST['reminder_targets'] ?? []);
$labelIds = tareas_parse_int_list($_POST['label_ids'] ?? []);
$assigneeIds = tareas_parse_int_list($_POST['assignee_ids'] ?? []);
$groupIds = tareas_parse_int_list($_POST['group_ids'] ?? []);
$newLabelNames = tareas_extraer_nuevas_etiquetas($_POST['new_labels'] ?? '');
$viewerUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$groupName = strtolower(trim((string) (($current_user['group_name'] ?? '') ?: ($_SESSION['group_name'] ?? ''))));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$rawMediaId = (int) ($_POST['media_id'] ?? 0);
$mediaId = media_link_resolve_id($pdo, $rawMediaId, $viewerUserId, $isAdminGroup);

if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la tarea es obligatorio.'];
}

$priority = tareas_valor_en_lista($priority, ['baja', 'media', 'alta'], 'media');

try {
    if (!tareas_entity_exists($pdo, 'tasks', $id)) {
        return ['ok' => false, 'error' => 'La tarea ya no existe.'];
    }
    $previousStatusStmt = $pdo->prepare('SELECT status FROM tasks WHERE id = :id LIMIT 1');
    $previousStatusStmt->execute([':id' => $id]);
    $previousStatus = strtolower(trim((string) ($previousStatusStmt->fetchColumn() ?: '')));
    $memberError = tareas_requerir_miembro_operativo($pdo, $id, $viewerUserId);
    if ($memberError !== null) {
        return ['ok' => false, 'error' => $memberError];
    }
    $previousAssigneeIds = \App\Webhook\CoreWebhookService::taskAssigneeIds($pdo, $id);

    tareas_resolver_relaciones_manual($pdo, $prospectId, $clientId, $relatedProspectName, $relatedClientName);
    $relationError = tareas_validar_relaciones($pdo, $prospectId, $clientId);
    if ($relationError !== null) {
        return ['ok' => false, 'error' => $relationError];
    }
    if ($categoryId > 0 && !tareas_entity_exists($pdo, 'task_categories', $categoryId)) {
        return ['ok' => false, 'error' => 'La categoría seleccionada no existe.'];
    }
    $userError = tareas_validar_usuarios($pdo, $assigneeIds);
    if ($userError !== null) {
        return ['ok' => false, 'error' => $userError];
    }
    $groupError = tareas_validar_grupos($pdo, $groupIds);
    if ($groupError !== null) {
        return ['ok' => false, 'error' => $groupError];
    }
    $stepId = tareas_resolver_step_id_por_status($pdo, $status);
    if ($stepId <= 0) {
        return ['ok' => false, 'error' => 'No hay pasos de tareas configurados.'];
    }

    $pdo->beginTransaction();
    $hasTaskKind = tareas_column_exists($pdo, 'tasks', 'task_kind');
    $hasReminderPolicy = tareas_column_exists($pdo, 'tasks', 'reminder_policy');
    $hasReminderWindows = tareas_column_exists($pdo, 'tasks', 'reminder_windows');
    $hasReminderTargets = tareas_column_exists($pdo, 'tasks', 'reminder_targets');
    $hasRelatedProspectName = tareas_column_exists($pdo, 'tasks', 'related_prospect_name');
    $hasRelatedClientName = tareas_column_exists($pdo, 'tasks', 'related_client_name');
    if ($hasTaskKind || $hasReminderPolicy || $hasReminderWindows || $hasReminderTargets) {
        $setParts = ['title = :title'];
        if ($hasTaskKind) {
            $setParts[] = 'task_kind = :task_kind';
        }
        $setParts = array_merge($setParts, [
            'description = :description',
            'status = :status',
            'priority = :priority',
            'start_at = :start_at',
            'due_at = :due_at',
        ]);
        if ($hasReminderPolicy) {
            $setParts[] = 'reminder_policy = :reminder_policy';
        }
        if ($hasReminderWindows) {
            $setParts[] = 'reminder_windows = :reminder_windows';
        }
        if ($hasReminderTargets) {
            $setParts[] = 'reminder_targets = :reminder_targets';
        }
        if ($hasRelatedProspectName) {
            $setParts[] = 'related_prospect_name = :related_prospect_name';
        }
        if ($hasRelatedClientName) {
            $setParts[] = 'related_client_name = :related_client_name';
        }
        $setParts = array_merge($setParts, [
            'prospect_id = :prospect_id',
            'client_id = :client_id',
            'category_id = :category_id',
            'step_id = :step_id',
            'media_id = :media_id',
            'updated_at = CURRENT_TIMESTAMP',
        ]);
        $stmt = $pdo->prepare("
            UPDATE tasks
            SET " . implode(",\n                ", $setParts) . "
            WHERE id = :id
        ");
        $params = [
            ':id' => $id,
            ':title' => $title,
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':priority' => $priority,
            ':start_at' => $startAt,
            ':due_at' => $dueAt,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':category_id' => $categoryId > 0 ? $categoryId : null,
            ':step_id' => $stepId,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
        ];
        if ($hasTaskKind) {
            $params[':task_kind'] = $taskKind;
        }
        if ($hasReminderPolicy) {
            $params[':reminder_policy'] = $reminderPolicy;
        }
        if ($hasReminderWindows) {
            $params[':reminder_windows'] = $reminderPolicy === 'custom' ? $reminderWindows : null;
        }
        if ($hasReminderTargets) {
            $params[':reminder_targets'] = $reminderPolicy === 'none' ? null : $reminderTargets;
        }
        if ($hasRelatedProspectName) {
            $params[':related_prospect_name'] = $prospectId > 0 ? null : ($relatedProspectName !== '' ? $relatedProspectName : null);
        }
        if ($hasRelatedClientName) {
            $params[':related_client_name'] = $clientId > 0 ? null : ($relatedClientName !== '' ? $relatedClientName : null);
        }
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare("
            UPDATE tasks
            SET title = :title,
                description = :description,
                status = :status,
                priority = :priority,
                start_at = :start_at,
                due_at = :due_at,
                prospect_id = :prospect_id,
                client_id = :client_id,
                related_prospect_name = :related_prospect_name,
                related_client_name = :related_client_name,
                category_id = :category_id,
                step_id = :step_id,
                media_id = :media_id,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $id,
            ':title' => $title,
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':priority' => $priority,
            ':start_at' => $startAt,
            ':due_at' => $dueAt,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':related_prospect_name' => $prospectId > 0 ? null : ($relatedProspectName !== '' ? $relatedProspectName : null),
            ':related_client_name' => $clientId > 0 ? null : ($relatedClientName !== '' ? $relatedClientName : null),
            ':category_id' => $categoryId > 0 ? $categoryId : null,
            ':step_id' => $stepId,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
        ]);
    }

    tareas_sync_etiquetas($pdo, $id, $labelIds, $newLabelNames);
    $effectiveMemberIds = tareas_sync_miembros($pdo, $id, $assigneeIds, $groupIds);
    tareas_sync_project_status($pdo, $id);
    $pdo->commit();

    if (in_array($status, ['realizada', 'completada'], true)) {
        app_notification_attention_resolve_entity($pdo, 'task', $id);
    } elseif (in_array($previousStatus, ['realizada', 'completada'], true)) {
        app_notification_attention_reopen_entity($pdo, 'task', $id);
    }

    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? ''));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    $newAssigneeIds = array_values(array_diff($effectiveMemberIds, $previousAssigneeIds));
    $updateRecipients = array_values(array_diff(tareas_recopilar_usuarios_relacionados($pdo, $id), $newAssigneeIds));
    tareas_push_notificaciones(
        $pdo,
        $updateRecipients,
        'task_updated',
        'Tarea actualizada',
        $actorName . ' actualizó "' . mb_substr($title, 0, 100, 'UTF-8') . '"',
        'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . $id,
        $id,
        $viewerUserId
    );
    if ($newAssigneeIds !== []) {
        tareas_push_notificaciones(
            $pdo,
            $newAssigneeIds,
            'task_assigned',
            'Tarea asignada',
            $actorName . ' te asignó la tarea "' . mb_substr($title, 0, 100, 'UTF-8') . '"',
            'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . $id,
            $id,
            $viewerUserId,
            'urgent'
        );
    }
    \App\Webhook\CoreWebhookService::fireTaskEvent($pdo, 'task.updated', $id, [
        'actor_user_id' => $viewerUserId > 0 ? $viewerUserId : null,
    ]);
    if ($effectiveMemberIds !== $previousAssigneeIds) {
        \App\Webhook\CoreWebhookService::fireTaskEvent($pdo, 'task.assigned', $id, [
            'actor_user_id' => $viewerUserId > 0 ? $viewerUserId : null,
            'previous_assignee_ids' => $previousAssigneeIds,
            'assignee_ids' => $effectiveMemberIds,
            'group_ids' => $groupIds,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al actualizar tarea: ' . $e->getMessage());
    if ((string) ($e->getCode() ?? '') === '23000') {
        return ['ok' => false, 'error' => 'La tarea referencia un cliente/prospecto inválido. Refresca y vuelve a seleccionar.'];
    }
    return ['ok' => false, 'error' => 'No se pudo actualizar la tarea.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al actualizar tarea (runtime): ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la tarea.'];
}
