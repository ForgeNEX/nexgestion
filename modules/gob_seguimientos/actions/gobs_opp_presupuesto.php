<?php
/**
 * NEX Obras · gob_seguimientos — Crea un PRESUPUESTO BORRADOR ligado a la oportunidad
 * (numeración PRE-…, márgenes por defecto de gob_settings) y redirige por
 * HX-Redirect al detalle del presupuesto. Requiere que la oportunidad tenga
 * cliente asociado. Se llama por hx-post desde el flujo «ganada» del pipeline.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? $_POST['oportunidad_id'] ?? 0);
$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return ['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error'];
if (empty($opp['client_id'])) {
    return ['ok' => false, 'msg' => 'La oportunidad no tiene cliente asociado: asígnale un cliente antes de generar el presupuesto.', 'type' => 'error'];
}

// gob_presupuestos pertenece al módulo Presupuestos IA: degradar si no está instalado
if (!gob_table_exists($pdo, 'gob_presupuestos')) {
    return ['ok' => false, 'msg' => 'Instala el módulo Presupuestos IA para generar presupuestos desde oportunidades.', 'type' => 'warning'];
}

// Si ya tiene presupuesto ligado, ir directamente a él (no duplicar)
if (!empty($opp['presupuesto_id']) && gob_fetch('gob_presupuestos', (int)$opp['presupuesto_id'])) {
    header('HX-Redirect: ' . gob_admin_url('router.php?view=gobp_presupuesto_detalle&id=' . (int)$opp['presupuesto_id']));
    return;
}

try {
    $numero = gob_next_number($pdo, 'PRE');
    $pdo->prepare("INSERT INTO gob_presupuestos (numero, client_id, oportunidad_id, tipo_obra, origen, gg_pct, bi_pct, indirectos_pct, estado, valido_hasta, notas, created_by)
                   VALUES (?,?,?,?, 'manual', ?, ?, ?, 'borrador', ?, ?, ?)")
        ->execute([
            $numero, (int)$opp['client_id'], $id, $opp['tipo_obra'],
            (float)gob_setting_get('gob_gg_pct_def', 13),
            (float)gob_setting_get('gob_bi_pct_def', 6),
            (float)gob_setting_get('gob_indirectos_pct_def', 0),
            date('Y-m-d', strtotime('+30 days')),
            'Generado desde la oportunidad «' . $opp['nombre'] . '» (importe estimado ' . gob_money($opp['importe_estimado']) . ').',
            gob_current_user_id(),
        ]);
    $preId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE gob_oportunidades SET presupuesto_id=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")->execute([$preId, $id]);
    gob_audit('crm', 'gob_presupuestos', $preId, 'crear', 'oportunidad_id', null, (string)$id);
    if (!empty($opp['lead_id']) && gob_table_exists($pdo, 'gob_interacciones')) { // timeline de gob_clientes360
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('lead', ?, ?, 'nota', 'Presupuesto solicitado', ?, ?)")
            ->execute([(int)$opp['lead_id'], $opp['client_id'], 'Borrador ' . $numero . ' creado desde el pipeline.', gob_current_user_id()]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al crear el presupuesto: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: ' . gob_admin_url('router.php?view=gobp_presupuesto_detalle&id=' . $preId . '&saved=1'));
return;
