<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_dashboard.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PANEL · KPIs en vivo (JSON) para el auto-refresh del dashboard.
 * Llamado por fetch (Accept json) → el router emite el array como JSON.
 * Respeta el ámbito por rol igual que la vista.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('ver');

$sc = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$openStates = "'" . implode("','", cs_claim_open_states()) . "'";

$clientes = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo'{$sc}")->fetchColumn();
$polizas  = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$prima    = (float)$pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$com      = (float)$pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE status = 'pendiente'{$sc}")->fetchColumn();
$sin      = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status IN ({$openStates}){$sc}")->fetchColumn();
$ren      = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ('pendiente','contactado','en_negociacion') AND expiry_date IS NOT NULL AND date(expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'{$sc}")->fetchColumn();

return ['ok' => true, 'kpis' => [
    'clientes'     => (string)$clientes,
    'polizas'      => (string)$polizas,
    'prima'        => cs_money($prima),
    'comisiones'   => cs_money($com),
    'siniestros'   => (string)$sin,
    'renovaciones' => (string)$ren,
]];
