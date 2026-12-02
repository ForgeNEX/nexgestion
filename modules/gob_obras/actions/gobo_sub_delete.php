<?php
/**
 * NEX Obras · gob_obras · Eliminar subcontrata con sus hitos. Retira del libro gob_costes
 * los apuntes imputados por hitos pagados (origen 'subcontrata') para no dejar
 * coste huérfano.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$sb = $id > 0 ? gob_fetch('gob_subcontratas', $id) : null;
if (!$sb) return ['ok' => false, 'msg' => 'La subcontrata no existe.', 'type' => 'error'];

try {
    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM gob_costes WHERE origen = 'subcontrata' AND origen_id IN (SELECT id FROM gob_subcontrata_hitos WHERE subcontrata_id = ?)")->execute([$id]);
    $pdo->prepare('DELETE FROM gob_subcontrata_hitos WHERE subcontrata_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_subcontratas WHERE id = ?')->execute([$id]);
    $pdo->commit();
    gob_audit('obras', 'gob_subcontratas', $id, 'eliminar', 'tipo_trabajo', $sb['tipo_trabajo'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Subcontrata eliminada; costes de hitos pagados retirados del libro.', 'type' => 'success'];
