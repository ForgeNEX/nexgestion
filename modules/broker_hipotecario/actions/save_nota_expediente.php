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

$id            = (int)  ($_POST['id']            ?? 0);
$expediente_id = (int)  ($_POST['expediente_id'] ?? 0);
$contenido     = trim(  $_POST['contenido']       ?? '');

if ($expediente_id <= 0) return ['ok' => false, 'error' => 'Expediente requerido.'];
if ($contenido === '')   return ['ok' => false, 'error' => 'La nota no puede estar vacía.'];

$user_id = (int) ($brokerContext['user_id'] ?? 0) ?: null;

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_notas_expediente SET contenido=? WHERE id=? AND expediente_id=?
        ')->execute([$contenido, $id, $expediente_id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_notas_expediente (expediente_id, user_id, contenido) VALUES (?,?,?)
        ')->execute([$expediente_id, $user_id, $contenido]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_nota_expediente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la nota.'];
}
