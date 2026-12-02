<?php
/** mat_save · Alta/edición de material del catálogo (hue_materiales).
 *  Código ÚNICO obligatorio; categoría y unidad validadas contra catálogos. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_tarifas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$codigo = strtoupper(trim((string)($_POST['codigo'] ?? '')));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$errors = [];
if ($codigo === '') $errors['codigo'] = 'El código es obligatorio.';
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';

if ($codigo !== '') {
    $st = $pdo->prepare('SELECT id FROM hue_materiales WHERE codigo = ? AND id != ?');
    $st->execute([$codigo, $id]);
    if ($st->fetchColumn()) $errors['codigo'] = 'Ya existe un material con ese código.';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

$categoria = (string)($_POST['categoria'] ?? 'general');
if (!isset(hue_categorias_material()[$categoria])) $categoria = 'general';
$unidad = (string)($_POST['unidad'] ?? 'ud');
if (!isset(hue_unidades()[$unidad])) $unidad = 'ud';

try {
    if ($id > 0) {
        if (!hue_fetch('hue_materiales', $id)) return ['ok' => false, 'msg' => 'Material no encontrado.', 'type' => 'error'];
        $pdo->prepare('UPDATE hue_materiales SET codigo=?, nombre=?, categoria=?, unidad=? WHERE id=?')
            ->execute([$codigo, $nombre, $categoria, $unidad, $id]);
        hue_audit('compras', 'hue_materiales', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO hue_materiales (codigo, nombre, categoria, unidad) VALUES (?,?,?,?)')
            ->execute([$codigo, $nombre, $categoria, $unidad]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('compras', 'hue_materiales', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Material guardado.', 'type' => 'success'];
