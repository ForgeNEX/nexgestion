<?php
/**
 * Grupo Huerta · mount client.profile.panels — panel de obras de reforma del cliente.
 * En el portal del cliente se renderiza en modo solo lectura y sin enlaces
 * internos del admin. En CRM mantiene el acceso al 360°.
 */
require_once __DIR__ . '/../includes/ui.php';

$hueCliId = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$hueIsPortal = (($module_mount_context ?? '') === 'client_portal');
$hueObras = [];
if ($hueCliId > 0) {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare("SELECT * FROM hue_obras WHERE client_id = ? ORDER BY id DESC LIMIT 5");
        $st->execute([$hueCliId]);
        $hueObras = $st->fetchAll();
    } catch (Throwable $e) { /* módulo sin instalar */ }
}
?>
<div data-module-root="huerta_erp" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="hard-hat" class="w-3.5 h-3.5 text-indigo-500"></i> Obras del cliente
    </p>
    <?php if (!$hueIsPortal && $hueCliId > 0): ?>
      <a href="router.php?view=hue_cliente_detalle&id=<?php echo $hueCliId; ?>"
         hx-get="router.php?view=hue_cliente_detalle&id=<?php echo $hueCliId; ?>"
         hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="text-[11px] text-indigo-600 hover:underline">Ver ficha →</a>
    <?php endif; ?>
  </div>
  <?php if (!$hueIsPortal && $hueCliId > 0 && function_exists('hue_portal_codigo')): ?>
    <?php $hueCod = hue_portal_codigo($hueCliId); ?>
    <div class="px-3.5 py-2 border-b border-slate-100 flex items-center justify-between gap-2">
      <p class="text-[11px] text-slate-500">Código del portal del cliente</p>
      <button type="button" class="font-mono text-[12px] font-bold tracking-[0.15em] text-slate-800 px-2 py-0.5 rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-100"
              title="Copiar el código de acceso"
              onclick="navigator.clipboard&&navigator.clipboard.writeText('<?php echo s($hueCod); ?>');if(window.hueToast)hueToast('Código copiado.');"><?php echo s($hueCod); ?></button>
    </div>
  <?php endif; ?>
  <div class="p-3.5 space-y-2">
    <?php if (!$hueObras): ?>
      <p class="text-[12px] text-slate-500 text-center py-2">Sin obras registradas todavía.</p>
    <?php endif; ?>
    <?php foreach ($hueObras as $hueO): ?>
      <div class="rounded-xl border border-slate-200 px-3 py-2.5 bg-white">
        <div class="flex items-center justify-between gap-2 text-[12px]">
          <span class="font-mono text-[11px] text-indigo-600"><?php echo s($hueO['numero']); ?></span>
          <?php echo hue_badge(hue_estados_obra(), $hueO['estado']); ?>
        </div>
        <p class="mt-1 font-semibold text-slate-800"><?php echo s($hueO['nombre']); ?></p>
        <p class="mt-1 text-[11px] text-slate-500">
          <?php echo s(hue_date_es($hueO['fecha_inicio']) ?: 'Sin fecha de inicio'); ?>
          <?php if (!empty($hueO['fecha_fin_real']) || !empty($hueO['fecha_fin_prevista'])): ?>
            · Fin <?php echo s(hue_date_es($hueO['fecha_fin_real'] ?: $hueO['fecha_fin_prevista'])); ?>
          <?php endif; ?>
          <?php if (!empty($hueO['direccion'])): ?>
            · <?php echo s($hueO['direccion']); ?>
          <?php endif; ?>
        </p>
      </div>
    <?php endforeach; ?>
  </div>
</div>
