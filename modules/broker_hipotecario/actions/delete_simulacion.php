<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_simulador.eliminar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

try {
    // Limpiar referencia en expediente antes de borrar (si existe)
    $pdo->prepare('UPDATE broker_expedientes SET simulacion_id = NULL WHERE simulacion_id = ?')
        ->execute([$id]);

    $pdo->prepare('DELETE FROM broker_simulaciones WHERE id = ?')->execute([$id]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker delete_simulacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la simulación.'];
}
