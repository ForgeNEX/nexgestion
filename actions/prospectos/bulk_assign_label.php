<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos/bulk_assign_label.php - Asignar etiqueta a múltiples prospectos

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$raw_ids = trim((string) ($_POST['prospect_ids'] ?? ''));
$label_id = (int) ($_POST['label_id'] ?? 0);

if ($raw_ids === '') {
    return ['ok' => false, 'error' => 'No se seleccionaron prospectos para etiquetar.'];
}

$prospect_ids = array_values(array_unique(array_filter(array_map(static function ($value): int {
    return (int) trim((string) $value);
}, explode(',', $raw_ids)), static function (int $id): bool {
    return $id > 0;
})));

if (empty($prospect_ids)) {
    return ['ok' => false, 'error' => 'Selección inválida para etiquetado masivo.'];
}

if ($label_id <= 0) {
    return ['ok' => false, 'error' => 'Debes seleccionar una etiqueta para asignar en lote.'];
}

try {
    $checkLabel = $pdo->prepare('SELECT COUNT(*) FROM prospect_labels WHERE id = :id');
    $checkLabel->execute([':id' => $label_id]);
    if ((int) $checkLabel->fetchColumn() <= 0) {
        return ['ok' => false, 'error' => 'La etiqueta seleccionada no existe.'];
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $assign_stmt = $pdo->prepare("
            INSERT INTO prospect_label_assignments (prospect_id, label_id)
            VALUES (:prospect_id, :label_id)
            ON CONFLICT(prospect_id, label_id) DO NOTHING
        ");
    } else {
        $assign_stmt = $pdo->prepare("
            INSERT INTO prospect_label_assignments (prospect_id, label_id)
            VALUES (:prospect_id, :label_id)
            ON DUPLICATE KEY UPDATE label_id = VALUES(label_id)
        ");
    }

    foreach ($prospect_ids as $prospect_id) {
        $assign_stmt->execute([
            ':prospect_id' => $prospect_id,
            ':label_id' => $label_id,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al asignar etiqueta masiva en prospectos: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo completar la asignación masiva de etiqueta.'];
}
