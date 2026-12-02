<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMISIONES · marcar pagadas en bloque.
 * Acepta ids[] (selección de la tabla) o agent_id + pm=YYYY-MM (liquidación
 * completa de un agente/periodo). Solo toca filas en estado pendiente/revisada.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
if (cs_role() === 'lectura') return ['ok' => false, 'msg' => 'Sin permiso sobre comisiones.', 'type' => 'error'];

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
$agentId = (int)($_POST['agent_id'] ?? 0);
$pm = trim((string)($_POST['pm'] ?? ''));

$where = []; $params = [];
if ($ids) {
    $where[] = 'id IN (' . implode(',', $ids) . ')';
} elseif ($agentId > 0 && preg_match('/^\d{4}-\d{2}$/', $pm)) {
    [$y, $m] = array_map('intval', explode('-', $pm));
    $where[] = 'agent_id = ? AND period_year = ? AND period_month = ?';
    array_push($params, $agentId, $y, $m);
} else {
    return ['ok' => false, 'msg' => 'No hay comisiones seleccionadas.', 'type' => 'error'];
}
$where[] = "status IN ('pendiente','revisada')";
if (cs_role() === 'agente') { $where[] = 'agent_id = ' . cs_agent_id(); }

$whereSql = implode(' AND ', $where);
$st = $pdo->prepare("SELECT id, status FROM cs_comisiones WHERE {$whereSql}");
$st->execute($params);
$rows = $st->fetchAll();
if (!$rows) return ['ok' => false, 'msg' => 'No hay comisiones pendientes que liquidar con esos criterios.', 'type' => 'error'];

$today = date('Y-m-d');
$upd = $pdo->prepare("UPDATE cs_comisiones SET status = 'pagada', paid_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
foreach ($rows as $r) {
    $upd->execute([$today, (int)$r['id']]);
    cs_audit('comisiones', (int)$r['id'], 'cambiar_estado', 'status', $r['status'], 'pagada');
}
return ['ok' => true, 'msg' => count($rows) . ' comisión(es) marcadas como pagadas.'];
