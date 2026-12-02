<?php
/**
 * MOD-05 · MULTICOTIZACIÓN — listado.
 * KPIs · búsqueda en tiempo real · filtros con chips · tabla con acciones
 * (ver, editar, enviar, convertir, duplicar, eliminar) · export.
 * ?partial=table re-renderiza solo #cs-cot-region.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
cs_require('ver');

[$where, $params, $chips] = cs_cot_filters($_GET);
$sortCol = (string)($_GET['s'] ?? 'creada');
$sortDir = (string)($_GET['d'] ?? 'desc');
$orderBy = cs_sort_sql([
    'numero' => 'q.quote_number', 'cliente' => 'q.client_name_cache', 'tipo' => 'q.insurance_type',
    'validez' => 'q.valid_until', 'estado' => 'q.status', 'creada' => 'q.created_at', 'enviada' => 'q.sent_at',
], $sortCol, $sortDir, 'q.created_at');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_cotizaciones q WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT q.*,
        (SELECT COUNT(*) FROM cs_cotizacion_opciones o WHERE o.cotizacion_id = q.id) AS nopt,
        (SELECT MIN(o.premium_annual) FROM cs_cotizacion_opciones o WHERE o.cotizacion_id = q.id) AS best_premium,
        a.first_name AS agf, a.last_name AS agl
        FROM cs_cotizaciones q LEFT JOIN cs_agents a ON a.id = q.agent_id
        WHERE {$where} ORDER BY {$orderBy}, q.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// KPIs (ámbito por rol)
$own = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$mes = date('Y-m');
$kActivas   = (int)$pdo->query("SELECT COUNT(*) FROM cs_cotizaciones WHERE deleted_at IS NULL AND status IN ('borrador','enviada'){$own}")->fetchColumn();
$kEnviadas  = (int)$pdo->query("SELECT COUNT(*) FROM cs_cotizaciones WHERE deleted_at IS NULL AND status = 'enviada'{$own}")->fetchColumn();
$kAceptMes  = (int)$pdo->query("SELECT COUNT(*) FROM cs_cotizaciones WHERE deleted_at IS NULL AND status = 'aceptada' AND substr(updated_at, 1, 7) = '{$mes}'{$own}")->fetchColumn();
$kAcept     = (int)$pdo->query("SELECT COUNT(*) FROM cs_cotizaciones WHERE deleted_at IS NULL AND status = 'aceptada'{$own}")->fetchColumn();
$kCerradas  = (int)$pdo->query("SELECT COUNT(*) FROM cs_cotizaciones WHERE deleted_at IS NULL AND status IN ('aceptada','rechazada','vencida'){$own}")->fetchColumn();
$kTasa      = $kCerradas > 0 ? round($kAcept / $kCerradas * 100) : 0;

$agentes = cs_agents_list();
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('cotizaciones', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('cotizaciones', $over, array_values(array_unique([...$remove, 'partial'])));

ob_start();
?>
<div id="cs-cot-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'cotizaciones_activas', 'label' => 'Cotizaciones activas', 'value' => (string)$kActivas, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'borrador', 'p' => 1], ['q','tp','ag','cli','cia','fd','fh']),
          'hx' => ['get' => $urlFn(['st' => 'borrador', 'p' => 1], ['q','tp','ag','cli','cia','fd','fh']), 'target' => '#cs-cot-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cotizaciones_enviadas_pendientes', 'label' => 'Enviadas pendientes', 'value' => (string)$kEnviadas, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'enviada', 'p' => 1], ['q','tp','ag','cli','cia','fd','fh']),
          'hx' => ['get' => $urlFn(['st' => 'enviada', 'p' => 1], ['q','tp','ag','cli','cia','fd','fh']), 'target' => '#cs-cot-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cotizaciones_aceptadas_mes', 'label' => 'Aceptadas este mes', 'value' => (string)$kAceptMes, 'tone' => 'success',
          'href' => $fallbackUrlFn(['st' => 'aceptada', 'p' => 1], ['q','tp','ag','cli','cia','fd','fh']),
          'hx' => ['get' => $urlFn(['st' => 'aceptada', 'p' => 1], ['q','tp','ag','cli','cia','fd','fh']), 'target' => '#cs-cot-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cotizaciones_tasa_conversion', 'label' => 'Tasa de conversión',
          'value' => $kTasa . ' %', 'hint' => $kAcept . ' aceptadas de ' . $kCerradas . ' cerradas', 'tone' => 'neutral',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-cot-region', cs_url('cotizaciones')); ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php
            echo cs_th('numero', 'Nº Cotización', $sortCol, $sortDir, $urlFn, '#cs-cot-region');
            echo cs_th('cliente', 'Cliente / Prospecto', $sortCol, $sortDir, $urlFn, '#cs-cot-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-cot-region');
            echo cs_th_plain('Riesgo');
            echo cs_th_plain('Opciones');
            echo cs_th('enviada', 'Enviada', $sortCol, $sortDir, $urlFn, '#cs-cot-region');
            echo cs_th('validez', 'Válida hasta', $sortCol, $sortDir, $urlFn, '#cs-cot-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-cot-region');
            echo cs_th_plain('Agente');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(10, 'No hay cotizaciones que coincidan con los filtros.', 'clipboard-x'); ?>
          <?php foreach ($rows as $q):
              $dUrl = cs_url('cotizacion_detalle', ['id' => (int)$q['id']]);
              $target = $q['client_name_cache'] ?: cs_cot_target_name($q); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2">
              <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-primary hover:text-indigo-600"><?php echo s($q['quote_number']); ?></a>
            </td>
            <td class="px-3 py-2">
              <?php echo s($target); ?>
              <?php if (!$q['client_id'] && $q['prospect_id']): ?><span class="ml-1 text-[10px] font-bold text-purple-600 uppercase">prospecto</span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_type_chip($q['insurance_type']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] max-w-[200px] truncate" title="<?php echo s((string)$q['risk_description']); ?>"><?php echo s((string)($q['insured_object'] ?: $q['risk_description'])); ?></td>
            <td class="px-3 py-2">
              <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="layers" class="w-3 h-3"></i><?php echo (int)$q['nopt']; ?>
              </span>
              <?php if ($q['best_premium'] !== null): ?><span class="text-[10.5px] text-secondary ml-1">desde <?php echo cs_money($q['best_premium']); ?></span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap text-[12px] text-secondary"><?php echo $q['sent_at'] ? cs_date_es($q['sent_at']) : '—'; ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?php echo cs_date_es($q['valid_until']); ?>
              <?php if (in_array($q['status'], ['borrador', 'enviada'], true)) echo ' ' . cs_countdown_chip($q['valid_until']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_quote_statuses(), $q['status']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s(trim(($q['agf'] ?? '') . ' ' . ($q['agl'] ?? '')) ?: '—'); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver"><i data-lucide="eye" class="w-4 h-4"></i></a>
                <?php if (cs_can('editar')): ?>
                <a href="#" hx-get="<?php echo s(cs_url('cotizacion_form', ['id' => (int)$q['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <?php if (cs_can('editar') && in_array($q['status'], ['borrador', 'enviada'], true)): ?>
                <button type="button" onclick="csCotSend(<?php echo (int)$q['id']; ?>, '<?php echo s(addslashes($q['quote_number'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Enviar al cliente"><i data-lucide="send" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('editar') && $q['status'] !== 'aceptada' && (int)$q['nopt'] > 0): ?>
                <a href="<?php echo s($dUrl . '&convertir=1'); ?>" hx-get="<?php echo s($dUrl . '&convertir=1'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-emerald-600 hover:bg-emerald-50" title="Convertir en póliza"><i data-lucide="shield-plus" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <?php if (cs_can('crear')): ?>
                <button type="button" onclick="csCotDuplicate(<?php echo (int)$q['id']; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Duplicar"><i data-lucide="copy" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('eliminar')): ?>
                <button type="button" onclick="csCotDelete(<?php echo (int)$q['id']; ?>, '<?php echo s(addslashes($q['quote_number'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-cot-region', 'cotizaciones'); ?>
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
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_cotizaciones&action=cot_export', array_intersect_key($_GET, array_flip(['q','st','tp','ag','cli','cia','fd','fh'])));
  if (cs_can('crear'))    $actions .= cs_btn(cs_url('cotizacion_form'), 'plus', 'Nueva cotización');
  echo cs_page_header('clipboard-list', 'Multicotización', 'Comparativas de compañías y propuestas · MOD-05', $actions);
  ?>

  <form id="cs-cot-filters" hx-get="<?php echo s(cs_url('cotizaciones', ['partial' => 'table'])); ?>"
        hx-target="#cs-cot-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_cotizaciones">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nº, cliente, riesgo…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_quote_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['st'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="tp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_insurance_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <input id="cs-cot-created-from" type="date" name="fd" value="<?php echo s((string)($_GET['fd'] ?? '')); ?>" title="Creada desde" data-core-datepicker-placeholder="Creada desde" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    <input id="cs-cot-created-through" type="date" name="fh" value="<?php echo s((string)($_GET['fh'] ?? '')); ?>" title="Creada hasta" data-core-datepicker-placeholder="Creada hasta" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
  </form>

  <?php echo $regionHtml; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-cotizaciones">
(function () {
  if (window.__csCotizacionesInit) return;
  window.__csCotizacionesInit = true;

  window.csCotDelete = function (id, num) {
    csConfirm('Se eliminará la cotización <strong>' + num + '</strong> con todas sus opciones.', function () {
      csPost('router.php?view=correduria_cotizaciones&action=cot_delete', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-cot-region');
      });
    }, { title: '¿Eliminar cotización?' });
  };

  window.csCotDuplicate = function (id) {
    csPost('router.php?view=correduria_cotizaciones&action=cot_duplicate', { id: id }, function (j) {
      if (j && j.ok && j.id && window.htmx) {
        htmx.ajax('GET', 'router.php?view=correduria_cotizacion_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      }
    });
  };

  window.csCotSend = function (id, num) {
    csConfirm('Se generará la propuesta comparativa y se enviará por email al cliente. La cotización <strong>' + num + '</strong> pasará a estado «Enviada».', function () {
      csPost('router.php?view=correduria_cotizaciones&action=cot_send', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-cot-region');
      });
    }, { title: 'Enviar propuesta al cliente', danger: false, okLabel: 'Enviar' });
  };
})();
</script>
