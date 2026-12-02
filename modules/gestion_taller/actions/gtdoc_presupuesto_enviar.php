<?php
/** Presupuesto del cliente · operación «presupuesto_enviar» (lógica en lib/cierre.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/cierre.php';

$gtdocPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtdoc_accion('presupuesto_enviar', $gtdocPdo, $_POST, (int) ($GLOBALS['current_user_id'] ?? 0));
