<?php
/**
 * cat_delete · Elimina una partida del catálogo propio (hue_catalogo).
 * El motor dejará de encontrarla como fuente prioridad 2 y caerá al
 * histórico/banco externo. Auditado.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_catalogo.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? hue_fetch('hue_catalogo', $id) : null;
if (!$row) return ['ok' => false, 'msg' => 'Partida de catálogo no encontrada.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM hue_catalogo WHERE id = ?')->execute([$id]);
    hue_audit('config', 'hue_catalogo', $id, 'eliminar', null, $row['codigo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $row['codigo'] . ' eliminada del catálogo.', 'type' => 'success'];
