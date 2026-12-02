<?php
/**
 * MOD-06 · SINIESTROS — listado de expedientes.
 * KPIs clicables · búsqueda en tiempo real · filtros con chips · tabla
 * ordenable · selección múltiple (estado/prioridad en bloque + export
 * selección) · export CSV/XLS/PDF (sin_export).
 * ?partial=table re-renderiza solo #cs-sin-region (el input no pierde el foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_siniestros.php';

cs_require('ver');
$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// Pseudo-estado "pendientes" (KPI pend. doc/peritación) — mismo contrato que sin_export
$src = $_GET;
$pendientes = ($src['st'] ?? '') === 'pendientes';
if ($pendientes) unset($src['st']);
[$where, $params, $chips] = cs_sin_filters($src);
if ($pendientes) {
    $where .= " AND s.status IN ('pendiente_documentacion','pendiente_peritacion')";
    $chips[] = ['k' => 'st', 'label' => 'Estado: pend. doc/peritación'];
}
// Filtro por póliza (enlace entrante desde poliza_detalle: ?pol=N)
$polId = (int)($_GET['pol'] ?? 0);
if ($polId > 0) {
    $where .= ' AND s.policy_id = ?'; $params[] = $polId;
    $polF = cs_fetch('cs_polizas', $polId, true);
    $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($polF['policy_number'] ?? '#' . $polId)];
}

$sortCol = (string)($_GET['s'] ?? 'fecha');
$sortDir = (string)($_GET['d'] ?? 'desc');
$orderBy = cs_sort_sql([
    'num'       => 's.claim_number',
    'fecha'     => 's.incident_date',
    'cliente'   => 's.client_name_cache',
    'poliza'    => 's.policy_number_cache',
    'tipo'      => 's.type',
    'estado'    => 's.status',
    'prioridad' => "CASE s.priority WHEN 'urgente' THEN 4 WHEN 'alta' THEN 3 WHEN 'media' THEN 2 ELSE 1 END",
    'importe'   => 's.estimated_amount',
    'dias'      => 'dias_abierto',
], $sortCol, $sortDir, 's.report_date');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_siniestros s WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT s.*,
        " . cs_sql_days_diff($pdo, 'COALESCE(date(s.settled_at), CURRENT_DATE)', 'date(s.report_date)') . " AS dias_abierto
        FROM cs_siniestros s
        WHERE {$where} ORDER BY {$orderBy}, s.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$own      = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$openIn   = "('" . implode("','", cs_claim_open_states()) . "')";
$kAbiertos = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status IN {$openIn}{$own}")->fetchColumn();
$kTram     = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status = 'en_tramitacion'{$own}")->fetchColumn();
$kPend     = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status IN ('pendiente_documentacion','pendiente_peritacion'){$own}")->fetchColumn();
$kResMes   = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status = 'resuelto' AND substr(settled_at, 1, 7) = '" . date('Y-m') . "'{$own}")->fetchColumn();
$kImporte  = (float)$pdo->query("SELECT COALESCE(SUM(estimated_amount),0) FROM cs_siniestros WHERE deleted_at IS NULL AND status IN {$openIn}{$own}")->fetchColumn();

$agentes = cs_agents_list();
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('siniestros', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('siniestros', $over, array_values(array_unique([...$remove, 'partial'])));

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-sin-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'siniestros_abiertos', 'label' => 'Abiertos', 'value' => (string)$kAbiertos, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'abiertos', 'p' => 1], ['q','tp','pr','ag','pol']),
          'hx' => ['get' => $urlFn(['st' => 'abiertos', 'p' => 1], ['q','tp','pr','ag','pol']), 'target' => '#cs-sin-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'siniestros_tramitacion', 'label' => 'En tramitación', 'value' => (string)$kTram, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'en_tramitacion', 'p' => 1], ['q','tp','pr','ag','pol']),
          'hx' => ['get' => $urlFn(['st' => 'en_tramitacion', 'p' => 1], ['q','tp','pr','ag','pol']), 'target' => '#cs-sin-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'siniestros_pendientes_doc_peritacion', 'label' => 'Pend. doc/peritación', 'value' => (string)$kPend, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => 'pendientes', 'p' => 1], ['q','tp','pr','ag','pol']),
          'hx' => ['get' => $urlFn(['st' => 'pendientes', 'p' => 1], ['q','tp','pr','ag','pol']), 'target' => '#cs-sin-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'siniestros_resueltos_mes', 'label' => 'Resueltos este mes', 'value' => (string)$kResMes, 'tone' => 'success',
          'href' => $fallbackUrlFn(['st' => 'resuelto', 'p' => 1], ['q','tp','pr','ag','pol']),
          'hx' => ['get' => $urlFn(['st' => 'resuelto', 'p' => 1], ['q','tp','pr','ag','pol']), 'target' => '#cs-sin-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'siniestros_importe_reclamado_abierto', 'label' => 'Reclamado abierto',
          'value' => cs_money($kImporte), 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'abiertos', 'p' => 1], ['q','tp','pr','ag','pol']),
          'hx' => ['get' => $urlFn(['st' => 'abiertos', 'p' => 1], ['q','tp','pr','ag','pol']), 'target' => '#cs-sin-region', 'swap' => 'outerHTML'],
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-sin-region', cs_url('siniestros')); ?>

  <?php if (cs_can('bulk')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionados</span>
    <span class="w-px h-4 bg-white/20"></span>
    <select id="cs-sin-bulk-status" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar estado…</option>
      <?php foreach (cs_claim_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-sin-bulk-priority" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar prioridad…</option>
      <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="csSinBulkExport()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
      <i data-lucide="download" class="w-3.5 h-3.5"></i> Exportar selección
    </button>
  </div>
  <?php endif; ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php if (cs_can('bulk')): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-cs-check-all class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"></th><?php endif; ?>
            <?php
            echo cs_th('num', 'Nº siniestro', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('fecha', 'F. ocurrencia', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('poliza', 'Póliza', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('prioridad', 'Prioridad', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('importe', 'Reclamado', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th('dias', 'Días', $sortCol, $sortDir, $urlFn, '#cs-sin-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(11, 'No hay siniestros que coincidan con los filtros.', 'shield-check'); ?>
          <?php foreach ($rows as $x):
              $dUrl = cs_url('siniestro_detalle', ['id' => (int)$x['id']]);
              $isOpen = in_array($x['status'], cs_claim_open_states(), true);
              $dias = $x['report_date'] !== null ? max(0, (int)$x['dias_abierto']) : null; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <?php if (cs_can('bulk')): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$x['id']; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-mono text-[12px] font-semibold text-indigo-600 hover:underline"><?php echo s($x['claim_number']); ?></a>
              <?php if ($x['company_claim_number']): ?><p class="text-[10.5px] text-secondary font-mono">Ref. <?php echo s($x['company_claim_number']); ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <p class="text-[12.5px] text-primary"><?php echo cs_date_es($x['incident_date']); ?></p>
              <p class="text-[10.5px] text-secondary">apertura <?php echo cs_date_es($x['report_date']); ?></p>
            </td>
            <td class="px-3 py-2">
              <?php if ($x['client_id']): $cu = cs_url('cliente_detalle', ['id' => (int)$x['client_id']]); ?>
              <a href="<?php echo s($cu); ?>" hx-get="<?php echo s($cu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="text-[12.5px] font-medium text-primary hover:text-indigo-600"><?php echo s((string)($x['client_name_cache'] ?: '—')); ?></a>
              <?php else: ?><span class="text-[12.5px] text-secondary"><?php echo s((string)($x['client_name_cache'] ?: '—')); ?></span><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php if ($x['policy_id']): $pu = cs_url('poliza_detalle', ['id' => (int)$x['policy_id']]); ?>
              <a href="<?php echo s($pu); ?>" hx-get="<?php echo s($pu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-mono text-[11.5px] text-indigo-600 hover:underline"><?php echo s((string)($x['policy_number_cache'] ?: '—')); ?></a>
              <?php else: ?><span class="font-mono text-[11.5px] text-secondary"><?php echo s((string)($x['policy_number_cache'] ?: '—')); ?></span><?php endif; ?>
              <p class="text-[10.5px] text-secondary"><?php echo s((string)($x['company_name_cache'] ?: '')); ?></p>
            </td>
            <td class="px-3 py-2"><?php echo cs_type_chip($x['type']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_claim_statuses(), $x['status']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_priorities(), $x['priority']); ?></td>
            <td class="px-3 py-2">
              <p class="font-medium"><?php echo cs_money($x['estimated_amount']); ?></p>
              <?php if ($x['settled_amount'] !== null): ?><p class="text-[10.5px] text-emerald-600">indemnizado <?php echo cs_money($x['settled_amount']); ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php if ($dias === null): ?><span class="text-secondary text-xs">—</span>
              <?php else: ?>
              <?php $daysTone = !$isOpen ? 'neutral' : ($dias > 30 ? 'danger' : ($dias > 15 ? 'warning' : 'success')); ?>
              <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap <?php echo s(ui_badge_skin_classes($daysTone, 'soft')); ?>">
                <?php echo $dias; ?> d</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver expediente"><i data-lucide="eye" class="w-4 h-4"></i></a>
                <?php if (cs_can('editar')): ?>
                <a href="#" hx-get="<?php echo s(cs_url('siniestro_form', ['id' => (int)$x['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <a href="router.php?view=correduria_siniestros&action=sin_report&id=<?php echo (int)$x['id']; ?>" target="_blank"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Informe PDF"><i data-lucide="printer" class="w-4 h-4"></i></a>
                <?php if (cs_can('eliminar')): ?>
                <button type="button" onclick="csSinDelete(<?php echo (int)$x['id']; ?>, '<?php echo s(addslashes($x['claim_number'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-sin-region', 'siniestros'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_siniestros&action=sin_export',
      array_intersect_key($_GET, array_flip(['q','st','tp','pr','ag','cli','cia','per','pol','fd','fh','rd','rh'])));
  if (cs_can('crear')) $actions .= cs_btn(cs_url('siniestro_form'), 'plus', 'Nuevo Siniestro');
  echo cs_page_header('triangle-alert', 'Siniestros', 'Gestión de expedientes de siniestro · MOD-06', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-sin-filters" hx-get="<?php echo s(cs_url('siniestros', ['partial' => 'table'])); ?>"
        hx-target="#cs-sin-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_siniestros">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nº siniestro, ref. compañía, cliente o póliza…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="st" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <option value="abiertos" <?php echo ($_GET['st'] ?? '') === 'abiertos' ? 'selected' : ''; ?>>Abiertos (todos)</option>
      <option value="pendientes" <?php echo ($_GET['st'] ?? '') === 'pendientes' ? 'selected' : ''; ?>>Pend. doc/peritación</option>
      <?php foreach (cs_claim_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['st'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="tp" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_insurance_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="pr" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Prioridad: todas</option>
      <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['pr'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" data-core-select data-core-select-search="true" data-core-select-placeholder="Agente: todos" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
  </form>

  <?php echo $regionHtml; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-siniestros">
(function () {
  if (window.__csSiniestrosInit) return;
  window.__csSiniestrosInit = true;

  window.csSinDelete = function (id, num) {
    csConfirm('Se eliminará el siniestro <strong>' + num + '</strong>. Podrás restaurarlo desde Ajustes → Papelera.', function () {
      csPost('router.php?view=correduria_siniestros&action=sin_delete', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-sin-region');
      });
    }, { title: '¿Eliminar siniestro?' });
  };

  // Acciones en bloque (delegación: los selects se re-crean con cada partial)
  document.addEventListener('change', function (e) {
    if (e.target.id === 'cs-sin-bulk-status' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost('router.php?view=correduria_siniestros&action=sin_bulk', { op: 'status', status: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-sin-region'); });
    }
    if (e.target.id === 'cs-sin-bulk-priority' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost('router.php?view=correduria_siniestros&action=sin_bulk', { op: 'priority', priority: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-sin-region'); });
    }
  });

  window.csSinBulkExport = function () {
    var ids = csSelectedIds();
    if (!ids.length) return csToast('Selecciona al menos un siniestro.', 'error');
    var f = document.createElement('form');
    f.method = 'POST'; f.target = '_blank';
    f.action = 'router.php?view=correduria_siniestros&action=sin_export';
    ids.concat(['__fmt']).forEach(function (id) {
      var i = document.createElement('input'); i.type = 'hidden';
      if (id === '__fmt') { i.name = 'format'; i.value = 'xls'; } else { i.name = 'ids[]'; i.value = id; }
      f.appendChild(i);
    });
    document.body.appendChild(f); f.submit(); f.remove();
  };
})();
</script>
