<?php
/**
 * gobp_cat_cat_delete · Elimina una categoría de materiales
 * (gob_categorias_material). Bloqueada si hay partidas del catálogo propio o
 * materiales de proveedor usándola (gob_catalogo.categoria /
 * gob_materiales.categoria caerían a un valor huérfano), y si es 'general'
 * (categoría por defecto usada como fallback en el resto de formularios).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
// Las categorías de material viven en gob_categorias_material (módulo Compras).
if (!gob_table_exists($GLOBALS['pdo'], 'gob_categorias_material')) {
    return ['ok' => false, 'msg' => 'Instala el módulo Compras y proveedores para gestionar categorías de material.', 'type' => 'warning'];
}
gob_categorias_material_ensure_schema($pdo);

$id = (int)($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM gob_categorias_material WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) return ['ok' => false, 'msg' => 'Categoría no encontrada.', 'type' => 'error'];

if ($row['nombre'] === 'general') {
    return ['ok' => false, 'msg' => 'La categoría "General" no se puede eliminar: es el valor por defecto del resto de formularios.', 'type' => 'error'];
}

$nCat = $pdo->prepare('SELECT COUNT(*) FROM gob_catalogo WHERE categoria = ?');
$nCat->execute([$row['nombre']]);
$nMat = $pdo->prepare('SELECT COUNT(*) FROM gob_materiales WHERE categoria = ?');
$nMat->execute([$row['nombre']]);
$enUso = (int)$nCat->fetchColumn() + (int)$nMat->fetchColumn();
if ($enUso > 0) {
    return ['ok' => false, 'msg' => 'No se puede eliminar: ' . $enUso . ' partida(s)/material(es) usan la categoría ' . $row['label'] . '. Reasígnalas antes de borrarla.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_categorias_material WHERE id = ?')->execute([$id]);
    gob_audit('config', 'gob_categorias_material', $id, 'eliminar', null, $row['label'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}
gob_categorias_material_cache_clear();

return ['ok' => true, 'msg' => 'Categoría ' . $row['label'] . ' eliminada.', 'type' => 'success'];
