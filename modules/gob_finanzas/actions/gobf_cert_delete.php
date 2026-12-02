<?php
/**
 * gobf_cert_delete · Elimina una certificación. Una certificación FACTURADA no se
 * puede eliminar (su factura emitida quedaría huérfana): primero rectifica o
 * elimina la factura. Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$cert = $id > 0 ? gob_fetch('gob_certificaciones', $id) : null;
if (!$cert) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($cert['estado'] === 'facturada' || !empty($cert['factura_id'])) {
    return ['ok' => false, 'msg' => 'La certificación ' . $cert['numero'] . ' está facturada: gestiona antes su factura.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_certificaciones WHERE id=?')->execute([$id]);
    gob_audit('finanzas', 'gob_certificaciones', $id, 'eliminar', 'numero', $cert['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Certificación ' . $cert['numero'] . ' eliminada.', 'type' => 'success'];
