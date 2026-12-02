<?php
/**
 * MOD-07 · COMISIONES — liquidaciones por agente y estructuras por compañía.
 * Tab «Liquidaciones»: selector de periodo mes/año, KPIs del periodo, cards por
 * agente (marcar pagada, edición inline, liquidación PDF, pago en bloque),
 * recálculo del periodo y export CSV/XLS/PDF.
 * Tab «Estructuras» (solo configurar): CRUD de cs_commission_structures con
 * % / importe fijo / tramos escalonados (tiers JSON).
 * ?partial=table re-renderiza solo #cs-com-region (los filtros no pierden foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_comisiones.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$tab = (string)($_GET['tab'] ?? 'liquidaciones');
if (!in_array($tab, ['liquidaciones', 'estructuras'], true)) $tab = 'liquidaciones';
if ($tab === 'estructuras' && !cs_can('configurar')) $tab = 'liquidaciones';

$agentes   = cs_agents_list(false);
$companies = cs_companies_list(false);

// ── Tab Liquidaciones · datos + región partial ───────────────────────────────
$regionHtml = '';
$pm = date('Y-m');
if ($tab === 'liquidaciones' || $partial) {
    // Periodo: por defecto el mes actual; input month vaciado = todos los periodos
    $pm = isset($_GET['pm']) ? trim((string)$_GET['pm']) : date('Y-m');
    $pmValid = (bool)preg_match('/^\d{4}-\d{2}$/', $pm);
    [$pYear, $pMonth] = $pmValid ? array_map('intval', explode('-', $pm)) : [0, 0];

    $src = $_GET;
    $src['pm']  = $pm;
    $src['sub'] = 'todas'; // el estado se filtra con st, no con la sub-pestaña de mod_comisiones
    [$where, $params, $chips] = cs_com_filters($src);
    $chips = array_values(array_filter($chips, fn($c) => $c['k'] !== 'pm')); // el periodo tiene selector propio

    // KPIs del periodo (mismos filtros pero sin el estado, para ver pendiente vs pagada)
    $kSrc = $src; unset($kSrc['st']);
    [$kw, $kp] = cs_com_filters($kSrc);
    $stK = $pdo->prepare("SELECT COUNT(*) AS n, COUNT(DISTINCT c.policy_id) AS npol,
            COALESCE(SUM(c.commission_amount),0) AS total,
            COALESCE(SUM(CASE WHEN c.status = 'pendiente' THEN c.commission_amount ELSE 0 END),0) AS pend,
            COALESCE(SUM(CASE WHEN c.status = 'pendiente' THEN 1 ELSE 0 END),0) AS npend,
            COALESCE(SUM(CASE WHEN c.status = 'pagada' THEN c.commission_amount ELSE 0 END),0) AS pag,
            COALESCE(SUM(CASE WHEN c.status = 'pagada' THEN 1 ELSE 0 END),0) AS npag,
            AVG(c.commission_rate) AS medio
            FROM cs_comisiones c WHERE {$kw}");
    $stK->execute($kp);
    $k = $stK->fetch() ?: ['n' => 0, 'npol' => 0, 'total' => 0, 'pend' => 0, 'npend' => 0, 'pag' => 0, 'npag' => 0, 'medio' => null];

    $st = $pdo->prepare("SELECT c.* FROM cs_comisiones c WHERE {$where}
                         ORDER BY c.agent_name_cache, c.company_name_cache, c.policy_number_cache LIMIT 500");
    $st->execute($params);

    // Agrupación por agente
    $groups = [];
    foreach ($st->fetchAll() as $r) {
        $gid = (int)($r['agent_id'] ?? 0);
        if (!isset($groups[$gid])) {
            $groups[$gid] = ['name' => $r['agent_name_cache'] ?: 'Sin agente', 'rows' => [], 'total' => 0.0, 'pend' => 0.0, 'npend' => 0];
        }
        $groups[$gid]['rows'][] = $r;
        $groups[$gid]['total'] += (float)($r['commission_amount'] ?? 0);
        if ($r['status'] === 'pendiente') { $groups[$gid]['pend'] += (float)($r['commission_amount'] ?? 0); $groups[$gid]['npend']++; }
    }

    $gestiona = cs_can('gestionar');
    $cols  = $gestiona ? 10 : 8;
    $urlFn = fn(array $over = [], array $remove = []) => cs_qs('comisiones', $over + ['partial' => 'table', 'pm' => $pm], $remove);
    $fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('comisiones', $over + ['pm' => $pm], array_values(array_unique([...$remove, 'partial'])));
    $periodLabel = $pmValid ? sprintf('%02d/%04d', $pMonth, $pYear) : 'todos los periodos';

    ob_start();
    ?>
<div id="cs-com-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'comisiones_total', 'label' => 'Total comisiones', 'value' => cs_money($k['total']), 'tone' => 'neutral',
          'hint' => (int)$k['n'] . ' liquidaciones · ' . s($periodLabel),
          'href' => $fallbackUrlFn(['p' => 1], ['st']),
          'hx' => ['get' => $urlFn(['p' => 1], ['st']), 'target' => '#cs-com-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'comisiones_pendientes', 'label' => 'Pendientes', 'value' => cs_money($k['pend']), 'tone' => 'warning',
          'hint' => (int)$k['npend'] . ' por liquidar',
          'href' => $fallbackUrlFn(['st' => 'pendiente', 'p' => 1]),
          'hx' => ['get' => $urlFn(['st' => 'pendiente', 'p' => 1]), 'target' => '#cs-com-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'comisiones_pagadas', 'label' => 'Pagadas', 'value' => cs_money($k['pag']), 'tone' => 'success',
          'hint' => (int)$k['npag'] . ' liquidadas',
          'href' => $fallbackUrlFn(['st' => 'pagada', 'p' => 1]),
          'hx' => ['get' => $urlFn(['st' => 'pagada', 'p' => 1]), 'target' => '#cs-com-region', 'swap' => 'outerHTML'],
      ],
      ['id' => 'comisiones_polizas', 'label' => 'Pólizas', 'value' => (string)(int)$k['npol'], 'tone' => 'neutral'],
      ['id' => 'comisiones_porcentaje_medio', 'label' => '% medio', 'value' => $k['medio'] !== null ? cs_pct($k['medio']) : '—', 'tone' => 'neutral'],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-com-region', cs_url('comisiones', ['tab' => 'liquidaciones'])); ?>

  <?php if ($gestiona): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-neutral text-primary rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionadas</span>
    <span class="w-px h-4 bg-secondary/20"></span>
    <button type="button" onclick="csComBulkPaid()"
            class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
      <i data-lucide="check-check" class="w-3.5 h-3.5"></i> Marcar pagadas
    </button>
  </div>
  <?php endif; ?>

  <?php if (!$groups): ?>
  <div class="bg-surface rounded-xl border border-secondary/10 p-10 text-center text-secondary text-sm">
    <i data-lucide="search-x" class="w-6 h-6 mx-auto mb-2 text-secondary"></i>
    No hay comisiones en <?php echo s($periodLabel); ?> que coincidan con los filtros.
  </div>
  <?php endif; ?>

  <?php foreach ($groups as $gid => $g): ?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-secondary/10 bg-neutral/20">
      <div class="flex items-center gap-2.5">
        <?php echo cs_avatar($g['name'], 'w-8 h-8'); ?>
        <div>
          <p class="text-[13px] font-semibold text-primary"><?php echo s($g['name']); ?></p>
          <p class="text-[11px] text-secondary"><?php echo count($g['rows']); ?> comisión(es) · Subtotal <strong class="text-primary"><?php echo cs_money($g['total']); ?></strong></p>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <?php if ($g['pend'] > 0): ?>
        <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="clock" class="w-3 h-3"></i> Pendiente: <?php echo cs_money($g['pend']); ?>
        </span>
        <?php endif; ?>
        <?php if ($gid > 0 && $pmValid): ?>
        <a href="router.php?view=correduria_comisiones&action=com_liquidacion_pdf&agent_id=<?php echo $gid; ?>&month=<?php echo $pMonth; ?>&year=<?php echo $pYear; ?>"
           target="_blank"
           class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="file-text" class="w-3.5 h-3.5"></i> Liquidación PDF
        </a>
          <?php if ($gestiona && $g['npend'] > 0): ?>
        <button type="button" onclick="csComAgentPaid(<?php echo $gid; ?>, '<?php echo s(addslashes($g['name'])); ?>', '<?php echo s($pm); ?>')"
                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="check-check" class="w-3.5 h-3.5"></i> Pagar pendientes
        </button>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10">
          <tr>
            <?php if ($gestiona): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-cs-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"></th><?php endif; ?>
            <?php
            echo cs_th_plain('Póliza');
            echo cs_th_plain('Asegurado');
            echo cs_th_plain('Compañía');
            echo cs_th_plain('Tipo');
            echo cs_th_plain('Prima', 'right');
            echo cs_th_plain('%', 'right');
            echo cs_th_plain('Importe', 'right');
            echo cs_th_plain('Estado');
            if ($gestiona) echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($g['rows'] as $r):
              $rid  = (int)$r['id'];
              $pUrl = cs_url('poliza_detalle', ['id' => (int)$r['policy_id']]); ?>
          <tr class="border-b border-secondary/10 hover:bg-tertiary/5 transition-colors">
            <?php if ($gestiona): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>" value="<?php echo $rid; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <a href="<?php echo s($pUrl); ?>" hx-get="<?php echo s($pUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-mono text-[12px] font-semibold text-tertiary hover:underline"><?php echo s((string)($r['policy_number_cache'] ?: '#' . (int)$r['policy_id'])); ?></a>
            </td>
            <td class="px-3 py-2 text-primary"><?php echo s((string)($r['client_name_cache'] ?: '—')); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s((string)($r['company_name_cache'] ?: '—')); ?></td>
            <td class="px-3 py-2"><?php echo cs_type_chip($r['insurance_type']); ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?php echo cs_money($r['premium_amount']); ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?php echo $r['commission_rate'] !== null ? cs_pct($r['commission_rate']) : '—'; ?></td>
            <td class="px-3 py-2 text-right font-semibold text-primary"><?php echo cs_money($r['commission_amount']); ?></td>
            <td class="px-3 py-2">
              <?php echo cs_badge(cs_commission_statuses(), $r['status']); ?>
              <?php if ($r['status'] === 'pagada' && $r['paid_at']): ?><p class="text-[10.5px] text-secondary mt-0.5"><?php echo cs_date_es($r['paid_at']); ?></p><?php endif; ?>
            </td>
            <?php if ($gestiona): ?>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if ($r['status'] !== 'pagada'): ?>
                <button type="button" onclick="csComMarkPaid(<?php echo $rid; ?>, '<?php echo s(addslashes((string)($r['policy_number_cache'] ?: '#' . $rid))); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Marcar pagada"><i data-lucide="check" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <button type="button" onclick="csComEditToggle(<?php echo $rid; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar comisión"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              </div>
            </td>
            <?php endif; ?>
          </tr>
          <?php if ($gestiona): ?>
          <tr id="cs-com-edit-<?php echo $rid; ?>" class="hidden bg-tertiary/5 border-b border-secondary/10">
            <td colspan="<?php echo $cols; ?>" class="px-4 py-3">
              <div class="flex flex-wrap items-end gap-2">
                <div class="w-32">
                  <?php echo cs_label('Importe (€)'); ?>
                  <input name="commission_amount" value="<?php echo s(number_format((float)($r['commission_amount'] ?? 0), 2, ',', '')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <div class="w-24">
                  <?php echo cs_label('% comisión'); ?>
                  <input name="commission_rate" value="<?php echo $r['commission_rate'] !== null ? s(number_format((float)$r['commission_rate'], 2, ',', '')) : ''; ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <div class="w-36">
                  <?php echo cs_label('Estado'); ?>
                  <select name="status" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                    <?php foreach (cs_commission_statuses() as $sk => $sm): ?>
                    <option value="<?php echo s($sk); ?>" <?php echo $r['status'] === $sk ? 'selected' : ''; ?>><?php echo s($sm['label']); ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="flex-1 min-w-[180px]">
                  <?php echo cs_label('Notas'); ?>
                  <input name="notes" value="<?php echo s((string)($r['notes'] ?? '')); ?>" placeholder="Ajuste manual, motivo…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <button type="button" onclick="csComSaveRow(<?php echo $rid; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar
                </button>
                <button type="button" onclick="csComEditToggle(<?php echo $rid; ?>)"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
              </div>
            </td>
          </tr>
          <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endforeach; ?>
</div>
    <?php
    $regionHtml = ob_get_clean();
    if ($partial) { echo $regionHtml; return; }
}

// ── Tab Estructuras · datos ──────────────────────────────────────────────────
$structs = []; $editId = 0; $editRow = null;
if ($tab === 'estructuras') {
    $structs = $pdo->query('SELECT s.*, co.name AS company_name FROM cs_commission_structures s
                            LEFT JOIN cs_companies co ON co.id = s.company_id
                            ORDER BY co.name, s.insurance_type')->fetchAll();
    $editId = (int)($_GET['edit'] ?? 0);
    if ($editId) { $editRow = cs_fetch('cs_commission_structures', $editId); if (!$editRow) $editId = 0; }
}
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if ($tab === 'liquidaciones') {
      if (cs_can('configurar')) {
          $actions .= '<button type="button" onclick="csComRecalc()"
                         class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . '">
                         <i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i> Recalcular periodo</button>';
      }
      if (cs_can('exportar')) {
          $expFields = array_intersect_key($_GET, array_flip(['q', 'ag', 'cia', 'tp', 'st'])) + ['pm' => $pm, 'sub' => 'todas'];
          $actions .= cs_export_menu('router.php?view=correduria_comisiones&action=com_export&tab=liquidaciones', $expFields);
      }
  }
  echo cs_page_header('euro', 'Comisiones', 'Liquidaciones por agente y estructuras por compañía · MOD-07', $actions);

  $tabs = ['liquidaciones' => ['label' => 'Liquidaciones', 'icon' => 'coins', 'url' => cs_url('comisiones', ['tab' => 'liquidaciones'])]];
  if (cs_can('configurar')) {
      $tabs['estructuras'] = ['label' => 'Estructuras', 'icon' => 'sliders-horizontal', 'url' => cs_url('comisiones', ['tab' => 'estructuras'])];
  }
  echo cs_tabs($tabs, $tab);
  ?>

  <?php if ($tab === 'liquidaciones'): ?>
  <!-- Filtros (fuera de la región: no pierden foco al re-renderizar) -->
  <form id="cs-com-filters" hx-get="<?php echo s(cs_url('comisiones', ['partial' => 'table'])); ?>"
        hx-target="#cs-com-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_comisiones">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="tab" value="liquidaciones">
    <div class="flex items-center gap-1.5">
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Periodo</label>
      <input type="month" name="pm" value="<?php echo s($pm); ?>" title="Vacío = todos los periodos"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    </div>
    <div class="relative flex-1 min-w-[200px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por póliza, asegurado o agente…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <select name="cia" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Compañía: todas</option>
      <?php foreach ($companies as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo (int)($_GET['cia'] ?? 0) === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s((string)$c['name']); ?></option><?php endforeach; ?>
    </select>
    <select name="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_commission_statuses() as $sk => $sm): ?><option value="<?php echo s($sk); ?>" <?php echo ($_GET['st'] ?? '') === $sk ? 'selected' : ''; ?>><?php echo s($sm['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="tp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_insurance_types() as $tk => $tm): ?><option value="<?php echo s($tk); ?>" <?php echo ($_GET['tp'] ?? '') === $tk ? 'selected' : ''; ?>><?php echo s($tm['label']); ?></option><?php endforeach; ?>
    </select>
  </form>

  <?php echo $regionHtml; ?>

  <?php else: /* ── Tab Estructuras ── */ ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-[13px]">
          <thead class="bg-neutral/40 border-b border-secondary/10">
            <tr>
              <?php
              echo cs_th_plain('Compañía');
              echo cs_th_plain('Tipo de seguro');
              echo cs_th_plain('Estructura');
              echo cs_th_plain('Comisión');
              echo cs_th_plain('Pago');
              echo cs_th_plain('Activa');
              echo cs_th_plain('Acciones', 'right');
              ?>
            </tr>
          </thead>
          <tbody>
            <?php if (!$structs) echo cs_empty(7, 'No hay estructuras de comisión definidas todavía.', 'sliders-horizontal'); ?>
            <?php foreach ($structs as $sr):
                $sLabel = ($sr['company_name'] ?: '#' . (int)$sr['company_id']) . ' · ' . cs_type_label($sr['insurance_type']); ?>
            <tr class="border-b border-secondary/10 hover:bg-tertiary/5 transition-colors <?php echo $editId === (int)$sr['id'] ? 'bg-tertiary/10' : ''; ?>">
              <td class="px-3 py-2 font-semibold text-primary"><?php echo s((string)($sr['company_name'] ?: '#' . (int)$sr['company_id'])); ?></td>
              <td class="px-3 py-2"><?php echo cs_type_chip($sr['insurance_type']); ?></td>
              <td class="px-3 py-2"><?php echo cs_badge(cs_structure_types(), $sr['structure_type']); ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s(cs_com_structure_desc($sr)); ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?php echo $sr['payment_timing'] === 'al_cobrar' ? 'Al cobrar' : 'Al emitir'; ?></td>
              <td class="px-3 py-2"><?php echo cs_badge(['1' => ['label' => 'Activa', 'color' => 'emerald'], '0' => ['label' => 'Inactiva', 'color' => 'slate']], (string)(int)$sr['is_active']); ?></td>
              <td class="px-3 py-2">
                <div class="flex items-center justify-end gap-0.5">
                  <a href="#" hx-get="<?php echo s(cs_url('comisiones', ['tab' => 'estructuras', 'edit' => (int)$sr['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                  <button type="button" onclick="csComStrDelete(<?php echo (int)$sr['id']; ?>, '<?php echo s(addslashes($sLabel)); ?>')"
                          class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Form alta/edición -->
    <?php
    $fST    = (string)($editRow['structure_type'] ?? 'porcentaje');
    $fTiers = $editRow ? (json_decode((string)($editRow['tiers'] ?? ''), true) ?: []) : [];
    if (!$fTiers) $fTiers = [['min_premium' => '', 'max_premium' => '', 'rate' => '']];
    $xData  = json_encode(['stype' => $fST, 'tiers' => $fTiers], JSON_UNESCAPED_UNICODE);
    ?>
    <div class="bg-surface rounded-xl border border-secondary/10 p-4">
      <p class="text-[13px] font-semibold text-primary mb-3 flex items-center gap-1.5">
        <i data-lucide="<?php echo $editId ? 'pencil' : 'plus-circle'; ?>" class="w-4 h-4 text-tertiary"></i>
        <?php echo $editId ? 'Editar estructura' : 'Nueva estructura'; ?>
      </p>
      <form hx-post="router.php?view=correduria_comisiones&action=com_structure_save&tab=estructuras<?php echo $editId ? '&edit=' . $editId : ''; ?>"
            hx-target="#main-content" hx-swap="innerHTML"
            x-data="<?php echo s($xData); ?>" class="space-y-3">
        <input type="hidden" name="id" value="<?php echo $editId; ?>">
        <div>
          <?php echo cs_label('Compañía', true); ?>
          <select name="company_id" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php foreach ($companies as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo (int)($editRow['company_id'] ?? 0) === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s((string)$c['name']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?php echo cs_label('Tipo de seguro', true); ?>
          <select name="insurance_type" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php foreach (cs_insurance_types() as $tk => $tm): ?><option value="<?php echo s($tk); ?>" <?php echo ($editRow['insurance_type'] ?? '') === $tk ? 'selected' : ''; ?>><?php echo s($tm['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?php echo cs_label('Tipo de estructura', true); ?>
          <select name="structure_type" x-model="stype" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_structure_types() as $sk => $sm): ?><option value="<?php echo s($sk); ?>" <?php echo $fST === $sk ? 'selected' : ''; ?>><?php echo s($sm['label']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div x-show="stype !== 'escalonado'" x-cloak>
          <?php echo cs_label('Comisión'); ?>
          <input name="rate" value="<?php echo $editRow && $editRow['rate'] !== null ? s(number_format((float)$editRow['rate'], 2, ',', '')) : ''; ?>"
                 :placeholder="stype === 'fijo' ? 'Importe fijo en €' : '% sobre la prima'" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div x-show="stype === 'escalonado'" x-cloak>
          <?php echo cs_label('Tramos por prima anual'); ?>
          <div class="grid grid-cols-[1fr_1fr_1fr_auto] gap-1.5 mb-1">
            <span class="text-[10.5px] text-secondary">Desde €</span>
            <span class="text-[10.5px] text-secondary">Hasta € (vacío = ∞)</span>
            <span class="text-[10.5px] text-secondary">% comisión</span>
            <span></span>
          </div>
          <template x-for="(t, i) in tiers" :key="i">
            <div class="grid grid-cols-[1fr_1fr_1fr_auto] gap-1.5 mb-1.5">
              <input x-model="t.min_premium" placeholder="0" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
              <input x-model="t.max_premium" placeholder="∞" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
              <input x-model="t.rate" placeholder="%" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
              <button type="button" @click="tiers.splice(i, 1)"
                      class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> self-center" title="Quitar tramo">✕</button>
            </div>
          </template>
          <button type="button" @click="tiers.push({min_premium: '', max_premium: '', rate: ''})"
                  data-ds-accent="primary" data-ds-accent-role="link" class="text-[11.5px] hover:underline font-medium">+ Añadir tramo</button>
          <input type="hidden" name="tiers_json" :value="JSON.stringify(tiers)">
        </div>
        <div>
          <?php echo cs_label('Momento del pago'); ?>
          <select name="payment_timing" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="al_emitir" <?php echo ($editRow['payment_timing'] ?? 'al_emitir') === 'al_emitir' ? 'selected' : ''; ?>>Al emitir la póliza</option>
            <option value="al_cobrar" <?php echo ($editRow['payment_timing'] ?? '') === 'al_cobrar' ? 'selected' : ''; ?>>Al cobrar el recibo</option>
          </select>
        </div>
        <label class="flex items-center gap-2 text-[12.5px] text-primary">
          <input type="hidden" name="is_active" value="0">
          <input type="checkbox" name="is_active" value="1" <?php echo (int)($editRow['is_active'] ?? 1) ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">
          Estructura activa
        </label>
        <div class="flex items-center gap-2 pt-1">
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="save" class="w-3.5 h-3.5"></i> <?php echo $editId ? 'Guardar cambios' : 'Crear estructura'; ?>
          </button>
          <?php if ($editId): ?>
          <a href="<?php echo s(cs_url('comisiones', ['tab' => 'estructuras'])); ?>" hx-get="<?php echo s(cs_url('comisiones', ['tab' => 'estructuras'])); ?>"
             hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-comisiones">
(function () {
  if (window.__csComisionesInit) return;
  window.__csComisionesInit = true;

  window.csComMarkPaid = function (id, label) {
    csConfirm('Se marcará como <strong>pagada</strong> la comisión de la póliza <strong>' + label + '</strong>.', function () {
      csPost('router.php?view=correduria_comisiones&action=com_mark_paid&tab=liquidaciones', { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-com-region');
      });
    }, { title: '¿Marcar pagada?', okLabel: 'Sí, marcar pagada', danger: false });
  };

  window.csComBulkPaid = function () {
    var ids = csSelectedIds();
    if (!ids.length) return csToast('Selecciona al menos una comisión.', 'error');
    csConfirm('Se marcarán como <strong>pagadas</strong> las <strong>' + ids.length + '</strong> comisiones seleccionadas (solo pendientes/revisadas).', function () {
      csPost('router.php?view=correduria_comisiones&action=com_bulk_paid&tab=liquidaciones', { ids: ids }, function (j) {
        if (j && j.ok) csReload('#cs-com-region');
      });
    }, { title: '¿Pagar selección?', okLabel: 'Sí, marcar pagadas', danger: false });
  };

  window.csComAgentPaid = function (agentId, name, pm) {
    csConfirm('Se liquidarán <strong>todas las comisiones pendientes</strong> de <strong>' + name + '</strong> del periodo ' + pm + '.', function () {
      csPost('router.php?view=correduria_comisiones&action=com_bulk_paid&tab=liquidaciones', { agent_id: agentId, pm: pm }, function (j) {
        if (j && j.ok) csReload('#cs-com-region');
      });
    }, { title: '¿Liquidar agente?', okLabel: 'Sí, liquidar', danger: false });
  };

  window.csComRecalc = function () {
    csConfirm('Se recalcularán las comisiones del <strong>periodo actual</strong> sobre todas las pólizas activas/pendientes según las estructuras vigentes. Las comisiones ya pagadas no se tocan.', function () {
      csPost('router.php?view=correduria_comisiones&action=com_recalc&tab=liquidaciones', {}, function (j) {
        if (j && j.ok) csReload('#cs-com-region');
      });
    }, { title: '¿Recalcular periodo?', okLabel: 'Sí, recalcular', danger: false });
  };

  window.csComEditToggle = function (id) {
    var row = document.getElementById('cs-com-edit-' + id);
    if (row) row.classList.toggle('hidden');
  };

  window.csComSaveRow = function (id) {
    var row = document.getElementById('cs-com-edit-' + id);
    if (!row) return;
    var data = { id: id };
    ['commission_amount', 'commission_rate', 'status', 'notes'].forEach(function (n) {
      var el = row.querySelector('[name="' + n + '"]');
      if (el) data[n] = el.value;
    });
    csPost('router.php?view=correduria_comisiones&action=com_save&tab=liquidaciones', data, function (j) {
      if (j && j.ok) csReload('#cs-com-region');
    });
  };

  window.csComStrDelete = function (id, label) {
    csConfirm('Se eliminará la estructura <strong>' + label + '</strong>. Las pólizas usarán su % propio hasta recalcular.', function () {
      csPost('router.php?view=correduria_comisiones&action=com_structure_delete&tab=estructuras', { id: id }, function (j) {
        if (j && j.ok && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_comisiones&tab=estructuras', { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Eliminar estructura?' });
  };
})();
</script>
