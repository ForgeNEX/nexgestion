<?php
/**
 * «Enviar a Taller»: la entrada sale de la lista de espera y se abre la Recepción.
 *
 *  - NO crea cliente ni vehículo: eso ocurre al guardar la orden en la Recepción
 *    (`save_order` con `lev_id`), sin duplicar (DNI > teléfono > email; matrícula o
 *    bastidor), y entonces la entrada pasa a «En taller».
 *  - La entrada queda «En recepción» (fuera del listado, sin borrar nada) y guarda
 *    su estado anterior: si la recepción se cancela o se abandona sin guardar, vuelve
 *    a la lista tal y como estaba (`lev_devolver` / latido caducado).
 *  - Navega con `HX-Redirect` a `admin.php?view=gt_recepcion&lev_id=ID`: la barra de
 *    direcciones muestra la dirección normal y F5 recarga la misma recepción.
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';

$id = (int) ($_POST['id'] ?? 0);
$entrada = $id > 0 ? gtlev_obtener_entrada($pdo, $id) : null;
if ($entrada === null) {
    return gtlev_action_respond(['ok' => false, 'error' => 'La entrada no existe o fue eliminada.']);
}
$estado = (string) ($entrada['estado'] ?? '');
if ($estado === 'descartado') {
    return gtlev_action_respond(['ok' => false, 'error' => 'La entrada está descartada: no se puede enviar al taller.']);
}
if ($estado === 'en_taller') {
    return gtlev_action_respond(['ok' => false, 'error' => 'La entrada ya está en el taller con su orden de trabajo.']);
}
if (trim((string) ($entrada['cli_nombre'] ?? '')) === '') {
    return gtlev_action_respond(['ok' => false, 'error' => 'La entrada no tiene el nombre de la persona: complétalo con «Editar».']);
}

if (!gtlev_marcar_en_recepcion($pdo, $id)) {
    return gtlev_action_respond(['ok' => false, 'error' => 'No se pudo enviar la entrada a la recepción del taller.']);
}

$recepcion = 'admin.php?view=gt_recepcion&lev_id=' . $id;
if (!headers_sent() && !empty($_SERVER['HTTP_HX_REQUEST'])) {
    // Recarga completa en la dirección normal (no router.php): F5 vuelve a la misma recepción.
    header('HX-Redirect: ' . $recepcion);
}

return gtlev_action_respond([
    'ok' => true,
    'recepcion' => $recepcion,
    'message' => 'Entrada enviada a la recepción del taller: completa lo que falte y guarda la orden.',
]);
