<?php
/**
 * Ejecuta una sugerencia IA de compras: crea borradores de pedido agrupados
 * por proveedor con la numeración y fecha del mecanismo ÚNICO compartido
 * (funciona en cualquier instalación). Los pedidos quedan con origen='ia'.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/alert_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_resumen.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$sugerenciaId = (int)($_POST['sugerencia_id'] ?? 0);
$lineas       = (array)($_POST['lineas'] ?? []);
$userId       = (int)($guard['user_id'] ?? 0);

if ($sugerenciaId <= 0) return ['ok' => false, 'error' => 'Sugerencia no válida.'];
if (empty($lineas))     return ['ok' => false, 'error' => 'No hay líneas para generar pedidos.'];

try {
    $st = $pdo->prepare("SELECT * FROM inv_ai_sugerencias WHERE id = ? AND estado = 'pendiente'");
    $st->execute([$sugerenciaId]);
    $sug = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sug) return ['ok' => false, 'error' => 'Sugerencia no encontrada o ya procesada.'];

    // Agrupar líneas por proveedor → un borrador multi-línea por proveedor
    $porProveedor = [];
    foreach ($lineas as $l) {
        $provId  = (int)($l['proveedor_id'] ?? 0);
        $prodId  = (int)($l['producto_id'] ?? 0);
        $qty     = max(0, (float)str_replace(',', '.', (string)($l['cantidad'] ?? 0)));
        $precio  = max(0, (float)str_replace(',', '.', (string)($l['precio_unitario'] ?? 0)));
        if ($provId <= 0 || $prodId <= 0 || $qty <= 0) continue;
        $porProveedor[$provId][$prodId] = ['cantidad' => $qty, 'precio' => $precio];
    }

    if (empty($porProveedor)) return ['ok' => false, 'error' => 'No hay líneas válidas para procesar.'];

    $pdo->beginTransaction();
    $pedidosCreados = [];

    foreach ($porProveedor as $provId => $lineasProv) {
        [$pedidoId, $numPed] = prov_pedido_crear_borrador(
            $pdo, (int)$provId, $lineasProv, 'ia',
            'Generado por sugerencia IA de inventario.',
            $userId ?: null
        );
        $pedidosCreados[] = ['numero' => $numPed, 'id' => $pedidoId, 'proveedor_id' => (int)$provId];
    }

    $primerPedidoId = $pedidosCreados[0]['id'] ?? null;
    $pdo->prepare('UPDATE inv_ai_sugerencias SET estado = ?, pedido_generado_id = ? WHERE id = ?')
        ->execute(['ejecutada', $primerPedidoId, $sugerenciaId]);

    $pdo->commit();

    $nums = implode(', ', array_column($pedidosCreados, 'numero'));
    return ['ok' => true, 'message' => count($pedidosCreados) . ' pedido(s) borrador creado(s): ' . $nums . '. Gestiónalos desde Proveedores → Pedidos.', 'pedidos' => $pedidosCreados];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al generar los pedidos.'];
}
