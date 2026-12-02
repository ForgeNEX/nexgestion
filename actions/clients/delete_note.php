<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/delete_note.php - Eliminar nota de cliente

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$note_id = (int) ($_POST['note_id'] ?? 0);

if ($note_id <= 0) {
    return ['ok' => false, 'error' => 'Nota inválida.'];
}

try {
    $stmt = $pdo->prepare("DELETE FROM client_notes WHERE id = :id");
    $stmt->execute([':id' => $note_id]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al eliminar nota de cliente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la nota.'];
}
