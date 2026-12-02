<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/pedidos_helper.php';

$provId    = (int)($_POST['proveedor_id'] ?? 0);
$fecha     = trim($_POST['fecha_pedido'] ?? '');
$entrega   = trim($_POST['fecha_entrega_prevista'] ?? '');
$notas     = trim($_POST['notas'] ?? '');
$moneda    = trim($_POST['moneda'] ?? 'EUR');
$estado    = trim($_POST['estado'] ?? 'borrador');
$lineas    = (array)($_POST['lineas'] ?? []);
$etiquetas = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));

if ($provId <= 0) return ['ok' => false, 'error' => 'Selecciona un proveedor.'];
if (!in_array($estado, ['borrador', 'enviado'], true)) $estado = 'borrador';

// Fecha del pedido: siempre válida en cualquier instalación (fecha PHP)
if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}/', $fecha)) {
    $fecha = date('Y-m-d');
}

$lineasValidas = array_filter($lineas, fn($l) => (float)($l['cantidad'] ?? 0) > 0 && (trim($l['descripcion_libre'] ?? '') !== '' || (int)($l['producto_id'] ?? 0) > 0));
if (empty($lineasValidas)) return ['ok' => false, 'error' => 'El pedido debe tener al menos una línea con producto o descripción y cantidad mayor que 0.'];

try {
    $pdo->beginTransaction();

    // Numeración por el mecanismo ÚNICO compartido (pantalla, alertas, IA)
    $numPedido = prov_generar_numero_pedido($pdo);
    $ahora     = date('Y-m-d H:i:s');

    $st = $pdo->prepare('INSERT INTO prov_pedidos (proveedor_id, numero_pedido, estado, fecha_pedido, fecha_entrega_prevista, moneda, notas, origen, created_by, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([$provId, $numPedido, $estado, $fecha, $entrega !== '' ? $entrega : null, mb_substr($moneda, 0, 10),
                  $notas !== '' ? $notas : null, 'manual', $_SESSION['user_id'] ?? null, $ahora, $ahora]);
    $pedidoId = (int)$pdo->lastInsertId();

    $total = 0.0;
    $insLinea = $pdo->prepare('INSERT INTO prov_pedido_lineas (pedido_id, producto_id, descripcion_libre, cantidad, precio_unitario, descuento_porcentaje, subtotal) VALUES (?,?,?,?,?,?,?)');
    foreach ($lineasValidas as $l) {
        $qty   = max(0, (float)($l['cantidad'] ?? 1));
        $pu    = max(0, (float)($l['precio_unitario'] ?? 0));
        $desc  = max(0, min(100, (float)($l['descuento'] ?? 0)));
        $sub   = round($qty * $pu * (1 - $desc / 100), 2);
        $total += $sub;
        $prodId  = (int)($l['producto_id'] ?? 0);
        $descLib = trim($l['descripcion_libre'] ?? '');
        $insLinea->execute([$pedidoId, $prodId > 0 ? $prodId : null, $descLib !== '' ? $descLib : null, $qty, $pu, $desc, $sub]);
    }
    $pdo->prepare('UPDATE prov_pedidos SET total = ? WHERE id = ?')->execute([$total, $pedidoId]);

    // Etiquetas del pedido (transversales)
    if ($etiquetas) {
        $sqlEtq = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'INSERT IGNORE INTO prov_pedido_etiquetas (pedido_id, etiqueta_id) VALUES (?,?)'
            : 'INSERT OR IGNORE INTO prov_pedido_etiquetas (pedido_id, etiqueta_id) VALUES (?,?)';
        $insEtq = $pdo->prepare($sqlEtq);
        foreach ($etiquetas as $etqId) $insEtq->execute([$pedidoId, $etqId]);
    }

    $uid = (int)($_SESSION['user_id'] ?? 0) ?: null;
    prov_pedido_log_estado($pdo, $pedidoId, null, 'borrador', 'Pedido creado manualmente.', $uid);
    if ($estado === 'enviado') {
        // La creación directa como «enviado» registra también la transición en el historial
        prov_pedido_log_estado($pdo, $pedidoId, 'borrador', 'enviado', 'Marcado como enviado al crear el pedido.', $uid);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Pedido ' . $numPedido . ' creado correctamente.', 'pedido_id' => $pedidoId];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al crear el pedido.'];
}
