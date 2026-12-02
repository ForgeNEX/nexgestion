<?php
/**
 * MOD-18 · CAMPAÑAS — listado de campañas de marketing.
 * KPIs (enviando, programadas, enviadas mes, apertura/click medios) ·
 * filtros q/tipo/estado con chips · tabla ordenable con métricas mini ·
 * acciones: editar, resultados, duplicar, pausar/reanudar, eliminar borradores.
 * ?partial=table re-renderiza solo #cs-cam-region.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_campanas.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

if (!function_exists('cs_cam_type_chip')) {
    /** Chip tipo de campaña con icono (email/whatsapp/carta). */
    function cs_cam_type_chip(?string $t): string {
        $m = cs_campaign_types()[$t] ?? ['label' => (string)$t, 'icon' => 'megaphone', 'color' => 'slate'];
        $c = cs_color_classes($m['color'] ?? 'slate');
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium whitespace-nowrap ' . $c['badge'] . '">'
             . '<i data-lucide="' . s($m['icon']) . '" class="w-3 h-3"></i>' . s($m['label']) . '</span>';
    }
}

// ── Filtros (q, tipo, estado) ────────────────────────────────────────────────
$where = ['1=1']; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = '(name LIKE ? OR subject LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like);
    $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
}
$tp = trim((string)($_GET['tp'] ?? ''));
if (isset(cs_campaign_types()[$tp])) {
    $where[] = 'type = ?'; $params[] = $tp;
    $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_campaign_types()[$tp]['label']];
}
$st = trim((string)($_GET['st'] ?? ''));
if (isset(cs_campaign_statuses()[$st])) {
    $where[] = 'status = ?'; $params[] = $st;
    $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_campaign_statuses()[$st]['label']];
}
$whereSql = implode(' AND ', $where);

$sortCol = (string)($_GET['s'] ?? 'fecha');
$sortDir = (string)($_GET['d'] ?? 'desc');
$orderBy = cs_sort_sql([
    'nombre' => 'name', 'tipo' => 'type', 'destinatarios' => 'recipient_count',
    'fecha' => 'COALESCE(sent_at, scheduled_at, created_at)', 'estado' => 'status',
], $sortCol, $sortDir, 'COALESCE(sent_at, scheduled_at, created_at)');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_campaigns WHERE {$whereSql}", $params, $perPage);
$stq = $pdo->prepare("SELECT * FROM cs_campaigns WHERE {$whereSql} ORDER BY {$orderBy}, id DESC LIMIT {$perPage} OFFSET {$offset}");
$stq->execute($params);
$rows = $stq->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kEnviando = (int)$pdo->query("SELECT COUNT(*) FROM cs_campaigns WHERE status = 'enviando'")->fetchColumn();
$kProg     = (int)$pdo->query("SELECT COUNT(*) FROM cs_campaigns WHERE status = 'programada'")->fetchColumn();
$kMes      = (int)$pdo->query("SELECT COUNT(*) FROM cs_campaigns WHERE status = 'enviada' AND substr(sent_at, 1, 7) = '" . date('Y-m') . "'")->fetchColumn();
$kOpen     = $pdo->query("SELECT AVG(opened_count * 100.0 / recipient_count) FROM cs_campaigns WHERE status = 'enviada' AND recipient_count > 0")->fetchColumn();
$kClick    = $pdo->query("SELECT AVG(clicked_count * 100.0 / recipient_count) FROM cs_campaigns WHERE status = 'enviada' AND recipient_count > 0")->fetchColumn();

$urlFn = fn(array $over = [], array $remove = []) => cs_qs('campanas', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('campanas', $over, array_values(array_unique([...$remove, 'partial'])));

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-cam-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'campanas_enviando', 'label' => 'Enviando ahora', 'value' => (string)$kEnviando, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'enviando', 'p' => 1], ['q','tp']),
          'hx' => ['get' => $urlFn(['st' => 'enviando', 'p' => 1], ['q','tp']), 'target' => '#cs-cam-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'campanas_programadas', 'label' => 'Programadas', 'value' => (string)$kProg, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'programada', 'p' => 1], ['q','tp']),
          'hx' => ['get' => $urlFn(['st' => 'programada', 'p' => 1], ['q','tp']), 'target' => '#cs-cam-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'campanas_enviadas_mes', 'label' => 'Enviadas este mes', 'value' => (string)$kMes, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'enviada', 'p' => 1], ['q','tp']),
          'hx' => ['get' => $urlFn(['st' => 'enviada', 'p' => 1], ['q','tp']), 'target' => '#cs-cam-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'campanas_apertura_media', 'label' => 'Apertura media',
          'value' => $kOpen !== null && $kOpen !== false ? cs_pct((float)$kOpen) : '—', 'tone' => 'neutral',
      ],
      [
          'id' => 'campanas_click_medio', 'label' => 'Click medio',
          'value' => $kClick !== null && $kClick !== false ? cs_pct((float)$kClick) : '—', 'tone' => 'neutral',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-cam-region', cs_url('campanas')); ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php
            echo cs_th('nombre', 'Campaña', $sortCol, $sortDir, $urlFn, '#cs-cam-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-cam-region');
            echo cs_th_plain('Segmento');
            echo cs_th('destinatarios', 'Destinatarios', $sortCol, $sortDir, $urlFn, '#cs-cam-region');
            echo cs_th('fecha', 'Programada / Enviada', $sortCol, $sortDir, $urlFn, '#cs-cam-region');
            echo cs_th_plain('Métricas');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-cam-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(8, 'No hay campañas que coincidan con los filtros.', 'megaphone-off'); ?>
          <?php foreach ($rows as $c):
              $editable = in_array($c['status'], ['borrador', 'programada', 'pausada'], true);
              $dUrl = cs_url('campana_detalle', ['id' => (int)$c['id']]);
              $fUrl = cs_url('campana_form', ['id' => (int)$c['id']]);
              $nameUrl = $editable ? $fUrl : $dUrl;
              $filters = json_decode((string)$c['segment_filters'], true) ?: [];
              $segDesc = cs_cam_segment_desc((string)$c['segment_type'], $filters);
              $nDest = (int)$c['recipient_count'];
              $pOpen  = $nDest > 0 ? round($c['opened_count'] * 100 / $nDest) : 0;
              $pClick = $nDest > 0 ? round($c['clicked_count'] * 100 / $nDest) : 0; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2">
              <a href="<?php echo s($nameUrl); ?>" hx-get="<?php echo s($nameUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-primary hover:text-indigo-600 block max-w-[260px] truncate" title="<?php echo s($c['name']); ?>"><?php echo s($c['name']); ?></a>
              <?php if ($c['subject']): ?><p class="text-[11px] text-secondary max-w-[260px] truncate"><?php echo s($c['subject']); ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_cam_type_chip($c['type']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><span class="block max-w-[200px] truncate" title="<?php echo s($segDesc); ?>"><?php echo s($segDesc); ?></span></td>
            <td class="px-3 py-2">
              <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold border <?php echo s(ui_badge_skin_classes($nDest > 0 ? 'special' : 'neutral', 'soft')); ?>">
                <i data-lucide="users" class="w-3 h-3"></i><?php echo $nDest; ?>
              </span>
            </td>
            <td class="px-3 py-2 text-[12px]">
              <?php if ($c['sent_at']): ?>
                <p class="text-primary flex items-center gap-1"><i data-lucide="send" class="w-3 h-3 text-emerald-500"></i><?php echo cs_datetime_es($c['sent_at']); ?></p>
              <?php elseif ($c['scheduled_at']): ?>
                <p class="text-primary flex items-center gap-1"><i data-lucide="calendar-clock" class="w-3 h-3 text-blue-500"></i><?php echo cs_datetime_es($c['scheduled_at']); ?></p>
              <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php if ($c['status'] === 'enviada' && $nDest > 0): ?>
                <p class="text-[11.5px]"><span class="font-semibold text-purple-600"><?php echo $pOpen; ?>%</span> <span class="text-secondary">apertura (<?php echo (int)$c['opened_count']; ?>)</span></p>
                <p class="text-[11.5px]"><span class="font-semibold text-orange-500"><?php echo $pClick; ?>%</span> <span class="text-secondary">clics (<?php echo (int)$c['clicked_count']; ?>)</span></p>
              <?php else: ?><span class="text-secondary text-[12px]">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_campaign_statuses(), $c['status']); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if ($editable && cs_can('editar')): ?>
                <a href="<?php echo s($fUrl); ?>" hx-get="<?php echo s($fUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                <?php endif; ?>
                <a href="<?php echo s($dUrl); ?>" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Resultados"><i data-lucide="bar-chart-3" class="w-4 h-4"></i></a>
                <?php if (cs_can('crear')): ?>
                <button type="button" onclick="csCamDuplicate(<?php echo (int)$c['id']; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Duplicar"><i data-lucide="copy" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (in_array($c['status'], ['programada', 'enviando'], true) && cs_can('editar')): ?>
                <button type="button" onclick="csCamPause(<?php echo (int)$c['id']; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Pausar"><i data-lucide="pause" class="w-4 h-4"></i></button>
                <?php elseif ($c['status'] === 'pausada' && cs_can('editar')): ?>
                <button type="button" onclick="csCamPause(<?php echo (int)$c['id']; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Reanudar"><i data-lucide="play" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if ($c['status'] === 'borrador' && cs_can('eliminar')): ?>
                <button type="button" onclick="csCamDelete(<?php echo (int)$c['id']; ?>, '<?php echo s(addslashes($c['name'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar borrador"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-cam-region', 'campañas'); ?>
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
  if (cs_can('crear')) $actions .= cs_btn(cs_url('campana_form'), 'megaphone', 'Nueva Campaña');
  echo cs_page_header('megaphone', 'Campañas', 'Marketing y comunicaciones masivas · MOD-18', $actions);
  ?>

  <!-- Búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-cam-filters" hx-get="<?php echo s(cs_url('campanas', ['partial' => 'table'])); ?>"
        hx-target="#cs-cam-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_campanas">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s($q); ?>" placeholder="Buscar por nombre o asunto…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="tp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_campaign_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $tp === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_campaign_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $st === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
  </form>

  <?php echo $regionHtml; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-campanas">
(function () {
  if (window.__csCampanasInit) return;
  window.__csCampanasInit = true;

  window.csCamDuplicate = function (id) {
    csPost('router.php?view=correduria_campanas&action=cam_duplicate', { id: id }, function (j) {
      if (j && j.ok && j.id && window.htmx) {
        htmx.ajax('GET', 'router.php?view=correduria_campana_form&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      }
    });
  };

  window.csCamPause = function (id) {
    csPost('router.php?view=correduria_campanas&action=cam_pause', { id: id }, function (j) {
      if (j && j.ok) csReload('#cs-cam-region');
    });
  };

  window.csCamDelete = function (id, name) {
    csConfirm('Se eliminará definitivamente el borrador <strong>' + name + '</strong> y sus destinatarios preparados.', function () {
      csPost('router.php?view=correduria_campanas&action=cam_delete', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-cam-region');
      });
    }, { title: '¿Eliminar campaña?' });
  };
})();
</script>
