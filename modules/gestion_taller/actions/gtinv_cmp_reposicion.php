<?php
/** Compras · operación «cmp_reposicion» (lógica en lib/inventario_acciones.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtalm_almacen.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/inventario_acciones.php';

$gtinvPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtinv_accion('cmp_reposicion', $gtinvPdo, $_POST, $_FILES, (int) ($GLOBALS['current_user_id'] ?? 0));
