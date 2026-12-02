<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
// Alta rápida de producto desde el escáner: crea el producto en el catálogo de
// proveedores (prov_productos), opcionalmente lo enlaza a un proveedor con su
// precio (prov_proveedor_producto + historial) y configura mínimos de stock.
// Devuelve el producto con la misma forma que scan_lookup para continuar el flujo.

$guard = inventario_action_bootstrap(__FILE__, ['inventario_escanear.editar'], ['POST']);
if (!$guard['ok']) {
    inventario_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
}

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/alert_helper.php';

$codigo      = trim($_POST['codigo'] ?? '');
$nombre      = trim($_POST['nombre'] ?? '');
$categoria   = trim($_POST['categoria'] ?? '');
$unidad      = trim($_POST['unidad_medida'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$provId      = (int)($_POST['proveedor_id'] ?? 0);
$precio      = ($_POST['precio_compra'] ?? '') !== '' ? max(0, (float)str_replace(',', '.', $_POST['precio_compra'])) : null;
$stockMin    = ($_POST['stock_minimo'] ?? '') !== '' ? max(0, (float)str_replace(',', '.', $_POST['stock_minimo'])) : null;
$stockMax    = ($_POST['stock_maximo'] ?? '') !== '' ? max(0, (float)str_replace(',', '.', $_POST['stock_maximo'])) : null;
$userId      = (int)($guard['user_id'] ?? 0);

if ($nombre === '')              { echo json_encode(['ok' => false, 'error' => 'El nombre del producto es obligatorio.']); return; }
if (mb_strlen($nombre) > 200)    { echo json_encode(['ok' => false, 'error' => 'El nombre es demasiado largo (máx. 200).']); return; }
if ($codigo === '')              { echo json_encode(['ok' => false, 'error' => 'Falta el código de barras.']); return; }

try {
    // El código de barras debe ser único en el catálogo
    $st = $pdo->prepare('SELECT id, nombre FROM prov_productos WHERE codigo = ? LIMIT 1');
    $st->execute([$codigo]);
    if ($dup = $st->fetch(PDO::FETCH_ASSOC)) {
        echo json_encode(['ok' => false, 'error' => 'Ese código ya existe en el catálogo: "' . $dup['nombre'] . '".']);
        return;
    }

    $pdo->beginTransaction();

    $st = $pdo->prepare('INSERT INTO prov_productos (codigo, nombre, descripcion, categoria, unidad_medida, activo) VALUES (?,?,?,?,?,1)');
    $st->execute([
        $codigo,
        mb_substr($nombre, 0, 200),
        $descripcion !== '' ? $descripcion : null,
        $categoria !== '' ? mb_substr($categoria, 0, 100) : null,
        $unidad !== '' ? mb_substr($unidad, 0, 30) : null,
    ]);
    $prodId = (int)$pdo->lastInsertId();

    $provNombre = null;
    if ($provId > 0) {
        $st = $pdo->prepare('SELECT nombre FROM prov_proveedores WHERE id = ?');
        $st->execute([$provId]);
        $provNombre = $st->fetchColumn() ?: null;
        if ($provNombre === null) {
            $pdo->rollBack();
            echo json_encode(['ok' => false, 'error' => 'El proveedor seleccionado no existe.']);
            return;
        }

        $pdo->prepare('INSERT INTO prov_proveedor_producto (proveedor_id, producto_id, precio_compra, moneda, disponibilidad, favorito, ultima_actualizacion_precio) VALUES (?,?,?,?,?,1,?)')
            ->execute([$provId, $prodId, $precio, 'EUR', 'disponible', $precio !== null ? date('Y-m-d H:i:s') : null]);
        $ppId = (int)$pdo->lastInsertId();

        if ($precio !== null && $ppId > 0) {
            try {
                $pdo->prepare('INSERT INTO prov_historial_precios (proveedor_producto_id, precio, moneda, fecha_registro, usuario_id) VALUES (?,?,?,?,?)')
                    ->execute([$ppId, $precio, 'EUR', date('Y-m-d H:i:s'), $userId ?: null]);
            } catch (Throwable $e) {}
        }
    }

    // Ficha de stock (mínimos/máximos y proveedor habitual) para que las alertas funcionen desde el primer día
    if ($stockMin !== null || $stockMax !== null || $provId > 0) {
        $pdo->prepare('INSERT INTO inv_stock (producto_id, stock_actual, stock_minimo, stock_maximo, ubicacion_id, proveedor_habitual_id, updated_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$prodId, 0, $stockMin ?? 0, $stockMax, 1, $provId > 0 ? $provId : null, date('Y-m-d H:i:s')]);
    }

    $pdo->commit();

    // Misma forma que scan_lookup → el escáner continúa el flujo sin segunda consulta
    echo json_encode(['ok' => true, 'message' => 'Producto creado en el catálogo.', 'producto' => [
        'id'                    => $prodId,
        'nombre'                => $nombre,
        'codigo'                => $codigo,
        'categoria'             => $categoria !== '' ? $categoria : null,
        'unidad_medida'         => $unidad !== '' ? $unidad : null,
        'stock_actual'          => 0,
        'stock_minimo'          => $stockMin ?? 0,
        'stock_maximo'          => $stockMax,
        'proveedor_habitual_id' => $provId > 0 ? $provId : null,
        'proveedor_nombre'      => $provNombre,
        'precio_coste'          => $precio,
        'sin_stock'             => ($stockMin !== null || $stockMax !== null || $provId > 0) ? 0 : 1,
    ]]);
    return;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['ok' => false, 'error' => 'Error al crear el producto.']);
    return;
}
