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

$client_id = (int) ($_GET['client_id'] ?? 0);
if ($client_id <= 0) {
    echo json_encode(['ingresos_mensual' => 0, 'deudas_mensual' => 0]);
    exit;
}

try {
    $si = $pdo->prepare('SELECT COALESCE(SUM(prorrateo_mensual),0) FROM broker_ingresos WHERE client_id=?');
    $si->execute([$client_id]);
    $ingresos = (float) $si->fetchColumn();

    $sd = $pdo->prepare('SELECT COALESCE(SUM(cuota_mensual),0) FROM broker_deudas WHERE client_id=?');
    $sd->execute([$client_id]);
    $deudas = (float) $sd->fetchColumn();

    echo json_encode(['ingresos_mensual' => $ingresos, 'deudas_mensual' => $deudas], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ingresos_mensual' => 0, 'deudas_mensual' => 0]);
}
exit;
