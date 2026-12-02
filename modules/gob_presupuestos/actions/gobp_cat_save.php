<?php
/**
 * gobp_cat_save · Crea o edita una partida del catálogo propio de precios
 * (gob_catalogo). El catálogo es la fuente PRIORIDAD 2 del motor
 * (gob_precio_material: tras tarifas de proveedor), así que cualquier cambio
 * de precio lo ve el motor de presupuestos al instante. Código único.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$codigo = trim((string)($_POST['codigo'] ?? ''));
$desc   = trim((string)($_POST['descripcion'] ?? ''));
$unidad = (string)($_POST['unidad'] ?? 'ud'); if (!isset(gobp_unidades()[$unidad])) $unidad = 'ud';
$precio = gob_dec($_POST['precio'] ?? '');
$cat    = (string)($_POST['categoria'] ?? 'general'); if (!isset(gob_categorias_material()[$cat])) $cat = 'general';

$errors = [];
if ($codigo === '') $errors['codigo'] = 'El código es obligatorio (y único en el catálogo).';
if ($desc === '')   $errors['descripcion'] = 'La descripción es obligatoria.';
if ($precio === null || $precio < 0) $errors['precio'] = 'Indica un precio válido (≥ 0).';
if ($codigo !== '') {
    $dup = $pdo->prepare('SELECT id FROM gob_catalogo WHERE codigo = ? AND id <> ? LIMIT 1');
    $dup->execute([$codigo, $id]);
    if ($dup->fetchColumn()) $errors['codigo'] = 'Ya existe otra partida con el código ' . $codigo . '.';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $prev = gob_fetch('gob_catalogo', $id);
        if (!$prev) return ['ok' => false, 'msg' => 'Partida de catálogo no encontrada.', 'type' => 'error'];
        $pdo->prepare("UPDATE gob_catalogo SET codigo=?, descripcion=?, unidad=?, precio=?, categoria=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
            ->execute([$codigo, $desc, $unidad, $precio, $cat, $id]);
        if ((float)$prev['precio'] !== (float)$precio) {
            gob_audit('config', 'gob_catalogo', $id, 'editar', 'precio', $prev['precio'], $precio);
        } else {
            gob_audit('config', 'gob_catalogo', $id, 'editar', null, null, $codigo);
        }
    } else {
        $pdo->prepare('INSERT INTO gob_catalogo (codigo, descripcion, unidad, precio, categoria) VALUES (?,?,?,?,?)')
            ->execute([$codigo, $desc, $unidad, $precio, $cat]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('config', 'gob_catalogo', $id, 'crear', null, null, $codigo);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $codigo . ' guardada a ' . gob_money($precio) . '. El motor de presupuestos ya usa este precio (prioridad 2).', 'type' => 'success'];
