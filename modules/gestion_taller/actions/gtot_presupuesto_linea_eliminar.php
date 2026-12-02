<?php
/** Orden de trabajo y flujo operativo · operación «presupuesto_linea_eliminar» (lógica en lib/orden_flujo_acciones.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/orden_flujo_acciones.php';

$gtotPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtot_accion('presupuesto_linea_eliminar', $gtotPdo, $_POST, $_FILES, (int) ($GLOBALS['current_user_id'] ?? 0));
