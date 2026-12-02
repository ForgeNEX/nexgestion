<?php
/**
 * CORECONS · D2 CRM — Cambia el ESTADO de una oportunidad (abierta/ganada/perdida).
 * Perdida exige motivo_perdida. Ganada registra la interacción de cierre en el
 * timeline del lead/cliente y notifica al agente (el front ofrece después crear
 * presupuesto —opp_presupuesto— o preventa).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$motivo = trim((string)($_POST['motivo_perdida'] ?? $_POST['motivo'] ?? ''));

$opp = $id > 0 ? go_fetch('go_oportunidades', $id) : null;
if (!$opp) return go_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if (!isset(go_estados_oportunidad()[$estado])) return go_action_respond(['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error']);
if ($estado === 'perdida' && $motivo === '') {
    return go_action_respond(['ok' => false, 'msg' => 'Indica el motivo de la pérdida.', 'type' => 'error', 'errors' => ['motivo_perdida' => 'El motivo es obligatorio.']]);
}

try {
    $pdo->prepare("UPDATE go_oportunidades SET estado=?, motivo_perdida=?, etapa_desde=" . go_sql_now($pdo) . ", updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $estado === 'perdida' ? $motivo : null, $id]);
    go_audit('crm', 'go_oportunidades', $id, 'estado', 'estado', $opp['estado'], $estado);

    if (!empty($opp['lead_id'])) {
        $titulo = $estado === 'ganada' ? 'Oportunidad GANADA' : ($estado === 'perdida' ? 'Oportunidad perdida' : 'Oportunidad reabierta');
        $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('lead', ?, ?, 'nota', ?, ?, ?)")
            ->execute([(int)$opp['lead_id'], $opp['client_id'] ?: null, $titulo,
                       $opp['nombre'] . ($estado === 'perdida' ? ' · Motivo: ' . $motivo : ''), go_current_user_id()]);
    }
    if (!empty($opp['agente_id'])) {
        go_notify((int)$opp['agente_id'], 'crm',
            $estado === 'ganada' ? 'Oportunidad ganada' : 'Oportunidad ' . $estado,
            '«' . $opp['nombre'] . '» (' . go_money($opp['importe_estimado']) . ')', 'router.php?view=obras_pipeline');
    }
} catch (Throwable $e) {
    return go_action_respond(['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error']);
}

return go_action_respond(['ok' => true, 'msg' => 'Oportunidad marcada como ' . go_estados_oportunidad()[$estado]['label'] . '.', 'type' => 'success', 'client_id' => (int)($opp['client_id'] ?? 0)]);
