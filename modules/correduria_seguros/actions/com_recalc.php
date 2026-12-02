<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.configurar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMISIONES · recalcular el periodo actual: recorre pólizas activas/pendientes
 * y llama al servicio cs_commission_calculate (no toca liquidaciones pagadas).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('configurar');

$n = 0;
foreach ($pdo->query("SELECT id FROM cs_polizas WHERE deleted_at IS NULL AND status IN ('activa','pendiente')") as $row) {
    cs_commission_calculate((int)$row['id']);
    $n++;
}
cs_audit('comisiones_config', 0, 'recalcular', null, null, $n . ' pólizas');
return ['ok' => true, 'msg' => 'Comisiones del periodo ' . date('m/Y') . ' recalculadas sobre ' . $n . ' pólizas.'];
