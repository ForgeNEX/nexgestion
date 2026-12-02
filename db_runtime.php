<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// db_runtime.php - Conexión PDO ligera sin bootstrap de esquema ni migraciones.

require_once __DIR__ . '/config.php';

if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'];
    return;
}

$driver = DB_DRIVER;

try {
    if ($driver === 'mysql') {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } else {
        $dbFile = DB_PATH;
        $pdo = new PDO('sqlite:' . $dbFile);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("PRAGMA foreign_keys = ON;");
    }

    $GLOBALS['pdo'] = $pdo;
} catch (PDOException $e) {
    error_log('Error de base de datos: ' . $e->getMessage());
    die('Error de conexión a la base de datos.');
}
