<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_panel.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$productoId   = (int)($_POST['producto_id'] ?? 0);
$stockMinimo  = (float)str_replace(',', '.', $_POST['stock_minimo'] ?? 0);
$stockMaximo  = trim($_POST['stock_maximo'] ?? '');
$ubicacionId  = (int)($_POST['ubicacion_id'] ?? 0);
$proveedorId  = (int)($_POST['proveedor_habitual_id'] ?? 0);

if ($productoId <= 0)   return ['ok' => false, 'error' => 'Producto no válido.'];
if ($stockMinimo < 0)   return ['ok' => false, 'error' => 'El stock mínimo no puede ser negativo.'];
$stockMaximoVal = ($stockMaximo !== '' && (float)str_replace(',', '.', $stockMaximo) >= 0)
    ? (float)str_replace(',', '.', $stockMaximo)
    : null;

try {
    $st = $pdo->prepare('SELECT id FROM inv_stock WHERE producto_id = ?');
    $st->execute([$productoId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $pdo->prepare('UPDATE inv_stock SET stock_minimo = ?, stock_maximo = ?, ubicacion_id = ?, proveedor_habitual_id = ?, updated_at = ? WHERE id = ?')
            ->execute([
                $stockMinimo,
                $stockMaximoVal,
                $ubicacionId > 0 ? $ubicacionId : null,
                $proveedorId > 0 ? $proveedorId : null,
                date('Y-m-d H:i:s'),
                (int)$row['id']
            ]);
    } else {
        $pdo->prepare('INSERT INTO inv_stock (producto_id, stock_actual, stock_minimo, stock_maximo, ubicacion_id, proveedor_habitual_id, updated_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([
                $productoId, 0, $stockMinimo, $stockMaximoVal,
                $ubicacionId > 0 ? $ubicacionId : null,
                $proveedorId > 0 ? $proveedorId : null,
                date('Y-m-d H:i:s')
            ]);
    }
    return ['ok' => true, 'message' => 'Configuración de stock guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la configuración.'];
}
