<?php
/**
 * cat_delete · Elimina una partida del catálogo propio (go_catalogo).
 * El motor dejará de encontrarla como fuente prioridad 2 y caerá al
 * histórico/banco externo. Auditado.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_catalogo.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? go_fetch('go_catalogo', $id) : null;
if (!$row) return ['ok' => false, 'msg' => 'Partida de catálogo no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM go_catalogo WHERE id = ?')->execute([$id]);
    go_audit('config', 'go_catalogo', $id, 'eliminar', null, $row['codigo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $row['codigo'] . ' eliminada del catálogo.', 'type' => 'success'];
