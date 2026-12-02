<?php
require_once __DIR__ . '/../lib.php';

$gobCliId = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$gobInvoices = [];

if ($gobCliId > 0) {
    try {
        $st = $GLOBALS['pdo']->prepare("
            SELECT id, numero, client_id, obra_id, total, estado, fecha, vencimiento, direccion
            FROM gob_facturas
            WHERE direccion = 'emitida' AND client_id = ?
            ORDER BY fecha DESC, id DESC
            LIMIT 12
        ");
        $st->execute([$gobCliId]);
        $gobInvoices = $st->fetchAll();
    } catch (Throwable $e) {
        $gobInvoices = [];
    }
}
?>
<div data-module-root="gobb_finanzas" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="receipt" class="w-3.5 h-3.5 text-indigo-500"></i> Facturas emitidas
    </p>
    <span class="text-[11px] text-slate-500"><?php echo count($gobInvoices); ?> registro<?php echo count($gobInvoices) === 1 ? '' : 's'; ?></span>
  </div>
  <div class="p-3.5 space-y-2">
    <?php if (!$gobInvoices): ?>
      <p class="text-[12px] text-slate-500 text-center py-2">Sin facturas emitidas para este cliente.</p>
    <?php endif; ?>
    <?php foreach ($gobInvoices as $gobInvoice): ?>
      <div class="rounded-xl border border-slate-200 px-3 py-2.5 bg-white">
        <div class="flex items-center justify-between gap-2">
          <div class="min-w-0">
            <p class="font-mono text-[11px] text-slate-500"><?php echo s($gobInvoice['numero']); ?></p>
            <p class="text-[12px] font-semibold text-slate-800"><?php echo s(gob_money($gobInvoice['total'])); ?></p>
          </div>
          <?php echo gob_badge(gobf_estados_factura(), $gobInvoice['estado']); ?>
        </div>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
          <span>Fecha: <?php echo s(gob_date_es($gobInvoice['fecha']) ?: '—'); ?></span>
          <span>Vencimiento: <?php echo s(gob_date_es($gobInvoice['vencimiento']) ?: '—'); ?></span>
          <?php if ((int)($gobInvoice['obra_id'] ?? 0) > 0): ?>
            <span><?php echo s(gob_obra_label((int)$gobInvoice['obra_id'])); ?></span>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
