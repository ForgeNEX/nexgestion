<?php
/**
 * Grupo Huerta · Desplazar una fase/hito del cronograma ±N días (crono_move).
 * Mueve fecha_inicio y fecha_fin en bloque conservando la duración.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$dias = (int)($_POST['dias'] ?? 0);
$t    = $id > 0 ? hue_fetch('hue_crono_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La fase no existe.', 'type' => 'error'];
if ($dias === 0) return ['ok' => false, 'msg' => 'Indica cuántos días desplazar (±).', 'type' => 'error'];

$mueve = fn(string $iso): string => date('Y-m-d', strtotime($iso . ' ' . ($dias > 0 ? '+' : '') . $dias . ' days'));

try {
    $pdo->prepare('UPDATE hue_crono_tareas SET fecha_inicio=?, fecha_fin=? WHERE id=?')
        ->execute([$mueve($t['fecha_inicio']), $mueve($t['fecha_fin']), $id]);
    hue_audit('obras', 'hue_crono_tareas', $id, 'mover', 'fecha_inicio', $t['fecha_inicio'], $mueve($t['fecha_inicio']));
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al desplazar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => '«' . $t['nombre'] . '» desplazada ' . ($dias > 0 ? '+' : '') . $dias . ' día(s).', 'type' => 'success'];
