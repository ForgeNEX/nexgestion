<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_expediente_detalle.editar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id            = (int)   ($_POST['id']            ?? 0);
$expediente_id = (int)   ($_POST['expediente_id'] ?? 0);
$banco_id      = (int)   ($_POST['banco_id']      ?? 0);

if ($expediente_id <= 0) return ['ok' => false, 'error' => 'Expediente requerido.'];
if ($banco_id      <= 0) return ['ok' => false, 'error' => 'Banco requerido.'];

$tin         = (float) ($_POST['tin']         ?? 0);
$tae         = (float) ($_POST['tae']         ?? 0) ?: null;
$cuota       = (float) ($_POST['cuota']       ?? 0);
$plazo_anios = (int)   ($_POST['plazo_anios'] ?? 30);
$vinculaciones = trim( $_POST['vinculaciones'] ?? '') ?: null;
$notas         = trim( $_POST['notas']         ?? '') ?: null;
$estado        = trim( $_POST['estado']        ?? 'pendiente');

$estados_validos = ['pendiente', 'aceptada', 'rechazada'];
if (!in_array($estado, $estados_validos)) $estado = 'pendiente';

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_ofertas_bancarias
            SET banco_id=?, tin=?, tae=?, cuota=?, plazo_anios=?, vinculaciones=?, notas=?, estado=?
            WHERE id=? AND expediente_id=?
        ')->execute([$banco_id, $tin, $tae, $cuota, $plazo_anios,
                     $vinculaciones, $notas, $estado, $id, $expediente_id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_ofertas_bancarias
                (expediente_id, banco_id, tin, tae, cuota, plazo_anios, vinculaciones, notas, estado)
            VALUES (?,?,?,?,?,?,?,?,?)
        ')->execute([$expediente_id, $banco_id, $tin, $tae, $cuota,
                     $plazo_anios, $vinculaciones, $notas, $estado]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_oferta: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la oferta.'];
}
