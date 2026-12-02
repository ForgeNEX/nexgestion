<?php

declare(strict_types=1);

/**
 * Informe de solo lectura para revisar tareas automáticas duplicadas.
 *
 * Uso:
 *   php bin/audit_automated_task_duplicates.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once dirname(__DIR__) . '/db_runtime.php';

/** @var PDO $pdo */
$stmt = $pdo->query("
    SELECT id, title, description, status, priority, due_at,
           client_id, prospect_id, source_type, source_id, created_at
    FROM tasks
    WHERE LOWER(COALESCE(status, '')) NOT IN ('realizada', 'completada')
    ORDER BY id ASC
");
$rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$groups = [];
foreach ($rows as $row) {
    $sourceType = strtolower(trim((string) ($row['source_type'] ?? '')));
    $sourceId = (int) ($row['source_id'] ?? 0);
    if ($sourceType !== '' && $sourceId > 0) {
        $key = 'source:' . $sourceType . ':' . $sourceId;
    } else {
        $title = strtolower(trim((string) ($row['title'] ?? '')));
        $title = preg_replace('/\s+/u', ' ', $title) ?: $title;
        $clientId = (int) ($row['client_id'] ?? 0);
        $prospectId = (int) ($row['prospect_id'] ?? 0);
        $key = 'legacy:' . $clientId . ':' . $prospectId . ':' . $title;
    }
    $groups[$key][] = $row;
}

$duplicates = [];
foreach ($groups as $key => $items) {
    if (count($items) < 2) {
        continue;
    }
    $duplicates[] = [
        'identity' => $key,
        'count' => count($items),
        'tasks' => array_map(static function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'priority' => (string) ($row['priority'] ?? ''),
                'due_at' => $row['due_at'] ?? null,
                'source_type' => $row['source_type'] ?? null,
                'source_id' => isset($row['source_id']) ? (int) $row['source_id'] : null,
                'created_at' => $row['created_at'] ?? null,
            ];
        }, $items),
    ];
}

echo json_encode([
    'ok' => true,
    'read_only' => true,
    'open_tasks_scanned' => count($rows),
    'duplicate_groups' => count($duplicates),
    'duplicate_tasks' => array_sum(array_map(static fn(array $group): int => (int) $group['count'], $duplicates)),
    'groups' => $duplicates,
    'generated_at' => date('Y-m-d H:i:s'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
