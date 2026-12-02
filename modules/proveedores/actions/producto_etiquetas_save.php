<?php
/**
 * Asigna el conjunto de etiquetas de un producto del catálogo.
 * Entrada: producto_id + etiquetas[] (ids; vacío = quitar todas).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_productos.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$productoId = (int)($_POST['producto_id'] ?? 0);
$etiquetas  = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));

if ($productoId <= 0) return ['ok' => false, 'error' => 'Producto no válido.'];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM prov_productos WHERE id = ?');
    $st->execute([$productoId]);
    if ((int)$st->fetchColumn() === 0) return ['ok' => false, 'error' => 'Producto no encontrado.'];

    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM prov_producto_etiquetas WHERE producto_id = ?')->execute([$productoId]);
    if ($etiquetas) {
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'INSERT IGNORE INTO prov_producto_etiquetas (producto_id, etiqueta_id) VALUES (?,?)'
            : 'INSERT OR IGNORE INTO prov_producto_etiquetas (producto_id, etiqueta_id) VALUES (?,?)';
        $ins = $pdo->prepare($sql);
        foreach ($etiquetas as $etqId) $ins->execute([$productoId, $etqId]);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Etiquetas del producto actualizadas.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al guardar las etiquetas.'];
}
