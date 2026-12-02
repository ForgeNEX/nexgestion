<?php
/**
 * Latido de la Recepción abierta desde la lista de espera (cada minuto, `ajax=1`).
 * Mantiene la entrada «En recepción»; si deja de llegar (pestaña cerrada sin
 * guardar), la lista la devuelve a su estado anterior al caducar.
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar', 'gt_recepcion.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';

$id = (int) ($_POST['id'] ?? 0);

return gtlev_action_respond(['ok' => gtlev_marcar_en_recepcion($pdo, $id)]);
