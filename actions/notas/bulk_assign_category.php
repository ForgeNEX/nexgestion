<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/notas/bulk_assign_category.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';

$rawIds = trim((string) ($_POST['note_ids'] ?? ''));
$category = notas_categoria_normalizada($_POST['category'] ?? '');

if ($rawIds === '') {
    return ['ok' => false, 'error' => 'No se seleccionaron notas para categorización masiva.'];
}
if ($category === '') {
    return ['ok' => false, 'error' => 'Debes indicar una categoría para la edición masiva.'];
}

$ids = array_values(array_unique(array_filter(array_map(static function ($value): int {
    return (int) trim((string) $value);
}, explode(',', $rawIds)), static function (int $id): bool {
    return $id > 0;
})));

if (empty($ids)) {
    return ['ok' => false, 'error' => 'Selección inválida para editar categoría.'];
}

try {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "UPDATE core_notes SET category = ?, updated_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders)";
    $stmt = $pdo->prepare($sql);
    $params = array_merge([$category], $ids);
    $stmt->execute($params);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error en categorización masiva de notas: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la categoría de las notas seleccionadas.'];
}
