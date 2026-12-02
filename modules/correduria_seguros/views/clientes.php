<?php
/**
 * MOD-02 · CLIENTES — listado de la cartera de asegurados.
 * KPIs clicables · búsqueda en tiempo real · filtros con chips · tabla
 * ordenable · selección múltiple con acciones en bloque · export CSV/XLS/PDF.
 * ?partial=table re-renderiza solo #cs-cli-region (el input no pierde el foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_clientes.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

[$where, $params, $chips] = cs_cli_filters($_GET);
$sortCol = (string)($_GET['s'] ?? 'nombre');
$sortDir = (string)($_GET['d'] ?? 'asc');
$orderBy = cs_sort_sql([
    'nombre' => "COALESCE(c.company_name, " . cs_sql_name_concat('c.last_name', 'c.first_name') . ")",
    'nif' => 'c.nif', 'tipo' => 'c.client_type', 'email' => 'c.email',
    'polizas' => 'npol', 'estado' => 'c.status', 'alta' => 'c.created_at',
], $sortCol, $sortDir, "COALESCE(c.company_name, " . cs_sql_name_concat('c.last_name', 'c.first_name') . ")");

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_clients c WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS npol,
        (SELECT COALESCE(SUM(p.premium_annual),0) FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS prima,
        a.first_name AS ag_first, a.last_name AS ag_last
        FROM cs_clients c LEFT JOIN cs_agents a ON a.id = c.agent_id
        WHERE {$where} ORDER BY {$orderBy}, c.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// KPIs
$own = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo'{$own}")->fetchColumn();
$kPart    = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND client_type = 'particular'{$own}")->fetchColumn();
$kEmp     = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND client_type = 'empresa'{$own}")->fetchColumn();
$kSinPol  = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients c WHERE c.deleted_at IS NULL AND c.status != 'inactivo'{$own}
                              AND NOT EXISTS (SELECT 1 FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa')")->fetchColumn();

$agentes    = cs_agents_list();
$provincias = $pdo->query('SELECT DISTINCT province FROM cs_clients WHERE deleted_at IS NULL AND province IS NOT NULL ORDER BY province')->fetchAll(PDO::FETCH_COLUMN);
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('clientes', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('clientes', $over, array_values(array_unique([...$remove, 'partial'])));

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-cli-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      ['id' => 'clientes_activos', 'label' => 'Total activos', 'value' => (string)$kActivos, 'tone' => 'neutral', 'href' => $fallbackUrlFn(['st' => 'activo', 'p' => 1], ['q','tp','ag','pr','pol']), 'hx' => ['get' => $urlFn(['st' => 'activo', 'p' => 1], ['q','tp','ag','pr','pol']), 'target' => '#cs-cli-region', 'swap' => 'outerHTML']],
      ['id' => 'clientes_particulares', 'label' => 'Particulares', 'value' => (string)$kPart, 'tone' => 'neutral', 'href' => $fallbackUrlFn(['tp' => 'particular', 'p' => 1], ['q','st','ag','pr','pol']), 'hx' => ['get' => $urlFn(['tp' => 'particular', 'p' => 1], ['q','st','ag','pr','pol']), 'target' => '#cs-cli-region', 'swap' => 'outerHTML']],
      ['id' => 'clientes_empresas', 'label' => 'Empresas', 'value' => (string)$kEmp, 'tone' => 'neutral', 'href' => $fallbackUrlFn(['tp' => 'empresa', 'p' => 1], ['q','st','ag','pr','pol']), 'hx' => ['get' => $urlFn(['tp' => 'empresa', 'p' => 1], ['q','st','ag','pr','pol']), 'target' => '#cs-cli-region', 'swap' => 'outerHTML']],
      ['id' => 'clientes_sin_poliza', 'label' => 'Sin póliza activa', 'value' => (string)$kSinPol, 'tone' => 'neutral', 'href' => $fallbackUrlFn(['pol' => 'sin', 'p' => 1], ['q','tp','st','ag','pr']), 'hx' => ['get' => $urlFn(['pol' => 'sin', 'p' => 1], ['q','tp','st','ag','pr']), 'target' => '#cs-cli-region', 'swap' => 'outerHTML']],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-cli-region', cs_url('clientes')); ?>

  <?php if (cs_can('bulk')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionados</span>
    <span class="w-px h-4 bg-white/20"></span>
    <select id="cs-cli-bulk-status" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar estado…</option>
      <?php foreach (cs_client_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select id="cs-cli-bulk-agent" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Asignar agente…</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="csCliBulkExport()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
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
            echo cs_th('nombre', 'Nombre', $sortCol, $sortDir, $urlFn, '#cs-cli-region');
            echo cs_th('nif', 'NIF', $sortCol, $sortDir, $urlFn, '#cs-cli-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-cli-region');
            echo cs_th('email', 'Contacto', $sortCol, $sortDir, $urlFn, '#cs-cli-region');
            echo cs_th('polizas', 'Pólizas activas', $sortCol, $sortDir, $urlFn, '#cs-cli-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-cli-region');
            echo cs_th_plain('Agente');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(9, 'No hay asegurados que coincidan con los filtros.', 'user-x'); ?>
          <?php foreach ($rows as $c):
              $name = cs_client_name($c);
              $dUrl = cs_url('cliente_detalle', ['id' => (int)$c['id']]); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <?php if (cs_can('bulk')): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$c['id']; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 font-semibold text-primary hover:text-indigo-600">
                <?php echo cs_avatar($name); ?><?php echo s($name); ?>
              </a>
            </td>
            <td class="px-3 py-2 text-secondary font-mono text-[12px]"><?php echo s((string)$c['nif']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_client_types(), $c['client_type']); ?></td>
            <td class="px-3 py-2">
              <p class="text-[12px] text-primary"><?php echo s((string)$c['email']); ?></p>
              <p class="text-[11px] text-secondary"><?php echo s((string)$c['phone_mobile']); ?></p>
            </td>
            <td class="px-3 py-2">
              <a href="#" hx-get="<?php echo s(cs_url('polizas', ['cli' => (int)$c['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold <?php echo $c['npol'] > 0 ? 'bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100' : 'bg-slate-100 text-slate-500 border border-slate-200'; ?>"
                 title="Ver pólizas del asegurado">
                <i data-lucide="shield" class="w-3 h-3"></i><?php echo (int)$c['npol']; ?>
              </a>
              <?php if ((float)$c['prima'] > 0): ?><span class="text-[10.5px] text-secondary ml-1"><?php echo cs_money($c['prima']); ?></span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_client_statuses(), $c['status']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s(trim(($c['ag_first'] ?? '') . ' ' . ($c['ag_last'] ?? '')) ?: '—'); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver ficha 360°"><i data-lucide="eye" class="w-4 h-4"></i></a>
                <?php if (cs_can('editar')): ?>
                <a href="#" hx-get="<?php echo s(cs_url('cliente_form', ['id' => (int)$c['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <?php if (cs_can('crear') && cs_module_active('POLIZAS')): ?>
                <a href="#" hx-get="<?php echo s(cs_url('poliza_form', ['client_id' => (int)$c['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-emerald-600 hover:bg-emerald-50" title="Nueva póliza"><i data-lucide="shield-plus" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <?php if (cs_can('eliminar')): ?>
                <button type="button" onclick="csCliDelete(<?php echo (int)$c['id']; ?>, '<?php echo s(addslashes($name)); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-cli-region', 'asegurados'); ?>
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
  if (cs_can('importar')) $actions .= cs_btn(cs_url('importacion'), 'upload', 'Importar', 'secondary');
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_clientes&action=cli_export', array_intersect_key($_GET, array_flip(['q','tp','st','ag','pr','pol'])));
  if (cs_can('crear'))    $actions .= cs_btn(cs_url('cliente_form'), 'user-plus', 'Nuevo Asegurado');
  echo cs_page_header('users', 'Asegurados', 'Cartera de asegurados · MOD-02', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-cli-filters" hx-get="<?php echo s(cs_url('clientes', ['partial' => 'table'])); ?>"
        hx-target="#cs-cli-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_clientes">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nombre, NIF, email o teléfono…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="tp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_client_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_client_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['st'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <select name="pr" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Provincia: todas</option>
      <?php foreach ($provincias as $p): ?><option value="<?php echo s($p); ?>" <?php echo ($_GET['pr'] ?? '') === $p ? 'selected' : ''; ?>><?php echo s($p); ?></option><?php endforeach; ?>
    </select>
    <select name="pol" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Póliza activa: —</option>
      <option value="con" <?php echo ($_GET['pol'] ?? '') === 'con' ? 'selected' : ''; ?>>Con póliza activa</option>
      <option value="sin" <?php echo ($_GET['pol'] ?? '') === 'sin' ? 'selected' : ''; ?>>Sin póliza activa</option>
    </select>
  </form>

  <?php echo $regionHtml; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-clientes">
(function () {
  if (window.__csClientesInit) return;
  window.__csClientesInit = true;

  window.csCliDelete = function (id, name) {
    csConfirm('Se eliminará el asegurado <strong>' + name + '</strong>. Podrás restaurarlo desde Ajustes → Papelera.', function () {
      csPost('router.php?view=correduria_clientes&action=cli_delete', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-cli-region');
      });
    }, { title: '¿Eliminar asegurado?' });
  };

  // Acciones en bloque (delegación: los selects se re-crean con cada partial)
  document.addEventListener('change', function (e) {
    if (e.target.id === 'cs-cli-bulk-status' && e.target.value) {
      var v = e.target.value;
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, ''); else e.target.value = '';
      csPost('router.php?view=correduria_clientes&action=cli_bulk', { op: 'status', status: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-cli-region'); });
    }
    if (e.target.id === 'cs-cli-bulk-agent' && e.target.value) {
      var v = e.target.value;
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, ''); else e.target.value = '';
      csPost('router.php?view=correduria_clientes&action=cli_bulk', { op: 'assign', agent_id: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-cli-region'); });
    }
  });

  window.csCliBulkExport = function () {
    var ids = csSelectedIds();
    if (!ids.length) return csToast('Selecciona al menos un asegurado.', 'error');
    var f = document.createElement('form');
    f.method = 'POST'; f.target = '_blank';
    f.action = 'router.php?view=correduria_clientes&action=cli_export';
    ids.concat(['__fmt']).forEach(function (id) {
      var i = document.createElement('input'); i.type = 'hidden';
      if (id === '__fmt') { i.name = 'format'; i.value = 'xls'; } else { i.name = 'ids[]'; i.value = id; }
      f.appendChild(i);
    });
    document.body.appendChild(f); f.submit(); f.remove();
  };
})();
</script>
