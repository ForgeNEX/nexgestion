<?php
/**
 * MOD-15 · INFORMES — 10 informes de negocio con KPIs, gráficos Apache ECharts y
 * tabla, todo servido por cs_report_build() (compartido con rep_export).
 * Rail izquierdo con el catálogo de informes + selector de periodo; el informe
 * activo se re-renderiza vía HTMX sobre #main-content conservando el periodo.
 * Export PDF/CSV/Excel y programación de envío recurrente (simulada).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_informes.php';

$reports = cs_reports();
$repKey  = (string)($_GET['rep'] ?? 'produccion_agente');
if (!isset($reports[$repKey])) $repKey = 'produccion_agente';
$rep = $reports[$repKey];

$periodo = (string)($_GET['periodo'] ?? 'year');
[$from, $to, $periodLabel] = cs_report_period($_GET);
$by = (string)($_GET['by'] ?? 'agente'); // solo tasa_renovacion

$result = cs_report_build($pdo, $repKey, $from, $to, $_GET);
$kpis   = $result['kpis']   ?? [];
$coreKpis = array_map(static fn(array $kpi): array => [
    'id' => (string)($kpi['id'] ?? ''),
    'label' => (string)($kpi['label'] ?? ''),
    'value' => (string)($kpi['value'] ?? ''),
    'tone' => (string)($kpi['tone'] ?? 'neutral'),
    'surface' => true,
], $kpis);
$kpiCount = count($coreKpis);
$kpiColumns = $kpiCount <= 4 ? 'lg:grid-cols-' . $kpiCount : 'lg:grid-cols-' . min(6, $kpiCount);
$charts = $result['charts'] ?? [];
$header = $result['header'] ?? [];
$dataRows = $result['rows'] ?? [];

// URL base del informe activo conservando periodo/by
$repUrl = fn(string $key) => cs_url('informes', array_filter([
    'rep' => $key, 'periodo' => $periodo,
    'from' => $periodo === 'custom' ? (string)($_GET['from'] ?? '') : null,
    'to'   => $periodo === 'custom' ? (string)($_GET['to'] ?? '') : null,
], fn($v) => $v !== null && $v !== ''));

$periods = ['this_month' => 'Este mes', 'last_month' => 'Mes pasado', 'quarter' => 'Trimestre', 'year' => 'Año', 'custom' => 'Personalizado'];
?>
<?php echo cs_saved_toast('scheduled', 'Envío programado correctamente.'); ?>
<div data-module-root="correduria_seguros">
  <?php
  // Barra de acciones: exportar (form propio) + programar
  $expHidden = '';
  foreach (['rep' => $repKey, 'periodo' => $periodo, 'from' => (string)($_GET['from'] ?? ''), 'to' => (string)($_GET['to'] ?? ''), 'by' => $by] as $k => $v) {
      $expHidden .= '<input type="hidden" name="' . s($k) . '" value="' . s((string)$v) . '">';
  }
  $expId = 'repexp';
  $actions = '';
  if (cs_can('exportar')) {
      $actions .= '<div x-data="{open:false}" class="relative">
        <button type="button" @click="open=!open" @click.outside="open=false" class="' . s(ui_button_classes('secondary', 'sm')) . '">
          <i data-lucide="download" class="w-3.5 h-3.5"></i> Exportar <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
        <div x-show="open" x-cloak x-transition class="absolute right-0 mt-1 w-52 bg-white rounded-xl border border-slate-200 shadow-xl z-50 p-3">
          <form method="POST" action="router.php?view=correduria_informes&action=rep_export" target="_blank">' . $expHidden . '
            <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Formato del informe</p>
            <div class="grid grid-cols-3 gap-1.5">
              <button name="format" value="csv" class="' . s(ui_button_classes('secondary', 'sm')) . '">CSV</button>
              <button name="format" value="xls" class="' . s(ui_button_classes('secondary', 'sm')) . '">Excel</button>
              <button name="format" value="pdf" class="' . s(ui_button_classes('primary', 'sm')) . '">PDF</button>
            </div>
          </form>
        </div></div>';
      $actions .= '<button type="button" onclick="csRepSchedule()" class="' . s(ui_button_classes('secondary', 'sm')) . '">
                     <i data-lucide="calendar-clock" class="w-3.5 h-3.5"></i> Programar envío</button>';
  }
  echo cs_page_header('bar-chart-3', 'Informes', 'Analítica de negocio de la correduría · MOD-15', $actions);
  ?>

  <!-- Selector de periodo -->
  <form id="cs-rep-period" hx-get="<?php echo s(cs_url('informes')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_informes">
    <input type="hidden" name="rep" value="<?php echo s($repKey); ?>">
    <?php if ($repKey === 'tasa_renovacion'): ?><input type="hidden" name="by" value="<?php echo s($by); ?>"><?php endif; ?>
    <span class="text-[11.5px] font-semibold text-slate-600">Periodo</span>
    <div class="inline-flex rounded-lg border border-slate-300 overflow-hidden bg-surface">
      <?php foreach ($periods as $pk => $pl): $on = $periodo === $pk; ?>
      <button name="periodo" value="<?php echo s($pk); ?>" <?php echo ui_selected_attribute($on, 'pressed'); ?>
              class="<?= htmlspecialchars(ui_button_classes($on ? 'primary' : 'secondary', 'sm'), ENT_QUOTES) ?> border-r border-slate-200 last:border-r-0"><?php echo s($pl); ?></button>
      <?php endforeach; ?>
    </div>
    <div class="flex items-center gap-1.5 <?php echo $periodo === 'custom' ? '' : 'hidden'; ?>">
      <input type="date" name="from" value="<?php echo s((string)($_GET['from'] ?? date('Y-01-01'))); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
      <span class="text-slate-400 text-[12px]">→</span>
      <input type="date" name="to" value="<?php echo s((string)($_GET['to'] ?? date('Y-m-d'))); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
      <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar</button>
    </div>
    <span class="ml-auto text-[11.5px] text-secondary inline-flex items-center gap-1"><i data-lucide="calendar" class="w-3.5 h-3.5"></i><?php echo s($periodLabel); ?></span>
  </form>

  <div class="grid grid-cols-1 lg:grid-cols-[240px_1fr] gap-4 items-start">
    <!-- Rail de informes -->
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <p class="px-3.5 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-secondary border-b border-slate-100 bg-slate-50/60">Catálogo de informes</p>
      <nav class="p-1.5">
        <?php foreach ($reports as $rk => $rm): $on = $rk === $repKey; ?>
        <a href="<?php echo s($repUrl($rk)); ?>" hx-get="<?php echo s($repUrl($rk)); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="flex items-start gap-2 px-2.5 py-2 rounded-lg mb-0.5 transition-colors <?php echo $on ? 'bg-indigo-50 border border-indigo-200' : 'hover:bg-slate-50 border border-transparent'; ?>">
          <i data-lucide="<?php echo s($rm['icon']); ?>" class="w-4 h-4 mt-0.5 shrink-0 <?php echo $on ? 'text-indigo-600' : 'text-slate-400'; ?>"></i>
          <span>
            <span class="block text-[12.5px] font-semibold leading-tight <?php echo $on ? 'text-indigo-700' : 'text-primary'; ?>"><?php echo s($rm['title']); ?></span>
            <span class="block text-[10.5px] text-secondary leading-snug mt-0.5"><?php echo s($rm['desc']); ?></span>
          </span>
        </a>
        <?php endforeach; ?>
      </nav>
    </div>

    <!-- Informe activo -->
    <div>
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h2 class="text-[15px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="<?php echo s($rep['icon']); ?>" class="w-4.5 h-4.5 text-indigo-600" style="width:18px;height:18px"></i><?php echo s($rep['title']); ?></h2>
        <?php if ($repKey === 'tasa_renovacion'): ?>
        <div class="inline-flex rounded-lg border border-slate-300 overflow-hidden bg-surface text-[12px]">
          <?php foreach (['agente' => 'Por agente', 'tipo' => 'Por ramo'] as $bk => $bl): $on = $by === $bk; ?>
          <a href="<?php echo s(cs_qs('informes', ['by' => $bk])); ?>" hx-get="<?php echo s(cs_qs('informes', ['by' => $bk])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="px-2.5 py-1.5 font-medium border-r border-slate-200 last:border-r-0 <?php echo $on ? 'bg-slate-900 text-white' : 'text-secondary hover:bg-slate-50'; ?>"><?php echo s($bl); ?></a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($kpis): ?>
      <div class="grid grid-cols-2 md:grid-cols-3 <?php echo s($kpiColumns); ?> gap-3 mb-4">
        <?php foreach ($coreKpis as $coreKpiCard): ?>
          <?php include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
        <?php endforeach; unset($coreKpiCard); ?>
      </div>
      <?php endif; ?>

      <?php foreach ($charts as $ch): if (empty($ch['config'])) continue;
          $h = (int)($ch['config']['chart']['height'] ?? 260); ?>
      <div class="bg-surface rounded-xl border border-slate-200 p-4 mb-4">
        <p class="text-[12.5px] font-semibold text-primary mb-2"><?php echo s($ch['title'] ?? ''); ?></p>
        <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($ch['config'], JSON_UNESCAPED_UNICODE)); ?>" style="min-height:<?php echo $h; ?>px"></div>
      </div>
      <?php endforeach; ?>

      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-[13px]">
            <thead class="bg-slate-50 border-b border-slate-200"><tr>
              <?php foreach ($header as $i => $hh) echo cs_th_plain($hh, $i === 0 ? 'left' : 'left'); ?>
            </tr></thead>
            <tbody>
              <?php if (!$dataRows) echo cs_empty(max(1, count($header)), 'No hay datos para este informe en el periodo seleccionado.', 'bar-chart-3'); ?>
              <?php foreach ($dataRows as $r): ?>
              <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
                <?php foreach (array_values($r) as $i => $cell): ?>
                <td class="px-3 py-2 <?php echo $i === 0 ? 'font-semibold text-primary' : 'text-secondary'; ?>"><?php echo s((string)$cell); ?></td>
                <?php endforeach; ?>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($dataRows): ?>
        <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50/60 text-[11.5px] text-secondary">
          <?php echo count($dataRows); ?> fila(s) · Periodo: <?php echo s($periodLabel); ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-informes">
(function () {
  if (window.__csInformesInit) return;
  window.__csInformesInit = true;

  window.csRepSchedule = function () {
    var wrap = document.createElement('div');
    wrap.id = 'cs-rep-sched-overlay';
    wrap.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    wrap.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<p class="text-[14px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-600"></i>Programar envío del informe</p>' +
      '<p class="text-[12px] text-slate-500 mb-3">Se enviará por email de forma recurrente (simulado en la preview).</p>' +
      '<label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Frecuencia</label>' +
      '<select id="cs-sched-freq" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?> mb-3">' +
      '<option value="semanal">Semanal (lunes)</option><option value="mensual" selected>Mensual (día 1)</option><option value="trimestral">Trimestral</option></select>' +
      '<label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Destinatarios</label>' +
      '<input id="cs-sched-email" type="text" placeholder="direccion@correduria.es" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> mb-1">' +
      '<label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> mt-2">Formato</label>' +
      '<select id="cs-sched-format" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?> mb-4">' +
      '<option value="pdf">PDF</option><option value="xls">Excel</option><option value="csv">CSV</option></select>' +
      '<div class="flex justify-end gap-2"><button type="button" data-cancel class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>' +
      '<button type="button" data-ok class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Programar</button></div></div>';
    document.body.appendChild(wrap);
    if (window.CoreSelect) window.CoreSelect.mount(wrap);
    if (window.lucide) window.lucide.createIcons();
    wrap.querySelector('[data-cancel]').onclick = function () { wrap.remove(); };
    wrap.addEventListener('click', function (e) { if (e.target === wrap) wrap.remove(); });
    wrap.querySelector('[data-ok]').onclick = function () {
      var params = new URLSearchParams(window.location.search);
      csPost('router.php?view=correduria_informes&action=rep_schedule', {
        rep: params.get('rep') || 'produccion_agente',
        periodo: params.get('periodo') || 'year',
        frequency: document.getElementById('cs-sched-freq').value,
        recipients: document.getElementById('cs-sched-email').value,
        format: document.getElementById('cs-sched-format').value
      }, function (j) { if (j && j.ok) wrap.remove(); });
    };
  };
})();
</script>
