<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_simulador.editar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id          = (int)   ($_POST['id']          ?? 0);
$client_id   = (int)   ($_POST['client_id']   ?? 0);
$tipo        = trim(   $_POST['tipo']          ?? 'nomina');
$descripcion = trim(   $_POST['descripcion']   ?? '');
$importe     = (float) ($_POST['importe']      ?? 0);
$periodicidad = trim(  $_POST['periodicidad']  ?? 'mensual');

if ($client_id <= 0) return ['ok' => false, 'error' => 'Cliente requerido.'];
if ($importe <= 0)   return ['ok' => false, 'error' => 'El importe debe ser positivo.'];

$periodos_validos = ['mensual', 'anual', 'puntual'];
if (!in_array($periodicidad, $periodos_validos)) $periodicidad = 'mensual';

// Prorrateo a mensual
$prorrateo = match($periodicidad) {
    'anual'   => round($importe / 12, 2),
    'puntual' => 0,
    default   => $importe,
};

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_ingresos
            SET tipo=?, descripcion=?, importe=?, periodicidad=?, prorrateo_mensual=?
            WHERE id=? AND client_id=?
        ')->execute([$tipo, $descripcion ?: null, $importe, $periodicidad, $prorrateo, $id, $client_id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_ingresos (client_id, tipo, descripcion, importe, periodicidad, prorrateo_mensual)
            VALUES (?,?,?,?,?,?)
        ')->execute([$client_id, $tipo, $descripcion ?: null, $importe, $periodicidad, $prorrateo]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_ingreso: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el ingreso.'];
}
