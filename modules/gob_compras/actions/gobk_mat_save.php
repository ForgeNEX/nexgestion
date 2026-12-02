<?php
/** mat_save · Alta/edición de material del catálogo (gob_materiales).
 *  Código ÚNICO obligatorio; categoría y unidad validadas contra catálogos. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_tarifas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$codigo = strtoupper(trim((string)($_POST['codigo'] ?? '')));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$errors = [];
if ($codigo === '') $errors['codigo'] = 'El código es obligatorio.';
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';

if ($codigo !== '') {
    $st = $pdo->prepare('SELECT id FROM gob_materiales WHERE codigo = ? AND id != ?');
    $st->execute([$codigo, $id]);
    if ($st->fetchColumn()) $errors['codigo'] = 'Ya existe un material con ese código.';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

$categoria = (string)($_POST['categoria'] ?? 'general');
if (!isset(gobk_categorias_material()[$categoria])) $categoria = 'general';
$unidad = (string)($_POST['unidad'] ?? 'ud');
if (!isset(gobk_unidades()[$unidad])) $unidad = 'ud';

try {
    if ($id > 0) {
        if (!gob_fetch('gob_materiales', $id)) return ['ok' => false, 'msg' => 'Material no encontrado.', 'type' => 'error'];
        $pdo->prepare('UPDATE gob_materiales SET codigo=?, nombre=?, categoria=?, unidad=? WHERE id=?')
            ->execute([$codigo, $nombre, $categoria, $unidad, $id]);
        gob_audit('compras', 'gob_materiales', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_materiales (codigo, nombre, categoria, unidad) VALUES (?,?,?,?)')
            ->execute([$codigo, $nombre, $categoria, $unidad]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('compras', 'gob_materiales', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Material guardado.', 'type' => 'success'];
