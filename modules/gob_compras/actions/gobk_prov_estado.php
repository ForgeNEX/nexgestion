<?php
/** prov_estado · Activa/desactiva un proveedor (validado contra el catálogo). */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_proveedores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$prov   = $id > 0 ? gob_fetch('gob_proveedores', $id) : null;

if (!$prov) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
if (!isset(gobk_estados_proveedor()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE gob_proveedores SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    gob_audit('compras', 'gob_proveedores', $id, 'estado', 'estado', $prov['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Proveedor ' . gobk_estados_proveedor()[$estado]['label'] . '.', 'type' => 'success'];
