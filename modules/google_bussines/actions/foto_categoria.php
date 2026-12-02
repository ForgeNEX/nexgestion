<?php
/**
 * GOOGLE BUSINESS · foto_categoria — cambia la categoría de una foto
 * (logo | portada | interior | equipo | productos, catálogo
 * gb_categorias_foto). Historial tipo 'foto'.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_fotos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo  = $GLOBALS['pdo'];
$id   = (int)($_POST['id'] ?? 0);
$foto = $id > 0 ? gb_fetch('gb_fotos', $id) : null;
if (!$foto) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Foto no encontrada.']);
}

$cats      = gb_categorias_foto();
$categoria = (string)($_POST['categoria'] ?? '');
if (!isset($cats[$categoria])) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Categoría no válida.']);
}
if ($categoria === (string)$foto['categoria']) {
    return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'La foto ya estaba en esa categoría.']);
}

$pdo->prepare('UPDATE gb_fotos SET categoria = ? WHERE id = ?')->execute([$categoria, $id]);

$oldLabel = $cats[(string)$foto['categoria']]['label'] ?? (string)$foto['categoria'];
gb_historial_log((int)$foto['listing_id'], 'foto', 'Categoría de foto', $oldLabel, $cats[$categoria]['label']);

return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Categoría cambiada a «' . $cats[$categoria]['label'] . '».']);
