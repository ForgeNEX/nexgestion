<?php
/**
 * Baja (soft-delete) de una entrada de la lista de espera.
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Falta el identificador de la entrada.'];
}
$gtlevEntrada = gtlev_obtener_entrada($pdo, $id);
if ($gtlevEntrada === null) {
    return ['ok' => false, 'error' => 'La entrada ya no existe.'];
}
if (in_array((string) ($gtlevEntrada['estado'] ?? ''), ['en_recepcion', 'en_taller'], true)) {
    return ['ok' => false, 'error' => (string) $gtlevEntrada['estado'] === 'en_taller'
        ? 'No se puede eliminar: ya tiene orden de trabajo en el taller.'
        : 'No se puede eliminar mientras está en recepción. Cancela la recepción o termina de registrarla.'];
}

try {
    $sentencia = $pdo->prepare('UPDATE gtlev_entradas SET deleted_at = :ahora WHERE id = :id AND deleted_at IS NULL');
    $sentencia->execute([':ahora' => gtlev_now(), ':id' => $id]);
} catch (Throwable $e) {
    error_log('[gestion_taller] entrada_eliminar: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo eliminar la entrada.'];
}

return ['ok' => true, 'message' => 'Entrada eliminada de la lista de espera.'];
