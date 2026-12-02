<?php
/** NEX Obras · gob_seguimientos — Elimina una oportunidad del pipeline. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);

try {
    $pdo->prepare("DELETE FROM gob_oportunidades WHERE id=?")->execute([$id]);
    gob_audit('crm', 'gob_oportunidades', $id, 'eliminar', 'nombre', $opp['nombre'], null);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'msg' => 'Oportunidad «' . $opp['nombre'] . '» eliminada.', 'type' => 'success']);
