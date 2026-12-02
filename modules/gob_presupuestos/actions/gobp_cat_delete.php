<?php
/**
 * gobp_cat_delete · Elimina una partida del catálogo propio (gob_catalogo).
 * El motor dejará de encontrarla como fuente prioridad 2 y caerá al
 * histórico/banco externo. Auditado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? gob_fetch('gob_catalogo', $id) : null;
if (!$row) return ['ok' => false, 'msg' => 'Partida de catálogo no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_catalogo WHERE id = ?')->execute([$id]);
    gob_audit('config', 'gob_catalogo', $id, 'eliminar', null, $row['codigo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $row['codigo'] . ' eliminada del catálogo.', 'type' => 'success'];
