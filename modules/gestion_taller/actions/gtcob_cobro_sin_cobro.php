<?php
/** Cobro de la orden · operación «cobro_sin_cobro» (lógica en lib/cierre.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/cierre.php';

$gtcobPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtcob_accion('cobro_sin_cobro', $gtcobPdo, $_POST, (int) ($GLOBALS['current_user_id'] ?? 0));
