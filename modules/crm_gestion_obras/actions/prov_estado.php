<?php
/** prov_estado · Activa/desactiva un proveedor (validado contra el catálogo). */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proveedores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$prov   = $id > 0 ? go_fetch('go_proveedores', $id) : null;

if (!$prov) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
if (!isset(go_estados_proveedor()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE go_proveedores SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    go_audit('compras', 'go_proveedores', $id, 'estado', 'estado', $prov['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Proveedor ' . go_estados_proveedor()[$estado]['label'] . '.', 'type' => 'success'];
