<?php
/**
 * cat_cat_save · Crea o edita una categoría de materiales
 * (go_categorias_material), el catálogo que alimenta el selector de
 * categoría en el catálogo propio de precios (go_catalogo) y en
 * materiales/tarifas de proveedor (go_materiales). El identificador
 * (nombre) es la clave que quedan grabada en esas columnas: no se puede
 * cambiar una vez creada la categoría para no romper las referencias
 * existentes; solo se edita la etiqueta y el color.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_catalogo.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
go_categorias_material_ensure_schema($pdo);

$COLORES = ['emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'purple', 'fuchsia', 'lime', 'amber', 'orange', 'yellow', 'red', 'rose', 'slate'];

$id    = (int)($_POST['id'] ?? 0);
$label = trim((string)($_POST['label'] ?? ''));
$color = (string)($_POST['color'] ?? 'slate'); if (!in_array($color, $COLORES, true)) $color = 'slate';

$errors = [];
if ($label === '') $errors['label'] = 'El nombre de la categoría es obligatorio.';

$nombre = null;
if ($id > 0) {
    $prevSt = $pdo->prepare('SELECT * FROM go_categorias_material WHERE id = ?');
    $prevSt->execute([$id]);
    $prev = $prevSt->fetch(PDO::FETCH_ASSOC);
    if (!$prev) return ['ok' => false, 'msg' => 'Categoría no encontrada.', 'type' => 'error'];
} else {
    $nombre = trim((string)($_POST['nombre'] ?? ''));
    if ($nombre === '') $nombre = $label;
    $nombre = strtr(strtolower($nombre), ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n']);
    $nombre = trim((string)preg_replace('/[^a-z0-9]+/', '_', $nombre), '_');
    if ($nombre === '') $errors['nombre'] = 'Indica un identificador para la categoría.';
    if ($nombre !== '') {
        $dup = $pdo->prepare('SELECT id FROM go_categorias_material WHERE nombre = ?');
        $dup->execute([$nombre]);
        if ($dup->fetchColumn()) $errors['nombre'] = 'Ya existe una categoría con el identificador ' . $nombre . '.';
    }
}
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST, 'msg' => implode(' ', $errors), 'type' => 'error'];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE go_categorias_material SET label=?, color=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
            ->execute([$label, $color, $id]);
        go_audit('config', 'go_categorias_material', $id, 'editar', null, $prev['label'], $label);
    } else {
        $pdo->prepare('INSERT INTO go_categorias_material (nombre, label, color) VALUES (?,?,?)')
            ->execute([$nombre, $label, $color]);
        $id = (int)$pdo->lastInsertId();
        go_audit('config', 'go_categorias_material', $id, 'crear', null, null, $label);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la categoría: ' . $e->getMessage(), 'type' => 'error'];
}
go_categorias_material_cache_clear();

return ['ok' => true, 'msg' => 'Categoría ' . $label . ' guardada.', 'type' => 'success'];
