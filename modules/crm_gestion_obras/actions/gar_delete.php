<?php
/**
 * CORECONS · Eliminación de una garantía de obra (go_garantias) con auditoría.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_garantias.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$g  = $id > 0 ? go_fetch('go_garantias', $id) : null;
if (!$g) return ['ok' => false, 'msg' => 'La garantía no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM go_garantias WHERE id = ?')->execute([$id]);
    go_audit('postventa', 'go_garantias', $id, 'eliminar', 'tipo', $g['tipo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar la garantía: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Garantía ' . (go_tipos_garantia()[$g['tipo']]['label'] ?? $g['tipo']) . ' de ' . go_obra_label((int)$g['obra_id']) . ' eliminada.', 'type' => 'success'];
