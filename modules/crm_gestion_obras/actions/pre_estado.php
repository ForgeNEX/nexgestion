<?php
/** pre_estado · Cambia el estado de un presupuesto (validado contra el catálogo). */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuestos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$pre    = $id > 0 ? go_fetch('go_presupuestos', $id) : null;

if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
if (!isset(go_estados_presupuesto()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

// Aceptar tiene su propio flujo (crea obra + pedidos): no se hace desde aquí.
if ($estado === 'aceptado') return ['ok' => false, 'msg' => 'Usa la acción Aceptar para convertir en obra.', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE go_presupuestos SET estado=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")->execute([$estado, $id]);
    go_audit('presupuestos', 'go_presupuestos', $id, 'estado', 'estado', $pre['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . go_estados_presupuesto()[$estado]['label'] . '.', 'type' => 'success'];
