<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json; charset=utf-8');

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_simulador.ver', 'broker_expedientes.ver'], ['GET']);
if (!($brokerContext['ok'] ?? false)) {
    exit;
}

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) { echo '[]'; exit; }

try {
    $term = '%' . $q . '%';
    $stmt = $pdo->prepare('SELECT id, name FROM clients WHERE name LIKE ? ORDER BY name ASC LIMIT 12');
    $stmt->execute([$term]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo '[]';
}
exit;
