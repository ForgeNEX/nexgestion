<?php
/**
 * gobp_pre_bulk · Acciones masivas sobre presupuestos seleccionados.
 * op=estado → cambia el estado (no permite 'aceptado', que tiene flujo propio).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$op  = trim((string)($_POST['op'] ?? ''));
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($v) => $v > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay presupuestos seleccionados.', 'type' => 'error'];

if ($op === 'estado') {
    $estado = trim((string)($_POST['estado'] ?? ''));
    if (!isset(gobp_estados_presupuesto()[$estado]) || $estado === 'aceptado') {
        return ['ok' => false, 'msg' => 'Estado no válido para acción masiva.', 'type' => 'error'];
    }
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("UPDATE gob_presupuestos SET estado=?, updated_at=" . gob_sql_now($pdo) . " WHERE id IN ($ph)");
        $st->execute(array_merge([$estado], $ids));
        foreach ($ids as $pid) gob_audit('presupuestos', 'gob_presupuestos', $pid, 'estado', 'estado', null, $estado);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
    }
    return ['ok' => true, 'msg' => count($ids) . ' presupuesto(s) actualizados a ' . gobp_estados_presupuesto()[$estado]['label'] . '.', 'type' => 'success'];
}

return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
