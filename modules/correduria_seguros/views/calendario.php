<?php
/**
 * MOD-11 · CALENDARIO — vista mensual renderizada en servidor.
 * Grid 7 columnas (lunes-domingo) con hoy resaltado · navegación ‹ hoy › que
 * recarga solo #cs-cal-region (?partial=cal) · cada día muestra hasta 3 items
 * (tareas por prioridad + vencimientos de pólizas + renovaciones en gestión)
 * y «+N más» que enlaza al listado filtrado por día · click en tarea abre el
 * modal de detalle/edición y click en hueco libre crea tarea con la fecha.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_tareas.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'cal';

// ── Mes visible (GET y/m con navegación circular) ────────────────────────────
$y = (int)($_GET['y'] ?? date('Y'));
$m = (int)($_GET['m'] ?? date('n'));
if ($m < 1)  { $m = 12; $y--; }
if ($m > 12) { $m = 1;  $y++; }
$y = max(2000, min(2100, $y));

$firstTs     = strtotime(sprintf('%04d-%02d-01', $y, $m));
$daysInMonth = (int)date('t', $firstTs);
$startPad    = (int)date('N', $firstTs) - 1;                       // 0 = lunes
$cells       = (int)ceil(($startPad + $daysInMonth) / 7) * 7;      // semanas completas
$gridStart   = date('Y-m-d', strtotime('-' . $startPad . ' days', $firstTs));
$gridEnd     = date('Y-m-d', strtotime($gridStart . ' +' . ($cells - 1) . ' days'));
$today       = date('Y-m-d');

$monthNames = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
               'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

// Eventos del rango visible, indexados por día
$byDay = [];
foreach (cs_cal_events($gridStart, $gridEnd) as $ev) $byDay[$ev['date']][] = $ev;

$navUrl = fn(int $ny, int $nm) => cs_url('calendario', ['y' => $ny, 'm' => $nm, 'partial' => 'cal']);
[$prevY, $prevM] = $m === 1 ? [$y - 1, 12] : [$y, $m - 1];
[$nextY, $nextM] = $m === 12 ? [$y + 1, 1] : [$y, $m + 1];

$taskTypes  = cs_task_types();
$priorities = cs_priorities();

// ── Región del calendario (?partial=cal → solo este bloque) ──────────────────
ob_start();
?>
<div id="cs-cal-region" data-url="<?php echo s($navUrl($y, $m)); ?>">
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-200 bg-slate-50/60">
      <div class="flex items-center gap-1.5">
        <a href="#" hx-get="<?php echo s($navUrl($prevY, $prevM)); ?>" hx-target="#cs-cal-region" hx-swap="outerHTML"
           class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Mes anterior">‹</a>
        <a href="#" hx-get="<?php echo s($navUrl((int)date('Y'), (int)date('n'))); ?>" hx-target="#cs-cal-region" hx-swap="outerHTML"
           class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Hoy</a>
        <a href="#" hx-get="<?php echo s($navUrl($nextY, $nextM)); ?>" hx-target="#cs-cal-region" hx-swap="outerHTML"
           class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Mes siguiente">›</a>
      </div>
      <p class="text-[14px] font-bold text-primary"><?php echo s($monthNames[$m] . ' ' . $y); ?></p>
      <p class="text-[11px] text-secondary hidden md:block">Click en una tarea para editarla · click en un hueco libre para crear una</p>
    </div>

    <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50/40">
      <?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $dow): ?>
      <div class="px-2 py-1.5 text-center text-[10.5px] font-semibold uppercase tracking-wide text-secondary"><?php echo s($dow); ?></div>
      <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-7">
      <?php for ($i = 0; $i < $cells; $i++):
          $date    = date('Y-m-d', strtotime($gridStart . ' +' . $i . ' days'));
          $inMonth = (int)substr($date, 5, 2) === $m;
          $isToday = $date === $today;
          $evs     = $byDay[$date] ?? [];
          $extra   = count($evs) - 3;
          $cellCls = 'min-h-[104px] border-b border-r border-slate-100 p-1.5 flex flex-col gap-1 '
                   . ($inMonth ? 'bg-white' : 'bg-slate-50/60')
                   . ($isToday ? ' ring-2 ring-inset ring-indigo-400 bg-indigo-50/40' : '')
                   . (cs_can('crear') ? ' cursor-pointer hover:bg-indigo-50/30 transition-colors' : '');
      ?>
      <div class="<?php echo $cellCls; ?>" <?php if (cs_can('crear')): ?>data-cs-day data-date="<?php echo s($date); ?>" title="Nueva tarea el <?php echo s(cs_date_es($date)); ?>"<?php endif; ?>>
        <span class="text-[11px] font-semibold <?php echo $isToday ? 'w-5 h-5 rounded-full bg-indigo-600 text-white inline-flex items-center justify-center' : ($inMonth ? 'text-primary' : 'text-slate-400'); ?>">
          <?php echo (int)substr($date, 8, 2); ?>
        </span>
        <?php foreach (array_slice($evs, 0, 3) as $ev): ?>
          <?php if ($ev['kind'] === 'task'):
              $done = in_array($ev['status'], ['completada', 'cancelada'], true);
              $c    = cs_color_classes($priorities[$ev['priority']]['color'] ?? 'slate'); ?>
          <button type="button" data-cs-task="<?php echo s(cs_task_modal_payload($ev['_row'])); ?>"
                  class="w-full text-left flex items-center gap-1 px-1.5 py-0.5 rounded-md border text-[10.5px] font-medium truncate <?php echo $c['badge']; ?> <?php echo $done ? 'opacity-50 line-through' : ''; ?>"
                  title="<?php echo s($ev['title'] . ' · ' . ($priorities[$ev['priority']]['label'] ?? $ev['priority'])); ?>">
            <i data-lucide="<?php echo s($taskTypes[$ev['type']]['icon'] ?? 'circle-dot'); ?>" class="w-3 h-3 shrink-0"></i>
            <span class="truncate"><?php echo ($ev['time'] ? '<span class="font-bold">' . s($ev['time']) . '</span> ' : '') . s($ev['title']); ?></span>
          </button>
          <?php elseif ($ev['kind'] === 'poliza'): ?>
          <a href="<?php echo s($ev['url']); ?>" hx-get="<?php echo s($ev['url']); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="w-full flex items-center gap-1 px-1.5 py-0.5 rounded-md border border-orange-200 bg-orange-50 text-orange-700 text-[10.5px] font-medium truncate hover:bg-orange-100"
             title="<?php echo s($ev['title']); ?>">
            <i data-lucide="shield" class="w-3 h-3 shrink-0"></i><span class="truncate"><?php echo s($ev['title']); ?></span>
          </a>
          <?php else: ?>
          <a href="<?php echo s($ev['url']); ?>" hx-get="<?php echo s($ev['url']); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="w-full flex items-center gap-1 px-1.5 py-0.5 rounded-md border border-purple-200 bg-purple-50 text-purple-700 text-[10.5px] font-medium truncate hover:bg-purple-100"
             title="<?php echo s($ev['title']); ?>">
            <i data-lucide="refresh-ccw" class="w-3 h-3 shrink-0"></i><span class="truncate"><?php echo s($ev['title']); ?></span>
          </a>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($extra > 0): $dayUrl = cs_url('tareas', ['d' => $date]); ?>
        <a href="<?php echo s($dayUrl); ?>" hx-get="<?php echo s($dayUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="text-[10.5px] font-semibold text-indigo-600 hover:underline">+<?php echo $extra; ?> más</a>
        <?php endif; ?>
      </div>
      <?php endfor; ?>
    </div>
  </div>

  <!-- Leyenda -->
  <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 mt-3 text-[11px] text-secondary">
    <span class="font-semibold text-primary">Leyenda:</span>
    <?php foreach ($priorities as $pm): $c = cs_color_classes($pm['color']); ?>
    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-xs border <?php echo $c['badge']; ?>"></span>Tarea <?php echo s(strtolower($pm['label'])); ?></span>
    <?php endforeach; ?>
    <span class="inline-flex items-center gap-1"><i data-lucide="shield" class="w-3 h-3 text-orange-500"></i>Vencimiento de póliza</span>
    <span class="inline-flex items-center gap-1"><i data-lucide="refresh-ccw" class="w-3 h-3 text-purple-500"></i>Renovación en gestión</span>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $toggle = '<div class="inline-flex rounded-lg border border-slate-300 overflow-hidden">'
          . '<span class="inline-flex items-center gap-1 px-3 py-1.5 text-[12px] font-semibold bg-slate-900 text-white"><i data-lucide="calendar" class="w-3.5 h-3.5"></i>Mes</span>'
          . '<a href="' . s(cs_url('tareas')) . '" hx-get="' . s(cs_url('tareas')) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'
          . ' class="inline-flex items-center gap-1 px-3 py-1.5 text-[12px] font-medium text-secondary hover:bg-slate-50"><i data-lucide="list-checks" class="w-3.5 h-3.5"></i>Lista</a></div>';
  $actions = $toggle;
  if (cs_can('crear')) {
      $actions .= '<button type="button" onclick="csTaskNew(\'' . s($today) . '\')"'
                . ' class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">'
                . '<i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva tarea</button>';
  }
  echo cs_page_header('calendar', 'Calendario', 'Agenda de tareas, vencimientos y renovaciones · MOD-11', $actions);
  ?>

  <?php echo $regionHtml; ?>

  <?php echo cs_task_modal('#cs-cal-region'); ?>
</div>

<?php echo cs_shared_js(); ?>
