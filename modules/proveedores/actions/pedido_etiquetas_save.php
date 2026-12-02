<?php
/**
 * Asigna el conjunto de etiquetas de un pedido.
 * Entrada: pedido_id + etiquetas[] (ids; vacío = quitar todas).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$pedidoId  = (int)($_POST['pedido_id'] ?? 0);
$etiquetas = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));

if ($pedidoId <= 0) return ['ok' => false, 'error' => 'Pedido no válido.'];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM prov_pedidos WHERE id = ?');
    $st->execute([$pedidoId]);
    if ((int)$st->fetchColumn() === 0) return ['ok' => false, 'error' => 'Pedido no encontrado.'];

    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM prov_pedido_etiquetas WHERE pedido_id = ?')->execute([$pedidoId]);
    if ($etiquetas) {
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'INSERT IGNORE INTO prov_pedido_etiquetas (pedido_id, etiqueta_id) VALUES (?,?)'
            : 'INSERT OR IGNORE INTO prov_pedido_etiquetas (pedido_id, etiqueta_id) VALUES (?,?)';
        $ins = $pdo->prepare($sql);
        foreach ($etiquetas as $etqId) $ins->execute([$pedidoId, $etqId]);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Etiquetas del pedido actualizadas.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al guardar las etiquetas.'];
}
