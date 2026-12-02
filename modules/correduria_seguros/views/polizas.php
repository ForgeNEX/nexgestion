<?php
/**
 * MOD-03 · PÓLIZAS — listado de la cartera.
 * KPIs clicables · búsqueda en tiempo real · filtros con chips (tipo, estado,
 * compañía, agente, cliente, vencimiento, frecuencia) · tabla ordenable ·
 * selección múltiple (estado / agente / export / eliminar) · export CSV/XLS/PDF.
 * ?partial=table re-renderiza solo #cs-pol-region (la búsqueda no pierde foco).
 * Cross-links entrantes: ?cli=<client_id> y ?cia=<company_id> pre-filtran.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_polizas.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

[$where, $params, $chips] = cs_pol_filters($_GET);
$sortCol = (string)($_GET['s'] ?? 'venc');
$sortDir = (string)($_GET['d'] ?? 'asc');
$orderBy = cs_sort_sql([
    'numero' => 'p.policy_number', 'cliente' => 'p.client_name_cache', 'tipo' => 'p.insurance_type',
    'cia' => 'p.company_name_cache', 'inicio' => 'p.start_date', 'venc' => 'p.end_date',
    'prima' => 'p.premium_annual', 'estado' => 'p.status', 'agente' => 'p.agent_name_cache',
], $sortCol, $sortDir, 'p.end_date');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_polizas p WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT p.* FROM cs_polizas p WHERE {$where} ORDER BY {$orderBy}, p.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// KPIs (ámbito por rol)
$own   = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$today = date('Y-m-d');
$in30  = date('Y-m-d', strtotime('+30 days'));
$mes   = date('Y-m');
$kActivas  = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$own}")->fetchColumn();
$stKpiVencen = $pdo->prepare("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa' AND date(end_date) BETWEEN ? AND ?{$own}");
$stKpiVencen->execute([$today, $in30]);
$kVencen = (int)$stKpiVencen->fetchColumn();
$stKpiCancel = $pdo->prepare("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'cancelada' AND " . cs_sql_month_expr($pdo, 'updated_at') . " = ?{$own}");
$stKpiCancel->execute([$mes]);
$kCancel = (int)$stKpiCancel->fetchColumn();
$kPrima    = (float)$pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$own}")->fetchColumn();

$agentes   = cs_agents_list();
$companias = cs_companies_list(false);
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('polizas', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('polizas', $over, array_values(array_unique([...$remove, 'partial'])));

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-pol-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'polizas_activas', 'label' => 'Pólizas activas', 'value' => (string)$kActivas, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => ['activa'], 'p' => 1], ['q','tp','cia','ag','cli','vd','vh','fr']),
          'hx' => ['get' => $urlFn(['st' => ['activa'], 'p' => 1], ['q','tp','cia','ag','cli','vd','vh','fr']), 'target' => '#cs-pol-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'polizas_vencen_30_dias', 'label' => 'Vencen en 30 días', 'value' => (string)$kVencen, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => ['activa'], 'vd' => $today, 'vh' => $in30, 'p' => 1], ['q','tp','cia','ag','cli','fr']),
          'hx' => ['get' => $urlFn(['st' => ['activa'], 'vd' => $today, 'vh' => $in30, 'p' => 1], ['q','tp','cia','ag','cli','fr']), 'target' => '#cs-pol-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'polizas_canceladas_mes', 'label' => 'Canceladas este mes', 'value' => (string)$kCancel, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => ['cancelada'], 'p' => 1], ['q','tp','cia','ag','cli','vd','vh','fr']),
          'hx' => ['get' => $urlFn(['st' => ['cancelada'], 'p' => 1], ['q','tp','cia','ag','cli','vd','vh','fr']), 'target' => '#cs-pol-region', 'swap' => 'outerHTML'],
      ],
      ['id' => 'polizas_prima_total', 'label' => 'Prima total cartera', 'value' => cs_money($kPrima), 'tone' => 'neutral'],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-pol-region', cs_url('polizas')); ?>

  <?php if (cs_can('bulk')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionadas</span>
    <span class="w-px h-4 bg-white/20"></span>
    <select id="cs-pol-bulk-status" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar estado…</option>
      <?php foreach (cs_policy_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-pol-bulk-agent" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Asignar agente"
            class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Asignar agente…</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="csPolBulkExport()" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-slate-800 border border-slate-700 text-[12px] hover:bg-slate-700">
      <i data-lucide="download" class="w-3.5 h-3.5"></i> Exportar selección
    </button>
    <?php if (cs_can('eliminar')): ?>
    <button type="button" onclick="csPolBulkDelete()" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-red-600 border border-red-500 text-[12px] hover:bg-red-500">
      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Eliminar selección
    </button>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php if (cs_can('bulk')): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-cs-check-all class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"></th><?php endif; ?>
            <?php
            echo cs_th('numero', 'Nº Póliza', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('cia', 'Compañía', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('venc', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('prima', 'Prima anual', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th('agente', 'Agente', $sortCol, $sortDir, $urlFn, '#cs-pol-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(10, 'No hay pólizas que coincidan con los filtros.', 'shield-off'); ?>
          <?php foreach ($rows as $p): $dUrl = cs_url('poliza_detalle', ['id' => (int)$p['id']]); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <?php if (cs_can('bulk')): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$p['id']; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-primary hover:text-indigo-600"><?php echo s($p['policy_number']); ?></a>
            </td>
            <td class="px-3 py-2">
              <?php if ($p['client_id']): $cu = cs_url('cliente_detalle', ['id' => (int)$p['client_id']]); ?>
              <a href="<?php echo s($cu); ?>" hx-get="<?php echo s($cu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="hover:text-indigo-600"><?php echo s((string)$p['client_name_cache']); ?></a>
              <?php else: echo s((string)$p['client_name_cache']); endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_type_chip($p['insurance_type']); ?></td>
            <td class="px-3 py-2 text-secondary"><?php echo s((string)$p['company_name_cache']); ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php echo cs_date_es($p['end_date']); ?>
              <?php if ($p['status'] === 'activa'): $dd = cs_days_until($p['end_date']); if ($dd !== null && $dd >= 0 && $dd <= 30): ?>
                <span class="ml-1 text-[10px] font-bold text-orange-500"><?php echo $dd; ?>d</span>
              <?php endif; endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap font-medium"><?php echo cs_money($p['premium_annual']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_policy_statuses(), $p['status']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s((string)$p['agent_name_cache']); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver detalle"><i data-lucide="eye" class="w-4 h-4"></i></a>
                <?php if (cs_can('editar')): ?>
                <a href="#" hx-get="<?php echo s(cs_url('poliza_form', ['id' => (int)$p['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <?php if (cs_can('duplicar')): ?>
                <button type="button" onclick="csPolDuplicate(<?php echo (int)$p['id']; ?>, '<?php echo s(addslashes($p['policy_number'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Duplicar"><i data-lucide="copy" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('eliminar')): ?>
                <button type="button" onclick="csPolDelete(<?php echo (int)$p['id']; ?>, '<?php echo s(addslashes($p['policy_number'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-pol-region', 'pólizas'); ?>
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
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_polizas&action=pol_export',
      array_intersect_key($_GET, array_flip(['q', 'tp', 'st', 'cia', 'ag', 'cli', 'vd', 'vh', 'fr'])));
  if (cs_can('crear')) $actions .= cs_btn(cs_url('poliza_form'), 'shield-plus', 'Nueva Póliza');
  echo cs_page_header('shield', 'Pólizas', 'Cartera de pólizas · MOD-03', $actions);
  ?>

  <form id="cs-pol-filters" hx-get="<?php echo s(cs_url('polizas', ['partial' => 'table'])); ?>"
        hx-target="#cs-pol-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_polizas">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nº póliza, cliente u objeto asegurado…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <?php $curTp = (array)($_GET['tp'] ?? []); $curSt = (array)($_GET['st'] ?? []); ?>
    <select name="tp[]" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_insurance_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo in_array($k, $curTp, true) ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="st[]" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_policy_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo in_array($k, $curSt, true) ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="cia" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar compañía" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Compañía: todas</option>
      <?php foreach ($companias as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo (int)($_GET['cia'] ?? 0) === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s($c['name']); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar agente" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <select name="fr" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Pago: todos</option>
      <?php foreach (cs_frequencies() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['fr'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <div class="flex items-center gap-1">
      <input type="date" name="vd" value="<?php echo s((string)($_GET['vd'] ?? '')); ?>" title="Vence desde" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
      <span class="text-[11px] text-secondary">→</span>
      <input type="date" name="vh" value="<?php echo s((string)($_GET['vh'] ?? '')); ?>" title="Vence hasta" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    </div>
    <?php if ((int)($_GET['cli'] ?? 0) > 0): ?><input type="hidden" name="cli" value="<?php echo (int)$_GET['cli']; ?>"><?php endif; ?>
  </form>

  <?php echo $regionHtml; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-polizas">
(function () {
  if (window.__csPolizasInit) return;
  window.__csPolizasInit = true;

  window.csPolDelete = function (id, num) {
    csConfirm('Se eliminará la póliza <strong>' + num + '</strong>. Podrás restaurarla desde Ajustes → Papelera. Las gestiones de renovación vivas se cancelarán.', function () {
      csPost('router.php?view=correduria_polizas&action=pol_delete', { id: id }, function (j) {
        if (j && j.ok) {
          if (document.querySelector('#cs-pol-region')) csReload('#cs-pol-region');
          else htmx.ajax('GET', 'router.php?view=correduria_polizas', { target: '#main-content', swap: 'innerHTML' });
        }
      });
    }, { title: '¿Eliminar póliza?' });
  };

  window.csPolDuplicate = function (id, num) {
    csConfirm('Se creará una copia en borrador de la póliza <strong>' + num + '</strong> para editarla.', function () {
      csPost('router.php?view=correduria_polizas&action=pol_duplicate', { id: id }, function (j) {
        if (j && j.ok && j.id) htmx.ajax('GET', 'router.php?view=correduria_poliza_form&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: 'Duplicar póliza', danger: false, okLabel: 'Sí, duplicar' });
  };

  // Acciones en bloque (delegación: los selects se re-crean con cada partial)
  document.addEventListener('change', function (e) {
    if (e.target.id === 'cs-pol-bulk-status' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost('router.php?view=correduria_polizas&action=pol_bulk', { op: 'status', status: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-pol-region'); });
    }
    if (e.target.id === 'cs-pol-bulk-agent' && e.target.value) {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost('router.php?view=correduria_polizas&action=pol_bulk', { op: 'assign', agent_id: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-pol-region'); });
    }
  });

  window.csPolBulkExport = function () {
    var ids = csSelectedIds();
    if (!ids.length) return csToast('Selecciona al menos una póliza.', 'error');
    var f = document.createElement('form');
    f.method = 'POST'; f.target = '_blank';
    f.action = 'router.php?view=correduria_polizas&action=pol_export';
    ids.forEach(function (id) {
      var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = id; f.appendChild(i);
    });
    var fmt = document.createElement('input'); fmt.type = 'hidden'; fmt.name = 'format'; fmt.value = 'xls'; f.appendChild(fmt);
    document.body.appendChild(f); f.submit(); f.remove();
  };

  window.csPolBulkDelete = function () {
    var ids = csSelectedIds();
    if (!ids.length) return csToast('Selecciona al menos una póliza.', 'error');
    csConfirm('Se eliminarán <strong>' + ids.length + ' póliza(s)</strong> seleccionadas (borrado suave, restaurable).', function () {
      csPost('router.php?view=correduria_polizas&action=pol_bulk', { op: 'delete', ids: ids },
        function (j) { if (j && j.ok) csReload('#cs-pol-region'); });
    }, { title: '¿Eliminar selección?' });
  };
})();
</script>
