<?php
/**
 * Registra que la entrada se envió a la Recepción del Taller. La creación real de
 * la recepción la hace el módulo `taller_reparaciones` (posteo del navegador a su
 * acción `save_order`); aquí solo se marca el estado en la lista de espera.
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int) ($_POST['id'] ?? 0);
$entrada = $id > 0 ? lev_obtener_entrada($pdo, $id) : null;
if ($entrada === null) {
    return lev_action_respond(['ok' => false, 'error' => 'La entrada no existe o fue eliminada.']);
}

$clienteId = (int) ($_POST['client_id'] ?? 0);
$ahora = lev_now();

try {
    if ($clienteId > 0 && (int) ($entrada['cliente_id'] ?? 0) <= 0) {
        $pdo->prepare('UPDATE lev_entradas SET taller_enviado_at = :ahora, estado = :estado, cliente_id = :cid, updated_at = :ahora WHERE id = :id')
            ->execute([':ahora' => $ahora, ':estado' => 'en_taller', ':cid' => $clienteId, ':id' => $id]);
    } else {
        $pdo->prepare('UPDATE lev_entradas SET taller_enviado_at = :ahora, estado = :estado, updated_at = :ahora WHERE id = :id')
            ->execute([':ahora' => $ahora, ':estado' => 'en_taller', ':id' => $id]);
    }
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] marcar_taller: ' . $e->getMessage());

    return lev_action_respond(['ok' => false, 'error' => 'No se pudo marcar la entrada como enviada a taller.']);
}

return lev_action_respond(['ok' => true, 'message' => 'Entrada enviada a la recepción del taller.']);
