<?php
/** comp_preferido · Marca una tarifa como proveedor PREFERIDO de su material
 *  (exclusivo: preferido=1 solo en esa tarifa). El motor de presupuestos
 *  (go_precio_material) usa la tarifa preferida en primer lugar. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_comparador.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$tarifaId = (int)($_POST['tarifa_id'] ?? 0);
$tarifa   = $tarifaId > 0 ? go_fetch('go_tarifas', $tarifaId) : null;
if (!$tarifa) return ['ok' => false, 'msg' => 'Tarifa no encontrada.', 'type' => 'error'];

$matId = (int)$tarifa['material_id'];

try {
    $pdo->prepare('UPDATE go_tarifas SET preferido = 0 WHERE material_id = ?')->execute([$matId]);
    $pdo->prepare('UPDATE go_tarifas SET preferido = 1 WHERE id = ?')->execute([$tarifaId]);
    go_audit('compras', 'go_tarifas', $tarifaId, 'preferido', 'preferido', 0, 1);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

$prov = go_fetch('go_proveedores', (int)$tarifa['proveedor_id']);
return ['ok' => true, 'material_id' => $matId,
        'msg' => ($prov['nombre'] ?? 'Proveedor') . ' marcado como preferido para este material.', 'type' => 'success'];
