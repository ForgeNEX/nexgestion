<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/bulk_assign_tag.php - Asignar etiqueta a múltiples clientes

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$raw_ids = trim((string) ($_POST['client_ids'] ?? ''));
$tag_id = (int) ($_POST['tag_id'] ?? 0);
$new_tag_name = trim((string) ($_POST['new_tag_name'] ?? ''));
$new_tag_color = trim((string) ($_POST['new_tag_color'] ?? '#3B82F6'));

if ($raw_ids === '') {
    return ['ok' => false, 'error' => 'No se seleccionaron clientes para etiquetar.'];
}

$client_ids = array_values(array_unique(array_filter(array_map(static function ($value): int {
    return (int) trim((string) $value);
}, explode(',', $raw_ids)), static function (int $id): bool {
    return $id > 0;
})));

if (empty($client_ids)) {
    return ['ok' => false, 'error' => 'Selección inválida para etiquetado masivo.'];
}

if ($tag_id <= 0 && $new_tag_name === '') {
    return ['ok' => false, 'error' => 'Debes seleccionar o crear una etiqueta para asignar en lote.'];
}

if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $new_tag_color)) {
    $new_tag_color = '#3B82F6';
}

try {
    if ($tag_id <= 0) {
        $find_stmt = $pdo->prepare("SELECT id FROM client_tags WHERE LOWER(name) = LOWER(:name) LIMIT 1");
        $find_stmt->execute([':name' => $new_tag_name]);
        $existing_tag_id = (int) $find_stmt->fetchColumn();
        if ($existing_tag_id > 0) {
            $tag_id = $existing_tag_id;
        } else {
            $insert_tag_stmt = $pdo->prepare("
                INSERT INTO client_tags (name, color)
                VALUES (:name, :color)
            ");
            $insert_tag_stmt->execute([
                ':name' => $new_tag_name,
                ':color' => $new_tag_color,
            ]);
            $tag_id = (int) $pdo->lastInsertId();
        }
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $assign_stmt = $pdo->prepare("
            INSERT INTO client_tag_assignments (client_id, tag_id)
            VALUES (:client_id, :tag_id)
            ON CONFLICT(client_id, tag_id) DO NOTHING
        ");
    } else {
        $assign_stmt = $pdo->prepare("
            INSERT INTO client_tag_assignments (client_id, tag_id)
            VALUES (:client_id, :tag_id)
            ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)
        ");
    }

    foreach ($client_ids as $client_id) {
        $assign_stmt->execute([
            ':client_id' => $client_id,
            ':tag_id' => $tag_id,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al asignar etiqueta masiva: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo completar la asignación masiva de etiqueta.'];
}
