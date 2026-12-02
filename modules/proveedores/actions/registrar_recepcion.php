<?php
/**
 * Recepción de mercancía: ÚNICO camino que incrementa stock.
 * Idempotente (recorta cada línea a su cantidad pendiente real) y calcula
 * «parcial»/«recibido» automáticamente. Ver prov_pedido_registrar_recepcion().
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/pedidos_helper.php';

$pedidoId = (int)($_POST['pedido_id'] ?? 0);
$recibir  = (array)($_POST['recibir'] ?? []);
$userId   = (int)($_SESSION['user_id'] ?? 0);

if (empty($recibir)) return ['ok' => false, 'error' => 'Indica alguna cantidad a recibir.'];

return prov_pedido_registrar_recepcion($pdo, $pedidoId, $recibir, $userId ?: null);
