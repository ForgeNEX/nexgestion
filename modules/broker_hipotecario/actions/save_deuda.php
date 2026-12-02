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

$id              = (int)   ($_POST['id']              ?? 0);
$client_id       = (int)   ($_POST['client_id']       ?? 0);
$tipo            = trim(   $_POST['tipo']              ?? 'prestamo');
$descripcion     = trim(   $_POST['descripcion']       ?? '');
$cuota_mensual   = (float) ($_POST['cuota_mensual']    ?? 0);
$saldo_pendiente = (float) ($_POST['saldo_pendiente']  ?? 0) ?: null;
$acreedor        = trim(   $_POST['acreedor']          ?? '') ?: null;

if ($client_id <= 0)   return ['ok' => false, 'error' => 'Cliente requerido.'];
if ($cuota_mensual <= 0) return ['ok' => false, 'error' => 'La cuota mensual debe ser positiva.'];

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_deudas
            SET tipo=?, descripcion=?, cuota_mensual=?, saldo_pendiente=?, acreedor=?
            WHERE id=? AND client_id=?
        ')->execute([$tipo, $descripcion ?: null, $cuota_mensual, $saldo_pendiente, $acreedor, $id, $client_id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_deudas (client_id, tipo, descripcion, cuota_mensual, saldo_pendiente, acreedor)
            VALUES (?,?,?,?,?,?)
        ')->execute([$client_id, $tipo, $descripcion ?: null, $cuota_mensual, $saldo_pendiente, $acreedor]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_deuda: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la deuda.'];
}
