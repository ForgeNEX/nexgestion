<?php
/**
 * NEX Obras · gobb_obras · mount client.profile.panels — panel de obras del cliente.
 * En el portal del cliente se renderiza en modo solo lectura y sin enlaces
 * internos del admin. En CRM mantiene el acceso al 360°.
 */
require_once __DIR__ . '/../lib.php';

$gobCliId = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$gobIsPortal = (($module_mount_context ?? '') === 'client_portal');
$gobObras = [];
if ($gobCliId > 0) {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare("SELECT * FROM gob_obras WHERE client_id = ? ORDER BY id DESC LIMIT 5");
        $st->execute([$gobCliId]);
        $gobObras = $st->fetchAll();
    } catch (Throwable $e) { /* módulo sin instalar */ }
}
?>
<div data-module-root="gobb_obras" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="hard-hat" class="w-3.5 h-3.5 text-indigo-500"></i> Obras del cliente
    </p>
    <?php if (!$gobIsPortal && $gobCliId > 0 && gob_module_active('gob_clientes360')): ?>
      <a href="admin.php?view=gobb360_cliente_detalle&id=<?php echo $gobCliId; ?>"
         hx-get="router.php?view=gobb360_cliente_detalle&id=<?php echo $gobCliId; ?>"
         hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobb360_cliente_detalle&id=<?php echo $gobCliId; ?>"
         class="text-[11px] text-indigo-600 hover:underline">Ver 360° →</a>
    <?php endif; ?>
  </div>
  <div class="p-3.5 space-y-2">
    <?php if (!$gobObras): ?>
      <p class="text-[12px] text-slate-500 text-center py-2">Sin obras registradas todavía.</p>
    <?php endif; ?>
    <?php foreach ($gobObras as $gobO): ?>
      <div class="rounded-xl border border-slate-200 px-3 py-2.5 bg-white">
        <div class="flex items-center justify-between gap-2 text-[12px]">
          <span class="font-mono text-[11px] text-indigo-600"><?php echo s($gobO['numero']); ?></span>
          <?php echo gob_badge(gob_estados_obra(), $gobO['estado']); ?>
        </div>
        <p class="mt-1 font-semibold text-slate-800"><?php echo s($gobO['nombre']); ?></p>
        <p class="mt-1 text-[11px] text-slate-500">
          <?php echo s(gob_date_es($gobO['fecha_inicio']) ?: 'Sin fecha de inicio'); ?>
          <?php if (!empty($gobO['fecha_fin_real']) || !empty($gobO['fecha_fin_prevista'])): ?>
            · Fin <?php echo s(gob_date_es($gobO['fecha_fin_real'] ?: $gobO['fecha_fin_prevista'])); ?>
          <?php endif; ?>
          <?php if (!empty($gobO['direccion'])): ?>
            · <?php echo s($gobO['direccion']); ?>
          <?php endif; ?>
        </p>
      </div>
    <?php endforeach; ?>
  </div>
</div>
