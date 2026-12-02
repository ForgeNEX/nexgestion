<?php
/**
 * CORECONS · Cierre de obra: estado terminada|entregada + fecha_fin_real.
 * NO crea garantías aquí (eso es del dominio Postventa, que las activa al
 * detectar la entrega). Notifica al jefe de obra si tiene usuario ligado.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyectos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? 'terminada');
$fecha  = trim((string)($_POST['fecha_fin_real'] ?? '')) ?: date('Y-m-d');
$obra   = $id > 0 ? go_fetch('go_obras', $id) : null;

if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];
if (!in_array($estado, ['terminada', 'entregada'], true))
    return ['ok' => false, 'msg' => 'El cierre solo admite estado terminada o entregada.', 'type' => 'error'];
if (in_array($obra['estado'], ['terminada', 'entregada'], true) && $obra['estado'] === $estado)
    return ['ok' => true, 'msg' => 'La obra ya estaba cerrada como ' . go_estados_obra()[$estado]['label'] . '.', 'type' => 'success'];

try {
    $pdo->prepare("UPDATE go_obras SET estado=?, fecha_fin_real=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $fecha, $id]);
    go_audit('obras', 'go_obras', $id, 'cerrar', 'estado', $obra['estado'], $estado);

    // Aviso al usuario del jefe de obra (si lo tiene) o al admin
    $notifUser = 1;
    if (!empty($obra['jefe_obra_id'])) {
        $t = go_fetch('go_trabajadores', (int)$obra['jefe_obra_id']);
        if ($t && !empty($t['user_id'])) $notifUser = (int)$t['user_id'];
    }
    go_notify($notifUser, 'obra_cerrada', 'Obra ' . $obra['numero'] . ' ' . go_estados_obra()[$estado]['label'],
        $obra['nombre'] . ' cerrada con fecha fin real ' . go_date_es($fecha) . '.',
        'router.php?view=obras_proyecto_detalle&id=' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cerrar la obra: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' cerrada como ' . go_estados_obra()[$estado]['label'] . ' (' . go_date_es($fecha) . ').', 'type' => 'success'];
