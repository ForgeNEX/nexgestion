<?php
/** NEX Obras · gob_reservas — Elimina una preventa/reserva. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$pv = $id > 0 ? gob_fetch('gob_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];

try {
    $pdo->prepare("DELETE FROM gob_preventas WHERE id=?")->execute([$id]);
    gob_audit('crm', 'gob_preventas', $id, 'eliminar', 'importe_senal', (string)$pv['importe_senal'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Preventa eliminada.', 'type' => 'success'];
