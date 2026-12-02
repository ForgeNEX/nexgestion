<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/notas/bulk_delete.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$rawIds = trim((string) ($_POST['note_ids'] ?? ''));
if ($rawIds === '') {
    return ['ok' => false, 'error' => 'No se seleccionaron notas para eliminación masiva.'];
}

$ids = array_values(array_unique(array_filter(array_map(static function ($value): int {
    return (int) trim((string) $value);
}, explode(',', $rawIds)), static function (int $id): bool {
    return $id > 0;
})));

if (empty($ids)) {
    return ['ok' => false, 'error' => 'Selección inválida para eliminar notas.'];
}

try {
    $trash = new TrashService($pdo);
    $actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    foreach ($ids as $id) {
        $result = $trash->trash('note', (int) $id, $actorId);
        if (!(bool) ($result['ok'] ?? false) && !str_contains(strtolower((string) ($result['error'] ?? '')), 'ya está en la papelera')) {
            return $result;
        }
    }
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error en eliminación masiva de notas: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron eliminar las notas seleccionadas.'];
}
