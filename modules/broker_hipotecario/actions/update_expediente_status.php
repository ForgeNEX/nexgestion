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

$id     = (int) ($_POST['id']     ?? 0);
$estado = trim($_POST['estado']   ?? '');

$estados_validos = ['nuevo', 'documentacion', 'analisis', 'aprobado', 'firma', 'cerrado', 'cancelado'];

if ($id <= 0 || !in_array($estado, $estados_validos)) {
    return ['ok' => false, 'error' => 'Datos inválidos.'];
}

try {
    $pdo->prepare('UPDATE broker_expedientes SET estado=? WHERE id=?')->execute([$estado, $id]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker update_expediente_status: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al actualizar el estado.'];
}
