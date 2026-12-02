<?php
/**
 * CORECONS · D2 CRM — Cambio de estado de un lead (nuevo/contactado/cualificado).
 * Para 'descartado' usar lead_descartar (exige motivo). Reclasifica con go_lead_score.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');

$lead = $id > 0 ? go_fetch('go_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if (!isset(go_estados_lead()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === 'descartado') return ['ok' => false, 'msg' => 'Para descartar usa la acción de descarte (requiere motivo).', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE go_leads SET estado=?, motivo_descarte=NULL, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$estado, $id]);
    go_audit('crm', 'go_leads', $id, 'estado', 'estado', $lead['estado'], $estado);
    $sc = go_lead_score($pdo, go_fetch('go_leads', $id) ?? []);
    $pdo->prepare("UPDATE go_leads SET score=?, clasificacion=?, prob_cierre=? WHERE id=?")
        ->execute([$sc['score'], $sc['clasificacion'], $sc['prob'], $id]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Estado actualizado a «' . go_estados_lead()[$estado]['label'] . '».', 'type' => 'success'];
