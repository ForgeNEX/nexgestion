<?php
/**
 * Alta de un servicio.
 *
 * FORMA CANONICA DE UNA ACCION DE MODULO, en cuatro pasos:
 *   1. guard (metodo, same-origin, sesion, modulo, permiso);
 *   2. validacion compartida con la edicion (`plt_validar_servicio()`);
 *   3. escritura preparada;
 *   4. `return` de un array `{ok, message}` o `{ok:false, error}`.
 *
 * NO imprime nada. Si una accion hace `echo`, el router envia esa salida CRUDA
 * y no vuelve a incluir la vista: la pantalla se queda con el texto suelto.
 */

require_once __DIR__ . '/_guard.php';
$plantillaGuard = plt_action_bootstrap(['plantilla_servicios.gestionar'], ['POST']);
if (!$plantillaGuard['ok']) {
    return $plantillaGuard;
}
require_once __DIR__ . '/../lib.php';

$plantillaEntrada = plt_validar_servicio($_POST);
if (!$plantillaEntrada['ok']) {
    return ['ok' => false, 'error' => $plantillaEntrada['error']];
}
$plantillaDatos = $plantillaEntrada['data'];

try {
    $sentencia = $pdo->prepare(
        'INSERT INTO plt_servicios (codigo, nombre, categoria, precio_cents, duracion_min, activo, notas)
         VALUES (:codigo, :nombre, :categoria, :precio_cents, :duracion_min, :activo, :notas)'
    );
    $sentencia->execute([
        ':codigo' => $plantillaDatos['codigo'],
        ':nombre' => $plantillaDatos['nombre'],
        ':categoria' => $plantillaDatos['categoria'],
        ':precio_cents' => $plantillaDatos['precio_cents'],
        ':duracion_min' => $plantillaDatos['duracion_min'],
        ':activo' => $plantillaDatos['activo'],
        ':notas' => $plantillaDatos['notas'],
    ]);
} catch (Throwable $e) {
    // El mensaje al usuario no expone el error del motor; el detalle va al log.
    error_log('[control_mantenimientos] create_servicio: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo crear el servicio. Revisa que el codigo no exista ya.'];
}

return ['ok' => true, 'message' => 'Servicio creado correctamente.'];
