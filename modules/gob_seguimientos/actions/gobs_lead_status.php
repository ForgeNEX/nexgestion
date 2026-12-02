<?php
/**
 * NEX Obras · gob_seguimientos — Cambio de estado de un lead (nuevo/contactado/cualificado).
 * Para 'descartado' usar lead_descartar (exige motivo). Reclasifica con gobs_lead_score.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');

$lead = $id > 0 ? gob_fetch('gob_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if (!isset(gobs_estados_lead()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === 'descartado') return ['ok' => false, 'msg' => 'Para descartar usa la acción de descarte (requiere motivo).', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE gob_leads SET estado=?, motivo_descarte=NULL, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $id]);
    gob_audit('crm', 'gob_leads', $id, 'estado', 'estado', $lead['estado'], $estado);
    $sc = gobs_lead_score($pdo, gob_fetch('gob_leads', $id) ?? []);
    $pdo->prepare("UPDATE gob_leads SET score=?, clasificacion=?, prob_cierre=? WHERE id=?")
        ->execute([$sc['score'], $sc['clasificacion'], $sc['prob'], $id]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a «' . gobs_estados_lead()[$estado]['label'] . '».', 'type' => 'success'];
