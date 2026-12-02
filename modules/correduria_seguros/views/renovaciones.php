<?php
/**
 * MOD-04 · RENOVACIONES — gestión de vencimientos de la cartera.
 * Las gestiones las CREA el job diario cs_job_renovaciones (includes/jobs.php);
 * esta vista las gestiona: contactar, negociar prima, renovar (extiende la
 * póliza +1 año) o cerrar sin renovar. KPIs clicables · tabs por estado con
 * counts · filtros (búsqueda, riesgo, tipo, agente, ventana) · export.
 * ?partial=table re-renderiza solo #cs-ren-region (la búsqueda no pierde foco).
 * Cross-links entrantes: ?id=<renovacion_id> (ficha de póliza) y
 * ?sem=urgente|proximas|plazo|renovadas|canceladas (semáforo compartido).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_renovaciones.php';

cs_require('ver');
$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$today   = date('Y-m-d');

// ── Filtros (constructor compartido + extras propios del listado) ───────────
$src     = $_GET;
$focusId = (int)($src['id'] ?? 0);
$focus   = $focusId > 0 ? cs_fetch('cs_renovaciones', $focusId) : null;
if ($focus) {
    // El deep-link desde la ficha de póliza puede apuntar a una gestión cerrada:
    // forzamos la pestaña del semáforo que la contiene para que sea visible.
    $src['sem'] = in_array($focus['status'], cs_ren_alive_states(), true) ? 'todas'
                : ($focus['status'] === 'renovado' ? 'renovadas' : 'canceladas');
    unset($src['st']);
}

[$where, $params, $chips] = cs_ren_filters($src);

$rl = (string)($src['rl'] ?? '');
if (isset(cs_risk_levels()[$rl])) {
    $where .= ' AND r.risk_level = ?'; $params[] = $rl;
    $chips[] = ['k' => 'rl', 'label' => 'Riesgo: ' . cs_risk_levels()[$rl]['label']];
}
$win = (int)($src['win'] ?? 0);
if (in_array($win, [7, 30, 60], true)) {
    $where .= " AND date(r.expiry_date) <= date('{$today}', '+{$win} days')";
    $chips[] = ['k' => 'win', 'label' => 'Vence en ≤ ' . $win . ' días'];
}
$semKey = (string)($src['sem'] ?? 'todas');
if (in_array($semKey, ['urgente', 'proximas', 'plazo'], true)) {
    $chips[] = ['k' => 'sem', 'label' => cs_ren_semaforo()[$semKey]['label']];
}
if ($focus) {
    $where .= ' AND r.id = ' . $focusId;
    $chips[] = ['k' => 'id', 'label' => 'Gestión #' . $focusId . ' (' . $focus['policy_number_cache'] . ')'];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
$sortCol = (string)($_GET['s'] ?? 'venc');
$sortDir = (string)($_GET['d'] ?? 'asc');
$orderBy = cs_sort_sql([
    'cliente' => 'r.client_name_cache', 'poliza' => 'r.policy_number_cache',
    'tipo' => 'r.insurance_type_cache', 'venc' => 'r.expiry_date',
    'riesgo' => "CASE r.risk_level WHEN 'alto' THEN 0 WHEN 'medio' THEN 1 ELSE 2 END",
    'prima' => 'COALESCE(r.new_premium, r.previous_premium)',
    'estado' => 'r.status', 'contacto' => 'last_contact',
], $sortCol, $sortDir, 'r.expiry_date');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_renovaciones r WHERE {$where}", $params, $perPage);

$st = $pdo->prepare("SELECT r.*, a.first_name AS ag_first, a.last_name AS ag_last,
        (SELECT MAX(cm.completed_at) FROM cs_communications cm
          WHERE cm.policy_id = r.policy_id AND cm.status = 'completada') AS last_contact
        FROM cs_renovaciones r LEFT JOIN cs_agents a ON a.id = r.agent_id
        WHERE {$where} ORDER BY {$orderBy}, r.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs (ámbito por rol) ────────────────────────────────────────────────────
$own   = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
$alive = "'" . implode("','", cs_ren_alive_states()) . "'";
$mes   = date('Y-m');
$kVivas  = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ({$alive}){$own}")->fetchColumn();
$kUrg    = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ({$alive}) AND date(expiry_date) < date('{$today}', '+7 days'){$own}")->fetchColumn();
$kProx   = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ({$alive}) AND date(expiry_date) >= date('{$today}', '+7 days') AND date(expiry_date) <= date('{$today}', '+30 days'){$own}")->fetchColumn();
$kNeg    = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status = 'en_negociacion'{$own}")->fetchColumn();
$kRenMes = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status = 'renovado' AND substr(COALESCE(renewed_at, updated_at), 1, 7) = '{$mes}'{$own}")->fetchColumn();
$rate    = cs_ren_rate($pdo, cs_role() === 'agente' ? cs_agent_id() : null, date('Y') . '-01-01', date('Y') . '-12-31');

// Counts de las pestañas por estado
$tc = $pdo->query("SELECT
        SUM(CASE WHEN status IN ({$alive}) THEN 1 ELSE 0 END) AS vivas,
        SUM(CASE WHEN status = 'pendiente' THEN 1 ELSE 0 END) AS pendientes,
        SUM(CASE WHEN status = 'contactado' THEN 1 ELSE 0 END) AS contactadas,
        SUM(CASE WHEN status = 'en_negociacion' THEN 1 ELSE 0 END) AS negociacion,
        SUM(CASE WHEN status = 'renovado' THEN 1 ELSE 0 END) AS renovadas,
        SUM(CASE WHEN status IN ('cancelado','no_renovado') THEN 1 ELSE 0 END) AS canceladas
        FROM cs_renovaciones WHERE 1=1{$own}")->fetch();

$agentes = cs_agents_list();
$urlFn = fn(array $over = [], array $remove = []) => cs_qs('renovaciones', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('renovaciones', $over, array_values(array_unique([...$remove, 'partial'])));

$stFilter  = (string)($src['st'] ?? '');
$activeTab = in_array($stFilter, cs_ren_alive_states(), true) ? $stFilter
           : ($semKey === 'renovadas' ? 'renovadas' : ($semKey === 'canceladas' ? 'canceladas' : 'todas'));

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-ren-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'renovaciones_pendientes', 'label' => 'Pendientes totales', 'value' => (string)$kVivas, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['p' => 1], ['st', 'sem', 'id', 'q', 'rl', 'tp', 'ag', 'win']),
          'hx' => ['get' => $urlFn(['p' => 1], ['st', 'sem', 'id', 'q', 'rl', 'tp', 'ag', 'win']), 'target' => '#cs-ren-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'renovaciones_urgentes', 'label' => 'Vencen en <7 días', 'value' => (string)$kUrg, 'tone' => 'danger',
          'href' => $fallbackUrlFn(['sem' => 'urgente', 'p' => 1], ['st', 'id', 'win']),
          'hx' => ['get' => $urlFn(['sem' => 'urgente', 'p' => 1], ['st', 'id', 'win']), 'target' => '#cs-ren-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'renovaciones_proximas', 'label' => 'Vencen en 8-30 días', 'value' => (string)$kProx, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['sem' => 'proximas', 'p' => 1], ['st', 'id', 'win']),
          'hx' => ['get' => $urlFn(['sem' => 'proximas', 'p' => 1], ['st', 'id', 'win']), 'target' => '#cs-ren-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'renovaciones_negociacion', 'label' => 'En negociación', 'value' => (string)$kNeg, 'tone' => 'info',
          'href' => $fallbackUrlFn(['st' => 'en_negociacion', 'p' => 1], ['sem', 'id']),
          'hx' => ['get' => $urlFn(['st' => 'en_negociacion', 'p' => 1], ['sem', 'id']), 'target' => '#cs-ren-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'renovaciones_mes', 'label' => 'Renovadas este mes', 'value' => (string)$kRenMes, 'tone' => 'success',
          'href' => $fallbackUrlFn(['sem' => 'renovadas', 'p' => 1], ['st', 'id', 'win']),
          'hx' => ['get' => $urlFn(['sem' => 'renovadas', 'p' => 1], ['st', 'id', 'win']), 'target' => '#cs-ren-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'renovaciones_ratio', 'label' => 'Ratio renovación ' . date('Y'),
          'value' => $rate !== null ? cs_pct($rate) : '—', 'tone' => 'neutral',
          'hint' => 'renovadas / gestiones cerradas del año',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_tabs([
      'todas'          => ['label' => 'Todas',          'count' => (int)$tc['vivas'],       'url' => $urlFn(['p' => 1], ['st', 'sem', 'id'])],
      'pendiente'      => ['label' => 'Pendientes',     'count' => (int)$tc['pendientes'],  'url' => $urlFn(['st' => 'pendiente', 'p' => 1], ['sem', 'id'])],
      'contactado'     => ['label' => 'Contactadas',    'count' => (int)$tc['contactadas'], 'url' => $urlFn(['st' => 'contactado', 'p' => 1], ['sem', 'id'])],
      'en_negociacion' => ['label' => 'En negociación', 'count' => (int)$tc['negociacion'], 'url' => $urlFn(['st' => 'en_negociacion', 'p' => 1], ['sem', 'id'])],
      'renovadas'      => ['label' => 'Renovadas',      'count' => (int)$tc['renovadas'],   'url' => $urlFn(['sem' => 'renovadas', 'p' => 1], ['st', 'id'])],
      'canceladas'     => ['label' => 'Cerradas sin renovar', 'count' => (int)$tc['canceladas'], 'url' => $urlFn(['sem' => 'canceladas', 'p' => 1], ['st', 'id'])],
  ], $activeTab, '#cs-ren-region', 'outerHTML'); ?>

  <?php echo cs_chips($chips, $urlFn, '#cs-ren-region', cs_url('renovaciones')); ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php
            echo cs_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('poliza', 'Póliza', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('venc', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('riesgo', 'Riesgo', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('prima', 'Prima ant. → nueva', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th('contacto', 'Últ. contacto', $sortCol, $sortDir, $urlFn, '#cs-ren-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(9, 'No hay gestiones de renovación que coincidan con los filtros. El job diario abre las nuevas automáticamente.', 'refresh-ccw'); ?>
          <?php foreach ($rows as $r):
              $name   = (string)($r['client_name_cache'] ?: '—');
              $num    = (string)($r['policy_number_cache'] ?: '—');
              $isLive = in_array($r['status'], cs_ren_alive_states(), true);
              $cUrl   = $r['client_id'] ? cs_url('cliente_detalle', ['id' => (int)$r['client_id']]) : '';
              $pUrl   = cs_url('poliza_detalle', ['id' => (int)$r['policy_id']]);
              $jsName = s(addslashes($name)); $jsNum = s(addslashes($num)); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors <?php echo $focusId === (int)$r['id'] ? 'bg-indigo-50/60' : ''; ?>">
            <td class="px-3 py-2">
              <?php if ($cUrl !== ''): ?>
              <a href="<?php echo s($cUrl); ?>" hx-get="<?php echo s($cUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 font-semibold text-primary hover:text-indigo-600">
                <?php echo cs_avatar($name); ?><?php echo s($name); ?>
              </a>
              <?php else: ?>
              <span class="flex items-center gap-2 font-semibold text-primary"><?php echo cs_avatar($name); ?><?php echo s($name); ?></span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <a href="<?php echo s($pUrl); ?>" hx-get="<?php echo s($pUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-mono text-[12px] font-semibold text-indigo-600 hover:underline"><?php echo s($num); ?></a>
              <p class="text-[11px] text-secondary"><?php echo s((string)($r['company_name_cache'] ?? '')); ?></p>
            </td>
            <td class="px-3 py-2"><?php echo cs_type_chip($r['insurance_type_cache']); ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php echo cs_countdown_chip($r['expiry_date']); ?>
              <p class="text-[10.5px] text-secondary mt-0.5"><?php echo cs_date_es($r['expiry_date']); ?></p>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_risk_levels(), $r['risk_level']); ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <span class="<?php echo $r['new_premium'] !== null ? 'text-secondary line-through text-[12px]' : 'font-medium'; ?>"><?php echo cs_money($r['previous_premium']); ?></span>
              <?php if ($r['new_premium'] !== null): ?>
                <span class="text-slate-400 text-[11px]">→</span>
                <span class="font-semibold text-indigo-600"><?php echo cs_money($r['new_premium']); ?></span>
              <?php endif; ?>
              <?php if ($isLive && cs_can('gestionar')): ?>
              <button type="button" onclick="csRenNeg(<?php echo (int)$r['id']; ?>, '<?php echo $jsNum; ?>', '<?php echo s((string)($r['previous_premium'] ?? '')); ?>', '<?php echo s((string)($r['new_premium'] ?? '')); ?>')"
                      class="p-1 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50 align-middle" title="Editar prima nueva"><i data-lucide="pencil" class="w-3 h-3"></i></button>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php echo cs_badge(cs_renewal_statuses(), $r['status']); ?>
              <?php if ($r['status'] === 'renovado' && $r['renewed_at']): ?><p class="text-[10.5px] text-secondary mt-0.5"><?php echo cs_date_es($r['renewed_at']); ?></p><?php endif; ?>
              <?php if (in_array($r['status'], ['cancelado', 'no_renovado'], true) && $r['cancelled_at']): ?><p class="text-[10.5px] text-secondary mt-0.5"><?php echo cs_date_es($r['cancelled_at']); ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-[12px] text-secondary whitespace-nowrap" title="<?php echo s(cs_datetime_es($r['last_contact'])); ?>">
              <?php echo s(cs_ago($r['last_contact'])); ?>
              <p class="text-[10.5px] text-slate-400"><?php echo s(trim(($r['ag_first'] ?? '') . ' ' . ($r['ag_last'] ?? '')) ?: '—'); ?></p>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if ($isLive && cs_can('gestionar')): ?>
                <button type="button" onclick="csRenContact(<?php echo (int)$r['id']; ?>, '<?php echo $jsName; ?>', '<?php echo $jsNum; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Registrar contacto"><i data-lucide="phone" class="w-4 h-4"></i></button>
                <button type="button" onclick="csRenNeg(<?php echo (int)$r['id']; ?>, '<?php echo $jsNum; ?>', '<?php echo s((string)($r['previous_premium'] ?? '')); ?>', '<?php echo s((string)($r['new_premium'] ?? '')); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Pasar a negociación / prima nueva"><i data-lucide="euro" class="w-4 h-4"></i></button>
                <button type="button" onclick="csRenRenew(<?php echo (int)$r['id']; ?>, '<?php echo $jsNum; ?>', '<?php echo $r['new_premium'] !== null ? s(addslashes(cs_money($r['new_premium']))) : ''; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Renovar (extiende la póliza +1 año)"><i data-lucide="check-circle-2" class="w-4 h-4"></i></button>
                <button type="button" onclick="csRenCancel(<?php echo (int)$r['id']; ?>, '<?php echo $jsName; ?>', '<?php echo $jsNum; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="No renovar / cancelar"><i data-lucide="x-circle" class="w-4 h-4"></i></button>
                <?php else: ?>
                <a href="<?php echo s($pUrl); ?>" hx-get="<?php echo s($pUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver póliza"><i data-lucide="eye" class="w-4 h-4"></i></a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-ren-region', 'renovaciones'); ?>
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
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_renovaciones&action=ren_export',
      array_intersect_key($_GET, array_flip(['q', 'st', 'sem', 'ag', 'cia', 'tp', 'rl', 'win', 'fd', 'fh'])));
  echo cs_page_header('refresh-ccw', 'Renovaciones', 'Vencimientos de cartera · las gestiones se abren automáticamente cada día · MOD-04', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-ren-filters" hx-get="<?php echo s(cs_url('renovaciones', ['partial' => 'table'])); ?>"
        hx-target="#cs-ren-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_renovaciones">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por cliente o nº de póliza…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="rl" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Riesgo: todos</option>
      <?php foreach (cs_risk_levels() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['rl'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="tp" data-core-select data-core-select-engine="pines" data-core-select-search="true" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_insurance_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ag" data-core-select data-core-select-engine="pines" data-core-select-search="true" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <select name="win" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Ventana: todas</option>
      <?php foreach ([7, 30, 60] as $w): ?><option value="<?php echo $w; ?>" <?php echo (int)($_GET['win'] ?? 0) === $w ? 'selected' : ''; ?>>Vence en ≤ <?php echo $w; ?> días</option><?php endforeach; ?>
    </select>
    <?php foreach (['st', 'sem', 'id', 'fd', 'fh'] as $hk): if (($_GET[$hk] ?? '') !== ''): ?>
    <input type="hidden" name="<?php echo s($hk); ?>" value="<?php echo s((string)$_GET[$hk]); ?>">
    <?php endif; endforeach; ?>
  </form>

  <?php echo $regionHtml; ?>

  <!-- ── Modal: registrar contacto ─────────────────────────────────────────── -->
  <div id="cs-ren-contact-modal" class="cs-ren-overlay hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5 my-8">
      <div class="flex items-center justify-between mb-1">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="phone" class="w-4 h-4 text-blue-500"></i>Registrar contacto</p>
        <button type="button" data-cs-ren-close class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-4">Renovación de <strong id="cs-ren-contact-who">—</strong>. Queda registrado en Comunicaciones; si estaba pendiente pasa a «Contactado».</p>
      <form id="cs-ren-contact-form" class="space-y-3">
        <input type="hidden" name="id" value="0">
        <div>
          <?php echo cs_label('Canal', true); ?>
          <select name="channel" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_channels() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'llamada' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?php echo cs_label('Nota del contacto'); ?>
          <textarea name="note" rows="3" placeholder="Resultado de la llamada, respuesta del cliente…"
                    class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        <div>
          <?php echo cs_label('Próxima acción (opcional)'); ?>
          <input type="date" name="next_date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <p class="text-[10.5px] text-slate-400 mt-1">Se creará una tarea de seguimiento para el agente en esa fecha.</p>
        </div>
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" data-cs-ren-close class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="phone-outgoing" class="w-3.5 h-3.5"></i>Registrar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ── Modal: negociación / prima nueva ──────────────────────────────────── -->
  <div id="cs-ren-neg-modal" class="cs-ren-overlay hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5 my-8">
      <div class="flex items-center justify-between mb-1">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="euro" class="w-4 h-4 text-purple-500"></i>Negociación de renovación</p>
        <button type="button" data-cs-ren-close class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-4">Póliza <strong id="cs-ren-neg-who">—</strong> · prima anterior <strong id="cs-ren-neg-prev">—</strong>. La gestión pasa a «En negociación».</p>
      <form id="cs-ren-neg-form" class="space-y-3">
        <input type="hidden" name="id" value="0">
        <input type="hidden" name="status" value="en_negociacion">
        <div>
          <?php echo cs_label('Prima nueva ofertada (€)'); ?>
          <input type="text" name="new_premium" inputmode="decimal" placeholder="p. ej. 425,50"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" data-cs-ren-close class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="handshake" class="w-3.5 h-3.5"></i>Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ── Modal: no renovar / cancelar ──────────────────────────────────────── -->
  <div id="cs-ren-cancel-modal" class="cs-ren-overlay hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5 my-8">
      <div class="flex items-center justify-between mb-1">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="x-circle" class="w-4 h-4 text-red-500"></i>Cerrar sin renovar</p>
        <button type="button" data-cs-ren-close class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-4">Renovación de <strong id="cs-ren-cancel-who">—</strong>.</p>
      <form id="cs-ren-cancel-form" class="space-y-3">
        <input type="hidden" name="id" value="0">
        <div class="grid grid-cols-2 gap-2">
          <?php
          $coreFormChoice = [
              'id' => 'cs-ren-outcome-no-renovado',
              'type' => 'radio',
              'name' => 'outcome',
              'value' => 'no_renovado',
              'label' => 'No renovado',
              'checked' => true,
              'variant' => 'compact',
          ];
          include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
          $coreFormChoice = [
              'id' => 'cs-ren-outcome-cancelado',
              'type' => 'radio',
              'name' => 'outcome',
              'value' => 'cancelado',
              'label' => 'Cancelado',
              'variant' => 'compact',
          ];
          include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
          ?>
        </div>
        <div>
          <?php echo cs_label('Motivo', true); ?>
          <select name="reason" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">Selecciona un motivo…</option>
            <?php foreach (cs_cancel_reasons() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?php echo cs_label('Notas del resultado'); ?>
          <textarea name="notes" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        <?php
        $coreFormChoice = [
            'type' => 'checkbox',
            'name' => 'cancel_policy',
            'value' => '1',
            'label' => 'Cancelar también la póliza',
            'description' => 'Pasará a estado «Cancelada» con el motivo indicado.',
            'variant' => 'compact',
        ];
        include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
        ?>
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" data-cs-ren-close class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>"><i data-lucide="x-circle" class="w-3.5 h-3.5"></i>Cerrar gestión</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-renovaciones">
(function () {
  if (window.__csRenovacionesInit) return;
  window.__csRenovacionesInit = true;

  var ACTION = function (a) { return 'router.php?view=correduria_renovaciones&action=' + a; };
  function open(sel)  { var m = document.querySelector(sel); if (m) m.classList.remove('hidden'); }
  function closeAll() { document.querySelectorAll('.cs-ren-overlay').forEach(function (m) { m.classList.add('hidden'); }); }
  function setField(formSel, name, value) {
    var f = document.querySelector(formSel); if (!f) return;
    var el = f.querySelector('[name="' + name + '"]'); if (el) el.value = value;
  }

  window.csRenContact = function (id, name, num) {
    var f = document.getElementById('cs-ren-contact-form'); if (f) f.reset();
    setField('#cs-ren-contact-form', 'id', id);
    var who = document.getElementById('cs-ren-contact-who'); if (who) who.textContent = name + ' · ' + num;
    open('#cs-ren-contact-modal');
  };

  window.csRenNeg = function (id, num, prev, curNew) {
    var f = document.getElementById('cs-ren-neg-form'); if (f) f.reset();
    setField('#cs-ren-neg-form', 'id', id);
    setField('#cs-ren-neg-form', 'new_premium', curNew || '');
    var who = document.getElementById('cs-ren-neg-who'); if (who) who.textContent = num;
    var pv = document.getElementById('cs-ren-neg-prev');
    if (pv) pv.textContent = prev ? (parseFloat(prev).toLocaleString('es-ES', { minimumFractionDigits: 2 }) + ' €') : '—';
    open('#cs-ren-neg-modal');
  };

  window.csRenRenew = function (id, num, newPremiumTxt) {
    csConfirm('Se renovará la póliza <strong>' + num + '</strong>: vencimiento +1 año' +
      (newPremiumTxt ? ', prima nueva <strong>' + newPremiumTxt + '</strong>' : '') +
      ' y recálculo de comisión.', function () {
      csPost(ACTION('ren_renew'), { id: id }, function (j) { if (j && j.ok) csReload('#cs-ren-region'); });
    }, { title: '¿Renovar póliza?', danger: false, okLabel: 'Sí, renovar' });
  };

  window.csRenCancel = function (id, name, num) {
    var f = document.getElementById('cs-ren-cancel-form'); if (f) f.reset();
    setField('#cs-ren-cancel-form', 'id', id);
    var who = document.getElementById('cs-ren-cancel-who'); if (who) who.textContent = name + ' · ' + num;
    open('#cs-ren-cancel-modal');
  };

  // Cierre de modales + submits (delegación: sobreviven a swaps de HTMX)
  document.addEventListener('click', function (e) {
    if (e.target.classList && e.target.classList.contains('cs-ren-overlay')) { closeAll(); return; }
    if (e.target.closest && e.target.closest('[data-cs-ren-close]')) closeAll();
  });
  document.addEventListener('submit', function (e) {
    var map = {
      'cs-ren-contact-form': 'ren_contact',
      'cs-ren-neg-form':     'ren_status',
      'cs-ren-cancel-form':  'ren_cancel'
    };
    var act = map[e.target.id];
    if (!act) return;
    e.preventDefault();
    csPost(ACTION(act), new FormData(e.target), function (j) {
      if (j && j.ok) { closeAll(); csReload('#cs-ren-region'); }
    });
  });

  // Mantener el estado de pestaña (st/sem/id…) en el form de filtros tras cada
  // swap de la región: se sincronizan los hidden desde el data-url actual.
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg = document.getElementById('cs-ren-region');
    var form = document.getElementById('cs-ren-filters');
    if (!reg || !form) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['st', 'sem', 'id', 'fd', 'fh'].forEach(function (k) {
      var inp = form.querySelector('input[type=hidden][name="' + k + '"]');
      if (qs.get(k)) {
        if (!inp) { inp = document.createElement('input'); inp.type = 'hidden'; inp.name = k; form.appendChild(inp); }
        inp.value = qs.get(k);
      } else if (inp) {
        inp.remove();
      }
    });
  });
})();
</script>
