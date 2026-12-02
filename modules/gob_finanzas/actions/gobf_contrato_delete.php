<?php
/**
 * gobf_contrato_delete · Elimina un contrato de mantenimiento. No afecta a
 * las facturas ya emitidas de ciclos anteriores (quedan como facturas
 * normales en gob_facturas, sin vínculo al contrato borrado).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id = (int)($_POST['id'] ?? 0);
$c  = $id > 0 ? gob_fetch('gob_contratos_mantenimiento', $id) : null;
if (!$c) return ['ok' => false, 'msg' => 'Contrato no encontrado.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_contratos_mantenimiento WHERE id = ?')->execute([$id]);
    gob_audit('finanzas', 'gob_contratos_mantenimiento', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar el contrato: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Contrato eliminado.', 'type' => 'success'];
