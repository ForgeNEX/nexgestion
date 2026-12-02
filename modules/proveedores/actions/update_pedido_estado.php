<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/pedidos_helper.php';

$pedidoId    = (int)($_POST['pedido_id'] ?? 0);
$nuevoEstado = trim($_POST['estado'] ?? '');
$notas       = trim($_POST['notas_cambio'] ?? '');
$userId      = (int)($_SESSION['user_id'] ?? 0);

if ($pedidoId <= 0) return ['ok' => false, 'error' => 'ID de pedido no válido.'];

// Transiciones validadas por la máquina de estados compartida:
//   borrador → enviado | cancelado · enviado → confirmado | cancelado
//   confirmado/parcial → cancelado · «recibido»/«parcial» SOLO vía recepción.
$result = prov_pedido_cambiar_estado($pdo, $pedidoId, $nuevoEstado, $notas, $userId ?: null);

if (($result['ok'] ?? false) && in_array($nuevoEstado, ['confirmado', 'cancelado'], true) && function_exists('core_notify')) {
    try {
        $st = $pdo->prepare('SELECT created_by, numero_pedido FROM prov_pedidos WHERE id = ?');
        $st->execute([$pedidoId]);
        $ped = $st->fetch(PDO::FETCH_ASSOC);
        $destino = (int)($ped['created_by'] ?? 0);
        if ($ped && $destino > 0 && $destino !== $userId) {
            $verbo = $nuevoEstado === 'confirmado' ? 'confirmado' : 'cancelado';
            core_notify($destino, 'Pedido ' . $ped['numero_pedido'] . ' ' . $verbo . '.', $nuevoEstado === 'cancelado' ? 'warning' : 'info',
                'router.php?view=proveedores_pedidos&subview=detalle&pedido_id=' . $pedidoId,
                ['module' => 'proveedores', 'entity_type' => 'pedido', 'entity_id' => $pedidoId]);
        }
    } catch (Throwable $e) {}
}

return $result;
