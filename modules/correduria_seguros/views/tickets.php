<?php
/**
 * MOD-17 · TICKETS — bandeja de atención al cliente.
 * KPIs clicables (abiertos, sin asignar, pendientes, resueltos/semana, media
 * 1ª respuesta) · tabs por estado con counts · búsqueda en tiempo real ·
 * filtros con chips · tabla ordenable · bulk (estado/agente/prioridad) ·
 * export CSV/XLS/PDF · alta rápida en modal (tik_save).
 * ?partial=table re-renderiza solo #cs-tik-region (el input no pierde el foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_tickets.php';

cs_require('ver');
$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

[$where, $params, $chips] = cs_tik_filters($_GET);
$sortCol = (string)($_GET['s'] ?? 'actividad');
$sortDir = (string)($_GET['d'] ?? 'desc');
$orderBy = cs_sort_sql([
    'num'       => 't.ticket_number',
    'asunto'    => 't.title',
    'cliente'   => 't.client_name_cache',
    'prioridad' => "CASE t.priority WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END",
    'creado'    => 'COALESCE(t.opened_at, t.created_at)',
    'actividad' => 'last_activity',
    'estado'    => 't.status',
], $sortCol, $sortDir, 'last_activity');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_tickets t WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT t.*, a.first_name AS ag_first, a.last_name AS ag_last,
        (SELECT COUNT(*) FROM cs_ticket_responses r WHERE r.ticket_id = t.id) AS nresp,
        COALESCE((SELECT MAX(r.created_at) FROM cs_ticket_responses r WHERE r.ticket_id = t.id), t.updated_at, t.created_at) AS last_activity
        FROM cs_tickets t LEFT JOIN cs_agents a ON a.id = t.agent_id
        WHERE {$where} ORDER BY {$orderBy}, t.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs (ámbito por rol) ────────────────────────────────────────────────────
$own  = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$open = "'" . implode("','", cs_tik_open_states()) . "'";
$kAbiertos  = (int)$pdo->query("SELECT COUNT(*) FROM cs_tickets WHERE status IN ({$open}){$own}")->fetchColumn();
$kSinAsig   = (int)$pdo->query("SELECT COUNT(*) FROM cs_tickets WHERE status IN ({$open}) AND agent_id IS NULL{$own}")->fetchColumn();
$kPend      = (int)$pdo->query("SELECT COUNT(*) FROM cs_tickets WHERE status IN ('pendiente_cliente','pendiente_compania'){$own}")->fetchColumn();
$kResSem    = (int)$pdo->query("SELECT COUNT(*) FROM cs_tickets WHERE status IN ('resuelto','cerrado') AND date(COALESCE(resolved_at, closed_at)) >= '" . date('Y-m-d', strtotime('-7 days')) . "'{$own}")->fetchColumn();
$avgFirst   = $pdo->query("SELECT AVG(" . cs_sql_hours_diff($pdo, 'first_response_at', 'opened_at') . ") FROM cs_tickets
                           WHERE first_response_at IS NOT NULL AND opened_at IS NOT NULL{$own}")->fetchColumn();
$sla        = (float)cs_setting_get('sla_first_response_hours', 4);
$avgHasData = $avgFirst !== null && $avgFirst !== false && $avgFirst !== '';
$avgTxt     = $avgFirst !== null && $avgFirst !== false && $avgFirst !== '' ? number_format((float)$avgFirst, 1, ',', '.') . ' h' : '—';
$avgTone    = !$avgHasData ? 'neutral' : ((float)$avgFirst <= $sla ? 'success' : 'danger');

// Counts de las pestañas por estado
$tc = $pdo->query("SELECT COUNT(*) AS todos,
        SUM(CASE WHEN status = 'abierto' THEN 1 ELSE 0 END) AS abierto,
        SUM(CASE WHEN status = 'en_proceso' THEN 1 ELSE 0 END) AS en_proceso,
        SUM(CASE WHEN status = 'pendiente_cliente' THEN 1 ELSE 0 END) AS pendiente_cliente,
        SUM(CASE WHEN status = 'pendiente_compania' THEN 1 ELSE 0 END) AS pendiente_compania,
        SUM(CASE WHEN status = 'resuelto' THEN 1 ELSE 0 END) AS resuelto,
        SUM(CASE WHEN status = 'cerrado' THEN 1 ELSE 0 END) AS cerrado
        FROM cs_tickets WHERE 1=1{$own}")->fetch();

$agentes = cs_agents_list();
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('tickets', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('tickets', $over, array_values(array_unique([...$remove, 'partial'])));

$stFilter  = (string)($_GET['st'] ?? '');
$activeTab = isset(cs_ticket_statuses()[$stFilter]) ? $stFilter : 'todos';

$originIcons = ['agente' => 'user-check', 'portal_cliente' => 'globe', 'email' => 'mail', 'telefono' => 'phone', 'otro' => 'circle-dot'];

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-tik-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'tickets_abiertos', 'label' => 'Tickets abiertos', 'value' => (string)$kAbiertos, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'abiertos', 'p' => 1], ['q','cat','pr','ori','ag','cli','pol','sin']),
          'hx' => ['get' => $urlFn(['st' => 'abiertos', 'p' => 1], ['q','cat','pr','ori','ag','cli','pol','sin']), 'target' => '#cs-tik-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tickets_sin_asignar', 'label' => 'Sin asignar', 'value' => (string)$kSinAsig, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => 'abiertos', 'ag' => 'sin', 'p' => 1], ['q','cat','pr','ori','cli','pol','sin']),
          'hx' => ['get' => $urlFn(['st' => 'abiertos', 'ag' => 'sin', 'p' => 1], ['q','cat','pr','ori','cli','pol','sin']), 'target' => '#cs-tik-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tickets_pendientes_externos', 'label' => 'Pend. asegurado/cía.', 'value' => (string)$kPend, 'tone' => 'info',
          'href' => $fallbackUrlFn(['st' => 'pendientes', 'p' => 1], ['q','cat','pr','ori','ag','cli','pol','sin']),
          'hx' => ['get' => $urlFn(['st' => 'pendientes', 'p' => 1], ['q','cat','pr','ori','ag','cli','pol','sin']), 'target' => '#cs-tik-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tickets_resueltos_semana', 'label' => 'Resueltos (7 días)', 'value' => (string)$kResSem, 'tone' => 'success',
          'href' => $fallbackUrlFn(['st' => 'resuelto', 'p' => 1], ['q','cat','pr','ori','ag','cli','pol','sin']),
          'hx' => ['get' => $urlFn(['st' => 'resuelto', 'p' => 1], ['q','cat','pr','ori','ag','cli','pol','sin']), 'target' => '#cs-tik-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'tickets_media_primera_respuesta', 'label' => 'Media 1ª respuesta', 'value' => $avgTxt, 'tone' => $avgTone,
          'hint' => 'SLA objetivo ' . number_format($sla, 0, ',', '.') . ' h',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_tabs([
      'todos'              => ['label' => 'Todos',           'count' => (int)$tc['todos'],              'url' => $urlFn(['p' => 1], ['st'])],
      'abierto'            => ['label' => 'Abiertos',        'count' => (int)$tc['abierto'],            'url' => $urlFn(['st' => 'abierto', 'p' => 1], [])],
      'en_proceso'         => ['label' => 'En proceso',      'count' => (int)$tc['en_proceso'],         'url' => $urlFn(['st' => 'en_proceso', 'p' => 1], [])],
      'pendiente_cliente'  => ['label' => 'Pend. asegurado', 'count' => (int)$tc['pendiente_cliente'],  'url' => $urlFn(['st' => 'pendiente_cliente', 'p' => 1], [])],
      'pendiente_compania' => ['label' => 'Pend. compañía',  'count' => (int)$tc['pendiente_compania'], 'url' => $urlFn(['st' => 'pendiente_compania', 'p' => 1], [])],
      'resuelto'           => ['label' => 'Resueltos',       'count' => (int)$tc['resuelto'],           'url' => $urlFn(['st' => 'resuelto', 'p' => 1], [])],
      'cerrado'            => ['label' => 'Cerrados',        'count' => (int)$tc['cerrado'],            'url' => $urlFn(['st' => 'cerrado', 'p' => 1], [])],
  ], $activeTab, '#cs-tik-region', 'outerHTML'); ?>

  <?php echo cs_chips($chips, $urlFn, '#cs-tik-region', cs_url('tickets')); ?>

  <?php if (cs_can('bulk')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionados</span>
    <span class="w-px h-4 bg-white/20"></span>
    <select id="cs-tik-bulk-status" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar estado…</option>
      <?php foreach (cs_ticket_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-tik-bulk-agent" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Asignar agente"
            class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Asignar agente…</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-tik-bulk-priority" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar prioridad…</option>
      <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php if (cs_can('bulk')): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-cs-check-all class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"></th><?php endif; ?>
            <?php
            echo cs_th('num', 'Nº', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th('asunto', 'Asunto', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th('cliente', 'Asegurado', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th('prioridad', 'Prioridad', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th_plain('Origen');
            echo cs_th_plain('Agente');
            echo cs_th('creado', 'Creado', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th('actividad', 'Últ. actividad', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-tik-region');
            echo cs_th_plain('', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(11, 'No hay tickets que coincidan con los filtros.', 'ticket-x'); ?>
          <?php foreach ($rows as $t):
              $dUrl = cs_url('ticket_detalle', ['id' => (int)$t['id']]);
              $cUrl = $t['client_id'] ? cs_url('cliente_detalle', ['id' => (int)$t['client_id']]) : '';
              $agName = trim(($t['ag_first'] ?? '') . ' ' . ($t['ag_last'] ?? '')); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <?php if (cs_can('bulk')): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$t['id']; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-mono text-[12px] font-semibold text-indigo-600 hover:underline whitespace-nowrap"><?php echo s($t['ticket_number']); ?></a>
            </td>
            <td class="px-3 py-2 max-w-[280px]">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="block font-semibold text-primary hover:text-indigo-600 truncate" title="<?php echo s($t['title']); ?>"><?php echo s($t['title']); ?></a>
              <p class="text-[11px] text-secondary"><?php echo s(cs_ticket_categories()[$t['category']] ?? $t['category']); ?>
                <?php if ((int)$t['nresp'] > 0): ?> · <?php echo (int)$t['nresp']; ?> resp.<?php endif; ?></p>
            </td>
            <td class="px-3 py-2">
              <?php if ($cUrl !== ''): ?>
              <a href="<?php echo s($cUrl); ?>" hx-get="<?php echo s($cUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 text-[12.5px] font-medium text-primary hover:text-indigo-600">
                <?php echo cs_avatar((string)($t['client_name_cache'] ?: '—')); ?><?php echo s((string)($t['client_name_cache'] ?: '—')); ?>
              </a>
              <?php else: ?><span class="text-secondary text-[12px]"><?php echo s((string)($t['client_name_cache'] ?: '—')); ?></span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_priorities(), $t['priority']); ?></td>
            <td class="px-3 py-2">
              <span class="inline-flex items-center gap-1 text-[11.5px] text-secondary whitespace-nowrap">
                <i data-lucide="<?php echo s($originIcons[$t['origin']] ?? 'circle-dot'); ?>" class="w-3.5 h-3.5 text-slate-400"></i>
                <?php echo s(cs_ticket_origins()[$t['origin']] ?? $t['origin']); ?>
              </span>
            </td>
            <td class="px-3 py-2">
              <?php if ($agName !== ''): ?>
              <span class="flex items-center gap-1.5 text-[12px] text-secondary"><?php echo cs_avatar($agName, 'w-5 h-5'); ?><?php echo s($agName); ?></span>
              <?php else: ?>
              <span class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-orange-600"><i data-lucide="user-x" class="w-3.5 h-3.5"></i>Sin asignar</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-[11.5px] text-secondary whitespace-nowrap" title="<?php echo cs_datetime_es($t['opened_at'] ?: $t['created_at']); ?>"><?php echo cs_ago($t['opened_at'] ?: $t['created_at']); ?></td>
            <td class="px-3 py-2 text-[11.5px] text-secondary whitespace-nowrap" title="<?php echo cs_datetime_es($t['last_activity']); ?>"><?php echo cs_ago($t['last_activity']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_ticket_statuses(), $t['status']); ?></td>
            <td class="px-3 py-2 text-right">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50 inline-flex" title="Ver ticket"><i data-lucide="eye" class="w-4 h-4"></i></a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-tik-region', 'tickets'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

// Listas para filtros y modal (solo en render completo)
$clientes      = cs_clients_list();
$polizasSel    = $pdo->query("SELECT id, policy_number, client_id, client_name_cache FROM cs_polizas WHERE deleted_at IS NULL ORDER BY policy_number")->fetchAll();
$siniestrosSel = $pdo->query("SELECT id, claim_number, client_id, client_name_cache FROM cs_siniestros WHERE deleted_at IS NULL ORDER BY claim_number")->fetchAll();
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_tickets&action=tik_export',
      array_intersect_key($_GET, array_flip(['q', 'st', 'cat', 'pr', 'ori', 'ag', 'cli', 'pol', 'sin'])));
  if (cs_can('crear')) $actions .= '<button type="button" onclick="csTikOpenNew()" class="' . s(ui_button_classes('primary', 'sm')) . '">
      <i data-lucide="ticket-plus" class="w-3.5 h-3.5"></i>Nuevo ticket</button>';
  echo cs_page_header('ticket', 'Tickets', 'Atención al asegurado · MOD-17', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-tik-filters" hx-get="<?php echo s(cs_url('tickets', ['partial' => 'table'])); ?>"
        hx-target="#cs-tik-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_tickets">
    <input type="hidden" name="partial" value="table">
    <?php foreach (['st', 'cli', 'pol', 'sin'] as $keep): if (($_GET[$keep] ?? '') !== ''): ?>
    <input type="hidden" name="<?php echo s($keep); ?>" value="<?php echo s((string)$_GET[$keep]); ?>">
    <?php endif; endforeach; ?>
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nº de ticket, asunto o asegurado…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="cat" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Categoría: todas</option>
      <?php foreach (cs_ticket_categories() as $k => $lbl): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['cat'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($lbl); ?></option><?php endforeach; ?>
    </select>
    <select name="pr" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Prioridad: todas</option>
      <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['pr'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ori" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Origen: todos</option>
      <?php foreach (cs_ticket_origins() as $k => $lbl): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['ori'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($lbl); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" data-core-select data-core-select-search="true" data-core-select-placeholder="Agente: todos" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <option value="sin" <?php echo ($_GET['ag'] ?? '') === 'sin' ? 'selected' : ''; ?>>Sin asignar</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo ($_GET['ag'] ?? '') === (string)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
  </form>

  <?php echo $regionHtml; ?>

  <?php if (cs_can('crear')): ?>
  <!-- Modal nuevo ticket -->
  <div id="cs-tik-new-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csTikCloseNew()">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full p-5 my-10">
      <div class="flex items-center justify-between mb-4">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="ticket-plus" class="w-4 h-4 text-indigo-600"></i>Nuevo ticket</p>
        <button type="button" onclick="csTikCloseNew()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form id="cs-tik-new-form" onsubmit="return csTikNewSubmit(event)" class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2"><?php echo cs_label('Asegurado', true); ?>
          <select name="client_id" id="cs-tik-new-cli" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar asegurado" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona asegurado —</option>
            <?php foreach ($clientes as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo s(cs_client_name($c)); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2"><?php echo cs_label('Asunto', true); ?>
          <input type="text" name="title" required maxlength="180" placeholder="Ej. Consulta sobre coberturas de la póliza de hogar"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div class="md:col-span-2"><?php echo cs_label('Descripción'); ?>
          <textarea name="description" rows="3" placeholder="Detalle de la solicitud del asegurado…"
                    class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        <div><?php echo cs_label('Categoría', true); ?>
          <select name="category" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_ticket_categories() as $k => $lbl): ?><option value="<?php echo s($k); ?>"><?php echo s($lbl); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Prioridad', true); ?>
          <select name="priority" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'media' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Origen', true); ?>
          <select name="origin" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_ticket_origins() as $k => $lbl): ?><option value="<?php echo s($k); ?>"><?php echo s($lbl); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Agente asignado'); ?>
          <select name="agent_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Asignar agente" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="0">— Sin asignar —</option>
            <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Vincular póliza'); ?>
          <select name="policy_id" id="cs-tik-new-pol" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Vincular póliza" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="0">— Sin vincular —</option>
            <?php foreach ($polizasSel as $p): ?><option value="<?php echo (int)$p['id']; ?>" data-cli="<?php echo (int)$p['client_id']; ?>"><?php echo s($p['policy_number'] . ' · ' . ($p['client_name_cache'] ?? '')); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Vincular siniestro'); ?>
          <select name="siniestro_id" id="cs-tik-new-sin" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Vincular siniestro" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="0">— Sin vincular —</option>
            <?php foreach ($siniestrosSel as $sx): ?><option value="<?php echo (int)$sx['id']; ?>" data-cli="<?php echo (int)$sx['client_id']; ?>"><?php echo s($sx['claim_number'] . ' · ' . ($sx['client_name_cache'] ?? '')); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2 flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" onclick="csTikCloseNew()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>"><i data-lucide="ticket-plus" class="w-3.5 h-3.5"></i>Crear ticket</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-tickets">
(function () {
  if (window.__csTicketsInit) return;
  window.__csTicketsInit = true;

  var ACTION = function (a) { return 'router.php?view=correduria_tickets&action=' + a; };
  var ticketLinkOptionCatalog = {};

  window.csTikOpenNew = function () {
    var f = document.getElementById('cs-tik-new-form');
    if (f) {
      f.reset();
      if (window.CoreSelect) window.CoreSelect.reset(f);
      csTikFilterLinks(f);
    }
    var m = document.getElementById('cs-tik-new-modal');
    if (m) m.classList.remove('hidden');
  };
  window.csTikCloseNew = function () {
    var m = document.getElementById('cs-tik-new-modal');
    if (m) m.classList.add('hidden');
  };

  // Al elegir asegurado, las opciones de póliza/siniestro se limitan a las suyas
  window.csTikFilterLinks = function (form) {
    var cli = form.elements.client_id ? form.elements.client_id.value : '';
    ['cs-tik-new-pol', 'cs-tik-new-sin'].forEach(function (id) {
      var sel = document.getElementById(id);
      if (!sel) return;
      if (!ticketLinkOptionCatalog[id]) {
        ticketLinkOptionCatalog[id] = Array.prototype.map.call(sel.options, function (option) {
          return {
            value: option.value,
            label: option.textContent || option.label || '',
            clientId: option.getAttribute('data-cli') || ''
          };
        });
      }
      var catalog = ticketLinkOptionCatalog[id];
      var filtered = catalog.filter(function (option) { return !option.clientId || !cli || option.clientId === cli; });
      var value = window.CoreSelect ? window.CoreSelect.getValue(sel) : sel.value;
      if (!filtered.some(function (option) { return option.value === String(value); })) value = '0';
      if (window.CoreSelect) {
        window.CoreSelect.setOptions(sel, filtered, value);
      } else {
        sel.innerHTML = '';
        filtered.forEach(function (option) {
          var node = document.createElement('option');
          node.value = option.value;
          node.textContent = option.label;
          sel.appendChild(node);
        });
        sel.value = value;
      }
    });
  };
  document.addEventListener('change', function (e) {
    if (e.target.id === 'cs-tik-new-cli') csTikFilterLinks(e.target.form);
  });

  window.csTikNewSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    if (!f.elements.client_id.value) { csToast('Selecciona el asegurado del ticket.', 'error'); return false; }
    if (!f.elements.title.value.trim()) { csToast('Escribe el asunto del ticket.', 'error'); return false; }
    csPost(ACTION('tik_save'), new FormData(f), function (j) {
      if (j && j.ok) {
        csTikCloseNew();
        if (j.id && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_ticket_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
        else csReload('#cs-tik-region');
      }
    });
    return false;
  };

  // Acciones en bloque (delegación: los selects se re-crean con cada partial)
  document.addEventListener('change', function (e) {
    var reload = function (j) { if (j && j.ok) csReload('#cs-tik-region'); };
    if (e.target.id === 'cs-tik-bulk-status' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost(ACTION('tik_bulk'), { op: 'status', status: v, ids: csSelectedIds() }, reload);
    }
    if (e.target.id === 'cs-tik-bulk-agent' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost(ACTION('tik_bulk'), { op: 'assign', agent_id: v, ids: csSelectedIds() }, reload);
    }
    if (e.target.id === 'cs-tik-bulk-priority' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost(ACTION('tik_bulk'), { op: 'priority', priority: v, ids: csSelectedIds() }, reload);
    }
  });
})();
</script>
