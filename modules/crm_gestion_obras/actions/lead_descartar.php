<?php
/** CORECONS · D2 CRM — Descarte de un lead con MOTIVO obligatorio. */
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
$motivo = trim((string)($_POST['motivo_descarte'] ?? $_POST['motivo'] ?? ''));

$lead = $id > 0 ? go_fetch('go_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if ($motivo === '') return ['ok' => false, 'msg' => 'Indica el motivo del descarte.', 'type' => 'error', 'errors' => ['motivo_descarte' => 'El motivo es obligatorio.']];

try {
    $pdo->prepare("UPDATE go_leads SET estado='descartado', motivo_descarte=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$motivo, $id]);
    go_audit('crm', 'go_leads', $id, 'descartar', 'estado', $lead['estado'], 'descartado');
    $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                   VALUES ('lead', ?, ?, 'nota', 'Lead descartado', ?, ?)")
        ->execute([$id, $lead['client_id'] ?: null, 'Motivo: ' . $motivo, go_current_user_id()]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al descartar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Lead «' . $lead['nombre'] . '» descartado.', 'type' => 'success'];
