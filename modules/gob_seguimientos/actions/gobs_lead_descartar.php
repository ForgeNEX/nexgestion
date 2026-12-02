<?php
/** NEX Obras · gob_seguimientos — Descarte de un lead con MOTIVO obligatorio. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$motivo = trim((string)($_POST['motivo_descarte'] ?? $_POST['motivo'] ?? ''));

$lead = $id > 0 ? gob_fetch('gob_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if ($motivo === '') return ['ok' => false, 'msg' => 'Indica el motivo del descarte.', 'type' => 'error', 'errors' => ['motivo_descarte' => 'El motivo es obligatorio.']];

try {
    $pdo->prepare("UPDATE gob_leads SET estado='descartado', motivo_descarte=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$motivo, $id]);
    gob_audit('crm', 'gob_leads', $id, 'descartar', 'estado', $lead['estado'], 'descartado');
    if (gob_table_exists($pdo, 'gob_interacciones')) { // timeline de gob_clientes360: solo si está
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('lead', ?, ?, 'nota', 'Lead descartado', ?, ?)")
            ->execute([$id, $lead['client_id'] ?: null, 'Motivo: ' . $motivo, gob_current_user_id()]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al descartar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Lead «' . $lead['nombre'] . '» descartado.', 'type' => 'success'];
