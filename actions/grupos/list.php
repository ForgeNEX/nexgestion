<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/grupos/list.php - Lógica para listar grupos

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

try {
    $stmt = $pdo->query("SELECT * FROM groups ORDER BY id ASC");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error al listar grupos: " . $e->getMessage());
    $groups = [];
}

return $groups;
