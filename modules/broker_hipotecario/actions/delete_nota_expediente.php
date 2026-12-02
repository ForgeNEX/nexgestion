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

$id            = (int) ($_POST['id']            ?? 0);
$expediente_id = (int) ($_POST['expediente_id'] ?? 0);

if ($id <= 0 || $expediente_id <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

try {
    $pdo->prepare('DELETE FROM broker_notas_expediente WHERE id=? AND expediente_id=?')
        ->execute([$id, $expediente_id]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker delete_nota_expediente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la nota.'];
}
