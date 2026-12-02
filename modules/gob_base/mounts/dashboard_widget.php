<?php
/**
 * NEX Obras · gob_base — mount dashboard.widgets: KPIs de la suite gob_*.
 * DEGRADACIÓN por módulo: cada bloque solo se muestra si el módulo hermano
 * está instalado (probe gob_table_exists); sin ninguno, mensaje neutro.
 */
require_once __DIR__ . '/../lib.php';

$pdo = $GLOBALS['pdo'] ?? null;
$gobKpis = [];
if ($pdo instanceof PDO) {
    try {
        if (gob_table_exists($pdo, 'gob_obras')) {
            $gobKpis[] = ['hard-hat', 'Obras activas',
                (int)$pdo->query("SELECT COUNT(*) FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn()];
        }
        if (gob_table_exists($pdo, 'gob_presupuestos')) {
            $gobKpis[] = ['calculator', 'Presupuestos abiertos',
                (int)$pdo->query("SELECT COUNT(*) FROM gob_presupuestos WHERE estado IN ('borrador','enviado')")->fetchColumn()];
        }
        if (gob_table_exists($pdo, 'gob_oportunidades')) {
            $gobKpis[] = ['kanban', 'Oportunidades vivas',
                (int)$pdo->query("SELECT COUNT(*) FROM gob_oportunidades WHERE estado = 'abierta'")->fetchColumn()];
        }
    } catch (Throwable $e) { /* el widget nunca rompe el dashboard */ }
}
?>
<div class="bg-surface rounded-xl border border-slate-200 p-4" data-module-root="gob_base">
  <h3 class="text-[13px] font-bold text-slate-900 mb-3 flex items-center gap-2">
    <i data-lucide="hard-hat" class="w-4 h-4 text-indigo-500"></i>
    NEX Obras · Suite
  </h3>
  <?php if ($gobKpis === []): ?>
    <p class="text-[12px] text-slate-500">Instala los módulos de la suite (obras, presupuestos, pipeline…) para ver KPIs aquí.</p>
  <?php else: ?>
    <div class="grid gap-2" style="grid-template-columns: repeat(<?= count($gobKpis) ?>, minmax(0, 1fr));">
      <?php foreach ($gobKpis as [$gobIco, $gobLbl, $gobN]): ?>
      <div class="rounded-lg border border-slate-100 bg-slate-50 px-3 py-2.5">
        <div class="flex items-center gap-1.5 text-[11px] text-slate-500"><i data-lucide="<?= $gobIco ?>" class="w-3.5 h-3.5"></i><?= s($gobLbl) ?></div>
        <div class="text-[20px] font-bold text-slate-900 leading-tight"><?= (int)$gobN ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
