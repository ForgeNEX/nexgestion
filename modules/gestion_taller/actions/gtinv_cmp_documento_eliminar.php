<?php
/** Compras · operación «cmp_documento_eliminar»: factura o albarán del proveedor (PDF o foto) en el pedido (lógica en lib/compras.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtcmp_pedido.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/compras.php';

$gtinvPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
gtinv_ensure_schema($gtinvPdo);

return gtcmp_documento_eliminar($gtinvPdo, (int) ($_POST['pedido_id'] ?? 0), (int) ($_POST['documento_id'] ?? 0));
