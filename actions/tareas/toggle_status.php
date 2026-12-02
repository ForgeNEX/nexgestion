<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/toggle_status.php - Marcar tarea como completada/pendiente

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/_task_utils.php';
require_once __DIR__ . '/../../src/Webhook/CoreWebhookService.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de tarea no válido.'];
}

$checkedRaw = (string) ($_POST['checked'] ?? '');
$checked = in_array($checkedRaw, ['1', 'true', 'on', 'yes'], true);
$newStatus = $checked ? 'realizada' : 'por_hacer';
$actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$memberError = tareas_requerir_miembro_operativo($pdo, $id, $actorUserId);
if ($memberError !== null) {
    return ['ok' => false, 'error' => $memberError];
}

try {
    if (tareas_column_exists($pdo, 'tasks', 'task_kind')) {
        $kindStmt = $pdo->prepare('SELECT task_kind FROM tasks WHERE id = :id LIMIT 1');
        $kindStmt->execute([':id' => $id]);
        $taskKind = tareas_normalizar_tipo((string) ($kindStmt->fetchColumn() ?: 'standard'));
        if ($taskKind === 'project' && $checked) {
            $stats = tareas_subtasks_stats($pdo, $id);
            if ($stats['total'] <= 0 || $stats['done'] < $stats['total']) {
                return ['ok' => false, 'error' => 'Un proyecto solo se completa al finalizar todas sus subtareas.'];
            }
        }
    }
    $stepId = tareas_resolver_step_id_por_status($pdo, $newStatus);
    $stmt = $pdo->prepare("
        UPDATE tasks
        SET status = :status,
            step_id = :step_id,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $stmt->execute([
        ':status' => $newStatus,
        ':step_id' => $stepId > 0 ? $stepId : null,
        ':id' => $id,
    ]);

    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'No se encontró la tarea indicada.'];
    }

    if (function_exists('app_notification_attention_resolve_entity')) {
        if ($checked) {
            app_notification_attention_resolve_entity($pdo, 'task', $id);
        } elseif (function_exists('app_notification_attention_reopen_entity')) {
            app_notification_attention_reopen_entity($pdo, 'task', $id);
        }
    }

    $taskData = null;
    if ($checked && isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $taskStmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id LIMIT 1');
        $taskStmt->execute([':id' => $id]);
        $taskData = $taskStmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $id, 'status' => $newStatus];
        $gestor_modulos->do_hook('on_task_completed', $taskData);
    }

    if ($checked) {
        $actorName = trim((string) ($_SESSION['user_name'] ?? ''));
        if ($actorName === '') {
            $actorName = 'Equipo';
        }
        $taskTitle = trim((string) (($taskData['title'] ?? null) ?: 'Tarea'));
        tareas_push_notificaciones(
            $pdo,
            tareas_recopilar_usuarios_relacionados($pdo, $id),
            'task_completed',
            'Tarea completada',
            $actorName . ' marcó como completada: ' . mb_substr($taskTitle, 0, 120, 'UTF-8'),
            'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . $id,
            $id,
            $actorUserId
        );
        \App\Webhook\CoreWebhookService::fireTaskEvent($pdo, 'task.completed', $id, [
            'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
            'status' => $newStatus,
        ]);
    } else {
        \App\Webhook\CoreWebhookService::fireTaskEvent($pdo, 'task.updated', $id, [
            'actor_user_id' => (int) ($_SESSION['user_id'] ?? 0) > 0 ? (int) ($_SESSION['user_id'] ?? 0) : null,
            'status' => $newStatus,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al cambiar estado de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado de la tarea.'];
}
