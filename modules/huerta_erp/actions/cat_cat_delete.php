<?php
/**
 * cat_cat_delete · Elimina una categoría de materiales
 * (hue_categorias_material). Bloqueada si hay partidas del catálogo propio o
 * materiales de proveedor usándola (hue_catalogo.categoria /
 * hue_materiales.categoria caerían a un valor huérfano), y si es 'general'
 * (categoría por defecto usada como fallback en el resto de formularios).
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
hue_categorias_material_ensure_schema($pdo);

$id = (int)($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM hue_categorias_material WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) return ['ok' => false, 'msg' => 'Categoría no encontrada.', 'type' => 'error'];

if ($row['nombre'] === 'general') {
    return ['ok' => false, 'msg' => 'La categoría "General" no se puede eliminar: es el valor por defecto del resto de formularios.', 'type' => 'error'];
}

$nCat = $pdo->prepare('SELECT COUNT(*) FROM hue_catalogo WHERE categoria = ?');
$nCat->execute([$row['nombre']]);
$nMat = $pdo->prepare('SELECT COUNT(*) FROM hue_materiales WHERE categoria = ?');
$nMat->execute([$row['nombre']]);
$enUso = (int)$nCat->fetchColumn() + (int)$nMat->fetchColumn();
if ($enUso > 0) {
    return ['ok' => false, 'msg' => 'No se puede eliminar: ' . $enUso . ' partida(s)/material(es) usan la categoría ' . $row['label'] . '. Reasígnalas antes de borrarla.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM hue_categorias_material WHERE id = ?')->execute([$id]);
    hue_audit('config', 'hue_categorias_material', $id, 'eliminar', null, $row['label'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}
hue_categorias_material_cache_clear();

return ['ok' => true, 'msg' => 'Categoría ' . $row['label'] . ' eliminada.', 'type' => 'success'];
