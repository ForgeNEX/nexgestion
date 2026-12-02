<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_config.editar', 'broker_config.gestionar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id        = (int)  ($_POST['id']        ?? 0);
$nombre    = trim(  $_POST['nombre']     ?? '');
if ($nombre === '') {
    return ['ok' => false, 'error' => 'El nombre es requerido.'];
}

$direccion = trim($_POST['direccion'] ?? '') ?: null;
$localidad = trim($_POST['localidad'] ?? '') ?: null;
$telefono  = trim($_POST['telefono']  ?? '') ?: null;
$email     = trim($_POST['email']     ?? '') ?: null;
$notas     = trim($_POST['notas']     ?? '') ?: null;

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_notarias
            SET nombre=?, direccion=?, localidad=?, telefono=?, email=?, notas=?
            WHERE id=?
        ')->execute([$nombre, $direccion, $localidad, $telefono, $email, $notas, $id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_notarias (nombre, direccion, localidad, telefono, email, notas)
            VALUES (?,?,?,?,?,?)
        ')->execute([$nombre, $direccion, $localidad, $telefono, $email, $notas]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_notaria: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la notaría.'];
}
