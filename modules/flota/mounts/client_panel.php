<?php
/**
 * FLOTA · mount client.profile.panels — vehículos vinculados al cliente
 * (reservas y compras) en su perfil del CRM. En portal: solo lectura.
 */
require_once __DIR__ . '/../includes/ui.php';

$flCliId = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$flIsPortal = (($module_mount_context ?? '') === 'client_portal');
$flOps = [];
if ($flCliId > 0) {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare("SELECT o.*, v.matricula, v.marca, v.modelo, v.version, v.anio, v.estado_id
                             FROM fl_operaciones o
                             JOIN fl_vehiculos v ON v.id = o.vehiculo_id
                             WHERE o.cliente_id = ?
                             ORDER BY o.id DESC LIMIT 6");
        $st->execute([$flCliId]);
        $flOps = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { /* módulo sin instalar */ }
}
?>
<div data-module-root="flota" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="car" class="w-3.5 h-3.5 text-indigo-500"></i> Vehículos del cliente
    </p>
  </div>
  <div class="p-3.5 space-y-2">
    <?php if (!$flOps): ?>
      <p class="text-[12px] text-slate-500 text-center py-2">Sin reservas ni compras de vehículos.</p>
    <?php endif; ?>
    <?php foreach ($flOps as $flO): ?>
      <div class="rounded-xl border border-slate-200 px-3 py-2.5 bg-white">
        <div class="flex items-center justify-between gap-2 text-[12px]">
          <span class="font-mono text-[11px] font-semibold text-slate-700"><?php echo s($flO['matricula']); ?></span>
          <span class="flex items-center gap-1.5">
            <?php echo fl_badge(fl_tipos_operacion(), $flO['tipo']); ?>
            <?php echo fl_badge(fl_estados_operacion(), $flO['estado']); ?>
          </span>
        </div>
        <p class="mt-1 font-semibold text-slate-800 text-[12.5px]">
          <?php echo s(trim($flO['marca'] . ' ' . $flO['modelo'] . ' ' . (string)$flO['version'])); ?>
          <span class="text-slate-400 font-normal">· <?php echo (int)$flO['anio']; ?></span>
        </p>
        <p class="mt-1 text-[11px] text-slate-500">
          <?php echo s(fl_date_es($flO['fecha'])); ?>
          <?php if ($flO['tipo'] === 'reserva' && $flO['importe_senal'] !== null): ?>
            · Señal <?php echo fl_money($flO['importe_senal']); ?>
          <?php elseif ($flO['precio_final'] !== null): ?>
            · Importe <?php echo fl_money($flO['precio_final']); ?>
          <?php endif; ?>
        </p>
        <?php if (!$flIsPortal): ?>
          <a href="router.php?view=flota_vehiculo&id=<?php echo (int)$flO['vehiculo_id']; ?>"
             hx-get="router.php?view=flota_vehiculo&id=<?php echo (int)$flO['vehiculo_id']; ?>"
             hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="mt-1 inline-block text-[11px] text-indigo-600 hover:underline">Ver ficha del vehículo →</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
