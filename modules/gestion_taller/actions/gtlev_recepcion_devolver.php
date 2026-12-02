<?php
/**
 * La recepción abierta desde la lista de espera se cancela o se abandona sin
 * guardar: la entrada vuelve a la lista con su estado anterior (nada se borra).
 *
 * Par (gtlev_lista, lev_devolver): botón «Cancelar recepción» → pinta la lista.
 * Par (gt_recepcion, lev_devolver): el JS de la Recepción al salir a otra vista
 * sin guardar (fetch con `ajax=1`). Si la entrada ya no está «En recepción»
 * (p. ej. la orden ya se guardó) no cambia nada.
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar', 'gt_recepcion.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';

$id = (int) ($_POST['id'] ?? 0);
$entrada = $id > 0 ? gtlev_obtener_entrada($pdo, $id) : null;
if ($entrada === null) {
    return gtlev_action_respond(['ok' => false, 'error' => 'La entrada no existe o fue eliminada.']);
}
if (gtlev_devolver_a_lista($pdo, $id)) {
    return gtlev_action_respond(['ok' => true, 'devuelta' => true, 'message' => 'Recepción cancelada: la entrada vuelve a la lista de espera.']);
}

return gtlev_action_respond([
    'ok' => true,
    'devuelta' => false,
    'message' => (string) ($entrada['estado'] ?? '') === 'en_taller' ? 'La entrada ya tiene su orden de trabajo.' : 'La entrada ya estaba en la lista de espera.',
]);
