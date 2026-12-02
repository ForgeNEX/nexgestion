<?php
/**
 * cert_delete · Elimina una certificación. Una certificación FACTURADA no se
 * puede eliminar: primero se desmarca (la factura vive en la facturación del
 * core y su cobro previsto en tesorería). Devuelve flash array.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_certificaciones.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? hue_fetch('hue_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($cert['estado'] === 'facturada') {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' está marcada como facturada: desmárcala antes (su factura vive en la facturación del core).', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM hue_certificaciones WHERE id=?')->execute([$id]);
    hue_audit('finanzas', 'hue_certificaciones', $id, 'eliminar', 'numero', $cert['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Certificación ' . $cert['numero'] . ' eliminada.', 'type' => 'success'];
