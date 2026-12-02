<?php
/**
 * CORECONS · D2 CRM — Convierte un lead en OPORTUNIDAD del pipeline.
 * Crea go_oportunidades en etapa 'contacto' (importe = presupuesto estimado del
 * lead), marca el lead como cualificado, registra la interacción y redirige por
 * HX-Redirect al pipeline (la llamada llega por hx-post → HTMX sigue la cabecera).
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

$id   = (int)($_POST['id'] ?? 0);
$lead = $id > 0 ? go_fetch('go_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if ($lead['estado'] === 'descartado') return ['ok' => false, 'msg' => 'Un lead descartado no puede convertirse.', 'type' => 'error'];

// Evita duplicar: si ya tiene una oportunidad abierta, vamos al pipeline sin crear otra
$st = $pdo->prepare("SELECT id FROM go_oportunidades WHERE lead_id=? AND estado='abierta'");
$st->execute([$id]);
if ($st->fetchColumn()) {
    header('HX-Redirect: router.php?view=obras_pipeline');
    return;
}

try {
    $nombre = go_type_label($lead['tipo_proyecto']) . ' · ' . $lead['nombre'] . ($lead['zona'] ? ' (' . $lead['zona'] . ')' : '');
    $pdo->prepare("INSERT INTO go_oportunidades (lead_id, client_id, nombre, tipo_obra, importe_estimado, etapa, etapa_desde, estado, prob_cierre, agente_id)
                   VALUES (?,?,?,?,?, 'contacto', " . go_sql_now($pdo) . ", 'abierta', ?, ?)")
        ->execute([$id, $lead['client_id'] ?: null, $nombre, $lead['tipo_proyecto'],
                   (float)($lead['presupuesto_estimado'] ?? 0), (float)($lead['prob_cierre'] ?? 0), $lead['agente_id'] ?: null]);
    $oppId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE go_leads SET estado='cualificado', updated_at=" . go_sql_now($pdo) . " WHERE id=?")->execute([$id]);
    $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                   VALUES ('lead', ?, ?, 'nota', 'Convertido en oportunidad', ?, ?)")
        ->execute([$id, $lead['client_id'] ?: null, 'Oportunidad #' . $oppId . ' creada en etapa Contacto.', go_current_user_id()]);
    go_audit('crm', 'go_oportunidades', $oppId, 'crear', 'lead_id', null, (string)$id);
    if (!empty($lead['agente_id'])) {
        go_notify((int)$lead['agente_id'], 'crm', 'Nueva oportunidad', 'El lead «' . $lead['nombre'] . '» se ha convertido en oportunidad.', 'router.php?view=obras_pipeline');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al convertir: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=obras_pipeline&saved=1');
return;
