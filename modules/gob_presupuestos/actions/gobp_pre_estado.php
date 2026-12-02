<?php
/** gobp_pre_estado · Cambia el estado de un presupuesto (validado contra el catálogo). */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));
$pre    = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;

if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
if (!isset(gobp_estados_presupuesto()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

// Aceptar tiene su propio flujo (crea obra + pedidos): no se hace desde aquí.
if ($estado === 'aceptado') return ['ok' => false, 'msg' => 'Usa la acción Aceptar para convertir en obra.', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE gob_presupuestos SET estado=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")->execute([$estado, $id]);
    gob_audit('presupuestos', 'gob_presupuestos', $id, 'estado', 'estado', $pre['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a ' . gobp_estados_presupuesto()[$estado]['label'] . '.', 'type' => 'success'];
