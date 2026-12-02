<?php
/**
 * NEX Obras · gob_seguimientos — Convierte un lead en OPORTUNIDAD del pipeline.
 * Crea gob_oportunidades en etapa 'contacto' (importe = presupuesto estimado del
 * lead), marca el lead como cualificado, registra la interacción y redirige por
 * HX-Redirect al pipeline (la llamada llega por hx-post → HTMX sigue la cabecera).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$lead = $id > 0 ? gob_fetch('gob_leads', $id) : null;
if (!$lead) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
if ($lead['estado'] === 'descartado') return ['ok' => false, 'msg' => 'Un lead descartado no puede convertirse.', 'type' => 'error'];

// Evita duplicar: si ya tiene una oportunidad abierta, vamos al pipeline sin crear otra
$st = $pdo->prepare("SELECT id FROM gob_oportunidades WHERE lead_id=? AND estado='abierta'");
$st->execute([$id]);
if ($st->fetchColumn()) {
    header('HX-Redirect: ' . gob_admin_url('router.php?view=gobs_pipeline'));
    return;
}

try {
    $nombre = gob_type_label($lead['tipo_proyecto']) . ' · ' . $lead['nombre'] . ($lead['zona'] ? ' (' . $lead['zona'] . ')' : '');
    $pdo->prepare("INSERT INTO gob_oportunidades (lead_id, client_id, nombre, tipo_obra, importe_estimado, etapa, etapa_desde, estado, prob_cierre, agente_id)
                   VALUES (?,?,?,?,?, 'contacto', " . gob_sql_now($pdo) . ", 'abierta', ?, ?)")
        ->execute([$id, $lead['client_id'] ?: null, $nombre, $lead['tipo_proyecto'],
                   (float)($lead['presupuesto_estimado'] ?? 0), (float)($lead['prob_cierre'] ?? 0), $lead['agente_id'] ?: null]);
    $oppId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE gob_leads SET estado='cualificado', updated_at=" . gob_sql_now($pdo) . " WHERE id=?")->execute([$id]);
    // Timeline 360 (gob_interacciones es de gob_clientes360): registrar solo si está
    if (gob_table_exists($pdo, 'gob_interacciones')) {
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('lead', ?, ?, 'nota', 'Convertido en oportunidad', ?, ?)")
            ->execute([$id, $lead['client_id'] ?: null, 'Oportunidad #' . $oppId . ' creada en etapa Contacto.', gob_current_user_id()]);
    }
    gob_audit('crm', 'gob_oportunidades', $oppId, 'crear', 'lead_id', null, (string)$id);
    if (!empty($lead['agente_id'])) {
        gob_notify((int)$lead['agente_id'], 'crm', 'Nueva oportunidad', 'El lead «' . $lead['nombre'] . '» se ha convertido en oportunidad.', 'router.php?view=gobs_pipeline');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al convertir: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: ' . gob_admin_url('router.php?view=gobs_pipeline&saved=1'));
return;
