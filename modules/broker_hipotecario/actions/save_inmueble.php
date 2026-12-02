<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_inmuebles.editar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id             = (int)   ($_POST['id']             ?? 0);
$referencia     = trim(   $_POST['referencia']      ?? '') ?: null;
$direccion      = trim(   $_POST['direccion']       ?? '') ?: null;
$localidad      = trim(   $_POST['localidad']       ?? '') ?: null;
$descripcion    = trim(   $_POST['descripcion']     ?? '') ?: null;
$notas          = trim(   $_POST['notas']           ?? '') ?: null;
$precio         = (float) ($_POST['precio']         ?? 0) ?: null;
$colaborador_id = (int)   ($_POST['colaborador_id'] ?? 0) ?: null;
$estado         = trim(   $_POST['estado']          ?? 'disponible');
$creado_por     = $_SESSION['user_id'] ?? null;

$estados_validos = ['disponible', 'reservado', 'vendido'];
if (!in_array($estado, $estados_validos)) {
    $estado = 'disponible';
}

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_inmuebles
            SET referencia=?, direccion=?, localidad=?, descripcion=?, notas=?,
                precio=?, colaborador_id=?, estado=?
            WHERE id=?
        ')->execute([$referencia, $direccion, $localidad, $descripcion, $notas,
                     $precio, $colaborador_id, $estado, $id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_inmuebles
                (referencia, direccion, localidad, descripcion, notas, precio, colaborador_id, estado, creado_por)
            VALUES (?,?,?,?,?,?,?,?,?)
        ')->execute([$referencia, $direccion, $localidad, $descripcion, $notas,
                     $precio, $colaborador_id, $estado, $creado_por]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_inmueble: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el inmueble.'];
}
