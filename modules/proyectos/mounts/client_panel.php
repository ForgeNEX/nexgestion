<?php
/**
 * Proyectos · mount client.profile.panels — proyectos del cliente en su ficha.
 * En portal de cliente se muestra solo lectura sin enlaces internos del admin.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/plan.php';

$pjCliId    = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$pjIsPortal = (($module_mount_context ?? '') === 'client_portal');
$pjCliProys = [];
if ($pjCliId > 0) {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare("SELECT * FROM pj_proyectos WHERE client_id = ? AND archivado = 0 ORDER BY id DESC LIMIT 5");
        $st->execute([$pjCliId]);
        $pjCliProys = $st->fetchAll();
    } catch (Throwable $e) { /* módulo sin instalar */ }
}
?>
<div data-module-root="proyectos" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="kanban-square" class="w-3.5 h-3.5 text-indigo-500"></i> Proyectos del cliente
    </p>
    <?php if (!$pjIsPortal): ?>
      <a href="router.php?view=proyectos_roadmap&cliente=<?php echo $pjCliId; ?>"
         hx-get="router.php?view=proyectos_roadmap&cliente=<?php echo $pjCliId; ?>"
         hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="text-[11px] text-indigo-600 hover:underline">Hoja de ruta →</a>
    <?php endif; ?>
  </div>
  <?php if (!$pjCliProys): ?>
    <p class="px-3.5 py-4 text-[12px] text-slate-400">Este cliente no tiene proyectos.</p>
  <?php else: ?>
    <ul class="divide-y divide-slate-100">
      <?php foreach ($pjCliProys as $pjP):
          $pjAv = pj_avance_proyecto($GLOBALS['pdo'], (int)$pjP['id']);
          $pjHito = null;
          try {
              $st = $GLOBALS['pdo']->prepare("SELECT nombre, fecha_objetivo FROM pj_hitos WHERE proyecto_id = ? AND estado IN ('pendiente','en_curso') AND fecha_objetivo >= ? ORDER BY fecha_objetivo LIMIT 1");
              $st->execute([(int)$pjP['id'], (new DateTime())->format('Y-m-d')]);
              $pjHito = $st->fetch() ?: null;
          } catch (Throwable $e) {}
      ?>
      <li class="px-3.5 py-2.5">
        <div class="flex items-center justify-between gap-2">
          <?php if ($pjIsPortal): ?>
            <span class="text-[12.5px] font-semibold text-slate-800"><?php echo s($pjP['nombre']); ?></span>
          <?php else: ?>
            <a href="router.php?view=proyectos_detalle&id=<?php echo (int)$pjP['id']; ?>"
               hx-get="router.php?view=proyectos_detalle&id=<?php echo (int)$pjP['id']; ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="text-[12.5px] font-semibold text-indigo-700 hover:underline"><?php echo s($pjP['nombre']); ?></a>
          <?php endif; ?>
          <span class="shrink-0 flex items-center gap-1.5"><?php echo pj_semaforo((string)$pjP['salud']); ?><?php echo pj_badge(pj_fases(), (string)$pjP['fase']); ?></span>
        </div>
        <div class="mt-1.5"><?php echo pj_progress_bar($pjAv); ?></div>
        <?php if ($pjHito): ?>
          <p class="mt-1 text-[11px] text-slate-500 flex items-center gap-1">
            <i data-lucide="flag" class="w-3 h-3 text-amber-500"></i>
            Próximo hito: <?php echo s($pjHito['nombre']); ?> · <?php echo pj_date_es((string)$pjHito['fecha_objetivo']); ?>
          </p>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
