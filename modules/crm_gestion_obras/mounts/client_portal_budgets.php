<?php
require_once __DIR__ . '/../includes/ui.php';

$goCliId = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$goBudgets = [];

if ($goCliId > 0) {
    try {
        $st = $GLOBALS['pdo']->prepare("
            SELECT id, numero, client_id, obra_id, tipo_obra, pec, valido_hasta, estado, created_at
            FROM go_presupuestos
            WHERE client_id = ?
            ORDER BY id DESC
            LIMIT 12
        ");
        $st->execute([$goCliId]);
        $goBudgets = $st->fetchAll();
    } catch (Throwable $e) {
        $goBudgets = [];
    }
}
?>
<div data-module-root="crm_gestion_obras" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="calculator" class="w-3.5 h-3.5 text-indigo-500"></i> Presupuestos
    </p>
    <span class="text-[11px] text-slate-500"><?php echo count($goBudgets); ?> registro<?php echo count($goBudgets) === 1 ? '' : 's'; ?></span>
  </div>
  <div class="p-3.5 space-y-2">
    <?php if (!$goBudgets): ?>
      <p class="text-[12px] text-slate-500 text-center py-2">Sin presupuestos visibles para este cliente.</p>
    <?php endif; ?>
    <?php foreach ($goBudgets as $goBudget): ?>
      <div class="rounded-xl border border-slate-200 px-3 py-2.5 bg-white">
        <div class="flex items-center justify-between gap-2">
          <div class="min-w-0">
            <p class="font-mono text-[11px] text-slate-500"><?php echo s($goBudget['numero']); ?></p>
            <p class="text-[12px] font-semibold text-slate-800"><?php echo s(go_type_label($goBudget['tipo_obra'])); ?></p>
          </div>
          <?php echo go_badge(go_estados_presupuesto(), $goBudget['estado']); ?>
        </div>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
          <span>Total PEC: <strong class="text-slate-800"><?php echo s(go_money($goBudget['pec'])); ?></strong></span>
          <span><?php echo !empty($goBudget['valido_hasta']) ? 'Válido hasta ' . s(go_date_es($goBudget['valido_hasta'])) : 'Sin fecha de validez'; ?></span>
          <?php if ((int)($goBudget['obra_id'] ?? 0) > 0): ?>
            <span><?php echo s(go_obra_label((int)$goBudget['obra_id'])); ?></span>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
