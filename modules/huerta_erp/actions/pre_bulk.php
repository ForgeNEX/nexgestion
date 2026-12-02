<?php
/**
 * pre_bulk · Acciones masivas sobre presupuestos seleccionados.
 * op=estado → cambia el estado (no permite 'aceptado', que tiene flujo propio).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuestos.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$op  = trim((string)($_POST['op'] ?? ''));
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($v) => $v > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay presupuestos seleccionados.', 'type' => 'error'];

if ($op === 'estado') {
    $estado = trim((string)($_POST['estado'] ?? ''));
    if (!isset(hue_estados_presupuesto()[$estado]) || $estado === 'aceptado') {
        return ['ok' => false, 'msg' => 'Estado no válido para acción masiva.', 'type' => 'error'];
    }
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("UPDATE hue_presupuestos SET estado=?, updated_at=" . hue_sql_now($pdo) . " WHERE id IN ($ph)");
        $st->execute(array_merge([$estado], $ids));
        foreach ($ids as $pid) hue_audit('presupuestos', 'hue_presupuestos', $pid, 'estado', 'estado', null, $estado);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
    }
    return ['ok' => true, 'msg' => count($ids) . ' presupuesto(s) actualizados a ' . hue_estados_presupuesto()[$estado]['label'] . '.', 'type' => 'success'];
}

return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
