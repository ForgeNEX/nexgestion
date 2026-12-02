<?php
/**
 * NEX Obras · gob_obras · Desplazar una fase/hito del cronograma ±N días (crono_move).
 * Mueve fecha_inicio y fecha_fin en bloque conservando la duración.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$dias = (int)($_POST['dias'] ?? 0);
$t    = $id > 0 ? gob_fetch('gob_crono_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La fase no existe.', 'type' => 'error'];
if ($dias === 0) return ['ok' => false, 'msg' => 'Indica cuántos días desplazar (±).', 'type' => 'error'];

$mueve = fn(string $iso): string => date('Y-m-d', strtotime($iso . ' ' . ($dias > 0 ? '+' : '') . $dias . ' days'));

try {
    $pdo->prepare('UPDATE gob_crono_tareas SET fecha_inicio=?, fecha_fin=? WHERE id=?')
        ->execute([$mueve($t['fecha_inicio']), $mueve($t['fecha_fin']), $id]);
    gob_audit('obras', 'gob_crono_tareas', $id, 'mover', 'fecha_inicio', $t['fecha_inicio'], $mueve($t['fecha_inicio']));
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al desplazar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => '«' . $t['nombre'] . '» desplazada ' . ($dias > 0 ? '+' : '') . $dias . ' día(s).', 'type' => 'success'];
