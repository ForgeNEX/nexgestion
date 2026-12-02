<?php
/**
 * CORREDURÍA DE SEGUROS · Widget KPI para el dashboard del core (mount dashboard.widgets).
 */
require_once __DIR__ . '/../includes/helpers.php';

$sc = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';

$clientes = (int) $pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo'{$sc}")->fetchColumn();
$polizas  = (int) $pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$prima    = (float) $pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$com      = (float) $pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE status = 'pendiente'{$sc}")->fetchColumn();
?>
<div class="bg-surface rounded-xl border border-slate-200 p-4">
  <div class="flex items-center gap-2 mb-3">
    <i data-lucide="shield" class="w-4 h-4 text-indigo-500"></i>
    <h3 class="text-[13px] font-semibold text-primary">Correduría de Seguros</h3>
  </div>
  <div class="grid grid-cols-2 gap-3">
    <div><p class="text-[11px] text-secondary">Asegurados activos</p><p class="text-lg font-bold text-emerald-600"><?php echo $clientes; ?></p></div>
    <div><p class="text-[11px] text-secondary">Pólizas activas</p><p class="text-lg font-bold text-indigo-600"><?php echo $polizas; ?></p></div>
    <div><p class="text-[11px] text-secondary">Prima total</p><p class="text-lg font-bold text-slate-700"><?php echo cs_money($prima); ?></p></div>
    <div><p class="text-[11px] text-secondary">Comisión pendiente</p><p class="text-lg font-bold text-orange-500"><?php echo cs_money($com); ?></p></div>
  </div>
  <a href="router.php?view=correduria_dashboard" hx-get="router.php?view=correduria_dashboard" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="inline-flex items-center gap-1 mt-3 text-[12px] font-medium text-indigo-600 hover:text-indigo-700">
    Ver panel → </a>
</div>
