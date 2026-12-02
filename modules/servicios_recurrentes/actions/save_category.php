<?php
require_once __DIR__ . '/_guard.php';
$guard = servicios_recurrentes_action_bootstrap(__FILE__, ['servicios_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/actions/save_category.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';

$categoryId = (int) ($_POST['category_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$renewalDays = (int) ($_POST['renewal_days'] ?? 365);
$isActive = isset($_POST['is_active']) && (int) $_POST['is_active'] === 1 ? 1 : 0;
$sortOrder = (int) ($_POST['sort_order'] ?? 100);

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la categoría es obligatorio.'];
}
if ($renewalDays < 1 || $renewalDays > 3650) {
    return ['ok' => false, 'error' => 'Los días de renovación deben estar entre 1 y 3650.'];
}

try {
    if ($categoryId > 0) {
        $update = $pdo->prepare('
            UPDATE recurrent_service_categories
            SET name = :name,
                renewal_days = :renewal_days,
                is_active = :is_active,
                sort_order = :sort_order,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':name' => mb_substr($name, 0, 120, 'UTF-8'),
            ':renewal_days' => $renewalDays,
            ':is_active' => $isActive,
            ':sort_order' => $sortOrder,
            ':id' => $categoryId,
        ]);
    } else {
        $insert = $pdo->prepare('
            INSERT INTO recurrent_service_categories (
                name,
                renewal_days,
                is_active,
                sort_order,
                created_at,
                updated_at
            ) VALUES (
                :name,
                :renewal_days,
                :is_active,
                :sort_order,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            )
        ');
        $insert->execute([
            ':name' => mb_substr($name, 0, 120, 'UTF-8'),
            ':renewal_days' => $renewalDays,
            ':is_active' => $isActive,
            ':sort_order' => $sortOrder,
        ]);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_category servicios_recurrentes: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la categoría.'];
}
