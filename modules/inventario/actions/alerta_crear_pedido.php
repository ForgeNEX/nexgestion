<?php
/**
 * Crea un borrador de pedido de reposición a partir de una alerta de stock.
 *
 * Contrato de integración Inventario → Proveedores:
 *  - Numeración y fecha por el mecanismo ÚNICO compartido (funciona en
 *    cualquier instalación: fechas PHP, SQL portable).
 *  - Cantidad por regla mín/máx: reponer hasta el stock máximo configurado
 *    (o 2×mínimo si no hay máximo).
 *  - Si hay MÁS alertas activas de productos del MISMO proveedor habitual,
 *    se agrupan en UN solo borrador con varias líneas (modelo Odoo).
 *  - Enlace bidireccional: cada alerta guarda pedido_borrador_id y el pedido
 *    queda marcado con origen='alerta'.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/alert_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_alertas.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$alertaId = (int)($_POST['alerta_id'] ?? 0);
$userId   = (int)($guard['user_id'] ?? 0);

if ($alertaId <= 0) return ['ok' => false, 'error' => 'Alerta no válida.'];

try {
    $st = $pdo->prepare(
        'SELECT a.id, a.producto_id, a.pedido_borrador_id, s.stock_actual, s.stock_maximo, s.stock_minimo, s.proveedor_habitual_id,
                p.nombre AS prod_nombre, pv.nombre AS prov_nombre
         FROM inv_alertas a
         JOIN inv_stock s ON s.producto_id = a.producto_id
         JOIN prov_productos p ON p.id = a.producto_id
         LEFT JOIN prov_proveedores pv ON pv.id = s.proveedor_habitual_id
         WHERE a.id = ? AND a.resuelta = 0'
    );
    $st->execute([$alertaId]);
    $alerta = $st->fetch(PDO::FETCH_ASSOC);

    if (!$alerta) return ['ok' => false, 'error' => 'Alerta no encontrada o ya resuelta.'];

    // Anti-duplicados: si la alerta ya generó un pedido que sigue vivo, no crear otro
    if ((int)($alerta['pedido_borrador_id'] ?? 0) > 0) {
        $st = $pdo->prepare("SELECT numero_pedido, estado FROM prov_pedidos WHERE id = ? AND estado NOT IN ('cancelado')");
        $st->execute([(int)$alerta['pedido_borrador_id']]);
        if ($ped = $st->fetch(PDO::FETCH_ASSOC)) {
            return ['ok' => false, 'error' => 'Esta alerta ya tiene el pedido ' . $ped['numero_pedido'] . ' (' . $ped['estado'] . '). Gestiónalo desde Proveedores → Pedidos.'];
        }
    }

    $provId = (int)($alerta['proveedor_habitual_id'] ?? 0);
    if ($provId <= 0) return ['ok' => false, 'error' => 'Este producto no tiene proveedor habitual configurado. Configúralo en el Panel de Inventario.'];

    // Reunir TODAS las alertas activas sin pedido de productos del mismo proveedor
    // habitual (incluida esta) para agrupar en un único borrador multi-línea.
    $st = $pdo->prepare(
        "SELECT a.id AS alerta_id, a.producto_id, s.stock_actual, s.stock_maximo, s.stock_minimo
         FROM inv_alertas a
         JOIN inv_stock s ON s.producto_id = a.producto_id
         WHERE a.resuelta = 0
           AND s.proveedor_habitual_id = ?
           AND (a.pedido_borrador_id IS NULL OR a.pedido_borrador_id = 0
                OR a.pedido_borrador_id IN (SELECT id FROM prov_pedidos WHERE estado = 'cancelado'))"
    );
    $st->execute([$provId]);
    $alertasGrupo = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$alertasGrupo) $alertasGrupo = [$alerta + ['alerta_id' => $alertaId]];

    // Una línea por producto (varias alertas del mismo producto colapsan en una)
    $lineas      = [];   // producto_id => ['cantidad','precio']
    $alertasIds  = [];
    $stPrecio    = $pdo->prepare('SELECT precio_compra FROM prov_proveedor_producto WHERE proveedor_id = ? AND producto_id = ? LIMIT 1');
    foreach ($alertasGrupo as $a) {
        $prodId = (int)$a['producto_id'];
        $actual = (float)$a['stock_actual'];
        $stMax  = (float)($a['stock_maximo'] ?? 0);
        $stMin  = (float)($a['stock_minimo'] ?? 0);
        // Regla mín/máx: reponer hasta el máximo configurado
        $qty = $stMax > 0 ? max(0, $stMax - $actual) : max(1, $stMin * 2 - $actual);
        if ($qty <= 0) continue;

        $precio = 0.0;
        try { $stPrecio->execute([$provId, $prodId]); $precio = (float)($stPrecio->fetchColumn() ?: 0); } catch (Throwable $e) {}

        if (!isset($lineas[$prodId])) $lineas[$prodId] = ['cantidad' => $qty, 'precio' => $precio];
        $alertasIds[] = (int)$a['alerta_id'];
    }
    if (empty($lineas)) return ['ok' => false, 'error' => 'No hay cantidades que reponer según la regla mín/máx.'];

    $pdo->beginTransaction();
    [$pedidoId, $numPed] = prov_pedido_crear_borrador(
        $pdo, $provId, $lineas, 'alerta',
        'Pedido de reposición generado desde alerta(s) de stock del inventario.',
        $userId ?: null
    );

    // Enlace bidireccional alerta ↔ pedido
    $stUp = $pdo->prepare('UPDATE inv_alertas SET pedido_borrador_id = ? WHERE id = ?');
    foreach (array_unique($alertasIds) as $aid) $stUp->execute([$pedidoId, $aid]);
    $pdo->commit();

    $nProds = count($lineas);
    return [
        'ok' => true,
        'message' => 'Borrador ' . $numPed . ' creado para ' . (string)$alerta['prov_nombre']
                   . ($nProds > 1 ? ' agrupando ' . $nProds . ' productos en alerta.' : '.')
                   . ' Gestiónalo desde Proveedores → Pedidos.',
        'pedido_id' => $pedidoId,
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al crear el pedido de reposición.'];
}
