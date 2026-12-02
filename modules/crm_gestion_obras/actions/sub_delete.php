<?php
/**
 * CORECONS · Eliminar subcontrata con sus hitos. Retira del libro go_costes
 * los apuntes imputados por hitos pagados (origen 'subcontrata') para no dejar
 * coste huérfano.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$sb = $id > 0 ? go_fetch('go_subcontratas', $id) : null;
if (!$sb) return ['ok' => false, 'msg' => 'La subcontrata no existe.', 'type' => 'error'];

try {
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM go_costes WHERE origen = 'subcontrata' AND origen_id IN (SELECT id FROM go_subcontrata_hitos WHERE subcontrata_id = ?)")->execute([$id]);
    $pdo->prepare('DELETE FROM go_subcontrata_hitos WHERE subcontrata_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_subcontratas WHERE id = ?')->execute([$id]);
    $pdo->commit();
    go_audit('obras', 'go_subcontratas', $id, 'eliminar', 'tipo_trabajo', $sb['tipo_trabajo'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Subcontrata eliminada; costes de hitos pagados retirados del libro.', 'type' => 'success'];
