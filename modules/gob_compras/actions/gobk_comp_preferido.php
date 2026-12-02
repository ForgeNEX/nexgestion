<?php
/** comp_preferido · Marca una tarifa como proveedor PREFERIDO de su material
 *  (exclusivo: preferido=1 solo en esa tarifa). El motor de presupuestos
 *  (gobk_precio_material) usa la tarifa preferida en primer lugar. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_comparador.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$tarifaId = (int)($_POST['tarifa_id'] ?? 0);
$tarifa   = $tarifaId > 0 ? gob_fetch('gob_tarifas', $tarifaId) : null;
if (!$tarifa) return ['ok' => false, 'msg' => 'Tarifa no encontrada.', 'type' => 'error'];

$matId = (int)$tarifa['material_id'];

try {
    $pdo->prepare('UPDATE gob_tarifas SET preferido = 0 WHERE material_id = ?')->execute([$matId]);
    $pdo->prepare('UPDATE gob_tarifas SET preferido = 1 WHERE id = ?')->execute([$tarifaId]);
    gob_audit('compras', 'gob_tarifas', $tarifaId, 'preferido', 'preferido', 0, 1);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

$prov = gob_fetch('gob_proveedores', (int)$tarifa['proveedor_id']);
return ['ok' => true, 'material_id' => $matId,
        'msg' => ($prov['nombre'] ?? 'Proveedor') . ' marcado como preferido para este material.', 'type' => 'success'];
