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
$fecha         = trim(  $_POST['fecha']           ?? '') ?: null;
$notas         = trim(  $_POST['notas']           ?? '') ?: null;

if ($id <= 0 || $expediente_id <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

try {
    $pdo->prepare('
        UPDATE broker_hitos_expediente SET fecha=?, notas=? WHERE id=? AND expediente_id=?
    ')->execute([$fecha, $notas, $id, $expediente_id]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_hito: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el hito.'];
}
