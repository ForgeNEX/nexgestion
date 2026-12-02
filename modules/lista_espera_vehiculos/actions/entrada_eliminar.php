<?php
/**
 * Baja (soft-delete) de una entrada de la lista de espera.
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Falta el identificador de la entrada.'];
}
if (lev_obtener_entrada($pdo, $id) === null) {
    return ['ok' => false, 'error' => 'La entrada ya no existe.'];
}

try {
    $sentencia = $pdo->prepare('UPDATE lev_entradas SET deleted_at = :ahora WHERE id = :id AND deleted_at IS NULL');
    $sentencia->execute([':ahora' => lev_now(), ':id' => $id]);
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] entrada_eliminar: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo eliminar la entrada.'];
}

return ['ok' => true, 'message' => 'Entrada eliminada de la lista de espera.'];
