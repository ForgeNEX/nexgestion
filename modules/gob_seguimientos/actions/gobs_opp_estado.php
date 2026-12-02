<?php
/**
 * NEX Obras · gob_seguimientos — Cambia el ESTADO de una oportunidad (abierta/ganada/perdida).
 * Perdida exige motivo_perdida. Ganada registra la interacción de cierre en el
 * timeline del lead/cliente y notifica al agente (el front ofrece después crear
 * presupuesto —opp_presupuesto— o preventa).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo = $GLOBALS['pdo'];
gobs_pipeline_v2_ensure($pdo); // columna motivo_perdida_detalle en instalaciones previas

$id      = (int)($_POST['id'] ?? 0);
$estado  = (string)($_POST['estado'] ?? '');
$motivo  = trim((string)($_POST['motivo_perdida'] ?? $_POST['motivo'] ?? ''));
$detalle = trim((string)($_POST['motivo_perdida_detalle'] ?? '')) ?: null;

$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if (!isset(gobs_estados_oportunidad()[$estado])) return gob_action_respond(['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error']);
// El motivo es una CLAVE del catálogo configurable (gobs_motivos_perdida): así
// se puede agregar en la analítica del funnel. El matiz del comercial va en
// motivo_perdida_detalle, que es libre y opcional.
$motivosCat = gobs_motivos_perdida();
if ($estado === 'perdida') {
    if ($motivo === '') {
        return gob_action_respond(['ok' => false, 'msg' => 'Indica el motivo de la pérdida.', 'type' => 'error', 'errors' => ['motivo_perdida' => 'El motivo es obligatorio.']]);
    }
    if (!isset($motivosCat[$motivo])) {
        return gob_action_respond(['ok' => false, 'msg' => 'Motivo de pérdida no válido.', 'type' => 'error', 'errors' => ['motivo_perdida' => 'Elige un motivo de la lista.']]);
    }
}

try {
    $pdo->prepare("UPDATE gob_oportunidades SET estado=?, motivo_perdida=?, motivo_perdida_detalle=?, etapa_desde=" . gob_sql_now($pdo) . ", updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $estado === 'perdida' ? $motivo : null, $estado === 'perdida' ? $detalle : null, $id]);
    gob_audit('crm', 'gob_oportunidades', $id, 'estado', 'estado', $opp['estado'], $estado);

    // Apunte en el timeline 360 (gob_interacciones es de gob_clientes360): solo si está
    if (!empty($opp['lead_id']) && gob_table_exists($pdo, 'gob_interacciones')) {
        $titulo = $estado === 'ganada' ? 'Oportunidad GANADA' : ($estado === 'perdida' ? 'Oportunidad perdida' : 'Oportunidad reabierta');
        $motivoTxt = $estado === 'perdida'
            ? ' · Motivo: ' . gobs_motivo_perdida_label($motivo) . ($detalle ? ' (' . $detalle . ')' : '')
            : '';
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('lead', ?, ?, 'nota', ?, ?, ?)")
            ->execute([(int)$opp['lead_id'], $opp['client_id'] ?: null, $titulo,
                       $opp['nombre'] . $motivoTxt, gob_current_user_id()]);
    }
    if (!empty($opp['agente_id'])) {
        gob_notify((int)$opp['agente_id'], 'crm',
            $estado === 'ganada' ? 'Oportunidad ganada' : 'Oportunidad ' . $estado,
            '«' . $opp['nombre'] . '» (' . gob_money($opp['importe_estimado']) . ')', 'router.php?view=gobs_pipeline');
    }
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'msg' => 'Oportunidad marcada como ' . gobs_estados_oportunidad()[$estado]['label'] . '.', 'type' => 'success', 'client_id' => (int)($opp['client_id'] ?? 0)]);
