<?php
/**
 * CORECONS · D2 CRM — Acciones en bloque sobre leads seleccionados.
 * op=estado (cambia estado, nunca a descartado desde aquí) | op=agente (asigna agente).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay leads seleccionados.', 'type' => 'error'];

$ph = implode(',', array_fill(0, count($ids), '?'));

try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        if (!isset(go_estados_lead()[$estado]) || $estado === 'descartado') {
            return ['ok' => false, 'msg' => 'Estado no válido para cambio en bloque.', 'type' => 'error'];
        }
        $pdo->prepare("UPDATE go_leads SET estado=?, updated_at=" . go_sql_now($pdo) . " WHERE id IN ($ph)")
            ->execute(array_merge([$estado], $ids));
        foreach ($ids as $i) go_audit('crm', 'go_leads', $i, 'bulk_estado', 'estado', null, $estado);
        return ['ok' => true, 'msg' => count($ids) . ' leads → «' . go_estados_lead()[$estado]['label'] . '».', 'type' => 'success'];
    }
    if ($op === 'agente') {
        $agente = (int)($_POST['agente_id'] ?? 0);
        if ($agente <= 0 || !isset(go_users_options()[$agente])) {
            return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
        }
        $pdo->prepare("UPDATE go_leads SET agente_id=?, updated_at=" . go_sql_now($pdo) . " WHERE id IN ($ph)")
            ->execute(array_merge([$agente], $ids));
        foreach ($ids as $i) go_audit('crm', 'go_leads', $i, 'bulk_agente', 'agente_id', null, (string)$agente);
        go_notify($agente, 'crm', 'Leads asignados', 'Se te han asignado ' . count($ids) . ' leads.', 'router.php?view=obras_pipeline&ag=' . $agente);
        return ['ok' => true, 'msg' => count($ids) . ' leads asignados a ' . go_users_options()[$agente] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error en la acción en bloque: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación en bloque desconocida.', 'type' => 'error'];
