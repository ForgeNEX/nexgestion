<?php
/**
 * CORECONS · D2 CRM — Registra una interacción en el timeline del lead
 * (llamada, visita, email, whatsapp, reunión, nota o tarea programada).
 * Tras guardar reclasifica el lead (las interacciones puntúan en go_lead_score).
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

$leadId  = (int)($_POST['lead_id'] ?? $_POST['id'] ?? 0);
$tipo    = (string)($_POST['tipo'] ?? 'nota');
$titulo  = trim((string)($_POST['titulo'] ?? ''));
$detalle = trim((string)($_POST['detalle'] ?? '')) ?: null;
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: null;
$geo     = trim((string)($_POST['geolocalizacion'] ?? '')) ?: null;

$tiposValidos = ['llamada', 'email', 'visita', 'whatsapp', 'reunion', 'nota', 'tarea'];
$lead = $leadId > 0 ? go_fetch('go_leads', $leadId) : null;

$errors = [];
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if (!in_array($tipo, $tiposValidos, true)) $tipo = 'nota';
if ($titulo === '') $errors['titulo'] = 'El título de la interacción es obligatorio.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, geolocalizacion, fecha, user_id)
                   VALUES ('lead', ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$leadId, $lead['client_id'] ?: null, $tipo, $titulo, $detalle, $geo, $fecha, go_current_user_id()]);
    $intId = (int)$pdo->lastInsertId();
    go_audit('crm', 'go_interacciones', $intId, 'crear', 'tipo', null, $tipo);

    // Las interacciones alimentan el score IA → reclasificar
    $sc = go_lead_score($pdo, go_fetch('go_leads', $leadId) ?? []);
    $pdo->prepare("UPDATE go_leads SET score=?, clasificacion=?, prob_cierre=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$sc['score'], $sc['clasificacion'], $sc['prob'], $leadId]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar la interacción: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Interacción registrada. Score IA actualizado a ' . (int)$sc['score'] . '.', 'type' => 'success', 'id' => $intId];
