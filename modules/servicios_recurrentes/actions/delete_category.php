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

// modules/servicios_recurrentes/actions/delete_category.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';

$categoryId = (int) ($_POST['category_id'] ?? 0);
if ($categoryId <= 0) {
    return ['ok' => false, 'error' => 'Categoría inválida.'];
}

try {
    $inUseStmt = $pdo->prepare('SELECT COUNT(*) FROM recurrent_services WHERE category_id = :category_id');
    $inUseStmt->execute([':category_id' => $categoryId]);
    $inUse = (int) $inUseStmt->fetchColumn();
    if ($inUse > 0) {
        return ['ok' => false, 'error' => 'No se puede eliminar una categoría con servicios asociados.'];
    }

    $delete = $pdo->prepare('DELETE FROM recurrent_service_categories WHERE id = :id');
    $delete->execute([':id' => $categoryId]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error delete_category servicios_recurrentes: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la categoría.'];
}
