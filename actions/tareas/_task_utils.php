<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


function tareas_parse_datetime(?string $value): ?string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    $formats = ['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'];
    foreach ($formats as $format) {
        $date = DateTime::createFromFormat($format, $raw);
        if ($date instanceof DateTime) {
            if ($format === 'Y-m-d') {
                $date->setTime(0, 0, 0);
            }
            return $date->format('Y-m-d H:i:s');
        }
    }

    $ts = strtotime($raw);
    if ($ts === false) {
        return null;
    }

    return date('Y-m-d H:i:s', $ts);
}

function tareas_estados_permitidos(): array
{
    return ['por_hacer', 'en_progreso', 'review', 'realizada'];
}

function tareas_normalizar_estado(?string $value, string $default = 'por_hacer'): string
{
    $status = strtolower(trim((string) $value));
    if ($status === 'pendiente') {
        return 'por_hacer';
    }
    if ($status === 'completada') {
        return 'realizada';
    }
    $status = preg_replace('/[^a-z0-9_]+/', '_', $status);
    $status = trim((string) $status, '_');
    if ($status === '') {
        return $default;
    }
    return $status;
}

function tareas_step_slug_from_status(string $status): string
{
    $status = tareas_normalizar_estado($status, 'por_hacer');
    if ($status === 'realizada') {
        return 'realizada';
    }
    if ($status === 'review') {
        return 'review';
    }
    if ($status === 'en_progreso') {
        return 'en_progreso';
    }
    return 'por_hacer';
}

function tareas_resolver_step_id_por_slug(PDO $pdo, string $slug): int
{
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT id FROM task_steps WHERE slug = :slug AND is_active = 1 LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

function tareas_resolver_step_id_por_status(PDO $pdo, string $status): int
{
    $slug = tareas_step_slug_from_status($status);
    $stepId = tareas_resolver_step_id_por_slug($pdo, $slug);
    if ($stepId > 0) {
        return $stepId;
    }

    $fallbackStmt = $pdo->prepare('SELECT id FROM task_steps WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1');
    $fallbackStmt->execute();
    return (int) ($fallbackStmt->fetchColumn() ?: 0);
}

function tareas_valor_en_lista(string $value, array $allowed, string $default): string
{
    return in_array($value, $allowed, true) ? $value : $default;
}

function tareas_parse_int_list($value): array
{
    $items = [];
    if (is_array($value)) {
        $items = $value;
    } elseif (is_string($value)) {
        $items = preg_split('/[\s,;]+/u', $value) ?: [];
    }

    $result = [];
    foreach ($items as $item) {
        $id = (int) $item;
        if ($id > 0) {
            $result[$id] = $id;
        }
    }
    return array_values($result);
}

function tareas_parse_string_list($value): array
{
    $items = [];
    if (is_array($value)) {
        $items = $value;
    } elseif (is_string($value)) {
        $items = preg_split('/[\s,;]+/u', $value) ?: [];
    }

    $result = [];
    foreach ($items as $item) {
        $name = strtolower(trim((string) $item));
        if ($name === '') {
            continue;
        }
        $result[$name] = $name;
    }
    return array_values($result);
}

function tareas_normalizar_recordatorio_politica(?string $value): string
{
    $policy = strtolower(trim((string) $value));
    if (!in_array($policy, ['inherit', 'none', 'custom'], true)) {
        return 'inherit';
    }
    return $policy;
}

function tareas_normalizar_recordatorio_ventanas($value): ?string
{
    $parts = tareas_parse_string_list($value);
    $valid = [];
    foreach ($parts as $part) {
        if (preg_match('/^\d+[mhd]$/', $part)) {
            $valid[$part] = $part;
        }
    }
    if ($valid === []) {
        return null;
    }
    return implode(',', array_values($valid));
}

function tareas_normalizar_recordatorio_destinatarios($value): ?string
{
    $parts = tareas_parse_string_list($value);
    $allowed = ['assignees', 'creator', 'client_staff'];
    $valid = [];
    foreach ($parts as $part) {
        if (in_array($part, $allowed, true)) {
            $valid[$part] = $part;
        }
    }
    if ($valid === []) {
        return null;
    }
    return implode(',', array_values($valid));
}

function tareas_entity_exists(PDO $pdo, string $table, int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    if (!in_array($table, ['prospects', 'clients', 'users', 'tasks', 'task_categories', 'task_steps'], true)) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    return (bool) $stmt->fetchColumn();
}

function tareas_validar_relaciones(PDO $pdo, int $prospectId, int $clientId): ?string
{
    if ($prospectId > 0 && !tareas_entity_exists($pdo, 'prospects', $prospectId)) {
        return 'El prospecto seleccionado no existe o ya no está disponible.';
    }
    if ($clientId > 0 && !tareas_entity_exists($pdo, 'clients', $clientId)) {
        return 'El cliente seleccionado no existe o ya no está disponible.';
    }
    return null;
}

function tareas_trim_manual_relation_name(?string $value): string
{
    $name = trim((string) $value);
    if ($name === '') {
        return '';
    }
    if (mb_strlen($name, 'UTF-8') > 190) {
        $name = mb_substr($name, 0, 190, 'UTF-8');
    }
    return $name;
}

function tareas_lookup_entity_id_from_text(PDO $pdo, string $table, string $raw): int
{
    $raw = trim($raw);
    if ($raw === '') {
        return 0;
    }
    if (!in_array($table, ['prospects', 'clients'], true) || !tareas_table_exists($pdo, $table)) {
        return 0;
    }

    if (preg_match('/^\s*#?\s*(\d+)\b/u', $raw, $matches)) {
        $id = (int) ($matches[1] ?? 0);
        if ($id > 0 && tareas_entity_exists($pdo, $table, $id)) {
            return $id;
        }
    }

    $where = ['LOWER(COALESCE(name, \'\')) = LOWER(:needle_name)', 'LOWER(COALESCE(email, \'\')) = LOWER(:needle_email)'];
    if (tareas_column_exists($pdo, $table, 'phone')) {
        $where[] = 'LOWER(COALESCE(phone, \'\')) = LOWER(:needle_phone)';
    }

    $sql = 'SELECT id FROM ' . $table . ' WHERE ' . implode(' OR ', $where) . ' ORDER BY id ASC LIMIT 2';
    $stmt = $pdo->prepare($sql);
    $params = [
        ':needle_name' => $raw,
        ':needle_email' => $raw,
    ];
    if (tareas_column_exists($pdo, $table, 'phone')) {
        $params[':needle_phone'] = $raw;
    }
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    if (count($rows) === 1) {
        return (int) ($rows[0] ?? 0);
    }

    return 0;
}

function tareas_resolver_relaciones_manual(PDO $pdo, int &$prospectId, int &$clientId, string &$relatedProspectName, string &$relatedClientName): void
{
    $prospectId = max(0, (int) $prospectId);
    $clientId = max(0, (int) $clientId);
    $relatedProspectName = tareas_trim_manual_relation_name($relatedProspectName);
    $relatedClientName = tareas_trim_manual_relation_name($relatedClientName);

    if ($prospectId <= 0 && $relatedProspectName !== '') {
        $resolvedProspectId = tareas_lookup_entity_id_from_text($pdo, 'prospects', $relatedProspectName);
        if ($resolvedProspectId > 0) {
            $prospectId = $resolvedProspectId;
            $relatedProspectName = '';
        }
    }

    if ($clientId <= 0 && $relatedClientName !== '') {
        $resolvedClientId = tareas_lookup_entity_id_from_text($pdo, 'clients', $relatedClientName);
        if ($resolvedClientId > 0) {
            $clientId = $resolvedClientId;
            $relatedClientName = '';
        }
    }

    if ($prospectId > 0) {
        $relatedProspectName = '';
    }
    if ($clientId > 0) {
        $relatedClientName = '';
    }
}

function tareas_validar_usuarios(PDO $pdo, array $userIds): ?string
{
    if ($userIds === []) {
        return null;
    }

    $placeholders = [];
    $params = [];
    foreach ($userIds as $idx => $userId) {
        $key = ':u' . $idx;
        $placeholders[] = $key;
        $params[$key] = (int) $userId;
    }

    $sql = 'SELECT COUNT(*) FROM users WHERE id IN (' . implode(', ', $placeholders) . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $count = (int) $stmt->fetchColumn();
    if ($count !== count($userIds)) {
        return 'Hay usuarios asignados que ya no existen. Refresca la lista e inténtalo de nuevo.';
    }
    return null;
}

function tareas_validar_grupos(PDO $pdo, array $groupIds): ?string
{
    if ($groupIds === []) {
        return null;
    }

    $placeholders = [];
    $params = [];
    foreach (array_values(array_unique(array_map('intval', $groupIds))) as $idx => $groupId) {
        if ($groupId <= 0) {
            continue;
        }
        $key = ':g' . $idx;
        $placeholders[] = $key;
        $params[$key] = $groupId;
    }
    if ($placeholders === []) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM groups WHERE id IN (' . implode(', ', $placeholders) . ')');
    $stmt->execute($params);
    if ((int) $stmt->fetchColumn() !== count($placeholders)) {
        return 'Hay grupos asignados que ya no existen. Refresca la lista e inténtalo de nuevo.';
    }
    return null;
}

function tareas_extraer_nuevas_etiquetas(?string $raw): array
{
    $value = trim((string) $raw);
    if ($value === '') {
        return [];
    }

    $parts = preg_split('/[\n,;]+/u', $value) ?: [];
    $result = [];
    foreach ($parts as $part) {
        $name = trim((string) $part);
        if ($name === '') {
            continue;
        }
        if (mb_strlen($name, 'UTF-8') > 80) {
            $name = mb_substr($name, 0, 80, 'UTF-8');
        }
        $key = mb_strtolower($name, 'UTF-8');
        $result[$key] = $name;
    }
    return array_values($result);
}

function tareas_generar_color_etiqueta(string $name): string
{
    $palette = ['#2563EB', '#7C3AED', '#059669', '#DC2626', '#D97706', '#0D9488', '#475569', '#DB2777'];
    $hash = abs((int) crc32(mb_strtolower($name, 'UTF-8')));
    return $palette[$hash % count($palette)];
}

function tareas_upsert_etiqueta(PDO $pdo, string $name): int
{
    $stmtFind = $pdo->prepare('SELECT id FROM task_labels WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $stmtFind->execute([':name' => $name]);
    $existingId = (int) ($stmtFind->fetchColumn() ?: 0);
    if ($existingId > 0) {
        return $existingId;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $color = tareas_generar_color_etiqueta($name);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO task_labels (name, color) VALUES (:name, :color)');
        $stmt->execute([':name' => $name, ':color' => $color]);
        $stmtFind->execute([':name' => $name]);
        return (int) ($stmtFind->fetchColumn() ?: 0);
    }

    $stmt = $pdo->prepare('INSERT INTO task_labels (name, color) VALUES (:name, :color) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $stmt->execute([':name' => $name, ':color' => $color]);
    $id = (int) $pdo->lastInsertId();
    if ($id > 0) {
        return $id;
    }
    $stmtFind->execute([':name' => $name]);
    return (int) ($stmtFind->fetchColumn() ?: 0);
}

function tareas_sync_etiquetas(PDO $pdo, int $taskId, array $labelIds, array $newLabelNames): void
{
    $finalIds = [];
    foreach ($labelIds as $labelId) {
        $labelId = (int) $labelId;
        if ($labelId > 0) {
            $finalIds[$labelId] = $labelId;
        }
    }
    foreach ($newLabelNames as $labelName) {
        $id = tareas_upsert_etiqueta($pdo, $labelName);
        if ($id > 0) {
            $finalIds[$id] = $id;
        }
    }

    $stmtDelete = $pdo->prepare('DELETE FROM task_label_assignments WHERE task_id = :task_id');
    $stmtDelete->execute([':task_id' => $taskId]);

    if ($finalIds === []) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmtInsert = $pdo->prepare('INSERT OR IGNORE INTO task_label_assignments (task_id, label_id) VALUES (:task_id, :label_id)');
    } else {
        $stmtInsert = $pdo->prepare('INSERT INTO task_label_assignments (task_id, label_id) VALUES (:task_id, :label_id) ON DUPLICATE KEY UPDATE id = id');
    }

    foreach (array_values($finalIds) as $labelId) {
        $stmtInsert->execute([
            ':task_id' => $taskId,
            ':label_id' => (int) $labelId,
        ]);
    }
}

function tareas_sync_asignados(PDO $pdo, int $taskId, array $assigneeIds): void
{
    $finalIds = [];
    foreach ($assigneeIds as $userId) {
        $userId = (int) $userId;
        if ($userId > 0) {
            $finalIds[$userId] = $userId;
        }
    }

    $stmtDelete = $pdo->prepare('DELETE FROM task_assignments WHERE task_id = :task_id');
    $stmtDelete->execute([':task_id' => $taskId]);

    if ($finalIds === []) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmtInsert = $pdo->prepare("INSERT OR IGNORE INTO task_assignments (task_id, user_id, assignment_source) VALUES (:task_id, :user_id, 'manual')");
    } else {
        $stmtInsert = $pdo->prepare("INSERT INTO task_assignments (task_id, user_id, assignment_source) VALUES (:task_id, :user_id, 'manual') ON DUPLICATE KEY UPDATE id = id");
    }

    foreach (array_values($finalIds) as $userId) {
        $stmtInsert->execute([
            ':task_id' => $taskId,
            ':user_id' => (int) $userId,
        ]);
    }

    // El editor no puede confirmar una asignación que no haya quedado
    // persistida. Así evitamos que una sesión muestre una selección local que
    // otras personas no podrán leer.
    $stmtVerify = $pdo->prepare('
        SELECT user_id
        FROM task_assignments
        WHERE task_id = :task_id
        ORDER BY user_id ASC
    ');
    $stmtVerify->execute([':task_id' => $taskId]);
    $persistedIds = array_values(array_unique(array_map(
        static fn($value): int => (int) $value,
        $stmtVerify->fetchAll(PDO::FETCH_COLUMN) ?: []
    )));
    $expectedIds = array_values($finalIds);
    sort($persistedIds, SORT_NUMERIC);
    sort($expectedIds, SORT_NUMERIC);
    if ($persistedIds !== $expectedIds) {
        throw new RuntimeException('No se pudieron guardar todos los usuarios asignados a la tarea.');
    }
}

/**
 * Expande los grupos elegidos y guarda exclusivamente usuarios asignados.
 * Un grupo es solo un atajo de selección en el formulario: la tarea nunca
 * queda vinculada al grupo ni cambia si posteriormente cambia su composición.
 *
 * @return array<int,int> Identificadores efectivos de miembros de la tarea.
 */
function tareas_sync_miembros(PDO $pdo, int $taskId, array $manualAssigneeIds, array $groupIds): array
{
    $manualIds = tareas_parse_int_list($manualAssigneeIds);
    $groupIds = tareas_parse_int_list($groupIds);

    $groupMembers = [];
    if ($groupIds !== []) {
        $placeholders = [];
        $params = [];
        foreach ($groupIds as $idx => $groupId) {
            $key = ':group_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $groupId;
        }
        $stmtMembers = $pdo->prepare('SELECT id FROM users WHERE group_id IN (' . implode(', ', $placeholders) . ')');
        $stmtMembers->execute($params);
        foreach ($stmtMembers->fetchAll(PDO::FETCH_COLUMN) ?: [] as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $groupMembers[$userId] = $userId;
            }
        }
    }

    $manualMap = [];
    foreach ($manualIds as $userId) {
        $manualMap[$userId] = $userId;
    }
    $effectiveIds = $manualMap + $groupMembers;

    // Limpia el vínculo experimental de grupo de versiones anteriores. La
    // fuente de verdad de la asignación es siempre task_assignments.
    if (tareas_table_exists($pdo, 'task_group_assignments')) {
        $pdo->prepare('DELETE FROM task_group_assignments WHERE task_id = :task_id')->execute([':task_id' => $taskId]);
    }

    $effectiveIds = array_values($effectiveIds);
    tareas_sync_asignados($pdo, $taskId, $effectiveIds);
    return $effectiveIds;
}

function tareas_usuario_puede_operar(PDO $pdo, int $taskId, int $userId): bool
{
    if ($taskId <= 0 || $userId <= 0) {
        return false;
    }

    if (tareas_usuario_es_administrador($pdo, $userId)) {
        return true;
    }

    $stmt = $pdo->prepare('SELECT created_by_user_id FROM tasks WHERE id = :task_id LIMIT 1');
    $stmt->execute([':task_id' => $taskId]);
    if ((int) ($stmt->fetchColumn() ?: 0) === $userId) {
        return true;
    }
    if (!tareas_table_exists($pdo, 'task_assignments')) {
        return false;
    }
    $memberStmt = $pdo->prepare('SELECT 1 FROM task_assignments WHERE task_id = :task_id AND user_id = :user_id LIMIT 1');
    $memberStmt->execute([':task_id' => $taskId, ':user_id' => $userId]);
    return (bool) $memberStmt->fetchColumn();
}

function tareas_usuario_es_administrador(PDO $pdo, int $userId): bool
{
    if ($userId <= 0 || !tareas_table_exists($pdo, 'groups')) {
        return false;
    }

    try {
        $stmt = $pdo->prepare('SELECT g.name FROM users u LEFT JOIN groups g ON g.id = u.group_id WHERE u.id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        $groupName = strtolower(trim((string) ($stmt->fetchColumn() ?: '')));
        return in_array($groupName, ['administrador', 'admin', 'administrator'], true);
    } catch (Throwable) {
        return false;
    }
}

function tareas_requerir_miembro_operativo(PDO $pdo, int $taskId, int $userId): ?string
{
    if ($userId <= 0) {
        return 'Sesión no válida.';
    }
    return tareas_usuario_puede_operar($pdo, $taskId, $userId)
        ? null
        : 'Esta tarea es de solo lectura hasta que seas creador o miembro asignado.';
}

function tareas_table_exists(PDO $pdo, string $table): bool
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (function_exists('table_exists')) {
        return table_exists($pdo, $driver, $table);
    }
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :table");
        $stmt->execute([':table' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table');
    $stmt->execute([':table' => $table]);
    return (int) $stmt->fetchColumn() > 0;
}

function tareas_column_exists(PDO $pdo, string $table, string $column): bool
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (function_exists('column_exists')) {
        return column_exists($pdo, $driver, $table, $column);
    }
    if ($driver === 'sqlite') {
        $safeTable = str_replace('"', '""', $table);
        foreach ($pdo->query('PRAGMA table_info("' . $safeTable . '")')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((string) ($row['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column');
    $stmt->execute([':table' => $table, ':column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function tareas_normalizar_tipo(?string $value): string
{
    $kind = strtolower(trim((string) $value));
    return $kind === 'project' ? 'project' : 'standard';
}

function tareas_subtasks_stats(PDO $pdo, int $taskId): array
{
    if ($taskId <= 0 || !tareas_table_exists($pdo, 'task_subtasks')) {
        return ['total' => 0, 'done' => 0, 'percent' => 0];
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN is_done = 1 THEN 1 ELSE 0 END) AS done FROM task_subtasks WHERE task_id = :task_id');
    $stmt->execute([':task_id' => $taskId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $total = max(0, (int) ($row['total'] ?? 0));
    $done = max(0, (int) ($row['done'] ?? 0));
    if ($done > $total) {
        $done = $total;
    }
    $percent = $total > 0 ? (int) floor(($done * 100) / $total) : 0;
    return ['total' => $total, 'done' => $done, 'percent' => $percent];
}

function tareas_sync_project_status(PDO $pdo, int $taskId): void
{
    if ($taskId <= 0 || !tareas_table_exists($pdo, 'task_subtasks') || !tareas_column_exists($pdo, 'tasks', 'task_kind')) {
        return;
    }
    $stmt = $pdo->prepare('SELECT task_kind FROM tasks WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $taskId]);
    $kind = tareas_normalizar_tipo((string) ($stmt->fetchColumn() ?: 'standard'));
    if ($kind !== 'project') {
        return;
    }

    $stats = tareas_subtasks_stats($pdo, $taskId);
    $newStatus = 'por_hacer';
    if ($stats['total'] > 0 && $stats['done'] >= $stats['total']) {
        $newStatus = 'realizada';
    } elseif ($stats['done'] > 0) {
        $newStatus = 'en_progreso';
    }
    $stepId = tareas_resolver_step_id_por_status($pdo, $newStatus);
    $update = $pdo->prepare('UPDATE tasks SET status = :status, step_id = :step_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $update->execute([
        ':status' => $newStatus,
        ':step_id' => $stepId > 0 ? $stepId : null,
        ':id' => $taskId,
    ]);
}

function tareas_recopilar_usuarios_relacionados(PDO $pdo, int $taskId): array
{
    if ($taskId <= 0 || !tareas_entity_exists($pdo, 'tasks', $taskId)) {
        return [];
    }

    $userIds = [];

    $stmtTask = $pdo->prepare('
        SELECT t.created_by_user_id, t.client_id, p.client_id AS prospect_client_id
        FROM tasks t
        LEFT JOIN prospects p ON p.id = t.prospect_id
        WHERE t.id = :id
        LIMIT 1
    ');
    $stmtTask->execute([':id' => $taskId]);
    $taskRow = $stmtTask->fetch(PDO::FETCH_ASSOC) ?: [];

    $creatorId = (int) ($taskRow['created_by_user_id'] ?? 0);
    if ($creatorId > 0) {
        $userIds[$creatorId] = $creatorId;
    }

    if (tareas_table_exists($pdo, 'task_assignments')) {
        $stmtDirect = $pdo->prepare('SELECT user_id FROM task_assignments WHERE task_id = :task_id');
        $stmtDirect->execute([':task_id' => $taskId]);
        foreach ($stmtDirect->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $userIds[$userId] = $userId;
            }
        }
    }

    $resolvedClientId = (int) ($taskRow['client_id'] ?? 0);
    if ($resolvedClientId <= 0) {
        $resolvedClientId = (int) ($taskRow['prospect_client_id'] ?? 0);
    }
    if ($resolvedClientId > 0 && tareas_table_exists($pdo, 'client_staff_assignments')) {
        $stmtCascade = $pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id');
        $stmtCascade->execute([':client_id' => $resolvedClientId]);
        foreach ($stmtCascade->fetchAll(PDO::FETCH_COLUMN) as $userIdRaw) {
            $userId = (int) $userIdRaw;
            if ($userId > 0) {
                $userIds[$userId] = $userId;
            }
        }
    }

    return array_values($userIds);
}

/** @return array<int, array{id:int,name:string,email:string}> */
function tareas_cargar_destinatarios_email(PDO $pdo, array $userIds): array
{
    $ids = [];
    foreach ($userIds as $userId) {
        $userId = (int) $userId;
        if ($userId > 0) {
            $ids[$userId] = $userId;
        }
    }
    if ($ids === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    try {
        $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE id IN ({$placeholders})");
        $stmt->execute(array_values($ids));
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $out[(int) ($row['id'] ?? 0)] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => trim((string) ($row['name'] ?? '')),
                'email' => $email,
            ];
        }
        return $out;
    } catch (Throwable) {
        return [];
    }
}

function tareas_encolar_notificacion_email(PDO $pdo, array $recipient, string $title, string $detail, string $href, ?int $taskId): void
{
    $toEmail = strtolower(trim((string) ($recipient['email'] ?? '')));
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return;
    }

    require_once dirname(__DIR__, 2) . '/src/Mail/smtp_mailer.php';
    require_once dirname(__DIR__, 2) . '/src/Mail/smtp_mailer.php';
    require_once dirname(__DIR__, 2) . '/src/Mail/system_mail_template.php';
    require_once dirname(__DIR__, 2) . '/helpers.php';

    if (function_exists('smtp_mailer_is_available') && !smtp_mailer_is_available($pdo)) {
        return;
    }

    $absoluteHref = app_absolute_url($href, $pdo);
    $taskLabel = $taskId && $taskId > 0 ? '#' . $taskId : 'Sin referencia';
    $textBody = $title . "\n\n" . $detail . "\n\nTarea: " . $taskLabel . "\nAbrir: " . $absoluteHref;
    $htmlBody = system_mail_render($pdo, [
        'eyebrow' => 'Tareas CRM',
        'title' => $title,
        'lead' => $detail,
        'accent' => '#2563eb',
        'accent_soft' => '#eff6ff',
        'cta_label' => 'Abrir tarea en el CRM',
        'cta_url' => $absoluteHref,
        'summary_rows' => [
            ['label' => 'Tarea', 'value' => $taskLabel],
        ],
        'footer_text' => 'Esta notificación se generó por una actualización operativa de tareas.',
    ]);

    try {
        smtp_mailer_transactional_send(
            $pdo,
            $toEmail,
            '[' . APP_NAME . '] ' . mb_substr($title, 0, 140, 'UTF-8'),
            $textBody,
            $htmlBody,
            trim((string) ($recipient['name'] ?? '')) ?: null
        );
    } catch (Throwable $e) {
        error_log('[tasks-mail] No se pudo encolar notificación: ' . $e->getMessage());
    }
}

function tareas_push_notificaciones(
    PDO $pdo,
    array $userIds,
    string $type,
    string $title,
    string $detail,
    string $href,
    ?int $taskId = null,
    int $actorUserId = 0,
    string $delivery = 'in_app'
): void {
    $cleanUsers = [];
    foreach ($userIds as $candidate) {
        $userId = (int) $candidate;
        if ($userId <= 0) {
            continue;
        }
        if ($actorUserId > 0 && $userId === $actorUserId) {
            continue;
        }
        $cleanUsers[$userId] = $userId;
    }
    if ($cleanUsers === []) {
        return;
    }

    $title = trim($title);
    $detail = trim($detail);
    $href = trim($href);
    $type = trim($type) !== '' ? trim($type) : 'task_update';

    if ($title === '') {
        $title = 'Actualización de tarea';
    }
    if ($detail === '') {
        $detail = 'Se registró una actualización en una tarea.';
    }
    if ($href === '') {
        $href = 'router.php?view=tareas';
    }

    $legacyStmt = null;
    if (tareas_table_exists($pdo, 'task_notifications')) {
        $legacyStmt = $pdo->prepare('
            INSERT INTO task_notifications (
                user_id, task_id, type, title, detail, href, created_by_user_id, is_read, created_at
            ) VALUES (
                :user_id, :task_id, :type, :title, :detail, :href, :created_by_user_id, 0, CURRENT_TIMESTAMP
            )
        ');
    }

    foreach ($cleanUsers as $userId) {
        $fullMessage = $title;
        $detailPreview = mb_substr($detail, 0, 180, 'UTF-8');
        if ($detailPreview !== '') {
            $fullMessage .= ': ' . $detailPreview;
        }

        if (function_exists('core_notify')) {
            core_notify($userId, mb_substr($fullMessage, 0, 255, 'UTF-8'), 'info', mb_substr($href, 0, 255, 'UTF-8'), [
                'source' => 'task:' . $type,
                'task_id' => $taskId && $taskId > 0 ? $taskId : null,
                'delivery' => $delivery,
                'email_summary_rows' => [
                    ['label' => 'Tarea', 'value' => $title],
                    ['label' => 'Referencia', 'value' => $taskId && $taskId > 0 ? '#' . $taskId : 'Sin ID'],
                ],
                'email_detail_label' => 'Actualización',
                'email_detail' => $detail,
            ]);
        }

        if ($legacyStmt !== null) {
            $legacyStmt->execute([
                ':user_id' => $userId,
                ':task_id' => $taskId && $taskId > 0 ? $taskId : null,
                ':type' => $type,
                ':title' => mb_substr($title, 0, 150, 'UTF-8'),
                ':detail' => mb_substr($detail, 0, 300, 'UTF-8'),
                ':href' => mb_substr($href, 0, 255, 'UTF-8'),
                ':created_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ]);
        }
    }
}
