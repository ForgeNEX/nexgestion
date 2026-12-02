<?php
/**
 * CORECONS · Cambio rápido de estado de obra (go_estados_obra). Al pasar a
 * terminada/entregada fija fecha_fin_real si no existía (el cierre formal con
 * fecha elegida es obra_cerrar). Devuelve flash: el router re-renderiza la
 * vista conservando &tab=.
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
$estado = (string)($_POST['estado'] ?? '');
$obra   = $id > 0 ? go_fetch('go_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];
if (!isset(go_estados_obra()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === $obra['estado']) return ['ok' => true, 'msg' => 'La obra ya estaba en ese estado.', 'type' => 'success'];

try {
    $cerrando = in_array($estado, ['terminada', 'entregada'], true);
    $finReal  = $cerrando ? ($obra['fecha_fin_real'] ?: date('Y-m-d')) : $obra['fecha_fin_real'];
    $pdo->prepare("UPDATE go_obras SET estado=?, fecha_fin_real=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $finReal, $id]);
    go_audit('obras', 'go_obras', $id, 'cambiar_estado', 'estado', $obra['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' → ' . go_estados_obra()[$estado]['label'] . '.', 'type' => 'success'];
