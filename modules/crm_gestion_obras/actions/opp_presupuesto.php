<?php
/**
 * CORECONS · D2 CRM — Crea un PRESUPUESTO BORRADOR ligado a la oportunidad
 * (numeración PRE-…, márgenes por defecto de go_settings) y redirige por
 * HX-Redirect al detalle del presupuesto. Requiere que la oportunidad tenga
 * cliente asociado. Se llama por hx-post desde el flujo «ganada» del pipeline.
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

$id  = (int)($_POST['id'] ?? $_POST['oportunidad_id'] ?? 0);
$opp = $id > 0 ? go_fetch('go_oportunidades', $id) : null;
if (!$opp) return ['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error'];
if (empty($opp['client_id'])) {
    return ['ok' => false, 'msg' => 'La oportunidad no tiene cliente asociado: asígnale un cliente antes de generar el presupuesto.', 'type' => 'error'];
}

// Si ya tiene presupuesto ligado, ir directamente a él (no duplicar)
if (!empty($opp['presupuesto_id']) && go_fetch('go_presupuestos', (int)$opp['presupuesto_id'])) {
    header('HX-Redirect: router.php?view=obras_presupuesto_detalle&id=' . (int)$opp['presupuesto_id']);
    return;
}

try {
    $numero = go_next_number($pdo, 'PRE');
    $pdo->prepare("INSERT INTO go_presupuestos (numero, client_id, oportunidad_id, tipo_obra, origen, gg_pct, bi_pct, indirectos_pct, estado, valido_hasta, notas, created_by)
                   VALUES (?,?,?,?, 'manual', ?, ?, ?, 'borrador', ?, ?, ?)")
        ->execute([
            $numero, (int)$opp['client_id'], $id, $opp['tipo_obra'],
            (float)go_setting_get('go_gg_pct_def', 13),
            (float)go_setting_get('go_bi_pct_def', 6),
            (float)go_setting_get('go_indirectos_pct_def', 0),
            date('Y-m-d', strtotime('+30 days')),
            'Generado desde la oportunidad «' . $opp['nombre'] . '» (importe estimado ' . go_money($opp['importe_estimado']) . ').',
            go_current_user_id(),
        ]);
    $preId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE go_oportunidades SET presupuesto_id=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")->execute([$preId, $id]);
    go_audit('crm', 'go_presupuestos', $preId, 'crear', 'oportunidad_id', null, (string)$id);
    if (!empty($opp['lead_id'])) {
        $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id)
                       VALUES ('lead', ?, ?, 'nota', 'Presupuesto solicitado', ?, ?)")
            ->execute([(int)$opp['lead_id'], $opp['client_id'], 'Borrador ' . $numero . ' creado desde el pipeline.', go_current_user_id()]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al crear el presupuesto: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=obras_presupuesto_detalle&id=' . $preId . '&saved=1');
return;
