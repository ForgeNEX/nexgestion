<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_guard.php';
$guard = gastos_action_bootstrap(__FILE__, ['gastos_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$categoryId = (int) ($_POST['category_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$type = strtolower(trim((string) ($_POST['type'] ?? 'gasto')));
$color = trim((string) ($_POST['color'] ?? '#6B7280'));
$icon = trim((string) ($_POST['icon'] ?? 'tag'));
$sortOrder = (int) ($_POST['sort_order'] ?? 100);
$isActive = isset($_POST['is_active']) ? ((int) $_POST['is_active'] === 1 ? 1 : 0) : 1;
$createdBy = gastos_current_user_id();

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la categoria es obligatorio.'];
}

$allowedTypes = ['gasto', 'ingreso', 'transferencia', 'ambos'];
if (!in_array($type, $allowedTypes, true)) {
    return ['ok' => false, 'error' => 'El tipo de categoria no es valido.'];
}

if ($color === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#6B7280';
}
if ($icon === '') {
    $icon = 'tag';
}

try {
    if ($categoryId > 0) {
        $existingStmt = $pdo->prepare('SELECT id, is_system FROM expenses_categories WHERE id = :id LIMIT 1');
        $existingStmt->execute([':id' => $categoryId]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            return ['ok' => false, 'error' => 'La categoria indicada no existe.'];
        }

        if ((int) ($existing['is_system'] ?? 0) === 1 && $isActive === 0) {
            return ['ok' => false, 'error' => 'No puedes desactivar una categoria del sistema.'];
        }

        $update = $pdo->prepare('
            UPDATE expenses_categories
            SET name = :name,
                type = :type,
                color = :color,
                icon = :icon,
                is_active = :is_active,
                sort_order = :sort_order,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':name' => mb_substr($name, 0, 120, 'UTF-8'),
            ':type' => $type,
            ':color' => $color,
            ':icon' => mb_substr($icon, 0, 40, 'UTF-8'),
            ':is_active' => $isActive,
            ':sort_order' => $sortOrder,
            ':id' => $categoryId,
        ]);

        return ['ok' => true];
    }

    $insert = $pdo->prepare('
        INSERT INTO expenses_categories (
            name,
            type,
            color,
            icon,
            is_system,
            is_active,
            sort_order,
            created_by,
            created_at,
            updated_at
        ) VALUES (
            :name,
            :type,
            :color,
            :icon,
            0,
            :is_active,
            :sort_order,
            :created_by,
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
    ');
    $insert->execute([
        ':name' => mb_substr($name, 0, 120, 'UTF-8'),
        ':type' => $type,
        ':color' => $color,
        ':icon' => mb_substr($icon, 0, 40, 'UTF-8'),
        ':is_active' => $isActive,
        ':sort_order' => $sortOrder,
        ':created_by' => $createdBy,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error gastos save_category: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la categoria.'];
}
