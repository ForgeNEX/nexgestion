<?php
/**
 * Edición de una entrada. Comparte guard y validación con el alta; el `id` se
 * lee del cuerpo, no de la URL.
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

$entrada = lev_validar_entrada($_POST);
if (!$entrada['ok']) {
    return ['ok' => false, 'error' => $entrada['error']];
}
$d = $entrada['data'];

try {
    $asignaciones = [];
    foreach (array_keys($d) as $columna) {
        $asignaciones[] = $columna . ' = :' . $columna;
    }
    $sql = 'UPDATE lev_entradas SET ' . implode(', ', $asignaciones) . ' WHERE id = :id AND deleted_at IS NULL';
    $sentencia = $pdo->prepare($sql);
    foreach ($d as $clave => $valor) {
        $sentencia->bindValue(':' . $clave, $valor);
    }
    $sentencia->bindValue(':id', $id, PDO::PARAM_INT);
    $sentencia->execute();
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] entrada_actualizar: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo guardar la entrada.'];
}

return ['ok' => true, 'message' => 'Entrada actualizada.'];
