<?php
/**
 * Edicion de un servicio.
 *
 * Comparte guard y validacion con el alta. Lo unico propio es el `id`, que se
 * lee del cuerpo y NO de la URL: la URL solo sirve para reabrir el formulario.
 */

require_once __DIR__ . '/_guard.php';
$plantillaGuard = plt_action_bootstrap(['plantilla_servicios.gestionar'], ['POST']);
if (!$plantillaGuard['ok']) {
    return $plantillaGuard;
}
require_once __DIR__ . '/../lib.php';

$plantillaId = (int) ($_POST['id'] ?? 0);
if ($plantillaId <= 0) {
    return ['ok' => false, 'error' => 'Falta el identificador del servicio.'];
}
if (plt_obtener_servicio($pdo, $plantillaId) === null) {
    return ['ok' => false, 'error' => 'El servicio ya no existe.'];
}

$plantillaEntrada = plt_validar_servicio($_POST);
if (!$plantillaEntrada['ok']) {
    return ['ok' => false, 'error' => $plantillaEntrada['error']];
}
$plantillaDatos = $plantillaEntrada['data'];

try {
    $sentencia = $pdo->prepare(
        'UPDATE plt_servicios
            SET codigo = :codigo,
                nombre = :nombre,
                categoria = :categoria,
                precio_cents = :precio_cents,
                duracion_min = :duracion_min,
                activo = :activo,
                notas = :notas
          WHERE id = :id'
    );
    $sentencia->execute([
        ':codigo' => $plantillaDatos['codigo'],
        ':nombre' => $plantillaDatos['nombre'],
        ':categoria' => $plantillaDatos['categoria'],
        ':precio_cents' => $plantillaDatos['precio_cents'],
        ':duracion_min' => $plantillaDatos['duracion_min'],
        ':activo' => $plantillaDatos['activo'],
        ':notas' => $plantillaDatos['notas'],
        ':id' => $plantillaId,
    ]);
} catch (Throwable $e) {
    error_log('[control_mantenimientos] update_servicio: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo guardar el servicio. Revisa que el codigo no este repetido.'];
}

return ['ok' => true, 'message' => 'Servicio actualizado correctamente.'];
