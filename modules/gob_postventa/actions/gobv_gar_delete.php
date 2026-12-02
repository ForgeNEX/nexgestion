<?php
/**
 * NEX Obras · gob_postventa · Eliminación de una garantía de obra (gob_garantias) con auditoría.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_garantias.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$g  = $id > 0 ? gob_fetch('gob_garantias', $id) : null;
if (!$g) return ['ok' => false, 'msg' => 'La garantía no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_garantias WHERE id = ?')->execute([$id]);
    gob_audit('postventa', 'gob_garantias', $id, 'eliminar', 'tipo', $g['tipo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar la garantía: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Garantía ' . (gobv_tipos_garantia()[$g['tipo']]['label'] ?? $g['tipo']) . ' de ' . gob_obra_label((int)$g['obra_id']) . ' eliminada.', 'type' => 'success'];
