<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/public/status.php - Estado público (salud) del módulo.
// Autocontenido: no asume bootstrap del router (regla EXTERNAL_DEV_GUIDE §2.2).

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $__db) {
        if (is_file($__db)) { require_once $__db; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'recursos_humanos', 'version' => '1.0.0', 'time' => date('c')];
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $out['empleados_activos'] = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'activo'")->fetchColumn();
        $out['departamentos'] = (int)$pdo->query('SELECT COUNT(*) FROM rrhh_departamentos WHERE activo = 1')->fetchColumn();
        $out['db'] = 'ok';
    } else {
        $out['db'] = 'unavailable';
    }
} catch (Throwable $e) {
    $out['ok'] = false;
    $out['db'] = 'error';
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
