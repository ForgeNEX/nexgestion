<?php
/**
 * Edición de una entrada. Comparte guard y validación con el alta; el `id` se
 * lee del cuerpo, no de la URL.
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';
gtlev_ensure_schema($pdo); // columnas nuevas (p. ej. necesita_sustitucion) antes de escribir

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Falta el identificador de la entrada.'];
}
if (gtlev_obtener_entrada($pdo, $id) === null) {
    return ['ok' => false, 'error' => 'La entrada ya no existe.'];
}

$entrada = gtlev_validar_entrada($_POST);
if (!$entrada['ok']) {
    return ['ok' => false, 'error' => $entrada['error']];
}
$d = $entrada['data'];
// «En recepción» y «En taller» los pone el propio flujo (Enviar a Taller / Registrar ingreso):
// a mano no se ponen ni se quitan.
$gtlevActual = gtlev_obtener_entrada($pdo, $id);
$gtlevEstadoActual = (string) ($gtlevActual['estado'] ?? 'nuevo');
if (in_array($d['estado'], ['en_recepcion', 'en_taller'], true) || in_array($gtlevEstadoActual, ['en_recepcion', 'en_taller'], true)) {
    $d['estado'] = $gtlevEstadoActual;
}

try {
    $asignaciones = [];
    foreach (array_keys($d) as $columna) {
        $asignaciones[] = $columna . ' = :' . $columna;
    }
    $sql = 'UPDATE gtlev_entradas SET ' . implode(', ', $asignaciones) . ' WHERE id = :id AND deleted_at IS NULL';
    $sentencia = $pdo->prepare($sql);
    foreach ($d as $clave => $valor) {
        $sentencia->bindValue(':' . $clave, $valor);
    }
    $sentencia->bindValue(':id', $id, PDO::PARAM_INT);
    $sentencia->execute();
} catch (Throwable $e) {
    error_log('[gestion_taller] entrada_actualizar: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo guardar la entrada.'];
}

return ['ok' => true, 'message' => 'Entrada actualizada.'];
