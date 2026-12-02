<?php
/**
 * NEX Obras · gob_obras · Cambio rápido de estado de obra (gobo_estados_obra). Al pasar a
 * terminada/entregada fija fecha_fin_real si no existía (el cierre formal con
 * fecha elegida es obra_cerrar). Devuelve flash: el router re-renderiza la
 * vista conservando &tab=.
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

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$obra   = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];
if (!isset(gobo_estados_obra()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === $obra['estado']) return ['ok' => true, 'msg' => 'La obra ya estaba en ese estado.', 'type' => 'success'];

try {
    $cerrando = in_array($estado, ['terminada', 'entregada'], true);
    $finReal  = $cerrando ? ($obra['fecha_fin_real'] ?: date('Y-m-d')) : $obra['fecha_fin_real'];
    $pdo->prepare("UPDATE gob_obras SET estado=?, fecha_fin_real=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $finReal, $id]);
    gob_audit('obras', 'gob_obras', $id, 'cambiar_estado', 'estado', $obra['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' → ' . gobo_estados_obra()[$estado]['label'] . '.', 'type' => 'success'];
