<?php
/**
 * MOD-11 · MIS TAREAS — listado agrupado por horizonte temporal.
 * KPIs clicables (pendientes / vencidas / para hoy / completadas semana) ·
 * filtros con chips (q, tipo, prioridad, estado, agente, día; acepta cli/pol
 * desde las fichas) · secciones Vencidas / Hoy / Esta semana / Más adelante /
 * Sin fecha · checkbox por fila → task_complete (tacha + toast) · edición en
 * modal → task_save · acciones en bloque → task_bulk.
 * ?partial=table re-renderiza solo #cs-tareas-region.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_tareas.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

[$where, $params, $chips] = cs_task_filters($_GET);
$today     = date('Y-m-d');
$weekEnd   = cs_week_end();
$weekStart = cs_week_start();

$st = $pdo->prepare("SELECT t.*,
        a.first_name AS ag_first, a.last_name AS ag_last,
        c.client_type AS c_type, c.first_name AS c_first, c.last_name AS c_last, c.company_name AS c_company,
        p.policy_number AS p_number,
        s2.claim_number AS s_number,
        pr2.first_name AS pr_first, pr2.last_name AS pr_last, pr2.company_name AS pr_company
        FROM cs_tasks t
        LEFT JOIN cs_agents     a   ON a.id   = t.assigned_to
        LEFT JOIN cs_clients    c   ON c.id   = t.client_id
        LEFT JOIN cs_polizas    p   ON p.id   = t.policy_id
        LEFT JOIN cs_siniestros s2  ON s2.id  = t.siniestro_id
        LEFT JOIN cs_prospectos pr2 ON pr2.id = t.prospect_id
        WHERE {$where}
        ORDER BY t.due_date IS NULL, t.due_date, t.due_time IS NULL, t.due_time, t.id
        LIMIT 500");
$st->execute($params);
$rows = $st->fetchAll();

// ── Agrupación por horizonte ─────────────────────────────────────────────────
$groups = ['vencidas' => [], 'hoy' => [], 'semana' => [], 'luego' => [], 'sinfecha' => []];
foreach ($rows as $r) {
    $due = $r['due_date'];
    if (!$due)                    $groups['sinfecha'][] = $r;
    elseif ($due < $today)        $groups['vencidas'][] = $r;
    elseif ($due === $today)      $groups['hoy'][] = $r;
    elseif ($due <= $weekEnd)     $groups['semana'][] = $r;
    else                          $groups['luego'][] = $r;
}
$sections = [
    'vencidas' => ['label' => 'Vencidas',     'icon' => 'alarm-clock-off', 'color' => 'red'],
    'hoy'      => ['label' => 'Hoy',          'icon' => 'sun',             'color' => 'indigo'],
    'semana'   => ['label' => 'Esta semana',  'icon' => 'calendar-days',   'color' => 'blue'],
    'luego'    => ['label' => 'Más adelante', 'icon' => 'calendar-plus',   'color' => 'slate'],
    'sinfecha' => ['label' => 'Sin fecha',    'icon' => 'calendar-off',    'color' => 'slate'],
];

// ── KPIs (con ámbito por rol) ────────────────────────────────────────────────
$own    = cs_role() === 'agente' ? ' AND assigned_to = ' . cs_agent_id() : '';
$kPend  = (int)$pdo->query("SELECT COUNT(*) FROM cs_tasks WHERE status IN ('pendiente','en_progreso'){$own}")->fetchColumn();
$kVenc  = (int)$pdo->query("SELECT COUNT(*) FROM cs_tasks WHERE status IN ('pendiente','en_progreso') AND due_date IS NOT NULL AND due_date < " . $pdo->quote($today) . $own)->fetchColumn();
$kHoy   = (int)$pdo->query("SELECT COUNT(*) FROM cs_tasks WHERE status IN ('pendiente','en_progreso') AND due_date = " . $pdo->quote($today) . $own)->fetchColumn();
$kSem   = (int)$pdo->query("SELECT COUNT(*) FROM cs_tasks WHERE status = 'completada' AND completed_at >= " . $pdo->quote($weekStart . ' 00:00:00') . $own)->fetchColumn();

$agentes    = cs_agents_list();
$taskTypes  = cs_task_types();
$priorities = cs_priorities();
$statuses   = cs_task_statuses();
$filterKeys = ['q', 'tp', 'pr', 'st', 'ag', 'd', 'w', 'cli', 'pol'];
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('tareas', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('tareas', $over, array_values(array_unique([...$remove, 'partial'])));

/** Chips de entidades vinculadas de una fila. */
$entityLinks = function (array $r): string {
    $links = [];
    if ($r['client_id']) {
        $name = ($r['c_type'] ?? 'particular') === 'empresa' ? ($r['c_company'] ?: '—') : trim(($r['c_first'] ?? '') . ' ' . ($r['c_last'] ?? ''));
        $links[] = ['user', $name ?: 'Asegurado #' . $r['client_id'], cs_url('cliente_detalle', ['id' => (int)$r['client_id']])];
    }
    if ($r['policy_id'])    $links[] = ['shield', $r['p_number'] ?: 'Póliza #' . $r['policy_id'], cs_url('poliza_detalle', ['id' => (int)$r['policy_id']])];
    if ($r['siniestro_id']) $links[] = ['triangle-alert', $r['s_number'] ?: 'Siniestro #' . $r['siniestro_id'], cs_url('siniestro_detalle', ['id' => (int)$r['siniestro_id']])];
    if ($r['prospect_id']) {
        $name = trim(($r['pr_first'] ?? '') . ' ' . ($r['pr_last'] ?? '')) ?: ($r['pr_company'] ?? '');
        $links[] = ['trending-up', $name ?: 'Prospecto #' . $r['prospect_id'], cs_url('prospecto_detalle', ['id' => (int)$r['prospect_id']])];
    }
    $h = '';
    foreach ($links as [$icon, $label, $url]) {
        $h .= '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10.5px] font-medium text-slate-600 hover:bg-indigo-50 hover:text-indigo-700 whitespace-nowrap"
                 title="Abrir ficha vinculada"><i data-lucide="' . s($icon) . '" class="w-3 h-3"></i>' . s($label) . '</a> ';
    }
    return $h;
};

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-tareas-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'tareas_pendientes', 'label' => 'Pendientes', 'value' => (string)$kPend, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['w' => 'abiertas', 'p' => 1], array_diff($filterKeys, ['w'])),
          'hx' => ['get' => $urlFn(['w' => 'abiertas', 'p' => 1], array_diff($filterKeys, ['w'])), 'target' => '#cs-tareas-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tareas_vencidas', 'label' => 'Vencidas', 'value' => (string)$kVenc, 'tone' => 'danger',
          'href' => $fallbackUrlFn(['w' => 'vencidas', 'p' => 1], array_diff($filterKeys, ['w'])),
          'hx' => ['get' => $urlFn(['w' => 'vencidas', 'p' => 1], array_diff($filterKeys, ['w'])), 'target' => '#cs-tareas-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tareas_hoy', 'label' => 'Para hoy', 'value' => (string)$kHoy, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['w' => 'hoy', 'p' => 1], array_diff($filterKeys, ['w'])),
          'hx' => ['get' => $urlFn(['w' => 'hoy', 'p' => 1], array_diff($filterKeys, ['w'])), 'target' => '#cs-tareas-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tareas_completadas_semana', 'label' => 'Completadas (semana)', 'value' => (string)$kSem, 'tone' => 'success',
          'href' => $fallbackUrlFn(['w' => 'comp_semana', 'p' => 1], array_diff($filterKeys, ['w'])),
          'hx' => ['get' => $urlFn(['w' => 'comp_semana', 'p' => 1], array_diff($filterKeys, ['w'])), 'target' => '#cs-tareas-region', 'swap' => 'outerHTML'],
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-tareas-region', cs_url('tareas')); ?>

  <?php if (cs_can('editar')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionadas</span>
    <span class="w-px h-4 bg-white/20"></span>
    <select id="cs-task-bulk-status" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar estado…</option>
      <?php foreach ($statuses as $k => $mt): ?><option value="<?php echo s($k); ?>"><?php echo s($mt['label']); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-task-bulk-priority" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar prioridad…</option>
      <?php foreach ($priorities as $k => $mt): ?><option value="<?php echo s($k); ?>"><?php echo s($mt['label']); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-task-bulk-assign" data-core-select data-core-select-search="true" data-core-select-placeholder="Asignar agente" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Asignar agente…</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>

  <?php if (!$rows): ?>
  <div class="bg-surface rounded-xl border border-slate-200 px-4 py-12 text-center text-secondary text-sm">
    <i data-lucide="check-circle-2" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
    No hay tareas que coincidan con los filtros.
  </div>
  <?php endif; ?>

  <?php foreach ($sections as $key => $sec):
      $items = $groups[$key];
      if (!$items) continue;
      $c = cs_color_classes($sec['color']); ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="flex items-center gap-2 px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <i data-lucide="<?php echo s($sec['icon']); ?>" class="w-4 h-4 <?php echo $c['text']; ?>"></i>
      <p class="text-[12.5px] font-bold <?php echo $key === 'vencidas' ? 'text-red-600' : 'text-primary'; ?>"><?php echo s($sec['label']); ?></p>
      <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold <?php echo s(ui_badge_skin_classes($key === 'vencidas' ? 'danger' : 'neutral', 'soft')); ?>"><?php echo count($items); ?></span>
    </div>
    <div class="divide-y divide-slate-100">
      <?php foreach ($items as $t):
          $done    = in_array($t['status'], ['completada', 'cancelada'], true);
          $overdue = !$done && $t['due_date'] && $t['due_date'] < $today;
          $tt      = $taskTypes[$t['task_type']] ?? ['label' => $t['task_type'], 'icon' => 'circle-dot']; ?>
      <div class="flex items-center gap-2.5 px-4 py-2 hover:bg-indigo-50/30 transition-colors <?php echo $done ? 'opacity-60' : ''; ?>" data-cs-task-row="<?php echo (int)$t['id']; ?>">
        <?php if (cs_can('editar')): ?>
        <input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$t['id']; ?>" title="Seleccionar para acciones en bloque">
        <input type="checkbox" <?php echo $t['status'] === 'completada' ? 'checked' : ''; ?>
               onchange="csTareaComplete(<?php echo (int)$t['id']; ?>, this)"
               class="w-4.5 h-4.5 rounded-full border-2 border-emerald-400 text-emerald-600 cursor-pointer" style="width:17px;height:17px"
               title="<?php echo $t['status'] === 'completada' ? 'Reabrir tarea' : 'Marcar como completada'; ?>">
        <?php endif; ?>
        <i data-lucide="<?php echo s($tt['icon']); ?>" class="w-4 h-4 text-indigo-500 shrink-0" title="<?php echo s($tt['label']); ?>"></i>
        <div class="flex-1 min-w-0">
          <?php $payload = s(cs_task_modal_payload($t)); ?>
          <?php if (cs_can('editar')): ?>
          <button type="button" data-cs-task="<?php echo $payload; ?>"
                  class="text-left text-[13px] font-semibold text-primary hover:text-indigo-600 truncate block max-w-full <?php echo $done ? 'line-through' : ''; ?>"
                  data-cs-task-title><?php echo s($t['title']); ?></button>
          <?php else: ?>
          <p class="text-[13px] font-semibold text-primary truncate <?php echo $done ? 'line-through' : ''; ?>" data-cs-task-title><?php echo s($t['title']); ?></p>
          <?php endif; ?>
          <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
            <?php if ($t['due_date']): ?>
            <span class="text-[11px] <?php echo $overdue ? 'text-red-600 font-bold' : 'text-secondary'; ?>">
              <i data-lucide="calendar-clock" class="w-3 h-3 inline-block align-[-1px]"></i>
              <?php echo s(cs_date_es($t['due_date']) . ($t['due_time'] ? ' · ' . substr($t['due_time'], 0, 5) : '')); ?>
              <?php if ($overdue): ?>(hace <?php echo abs(cs_days_until($t['due_date'])); ?> d)<?php endif; ?>
            </span>
            <?php endif; ?>
            <?php if (($t['recurrence'] ?? 'none') !== 'none'): ?>
            <span class="text-[10.5px] text-purple-600 inline-flex items-center gap-0.5" title="Tarea recurrente">
              <i data-lucide="repeat" class="w-3 h-3"></i><?php echo s(cs_task_recurrences()[$t['recurrence']] ?? $t['recurrence']); ?>
            </span>
            <?php endif; ?>
            <?php echo $entityLinks($t); ?>
          </div>
        </div>
        <?php echo cs_badge($priorities, $t['priority']); ?>
        <?php echo cs_badge($statuses, $t['status']); ?>
        <span class="hidden md:inline-flex items-center gap-1.5 text-[11.5px] text-secondary w-32 truncate">
          <?php $agName = trim(($t['ag_first'] ?? '') . ' ' . ($t['ag_last'] ?? ''));
          echo $agName !== '' ? cs_avatar($agName, 'w-5 h-5') . s($agName) : '<span class="text-slate-400">Sin asignar</span>'; ?>
        </span>
        <?php if (cs_can('eliminar')): ?>
        <button type="button" onclick="csTareaDelete(<?php echo (int)$t['id']; ?>, '<?php echo s(addslashes($t['title'])); ?>')"
                class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> shrink-0" title="Eliminar">
          <i data-lucide="trash-2" class="w-4 h-4"></i>
        </button>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>

  <?php if (count($rows) >= 500): ?>
  <p class="text-[11px] text-secondary mb-4">Se muestran las primeras 500 tareas: afina los filtros para ver el resto.</p>
  <?php endif; ?>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $toggle = '<div class="inline-flex rounded-lg border border-slate-300 overflow-hidden">'
          . '<a href="' . s(cs_url('calendario')) . '" hx-get="' . s(cs_url('calendario')) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'
          . ' class="inline-flex items-center gap-1 px-3 py-1.5 text-[12px] font-medium text-secondary hover:bg-slate-50"><i data-lucide="calendar" class="w-3.5 h-3.5"></i>Mes</a>'
          . '<span class="inline-flex items-center gap-1 px-3 py-1.5 text-[12px] font-semibold bg-slate-900 text-white"><i data-lucide="list-checks" class="w-3.5 h-3.5"></i>Lista</span></div>';
  $actions = $toggle;
  if (cs_can('crear')) {
      $actions .= '<button type="button" onclick="csTaskNew(\'\')"'
                . ' class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">'
                . '<i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva tarea</button>';
  }
  echo cs_page_header('list-checks', 'Mis tareas', 'Seguimiento de la actividad diaria · MOD-11', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-tareas-filters" hx-get="<?php echo s(cs_url('tareas', ['partial' => 'table'])); ?>"
        hx-target="#cs-tareas-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_tareas">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[200px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar en título o descripción…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="tp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach ($taskTypes as $k => $mt): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($mt['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="pr" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Prioridad: todas</option>
      <?php foreach ($priorities as $k => $mt): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['pr'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($mt['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach ($statuses as $k => $mt): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['st'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($mt['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <input type="date" name="d" value="<?php echo s((string)($_GET['d'] ?? '')); ?>" title="Filtrar por día exacto"
           class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    <?php foreach (['w', 'cli', 'pol'] as $hk): if (($_GET[$hk] ?? '') !== ''): ?>
    <input type="hidden" name="<?php echo s($hk); ?>" value="<?php echo s((string)$_GET[$hk]); ?>">
    <?php endif; endforeach; ?>
  </form>

  <?php echo $regionHtml; ?>

  <?php echo cs_task_modal('#cs-tareas-region'); ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-tareas">
(function () {
  if (window.__csTareasInit) return;
  window.__csTareasInit = true;

  var ACTION = function (a) { return 'router.php?view=correduria_calendario&action=' + a; };

  // Checkbox de fila → completar (tacha + toast) o reabrir; recarga para
  // reagrupar y mostrar la siguiente ocurrencia si la tarea es recurrente.
  window.csTareaComplete = function (id, el) {
    var row = el.closest('[data-cs-task-row]');
    csPost(ACTION('task_complete'), { id: id }, function (j) {
      if (!j || j.ok === false) { el.checked = !el.checked; return; }
      if (row) {
        row.classList.toggle('opacity-60', el.checked);
        var t = row.querySelector('[data-cs-task-title]');
        if (t) t.classList.toggle('line-through', el.checked);
      }
      setTimeout(function () { csReload('#cs-tareas-region'); }, 700);
    });
  };

  window.csTareaDelete = function (id, title) {
    csConfirm('Se eliminará definitivamente la tarea <strong>' + title + '</strong>.', function () {
      csPost(ACTION('task_delete'), { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-tareas-region');
      });
    }, { title: '¿Eliminar tarea?' });
  };

  // Acciones en bloque (delegación: los selects se re-crean con cada partial)
  document.addEventListener('change', function (e) {
    var ops = {
      'cs-task-bulk-status':   function (v) { return { op: 'status',   status: v }; },
      'cs-task-bulk-priority': function (v) { return { op: 'priority', priority: v }; },
      'cs-task-bulk-assign':   function (v) { return { op: 'assign',   agent_id: v }; }
    };
    var fn = ops[e.target.id];
    if (!fn || !e.target.value) return;
    var v = e.target.value; e.target.value = '';
    if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
    var data = fn(v);
    data.ids = csSelectedIds();
    csPost(ACTION('task_bulk'), data, function (j) {
      if (j && j.ok) csReload('#cs-tareas-region');
    });
  });
})();
</script>
