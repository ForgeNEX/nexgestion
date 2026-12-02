<?php
/**
 * PROYECTOS · actions/hito_estado.php — Transición de estado de un hito:
 * pendiente → en_curso → entregado → aprobado (solo hacia delante; 'aprobado'
 * solo si requiere_aprobacion). entregado_at/aprobado_at se fijan en PHP
 * (portabilidad). Al entregar o aprobar notifica al responsable del proyecto
 * y al decisor, y audita el cambio.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = trim((string)($_POST['estado'] ?? ''));

$h = $id > 0 ? pj_fetch('pj_hitos', $id) : null;
if (!$h) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Hito no encontrado.'];
}
if (!isset(pj_estados_hito()[$estado])) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Estado no válido.'];
}

$orden  = ['pendiente' => 0, 'en_curso' => 1, 'entregado' => 2, 'aprobado' => 3];
$actual = (string)$h['estado'];
if ($orden[$estado] <= $orden[$actual]) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Transición no permitida: el hito ya está en «' . pj_estados_hito()[$actual]['label'] . '».'];
}
if ($estado === 'aprobado' && (int)$h['requiere_aprobacion'] !== 1) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Este hito no requiere aprobación: márcalo como entregado.'];
}

$pid = (int)$h['proyecto_id'];
$p   = pj_fetch('pj_proyectos', $pid);
$now = date('Y-m-d H:i:s'); // fecha en PHP (portabilidad SQLite/MySQL)

try {
    $sets   = ['estado = ?'];
    $params = [$estado];
    if ($estado === 'entregado') { $sets[] = 'entregado_at = ?'; $params[] = $now; }
    if ($estado === 'aprobado')  { $sets[] = 'aprobado_at = ?';  $params[] = $now; if (empty($h['entregado_at'])) { $sets[] = 'entregado_at = ?'; $params[] = $now; } }
    $params[] = $id;
    $pdo->prepare('UPDATE pj_hitos SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    pj_audit($pid, 'pj_hitos', $id, 'estado', 'estado', $actual, $estado);

    // Notificación al responsable del proyecto y al decisor en entregado/aprobado
    if (in_array($estado, ['entregado', 'aprobado'], true) && $p) {
        $verbo  = $estado === 'entregado' ? 'entregada' : 'aprobada';
        $titulo = 'Entrega «' . (string)$h['nombre'] . '» ' . $verbo;
        $msgTxt = 'Proyecto «' . (string)$p['nombre'] . '» · ' . pj_datetime_es($now);
        $link   = 'router.php?view=proyectos_detalle&id=' . $pid . '&tab=entregas';
        $destinatarios = array_unique(array_filter([
            (int)($p['responsable_user_id'] ?? 0),
            (int)($p['decisor_user_id'] ?? 0),
        ]));
        foreach ($destinatarios as $uid) {
            pj_notify($uid, 'success', $titulo, $msgTxt, $link, 'hito_' . $estado . ':' . $id . ':' . $uid);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al cambiar el estado: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Hito «' . (string)$h['nombre'] . '» marcado como ' . pj_estados_hito()[$estado]['label'] . '.'];
