<?php
/** Facturación del taller · operación «fact_descripcion_generar» (lógica en lib/facturacion_acciones.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtf_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/facturacion_acciones.php';

$gtfPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtf_accion('fact_descripcion_generar', $gtfPdo, $_POST, (int) ($GLOBALS['current_user_id'] ?? 0), (int) ($GLOBALS['current_group_id'] ?? 0));
