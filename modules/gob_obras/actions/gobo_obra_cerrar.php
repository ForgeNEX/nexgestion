<?php
/**
 * NEX Obras · gob_obras · Cierre de obra: estado terminada|entregada + fecha_fin_real.
 * NO crea garantías aquí (eso es del dominio Postventa, que las activa al
 * detectar la entrega). Notifica al jefe de obra si tiene usuario ligado.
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
$estado = (string)($_POST['estado'] ?? 'terminada');
$fecha  = trim((string)($_POST['fecha_fin_real'] ?? '')) ?: date('Y-m-d');
$obra   = $id > 0 ? gob_fetch('gob_obras', $id) : null;

if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];
if (!in_array($estado, ['terminada', 'entregada'], true))
    return ['ok' => false, 'msg' => 'El cierre solo admite estado terminada o entregada.', 'type' => 'error'];
if (in_array($obra['estado'], ['terminada', 'entregada'], true) && $obra['estado'] === $estado)
    return ['ok' => true, 'msg' => 'La obra ya estaba cerrada como ' . gobo_estados_obra()[$estado]['label'] . '.', 'type' => 'success'];

try {
    $pdo->prepare("UPDATE gob_obras SET estado=?, fecha_fin_real=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $fecha, $id]);
    gob_audit('obras', 'gob_obras', $id, 'cerrar', 'estado', $obra['estado'], $estado);

    // Aviso al usuario del jefe de obra (si lo tiene) o al admin
    $notifUser = 1;
    if (!empty($obra['jefe_obra_id'])) {
        $t = gob_fetch('gob_trabajadores', (int)$obra['jefe_obra_id']);
        if ($t && !empty($t['user_id'])) $notifUser = (int)$t['user_id'];
    }
    gob_notify($notifUser, 'obra_cerrada', 'Obra ' . $obra['numero'] . ' ' . gobo_estados_obra()[$estado]['label'],
        $obra['nombre'] . ' cerrada con fecha fin real ' . gob_date_es($fecha) . '.',
        'router.php?view=gobo_proyecto_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cerrar la obra: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' cerrada como ' . gobo_estados_obra()[$estado]['label'] . ' (' . gob_date_es($fecha) . ').', 'type' => 'success'];
