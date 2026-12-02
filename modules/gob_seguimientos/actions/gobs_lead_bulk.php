<?php
/**
 * NEX Obras · gob_seguimientos — Acciones en bloque sobre leads seleccionados.
 * op=estado (cambia estado, nunca a descartado desde aquí) | op=agente (asigna agente).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay leads seleccionados.', 'type' => 'error'];

$ph = implode(',', array_fill(0, count($ids), '?'));

try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        if (!isset(gobs_estados_lead()[$estado]) || $estado === 'descartado') {
            return ['ok' => false, 'msg' => 'Estado no válido para cambio en bloque.', 'type' => 'error'];
        }
        $pdo->prepare("UPDATE gob_leads SET estado=?, updated_at=" . gob_sql_now($pdo) . " WHERE id IN ($ph)")
            ->execute(array_merge([$estado], $ids));
        foreach ($ids as $i) gob_audit('crm', 'gob_leads', $i, 'bulk_estado', 'estado', null, $estado);
        return ['ok' => true, 'msg' => count($ids) . ' leads → «' . gobs_estados_lead()[$estado]['label'] . '».', 'type' => 'success'];
    }
    if ($op === 'agente') {
        $agente = (int)($_POST['agente_id'] ?? 0);
        if ($agente <= 0 || !isset(gob_users_options()[$agente])) {
            return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
        }
        $pdo->prepare("UPDATE gob_leads SET agente_id=?, updated_at=" . gob_sql_now($pdo) . " WHERE id IN ($ph)")
            ->execute(array_merge([$agente], $ids));
        foreach ($ids as $i) gob_audit('crm', 'gob_leads', $i, 'bulk_agente', 'agente_id', null, (string)$agente);
        gob_notify($agente, 'crm', 'Leads asignados', 'Se te han asignado ' . count($ids) . ' leads.', 'router.php?view=gobs_pipeline&ag=' . $agente);
        return ['ok' => true, 'msg' => count($ids) . ' leads asignados a ' . gob_users_options()[$agente] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error en la acción en bloque: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación en bloque desconocida.', 'type' => 'error'];
