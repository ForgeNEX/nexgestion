<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
/** @var array<string,mixed> $current_user */
/** @var int|null $current_group_id */
/** @var App\Modulos\GestorModulos $gestor_modulos */

use App\Media\MediaEntityAccess;

$pathRaw = trim((string) ($_POST['path'] ?? $_GET['path'] ?? ''));
if ($pathRaw === '') {
    return ['ok' => false, 'error' => 'Ruta vacía.'];
}

$entityType = strtolower(trim((string) ($_POST['entity_type'] ?? $_GET['entity_type'] ?? '')));
$entityId = (int) ($_POST['entity_id'] ?? $_GET['entity_id'] ?? 0);
$accessScope = trim((string) ($_POST['access_scope'] ?? $_GET['access_scope'] ?? 'owner_admin'));
if ($accessScope === '') {
    $accessScope = 'owner_admin';
}
$actorUserId = (int) ($current_user['id'] ?? 0);
$actorGroupId = (int) ($current_group_id ?? 0);
if ($entityType !== '' && $entityId > 0) {
    $entityAccess = MediaEntityAccess::resolve($gestor_modulos, [
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'user_id' => $actorUserId,
        'group_id' => $actorGroupId,
        'write_requested' => true,
    ]);
    if (!empty($entityAccess['recognized']) && (empty($entityAccess['can_view']) || empty($entityAccess['can_write']))) {
        return ['ok' => false, 'error' => (string) ($entityAccess['message'] ?: 'No tienes permiso para vincular archivos a esta entidad.')];
    }
}
if ($entityType === 'task' && $entityId > 0) {
    require_once __DIR__ . '/../tareas/_task_utils.php';
    if (!tareas_entity_exists($pdo, 'tasks', $entityId)) {
        return ['ok' => false, 'error' => 'La tarea indicada no existe.'];
    }
    $memberError = tareas_requerir_miembro_operativo($pdo, $entityId, $actorUserId);
    if ($memberError !== null) {
        return ['ok' => false, 'error' => $memberError];
    }
}

$parse = parse_url($pathRaw);
$path = isset($parse['path']) ? (string) $parse['path'] : $pathRaw;
$path = str_replace('\\', '/', $path);
$uploadsPos = stripos($path, '/uploads/');
if ($uploadsPos === false) {
    return ['ok' => false, 'error' => 'Ruta inválida.'];
}
$path = substr($path, $uploadsPos);
$path = preg_replace('#/+#', '/', $path);
if (!is_string($path) || !str_starts_with($path, '/uploads/')) {
    return ['ok' => false, 'error' => 'Ruta fuera de uploads.'];
}
if (str_contains($path, '..')) {
    return ['ok' => false, 'error' => 'Ruta no permitida.'];
}

$localPath = __DIR__ . '/../../' . ltrim($path, '/');
if (!is_file($localPath)) {
    return ['ok' => false, 'error' => 'Archivo no encontrado en disco.'];
}

try {
    $stmt = $pdo->prepare("SELECT id, original_name, mime_type, size, path, entity_type, entity_id, access_scope, created_at FROM core_media WHERE path = :path ORDER BY id DESC LIMIT 1");
    $stmt->execute([':path' => $path]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($existing) && (int) ($existing['id'] ?? 0) > 0) {
        return ['ok' => true, 'media' => $existing];
    }

    $originalName = basename($localPath);
    $mimeType = (string) (mime_content_type($localPath) ?: 'application/octet-stream');
    $size = (int) (filesize($localPath) ?: 0);
    $userId = (int) ($current_user['id'] ?? 0);

    $ins = $pdo->prepare("
        INSERT INTO core_media (entity_type, entity_id, uploaded_by, original_name, mime_type, size, path, thumbnail_path, access_scope, created_at)
        VALUES (:entity_type, :entity_id, :uploaded_by, :original_name, :mime_type, :size, :path, NULL, :access_scope, NOW())
    ");
    $ins->execute([
        ':entity_type' => $entityType !== '' ? $entityType : null,
        ':entity_id' => $entityId > 0 ? $entityId : null,
        ':uploaded_by' => $userId > 0 ? $userId : null,
        ':original_name' => $originalName,
        ':mime_type' => $mimeType,
        ':size' => $size,
        ':path' => $path,
        ':access_scope' => $accessScope,
    ]);
    $id = (int) $pdo->lastInsertId();
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'No se pudo registrar el archivo.'];
    }

    $sel = $pdo->prepare("SELECT id, original_name, mime_type, size, path, entity_type, entity_id, access_scope, created_at FROM core_media WHERE id = :id LIMIT 1");
    $sel->execute([':id' => $id]);
    $row = $sel->fetch(PDO::FETCH_ASSOC) ?: null;
    return ['ok' => true, 'media' => $row];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al resolver archivo seleccionado.'];
}
