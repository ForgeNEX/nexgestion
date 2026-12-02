<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

if (!function_exists('tareas_entity_lookup_table_exists')) {
    function tareas_entity_lookup_table_exists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table');
        $stmt->execute([':table' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}

if (!function_exists('tareas_entity_lookup_column_exists')) {
    function tareas_entity_lookup_column_exists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column');
        $stmt->execute([
            ':table' => $table,
            ':column' => $column,
        ]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}

$entity = strtolower(trim((string) ($_GET['entity'] ?? '')));
$query = trim((string) ($_GET['q'] ?? ''));
$limit = (int) ($_GET['limit'] ?? 12);
$limit = max(5, min(20, $limit));

$table = $entity === 'client' ? 'clients' : ($entity === 'prospect' ? 'prospects' : '');
if ($table === '') {
    return ['ok' => false, 'error' => 'Entidad no válida.', 'items' => []];
}

if (!tareas_entity_lookup_table_exists($pdo, $table)) {
    return ['ok' => true, 'error' => null, 'items' => []];
}

$hasPhone = tareas_entity_lookup_column_exists($pdo, $table, 'phone');
$phoneSelect = $hasPhone ? 'phone' : 'NULL AS phone';

$sql = "
    SELECT id, COALESCE(name, '') AS name, COALESCE(email, '') AS email, {$phoneSelect}
    FROM {$table}
";
$params = [];
if ($query !== '') {
    $sql .= "
        WHERE name LIKE :needle_name
           OR email LIKE :needle_email
           " . ($hasPhone ? 'OR phone LIKE :needle_phone' : '') . "
           OR CAST(id AS CHAR) LIKE :needle_id
    ";
    $params[':needle_name'] = '%' . $query . '%';
    $params[':needle_email'] = '%' . $query . '%';
    if ($hasPhone) {
        $params[':needle_phone'] = '%' . $query . '%';
    }
    $params[':needle_id'] = $query . '%';
}
$sql .= ' ORDER BY name ASC, id ASC LIMIT ' . $limit;

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $items = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $phone = trim((string) ($row['phone'] ?? ''));
        $label = '#' . $id . ' · ' . ($name !== '' ? $name : ('Sin nombre #' . $id));
        if ($email !== '') {
            $label .= ' · ' . $email;
        }
        if ($phone !== '') {
            $label .= ' · ' . $phone;
        }
        $items[] = [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'label' => $label,
        ];
    }

    return ['ok' => true, 'error' => null, 'items' => $items];
} catch (Throwable $e) {
    error_log('Error en tareas/entity_lookup: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar sugerencias.', 'items' => []];
}
