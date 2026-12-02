<?php
/** prov_bulk · Acción en bloque sobre proveedores (cambio de estado). */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_proveedores.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$op  = (string)($_POST['op'] ?? '');
$ids = $_POST['ids'] ?? [];
if (!is_array($ids)) $ids = [$ids];
$ids = array_values(array_filter(array_map('intval', $ids), fn($v) => $v > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay proveedores seleccionados.', 'type' => 'error'];

try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        if (!isset(gobk_estados_proveedor()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE gob_proveedores SET estado = ? WHERE id IN ($ph)")->execute(array_merge([$estado], $ids));
        foreach ($ids as $pid) gob_audit('compras', 'gob_proveedores', $pid, 'estado', 'estado', null, $estado);
        return ['ok' => true, 'msg' => count($ids) . ' proveedor(es) actualizados a ' . gobk_estados_proveedor()[$estado]['label'] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
