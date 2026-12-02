<?php
/**
 * NEX Obras · gob_seguimientos — Registra una interacción en el timeline del lead
 * (llamada, visita, email, whatsapp, reunión, nota o tarea programada).
 * Tras guardar reclasifica el lead (las interacciones puntúan en gobs_lead_score).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$leadId  = (int)($_POST['lead_id'] ?? $_POST['id'] ?? 0);
$tipo    = (string)($_POST['tipo'] ?? 'nota');
$titulo  = trim((string)($_POST['titulo'] ?? ''));
$detalle = trim((string)($_POST['detalle'] ?? '')) ?: null;
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: null;
$geo     = trim((string)($_POST['geolocalizacion'] ?? '')) ?: null;

$tiposValidos = ['llamada', 'email', 'visita', 'whatsapp', 'reunion', 'nota', 'tarea'];
$lead = $leadId > 0 ? gob_fetch('gob_leads', $leadId) : null;

$errors = [];
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if (!in_array($tipo, $tiposValidos, true)) $tipo = 'nota';
if ($titulo === '') $errors['titulo'] = 'El título de la interacción es obligatorio.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

// El timeline vive en gob_interacciones (módulo Clientes 360°): degradar si falta
if (!gob_table_exists($pdo, 'gob_interacciones')) {
    return ['ok' => false, 'msg' => 'Instala el módulo Clientes 360° para registrar interacciones en el timeline.', 'type' => 'warning'];
}

try {
    $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, geolocalizacion, fecha, user_id)
                   VALUES ('lead', ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$leadId, $lead['client_id'] ?: null, $tipo, $titulo, $detalle, $geo, $fecha, gob_current_user_id()]);
    $intId = (int)$pdo->lastInsertId();
    gob_audit('crm', 'gob_interacciones', $intId, 'crear', 'tipo', null, $tipo);

    // Las interacciones alimentan el score IA → reclasificar
    $sc = gobs_lead_score($pdo, gob_fetch('gob_leads', $leadId) ?? []);
    $pdo->prepare("UPDATE gob_leads SET score=?, clasificacion=?, prob_cierre=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$sc['score'], $sc['clasificacion'], $sc['prob'], $leadId]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar la interacción: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Interacción registrada. Score IA actualizado a ' . (int)$sc['score'] . '.', 'type' => 'success', 'id' => $intId];
