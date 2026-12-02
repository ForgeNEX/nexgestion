<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos/bulk_delete.php - Eliminar prospectos en lote

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$raw_ids = trim((string) ($_POST['prospect_ids'] ?? ''));
if ($raw_ids === '') {
    return ['ok' => false, 'error' => 'No se seleccionaron prospectos para eliminar.'];
}

$prospect_ids = array_values(array_unique(array_filter(array_map(static function ($value): int {
    return (int) trim((string) $value);
}, explode(',', $raw_ids)), static function (int $id): bool {
    return $id > 0;
})));

if (empty($prospect_ids)) {
    return ['ok' => false, 'error' => 'Selección inválida para eliminación masiva.'];
}

try {
    $trash = new TrashService($pdo);
    $actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    foreach ($prospect_ids as $prospectId) {
        $result = $trash->trash('prospect', (int) $prospectId, $actorId);
        if (!(bool) ($result['ok'] ?? false) && !str_contains(strtolower((string) ($result['error'] ?? '')), 'ya está en la papelera')) {
            return $result;
        }
    }
    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error en eliminación masiva de prospectos: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron eliminar los prospectos seleccionados.'];
}
