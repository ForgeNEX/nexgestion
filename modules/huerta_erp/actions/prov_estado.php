<?php
/** prov_estado · Activa/desactiva un proveedor (validado contra el catálogo). */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proveedores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$prov   = $id > 0 ? hue_fetch('hue_proveedores', $id) : null;

if (!$prov) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
if (!isset(hue_estados_proveedor()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE hue_proveedores SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    hue_audit('compras', 'hue_proveedores', $id, 'estado', 'estado', $prov['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Proveedor ' . hue_estados_proveedor()[$estado]['label'] . '.', 'type' => 'success'];
