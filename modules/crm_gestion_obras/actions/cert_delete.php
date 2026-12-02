<?php
/**
 * cert_delete · Elimina una certificación. Una certificación FACTURADA no se
 * puede eliminar (su factura emitida quedaría huérfana): primero rectifica o
 * elimina la factura. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_certificaciones.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? go_fetch('go_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($cert['estado'] === 'facturada' || !empty($cert['factura_id'])) {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' está facturada: gestiona antes su factura.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM go_certificaciones WHERE id=?')->execute([$id]);
    go_audit('finanzas', 'go_certificaciones', $id, 'eliminar', 'numero', $cert['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Certificación ' . $cert['numero'] . ' eliminada.', 'type' => 'success'];
