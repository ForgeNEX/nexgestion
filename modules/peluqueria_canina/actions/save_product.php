<?php
require_once __DIR__ . '/_guard.php';
$guard = peluqueria_canina_action_bootstrap(__FILE__, ['peluqueria_productos.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$productId = (int) ($_POST['product_id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$descripcion = trim((string) ($_POST['descripcion'] ?? ''));
$precio = is_numeric((string) ($_POST['precio'] ?? '')) ? (float) $_POST['precio'] : 0.0;
$activo = isset($_POST['activo']) && (int) $_POST['activo'] === 0 ? 0 : 1;

if ($nombre === '') {
    return ['ok' => false, 'error' => 'El nombre del producto es obligatorio.'];
}
if ($precio < 0) {
    $precio = 0;
}

try {
    if ($productId > 0) {
        $stmt = $pdo->prepare("
            UPDATE peluqueria_canina_productos
            SET nombre = :nombre,
                descripcion = :descripcion,
                precio = :precio,
                activo = :activo,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':nombre' => $nombre,
            ':descripcion' => $descripcion !== '' ? $descripcion : null,
            ':precio' => round($precio, 2),
            ':activo' => $activo,
            ':id' => $productId,
        ]);
        $msg = "Producto '{$nombre}' actualizado.";
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO peluqueria_canina_productos
            (nombre, descripcion, precio, activo, created_at, updated_at)
            VALUES
            (:nombre, :descripcion, :precio, :activo, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':nombre' => $nombre,
            ':descripcion' => $descripcion !== '' ? $descripcion : null,
            ':precio' => round($precio, 2),
            ':activo' => $activo,
        ]);
        $msg = "Producto '{$nombre}' registrado.";
    }

    return ['ok' => true, 'message' => $msg, 'redirect' => 'router.php?view=peluqueria_productos'];
} catch (Throwable $e) {
    error_log('peluqueria_canina save_product error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el producto.'];
}
