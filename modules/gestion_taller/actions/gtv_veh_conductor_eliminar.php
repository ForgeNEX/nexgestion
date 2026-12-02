<?php
/** Vehículos · operación «veh_conductor_eliminar» (lógica en lib/vehiculos_acciones.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtv_ficha.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/vehiculos_acciones.php';

$gtvPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtv_accion('veh_conductor_eliminar', $gtvPdo, $_POST, $_FILES, (int) ($GLOBALS['current_user_id'] ?? 0));
