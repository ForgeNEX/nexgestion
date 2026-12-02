<?php
/** Catálogo · operación «cat_precio_eliminar» (lógica en lib/inventario_acciones.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtcat_ficha.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/inventario_acciones.php';

$gtinvPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtinv_accion('cat_precio_eliminar', $gtinvPdo, $_POST, $_FILES, (int) ($GLOBALS['current_user_id'] ?? 0));
