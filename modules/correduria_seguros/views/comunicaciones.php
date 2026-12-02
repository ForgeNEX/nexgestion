<?php
/**
 * MOD-10 · COMUNICACIONES — registro unificado, plantillas y automatizaciones.
 * Tab «Registro»: KPIs clicables, filtros con chips (acepta cli/pol/sin
 * entrantes desde las fichas), tabla ordenable, modales «Registrar» y
 * «Planificar» (esta última crea tarea MOD-11) y export CSV/XLS/PDF.
 * Tab «Plantillas» (gestionar): cards con editor modal, vista previa con datos
 * de ejemplo (cs_render_template) y envío de prueba (cs_automation_log·test).
 * Tab «Automatizaciones» (gestionar): reglas evento→plantilla con toggle y
 * registro de los últimos envíos.
 * ?partial=table re-renderiza solo #cs-comm-region (la búsqueda no pierde foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_comunicaciones.php';

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$tab = (string)($_GET['tab'] ?? 'registro');
if (!in_array($tab, ['registro', 'plantillas', 'automatizaciones'], true)) $tab = 'registro';
if ($tab !== 'registro' && !cs_can('gestionar')) $tab = 'registro';

$agentes = cs_agents_list();

/** Eventos de disparo de reglas de automatización (los sembrados + habituales). */
$autoEvents = [
    'policy_expiring' => 'Póliza próxima a vencer',
    'client_created'  => 'Nuevo asegurado creado',
    'claim_opened'    => 'Siniestro abierto',
    'claim_resolved'  => 'Siniestro resuelto',
    'invoice_overdue' => 'Recibo vencido',
    'birthday'        => 'Cumpleaños del asegurado',
];
$autoEventLabel = fn(?string $k) => $autoEvents[$k] ?? (cs_trigger_events()[$k] ?? (string)$k);
$logStatuses = [
    'enviado' => ['label' => 'Enviado', 'color' => 'emerald'],
    'test'    => ['label' => 'Prueba',  'color' => 'blue'],
    'error'   => ['label' => 'Error',   'color' => 'red'],
];

// ── Tab Registro · datos + región partial ────────────────────────────────────
$regionHtml = '';
if ($tab === 'registro' || $partial) {
    [$where, $params, $chips] = cs_comm_filters($_GET);

    // Filtros entrantes extra desde las fichas: pol (póliza) y sin (siniestro)
    $polF = (int)($_GET['pol'] ?? 0);
    if ($polF > 0) {
        $where .= ' AND cm.policy_id = ?'; $params[] = $polF;
        $pRow = cs_fetch('cs_polizas', $polF, true);
        $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($pRow ? $pRow['policy_number'] : '#' . $polF)];
    }
    $sinF = (int)($_GET['sin'] ?? 0);
    if ($sinF > 0) {
        $where .= ' AND cm.siniestro_id = ?'; $params[] = $sinF;
        $sRow = cs_fetch('cs_siniestros', $sinF, true);
        $chips[] = ['k' => 'sin', 'label' => 'Siniestro: ' . ($sRow ? $sRow['claim_number'] : '#' . $sinF)];
    }

    $sortCol = (string)($_GET['s'] ?? 'fecha');
    $sortDir = (string)($_GET['d'] ?? 'desc');
    $dateExpr = 'COALESCE(cm.completed_at, cm.scheduled_at, cm.created_at)';
    $orderBy = cs_sort_sql([
        'fecha' => $dateExpr, 'canal' => 'cm.channel', 'dir' => 'cm.direction',
        'dur' => 'cm.duration_minutes', 'estado' => 'cm.status',
    ], $sortCol, $sortDir, $dateExpr);

    $perPage = cs_per_page();
    [$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_communications cm WHERE {$where}", $params, $perPage);

    $st = $pdo->prepare("SELECT cm.*,
            c.client_type AS c_type, c.first_name AS c_first, c.last_name AS c_last, c.company_name AS c_company,
            pr.first_name AS p_first, pr.last_name AS p_last, pr.company_name AS p_company, pr.lead_number AS p_lead,
            po.policy_number AS pol_number, sn.claim_number AS sin_number,
            a.first_name AS ag_first, a.last_name AS ag_last
            FROM cs_communications cm
            LEFT JOIN cs_clients     c  ON c.id  = cm.client_id
            LEFT JOIN cs_prospectos  pr ON pr.id = cm.prospect_id
            LEFT JOIN cs_polizas     po ON po.id = cm.policy_id
            LEFT JOIN cs_siniestros  sn ON sn.id = cm.siniestro_id
            LEFT JOIN cs_agents      a  ON a.id  = cm.agent_id
            WHERE {$where} ORDER BY {$orderBy}, cm.id DESC LIMIT {$perPage} OFFSET {$offset}");
    $st->execute($params);
    $rows = $st->fetchAll();

    // KPIs (con ámbito del rol agente, como los list-builders)
    $own    = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';
    $kDate  = "date(COALESCE(completed_at, scheduled_at, created_at))";
    $hoy    = date('Y-m-d');
    $semIni = date('Y-m-d', strtotime('-6 days'));
    $kHoy  = (int)$pdo->query("SELECT COUNT(*) FROM cs_communications WHERE {$kDate} = '{$hoy}'{$own}")->fetchColumn();
    $kSem  = (int)$pdo->query("SELECT COUNT(*) FROM cs_communications WHERE {$kDate} BETWEEN '{$semIni}' AND '{$hoy}'{$own}")->fetchColumn();
    $kPlan = (int)$pdo->query("SELECT COUNT(*) FROM cs_communications WHERE status = 'planificada'{$own}")->fetchColumn();
    $kAll  = (int)$pdo->query("SELECT COUNT(*) FROM cs_communications WHERE 1=1{$own}")->fetchColumn();
    $kTop  = $pdo->query("SELECT channel, COUNT(*) AS n FROM cs_communications WHERE 1=1{$own} GROUP BY channel ORDER BY n DESC LIMIT 1")->fetch();
    $topKey = $kTop['channel'] ?? '';
    $topPct = ($kAll > 0 && $kTop) ? (int)round((int)$kTop['n'] * 100 / $kAll) : 0;

    $urlFn = fn(array $over = [], array $remove = []) => cs_qs('comunicaciones', $over + ['partial' => 'table', 'tab' => 'registro'], array_merge($remove, ['nuevo']));
    $fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('comunicaciones', $over + ['tab' => 'registro'], array_values(array_unique([...$remove, 'nuevo', 'partial'])));

    ob_start();
    ?>
<div id="cs-comm-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $channelCard = [
      'id' => 'comunicaciones_canal_principal', 'label' => 'Canal principal',
      'value' => $topKey !== '' ? (cs_channels()[$topKey]['label'] ?? $topKey) : '—', 'tone' => 'neutral',
      'hint' => $topKey !== '' ? $topPct . ' % de ' . $kAll . ' comunicaciones' : 'Sin datos',
  ];
  if ($topKey !== '') {
      $channelCard['href'] = $fallbackUrlFn(['ch' => $topKey, 'p' => 1], ['from', 'to', 'st']);
      $channelCard['hx'] = ['get' => $urlFn(['ch' => $topKey, 'p' => 1], ['from', 'to', 'st']), 'target' => '#cs-comm-region', 'swap' => 'outerHTML'];
  }
  $coreKpis = [
      [
          'id' => 'comunicaciones_hoy', 'label' => 'Hoy', 'value' => (string)$kHoy, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['from' => $hoy, 'to' => $hoy, 'p' => 1], ['st', 'ch']),
          'hx' => ['get' => $urlFn(['from' => $hoy, 'to' => $hoy, 'p' => 1], ['st', 'ch']), 'target' => '#cs-comm-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'comunicaciones_7_dias', 'label' => 'Últimos 7 días', 'value' => (string)$kSem, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['from' => $semIni, 'to' => $hoy, 'p' => 1], ['st', 'ch']),
          'hx' => ['get' => $urlFn(['from' => $semIni, 'to' => $hoy, 'p' => 1], ['st', 'ch']), 'target' => '#cs-comm-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'comunicaciones_planificadas', 'label' => 'Planificadas pendientes', 'value' => (string)$kPlan, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => 'planificada', 'p' => 1], ['from', 'to', 'ch']),
          'hx' => ['get' => $urlFn(['st' => 'planificada', 'p' => 1], ['from', 'to', 'ch']), 'target' => '#cs-comm-region', 'swap' => 'outerHTML'],
      ],
      $channelCard,
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis, $channelCard); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-comm-region', cs_url('comunicaciones', ['tab' => 'registro'])); ?>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10">
          <tr>
            <?php
            echo cs_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#cs-comm-region');
            echo cs_th('canal', 'Canal', $sortCol, $sortDir, $urlFn, '#cs-comm-region');
            echo cs_th('dir', 'Dirección', $sortCol, $sortDir, $urlFn, '#cs-comm-region');
            echo cs_th_plain('Contacto');
            echo cs_th_plain('Asunto / detalle');
            echo cs_th_plain('Vínculos');
            echo cs_th('dur', 'Duración', $sortCol, $sortDir, $urlFn, '#cs-comm-region');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-comm-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(9, 'No hay comunicaciones que coincidan con los filtros.', 'message-square-dashed'); ?>
          <?php foreach ($rows as $r):
              $rid  = (int)$r['id'];
              $chM  = cs_channels()[$r['channel']] ?? ['label' => (string)$r['channel'], 'icon' => 'message-square-dashed', 'color' => 'slate'];
              $chTone = cs_badge_tone($chM['color']);
              $when = $r['status'] === 'planificada' ? $r['scheduled_at'] : ($r['completed_at'] ?: $r['created_at']);
              $cliName = $r['client_id'] ? ((($r['c_type'] ?? '') === 'empresa') ? ((string)$r['c_company'] ?: '—') : (trim(($r['c_first'] ?? '') . ' ' . ($r['c_last'] ?? '')) ?: '—')) : null;
              $proName = $r['prospect_id'] ? (trim(($r['p_first'] ?? '') . ' ' . ($r['p_last'] ?? '')) ?: ((string)$r['p_company'] ?: (string)$r['p_lead'])) : null;
              $excerpt = trim((string)($r['body'] ?: $r['outcome'] ?: ''));
              if (mb_strlen($excerpt) > 90) $excerpt = mb_substr($excerpt, 0, 90) . '…';
              $jsLabel = s(addslashes(($r['subject'] ?: $chM['label']) . ($cliName ? ' · ' . $cliName : ($proName ? ' · ' . $proName : ''))));
          ?>
          <tr class="border-b border-secondary/10 hover:bg-neutral transition-colors">
            <td class="px-3 py-2 whitespace-nowrap">
              <p class="text-[12px] text-primary font-medium"><?php echo s(cs_datetime_es($when)); ?></p>
              <p class="text-[10.5px] text-secondary"><?php echo s(cs_ago($when)); ?><?php if ($r['agent_id']): ?> · <?php echo s(trim(($r['ag_first'] ?? '') . ' ' . ($r['ag_last'] ?? ''))); ?><?php endif; ?></p>
            </td>
            <td class="px-3 py-2">
              <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium whitespace-nowrap <?php echo s(ui_badge_skin_classes($chTone, 'soft')); ?>">
                <i data-lucide="<?php echo s($chM['icon']); ?>" class="w-3 h-3"></i><?php echo s($chM['label']); ?>
              </span>
            </td>
            <td class="px-3 py-2">
              <?php if ($r['direction'] === 'entrante'): ?>
              <span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[11.5px] font-medium whitespace-nowrap"><i data-lucide="arrow-down-left" class="w-3.5 h-3.5"></i>Entrante</span>
              <?php else: ?>
              <span data-ds-accent="info" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[11.5px] font-medium whitespace-nowrap"><i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i>Saliente</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php if ($cliName !== null): $cUrl = cs_url('cliente_detalle', ['id' => (int)$r['client_id']]); ?>
              <a href="<?php echo s($cUrl); ?>" hx-get="<?php echo s($cUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 font-semibold text-primary hover:text-tertiary"><?php echo cs_avatar($cliName); ?><?php echo s($cliName); ?></a>
              <?php elseif ($proName !== null): $pUrl = cs_url('prospecto_detalle', ['id' => (int)$r['prospect_id']]); ?>
              <a href="<?php echo s($pUrl); ?>" hx-get="<?php echo s($pUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 data-ds-accent="special" data-ds-accent-role="link" class="flex items-center gap-2 font-semibold" title="Prospecto">
                <i data-lucide="trending-up" class="w-3.5 h-3.5"></i><?php echo s($proName); ?></a>
              <?php else: ?><span class="text-secondary text-[12px]">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 max-w-[280px]">
              <?php if ($r['subject']): ?><p class="text-[12.5px] font-medium text-primary truncate" title="<?php echo s((string)$r['subject']); ?>"><?php echo s((string)$r['subject']); ?></p><?php endif; ?>
              <?php if ($excerpt !== ''): ?><p class="text-[11px] text-secondary truncate"><?php echo s($excerpt); ?></p><?php endif; ?>
              <?php if (!$r['subject'] && $excerpt === ''): ?><span class="text-secondary text-[12px]">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if ($r['policy_id'] && $r['pol_number']): $polUrl = cs_url('poliza_detalle', ['id' => (int)$r['policy_id']]); ?>
              <a href="<?php echo s($polUrl); ?>" hx-get="<?php echo s($polUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center gap-1 font-mono text-[11px] text-tertiary hover:underline" title="Ver póliza"><i data-lucide="shield" class="w-3 h-3"></i><?php echo s((string)$r['pol_number']); ?></a>
              <?php endif; ?>
              <?php if ($r['siniestro_id'] && $r['sin_number']): $sinUrl = cs_url('siniestro_detalle', ['id' => (int)$r['siniestro_id']]); ?>
              <a href="<?php echo s($sinUrl); ?>" hx-get="<?php echo s($sinUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 data-ds-accent="warning" data-ds-accent-role="link" class="inline-flex items-center gap-1 font-mono text-[11px] hover:underline <?php echo $r['pol_number'] ? 'ml-1.5' : ''; ?>" title="Ver siniestro"><i data-lucide="triangle-alert" class="w-3 h-3"></i><?php echo s((string)$r['sin_number']); ?></a>
              <?php endif; ?>
              <?php if (!($r['policy_id'] && $r['pol_number']) && !($r['siniestro_id'] && $r['sin_number'])): ?><span class="text-secondary text-[12px]">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?php echo $r['duration_minutes'] !== null ? (int)$r['duration_minutes'] . ' min' : '—'; ?></td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_comm_statuses(), $r['status']); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if ($r['status'] === 'planificada' && cs_can('editar')): ?>
                <button type="button" onclick="csCommComplete(<?php echo $rid; ?>, '<?php echo $jsLabel; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Marcar completada"><i data-lucide="check" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('eliminar')): ?>
                <button type="button" onclick="csCommDelete(<?php echo $rid; ?>, '<?php echo $jsLabel; ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-comm-region', 'comunicaciones'); ?>
  </div>
</div>
    <?php
    $regionHtml = ob_get_clean();
    if ($partial) { echo $regionHtml; return; }
}

// ── Tab Plantillas · datos ───────────────────────────────────────────────────
$tpls = []; $sampleVars = [];
if ($tab === 'plantillas') {
    $tpls = $pdo->query('SELECT * FROM cs_communication_templates ORDER BY name')->fetchAll();
    $sampleVars = cs_tpl_sample_vars();
}

// ── Tab Automatizaciones · datos ─────────────────────────────────────────────
$rules = []; $autoLogs = []; $tplOptions = []; $editRuleId = 0; $editRule = null;
if ($tab === 'automatizaciones') {
    $rules = $pdo->query('SELECT r.*, t.name AS tpl_name, t.is_active AS tpl_active,
            (SELECT COUNT(*) FROM cs_automation_log l WHERE l.rule_id = r.id) AS nsent,
            (SELECT MAX(l.created_at) FROM cs_automation_log l WHERE l.rule_id = r.id) AS last_sent
            FROM cs_automation_rules r LEFT JOIN cs_communication_templates t ON t.id = r.template_id
            ORDER BY r.name')->fetchAll();
    $autoLogs = $pdo->query('SELECT l.*, t.name AS tpl_name,
            c.client_type AS c_type, c.first_name AS c_first, c.last_name AS c_last, c.company_name AS c_company
            FROM cs_automation_log l
            LEFT JOIN cs_communication_templates t ON t.id = l.template_id
            LEFT JOIN cs_clients c ON c.id = l.client_id
            ORDER BY l.created_at DESC, l.id DESC LIMIT 20')->fetchAll();
    $tplOptions = $pdo->query('SELECT id, name, is_active FROM cs_communication_templates ORDER BY name')->fetchAll();
    $editRuleId = (int)($_GET['edit'] ?? 0);
    if ($editRuleId) { $editRule = cs_fetch('cs_automation_rules', $editRuleId); if (!$editRule) $editRuleId = 0; }
}

$counts = $pdo->query('SELECT (SELECT COUNT(*) FROM cs_communications) AS nc,
                              (SELECT COUNT(*) FROM cs_communication_templates) AS nt,
                              (SELECT COUNT(*) FROM cs_automation_rules) AS nr')->fetch();
$preCli = (int)($_GET['cli'] ?? 0);

$prospectos = $pdo->query("SELECT id, first_name, last_name, company_name, lead_number FROM cs_prospectos
                           WHERE deleted_at IS NULL AND stage NOT IN ('ganado','perdido')
                           ORDER BY created_at DESC LIMIT 200")->fetchAll();
$proName = fn(array $p) => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: ((string)$p['company_name'] ?: (string)$p['lead_number']);
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if ($tab === 'registro') {
      if (cs_can('exportar')) {
          $expFields = array_intersect_key($_GET, array_flip(['q', 'ch', 'ag', 'cli', 'dir', 'st', 'from', 'to', 'pol', 'sin']));
          $actions .= cs_export_menu('router.php?view=correduria_comunicaciones&action=comm_export&tab=registro', $expFields);
      }
      if (cs_can('crear')) {
          $actions .= '<button type="button" onclick="csCommPlanOpen()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . '">
                         <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i> Planificar</button>';
          $actions .= '<button type="button" onclick="csCommLogOpen()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . '">
                         <i data-lucide="message-square-plus" class="w-3.5 h-3.5"></i> Registrar comunicación</button>';
      }
  } elseif ($tab === 'plantillas' && cs_can('gestionar')) {
      $actions .= '<button type="button" onclick="csTplNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . '">
                     <i data-lucide="file-plus-2" class="w-3.5 h-3.5"></i> Nueva plantilla</button>';
  }
  echo cs_page_header('message-square', 'Comunicaciones', 'Registro de contactos, plantillas y automatizaciones · MOD-10', $actions);

  $tabs = ['registro' => ['label' => 'Registro', 'icon' => 'list', 'url' => cs_url('comunicaciones', ['tab' => 'registro']), 'count' => (int)$counts['nc']]];
  if (cs_can('gestionar')) {
      $tabs['plantillas']       = ['label' => 'Plantillas',       'icon' => 'file-text', 'url' => cs_url('comunicaciones', ['tab' => 'plantillas']),       'count' => (int)$counts['nt']];
      $tabs['automatizaciones'] = ['label' => 'Automatizaciones', 'icon' => 'zap',       'url' => cs_url('comunicaciones', ['tab' => 'automatizaciones']), 'count' => (int)$counts['nr']];
  }
  echo cs_tabs($tabs, $tab);
  ?>

  <?php if ($tab === 'registro'): ?>
  <!-- Filtros (fuera de la región: no pierden foco al re-renderizar) -->
  <form id="cs-comm-filters" hx-get="<?php echo s(cs_url('comunicaciones', ['partial' => 'table', 'tab' => 'registro'])); ?>"
        hx-target="#cs-comm-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_comunicaciones">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="tab" value="registro">
    <div class="relative flex-1 min-w-[200px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por asunto, contenido o resultado…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="ch" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Canal: todos</option>
      <?php foreach (cs_channels() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['ch'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="dir" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Dirección: todas</option>
      <option value="saliente" <?php echo ($_GET['dir'] ?? '') === 'saliente' ? 'selected' : ''; ?>>Saliente</option>
      <option value="entrante" <?php echo ($_GET['dir'] ?? '') === 'entrante' ? 'selected' : ''; ?>>Entrante</option>
    </select>
    <select name="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_comm_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['st'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <?php if (cs_role() !== 'agente'): ?>
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>" <?php echo (int)($_GET['ag'] ?? 0) === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <div class="flex items-center gap-1.5">
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Desde</label>
      <input type="date" name="from" value="<?php echo s((string)($_GET['from'] ?? '')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Hasta</label>
      <input type="date" name="to" value="<?php echo s((string)($_GET['to'] ?? '')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    </div>
    <?php foreach (['cli', 'pol', 'sin'] as $hk): if (($_GET[$hk] ?? '') !== ''): ?>
    <input type="hidden" name="<?php echo s($hk); ?>" value="<?php echo s((string)$_GET[$hk]); ?>">
    <?php endif; endforeach; ?>
  </form>

  <?php echo $regionHtml; ?>

  <!-- ── Modal: registrar comunicación ─────────────────────────────────────── -->
  <?php if (cs_can('crear')): ?>
  <div id="cs-comm-log-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cs-comm-log-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <p id="cs-comm-log-title" class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="message-square-plus" class="w-4 h-4 text-tertiary"></i>Registrar comunicación</p>
        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <p class="text-[12px] text-secondary px-5 pt-3">Queda registrada como <strong>completada</strong> en el historial del asegurado o prospecto.</p>
      <form id="cs-comm-log-form" class="core-pines-modal__form">
        <div class="core-pines-modal__body space-y-3 p-5">
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo cs_label('Canal', true); ?>
            <select name="channel" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (cs_channels() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'llamada' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php echo cs_label('Dirección', true); ?>
            <select name="direction" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="saliente">Saliente</option>
              <option value="entrante">Entrante</option>
            </select>
          </div>
        </div>
        <div>
          <?php echo cs_label('Asegurado'); ?>
          <?php echo cs_client_combobox('client_id', $preCli ?: null); ?>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo cs_label('Prospecto (si no es asegurado)'); ?>
            <select name="prospect_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">—</option>
              <?php foreach ($prospectos as $p): ?><option value="<?php echo (int)$p['id']; ?>"><?php echo s($proName($p)); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php if (cs_role() !== 'agente'): ?>
            <?php echo cs_label('Agente'); ?>
            <select name="agent_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">—</option>
              <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
            </select>
            <?php else: ?>
            <?php echo cs_label('Duración (min)'); ?>
            <input type="number" name="duration_minutes" min="0" step="1" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            <?php endif; ?>
          </div>
        </div>
        <div>
          <?php echo cs_label('Asunto'); ?>
          <input type="text" name="subject" maxlength="180" placeholder="Motivo de la comunicación…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div>
          <?php echo cs_label('Detalle / contenido'); ?>
          <textarea name="body" rows="3" placeholder="Qué se ha tratado…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo cs_label('Resultado'); ?>
            <input type="text" name="outcome" placeholder="Acuerdo, respuesta, próximos pasos…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <?php if (cs_role() !== 'agente'): ?>
          <div>
            <?php echo cs_label('Duración (min)'); ?>
            <input type="number" name="duration_minutes" min="0" step="1" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <?php endif; ?>
        </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> core-pines-modal__primary-action"><i data-lucide="save" class="w-3.5 h-3.5"></i>Registrar</button>
        </div>
      </form>
    </section></div>
  </div>

  <!-- ── Modal: planificar comunicación ────────────────────────────────────── -->
  <div id="cs-comm-plan-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cs-comm-plan-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <p id="cs-comm-plan-title" class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="calendar-plus" class="w-4 h-4 text-tertiary"></i>Planificar comunicación</p>
        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <p class="text-[12px] text-secondary px-5 pt-3">Queda como <strong>planificada</strong> y se crea una tarea de seguimiento en el calendario para esa fecha.</p>
      <form id="cs-comm-plan-form" class="core-pines-modal__form">
        <div class="core-pines-modal__body space-y-3 p-5">
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo cs_label('Canal', true); ?>
            <select name="channel" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (cs_channels() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'llamada' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php echo cs_label('Fecha y hora', true); ?>
            <input type="datetime-local" name="scheduled_at" required min="<?php echo s(date('Y-m-d\TH:i')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
        </div>
        <div>
          <?php echo cs_label('Asegurado'); ?>
          <?php echo cs_client_combobox('client_id', $preCli ?: null); ?>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo cs_label('Prospecto (si no es asegurado)'); ?>
            <select name="prospect_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">—</option>
              <?php foreach ($prospectos as $p): ?><option value="<?php echo (int)$p['id']; ?>"><?php echo s($proName($p)); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php if (cs_role() !== 'agente'): ?>
            <?php echo cs_label('Agente'); ?>
            <select name="agent_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">—</option>
              <?php foreach ($agentes as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
            </select>
            <?php endif; ?>
          </div>
        </div>
        <div>
          <?php echo cs_label('Asunto'); ?>
          <input type="text" name="subject" maxlength="180" placeholder="Motivo del contacto planificado…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div>
          <?php echo cs_label('Notas'); ?>
          <textarea name="body" rows="2" placeholder="Guion, temas a tratar…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> core-pines-modal__primary-action"><i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>Planificar</button>
        </div>
      </form>
    </section></div>
  </div>
  <?php endif; ?>

  <?php elseif ($tab === 'plantillas'): ?>
  <!-- ── Tab Plantillas ─────────────────────────────────────────────────────── -->
  <?php if (!$tpls): ?>
  <div class="bg-surface rounded-xl border border-secondary/15 p-10 text-center text-secondary text-sm">
    <i data-lucide="file-text" class="w-6 h-6 mx-auto mb-2 text-secondary"></i>
    No hay plantillas todavía. Crea la primera con «Nueva plantilla».
  </div>
  <?php endif; ?>
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
    <?php foreach ($tpls as $t):
        $chM = cs_channels()[$t['channel']] ?? ['label' => (string)$t['channel'], 'icon' => 'message-square-dashed', 'color' => 'slate'];
        $chTone = cs_badge_tone($chM['color']);
        $bodyExc = trim((string)$t['body']);
        if (mb_strlen($bodyExc) > 120) $bodyExc = mb_substr($bodyExc, 0, 120) . '…';
        $tplJson = json_encode([
            'id' => (int)$t['id'], 'name' => (string)$t['name'], 'channel' => (string)$t['channel'],
            'trigger_event' => (string)$t['trigger_event'], 'subject' => (string)($t['subject'] ?? ''),
            'body' => (string)$t['body'], 'is_active' => (int)$t['is_active'],
            'days_before' => $t['days_before'] !== null ? (int)$t['days_before'] : '',
        ], JSON_UNESCAPED_UNICODE);
        $prevSubject = cs_render_template((string)($t['subject'] ?? ''), $sampleVars);
        $prevBody    = cs_render_template((string)$t['body'], $sampleVars);
    ?>
    <div class="bg-surface rounded-xl border border-secondary/15 p-4 flex flex-col gap-2.5"
         data-tpl="<?php echo s($tplJson); ?>"
         data-prev-subject="<?php echo s($prevSubject); ?>" data-prev-body="<?php echo s($prevBody); ?>"
         data-tpl-name="<?php echo s((string)$t['name']); ?>">
      <div class="flex items-start justify-between gap-2">
        <p class="text-[13px] font-semibold text-primary leading-snug"><?php echo s((string)$t['name']); ?></p>
        <?php echo cs_badge(['1' => ['label' => 'Activa', 'color' => 'emerald'], '0' => ['label' => 'Inactiva', 'color' => 'slate']], (string)(int)$t['is_active']); ?>
      </div>
      <div class="flex flex-wrap items-center gap-1.5">
        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium <?php echo s(ui_badge_skin_classes($chTone, 'soft')); ?>">
          <i data-lucide="<?php echo s($chM['icon']); ?>" class="w-3 h-3"></i><?php echo s($chM['label']); ?>
        </span>
        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="zap" class="w-3 h-3 text-tertiary"></i><?php echo s(cs_trigger_events()[$t['trigger_event']] ?? $t['trigger_event']); ?>
        </span>
        <?php if ($t['days_before'] !== null): ?>
        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="calendar-clock" class="w-3 h-3"></i><?php echo (int)$t['days_before']; ?> días antes</span>
        <?php endif; ?>
      </div>
      <?php if ($t['subject']): ?><p class="text-[12px] font-medium text-primary truncate" title="<?php echo s((string)$t['subject']); ?>"><?php echo s((string)$t['subject']); ?></p><?php endif; ?>
      <p class="text-[11.5px] text-secondary leading-snug flex-1"><?php echo s($bodyExc); ?></p>
      <div class="flex items-center justify-between pt-2 border-t border-secondary/10">
        <span class="inline-flex items-center gap-1 text-[11px] text-secondary"><i data-lucide="send" class="w-3 h-3"></i><?php echo (int)$t['sent_count']; ?> envíos</span>
        <div class="flex items-center gap-0.5">
          <button type="button" data-tpl-preview class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Vista previa"><i data-lucide="eye" class="w-4 h-4"></i></button>
          <button type="button" data-tpl-test class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Enviar prueba"><i data-lucide="send" class="w-4 h-4"></i></button>
          <button type="button" data-tpl-edit class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
          <button type="button" data-tpl-del class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- ── Modal: editor de plantilla ─────────────────────────────────────────── -->
  <div id="cs-tpl-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--wide"
       data-sample="<?php echo s(json_encode($sampleVars, JSON_UNESCAPED_UNICODE)); ?>">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cs-tpl-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="file-text" class="w-4 h-4 text-tertiary"></i><span id="cs-tpl-modal-title">Nueva plantilla</span></p>
        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <p class="text-[12px] text-secondary px-5 pt-3">Usa variables <code class="text-[11px] bg-neutral px-1 rounded">{{…}}</code>: se sustituyen al enviar. Haz clic en una variable para insertarla en el cuerpo.</p>
      <form id="cs-tpl-form" class="core-pines-modal__form">
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-4 p-5">
        <input type="hidden" name="id" value="0">
        <div class="space-y-3">
          <div>
            <?php echo cs_label('Nombre', true); ?>
            <input type="text" name="name" required maxlength="120" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <?php echo cs_label('Canal', true); ?>
              <select name="channel" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                <?php foreach (['email', 'whatsapp', 'carta'] as $k): ?><option value="<?php echo s($k); ?>"><?php echo s(cs_channels()[$k]['label']); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div>
              <?php echo cs_label('Evento', true); ?>
              <select name="trigger_event" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                <?php foreach (cs_trigger_events() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div>
            <?php echo cs_label('Asunto'); ?>
            <input type="text" name="subject" maxlength="180" placeholder="Asunto del email (admite variables)" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div>
            <?php echo cs_label('Cuerpo', true); ?>
            <textarea name="body" rows="8" required class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm', 'block', 'mono'), ENT_QUOTES) ?>"></textarea>
            <div class="flex flex-wrap gap-1 mt-1.5">
              <?php foreach (cs_tpl_variables() as $v): ?>
              <button type="button" data-var="<?php echo s($v); ?>" class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?>">{{<?php echo s($v); ?>}}</button>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="flex items-center gap-4">
            <label class="flex items-center gap-2 text-[12.5px] text-primary">
              <input type="hidden" name="is_active" value="0">
              <input type="checkbox" name="is_active" value="1" checked class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"> Activa
            </label>
            <div class="flex items-center gap-1.5">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Días de antelación</label>
              <input type="number" name="days_before" min="0" step="1" placeholder="—" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-20">
            </div>
          </div>
        </div>
        <div>
          <p class="text-[11.5px] font-semibold text-secondary mb-1 flex items-center gap-1.5"><i data-lucide="eye" class="w-3.5 h-3.5 text-tertiary"></i>Vista previa con datos de ejemplo</p>
          <div class="rounded-lg border border-secondary/15 bg-neutral/40 p-3 h-[calc(100%-70px)] min-h-[220px] overflow-y-auto">
            <p id="cs-tpl-live-subject" class="text-[12.5px] font-semibold text-primary mb-2">(sin asunto)</p>
            <p id="cs-tpl-live-body" class="text-[12px] text-primary whitespace-pre-wrap leading-relaxed"></p>
          </div>
        </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> core-pines-modal__primary-action"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar plantilla</button>
        </div>
      </form>
    </section></div>
  </div>

  <!-- ── Modal: vista previa renderizada ────────────────────────────────────── -->
  <div id="cs-tpl-preview-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cs-tpl-preview-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <p id="cs-tpl-preview-title" class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="eye" class="w-4 h-4 text-tertiary"></i>Vista previa · <span id="cs-tpl-preview-name">—</span></p>
        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <div class="core-pines-modal__body p-5"><div class="rounded-lg border border-secondary/15 bg-neutral/40 p-4">
        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-secondary mb-1">Asunto</p>
        <p id="cs-tpl-preview-subject" class="text-[13px] font-semibold text-primary mb-3">—</p>
        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-secondary mb-1">Mensaje</p>
        <p id="cs-tpl-preview-body" class="text-[12.5px] text-primary whitespace-pre-wrap leading-relaxed"></p>
      </div>
      <p class="text-[10.5px] text-secondary mt-2">Renderizada con datos de ejemplo (cliente, póliza y agente ficticios).</p></div>
    </section></div>
  </div>

  <?php else: /* ── Tab Automatizaciones ── */ ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/15 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-[13px]">
          <thead class="bg-neutral/40 border-b border-secondary/10">
            <tr>
              <?php
              echo cs_th_plain('Regla');
              echo cs_th_plain('Evento');
              echo cs_th_plain('Plantilla');
              echo cs_th_plain('Envíos');
              echo cs_th_plain('Activa');
              echo cs_th_plain('Acciones', 'right');
              ?>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rules) echo cs_empty(6, 'No hay reglas de automatización definidas todavía.', 'zap-off'); ?>
            <?php foreach ($rules as $r): ?>
            <tr class="border-b border-secondary/10 hover:bg-neutral transition-colors <?php echo $editRuleId === (int)$r['id'] ? 'bg-tertiary/10' : ''; ?>">
              <td class="px-3 py-2 font-semibold text-primary"><?php echo s((string)$r['name']); ?></td>
              <td class="px-3 py-2">
                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="zap" class="w-3 h-3 text-tertiary"></i><?php echo s($autoEventLabel($r['trigger_event'])); ?>
                </span>
              </td>
              <td class="px-3 py-2 text-[12px]">
                <?php if ($r['tpl_name']): ?>
                <span class="text-primary"><?php echo s((string)$r['tpl_name']); ?></span>
                <?php if (!(int)$r['tpl_active']): ?><span data-ds-accent="warning" data-ds-accent-role="text" class="inline-flex items-center gap-1 ml-1 text-[10.5px]" title="La plantilla está inactiva: la regla no enviará nada"><i data-lucide="triangle-alert" class="w-3 h-3"></i>plantilla inactiva</span><?php endif; ?>
                <?php else: ?><span data-ds-accent="danger" data-ds-accent-role="text" class="text-[11.5px]">Sin plantilla</span><?php endif; ?>
              </td>
              <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap">
                <?php echo (int)$r['nsent']; ?><?php if ($r['last_sent']): ?> <span class="text-[10.5px]">· últ. <?php echo s(cs_ago($r['last_sent'])); ?></span><?php endif; ?>
              </td>
              <td class="px-3 py-2">
                <label class="inline-flex items-center cursor-pointer" title="<?php echo (int)$r['is_active'] ? 'Desactivar' : 'Activar'; ?>">
                  <input type="checkbox" class="cs-auto-toggle sr-only peer" aria-label="<?php echo (int)$r['is_active'] ? 'Desactivar regla' : 'Activar regla'; ?>" value="<?php echo (int)$r['id']; ?>" <?php echo (int)$r['is_active'] ? 'checked' : ''; ?>>
                  <span aria-hidden="true" class="w-8 h-4.5 rounded-full bg-secondary/30 peer-checked:bg-success relative transition-colors" style="height:18px">
                    <span class="absolute top-0.5 left-0.5 w-3.5 h-3.5 rounded-full bg-surface shadow transition-transform" style="transform:translateX(<?php echo (int)$r['is_active'] ? '14px' : '0'; ?>)"></span>
                  </span>
                </label>
              </td>
              <td class="px-3 py-2">
                <div class="flex items-center justify-end gap-0.5">
                  <a href="#" hx-get="<?php echo s(cs_url('comunicaciones', ['tab' => 'automatizaciones', 'edit' => (int)$r['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></a>
                  <button type="button" onclick="csAutoDelete(<?php echo (int)$r['id']; ?>, '<?php echo s(addslashes((string)$r['name'])); ?>')"
                          class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Form alta/edición de regla -->
    <div class="bg-surface rounded-xl border border-secondary/15 p-4">
      <p class="text-[13px] font-semibold text-primary mb-3 flex items-center gap-1.5">
        <i data-lucide="<?php echo $editRuleId ? 'pencil' : 'plus-circle'; ?>" class="w-4 h-4 text-tertiary"></i>
        <?php echo $editRuleId ? 'Editar automatización' : 'Nueva automatización'; ?>
      </p>
      <form hx-post="router.php?view=correduria_comunicaciones&action=auto_save&tab=automatizaciones<?php echo $editRuleId ? '&edit=' . $editRuleId : ''; ?>"
            hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
        <input type="hidden" name="id" value="<?php echo $editRuleId; ?>">
        <div>
          <?php echo cs_label('Nombre', true); ?>
          <input type="text" name="name" required maxlength="120" value="<?php echo s((string)($editRule['name'] ?? '')); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div>
          <?php echo cs_label('Evento de disparo', true); ?>
          <select name="trigger_event" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php foreach ($autoEvents as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo ($editRule['trigger_event'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?php echo cs_label('Plantilla a enviar', true); ?>
          <select name="template_id" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php foreach ($tplOptions as $t): ?>
            <option value="<?php echo (int)$t['id']; ?>" <?php echo (int)($editRule['template_id'] ?? 0) === (int)$t['id'] ? 'selected' : ''; ?> <?php echo !(int)$t['is_active'] ? 'disabled' : ''; ?>>
              <?php echo s((string)$t['name']); ?><?php echo !(int)$t['is_active'] ? ' (inactiva)' : ''; ?>
            </option>
            <?php endforeach; ?>
          </select>
          <p class="text-[10.5px] text-secondary mt-1">Solo se admiten plantillas activas.</p>
        </div>
        <label class="flex items-center gap-2 text-[12.5px] text-primary">
          <input type="hidden" name="is_active" value="0">
          <input type="checkbox" name="is_active" value="1" <?php echo (int)($editRule['is_active'] ?? 1) ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
          Regla activa
        </label>
        <div class="flex items-center gap-2 pt-1">
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="save" class="w-3.5 h-3.5"></i> <?php echo $editRuleId ? 'Guardar cambios' : 'Crear regla'; ?>
          </button>
          <?php if ($editRuleId): ?>
          <a href="<?php echo s(cs_url('comunicaciones', ['tab' => 'automatizaciones'])); ?>" hx-get="<?php echo s(cs_url('comunicaciones', ['tab' => 'automatizaciones'])); ?>"
             hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <!-- Registro de envíos automáticos -->
  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden mt-4">
    <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-tertiary"></i>Registro de envíos (últimos 20)</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10">
          <tr>
            <?php
            echo cs_th_plain('Fecha');
            echo cs_th_plain('Plantilla');
            echo cs_th_plain('Destinatario');
            echo cs_th_plain('Asunto');
            echo cs_th_plain('Estado');
            ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$autoLogs) echo cs_empty(5, 'Todavía no hay envíos automáticos registrados.', 'inbox'); ?>
          <?php foreach ($autoLogs as $l):
              $lCli = $l['client_id'] ? ((($l['c_type'] ?? '') === 'empresa') ? ((string)$l['c_company'] ?: '—') : (trim(($l['c_first'] ?? '') . ' ' . ($l['c_last'] ?? '')) ?: '—')) : null; ?>
          <tr class="border-b border-secondary/10 hover:bg-neutral transition-colors">
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?php echo s(cs_datetime_es($l['created_at'])); ?></td>
            <td class="px-3 py-2 text-primary text-[12px]"><?php echo s((string)($l['tpl_name'] ?: '—')); ?></td>
            <td class="px-3 py-2 text-[12px]">
              <?php if ($lCli !== null): ?><span class="text-primary font-medium"><?php echo s($lCli); ?></span><?php endif; ?>
              <?php if ($l['recipient']): ?><p class="text-[11px] text-secondary"><?php echo s((string)$l['recipient']); ?></p><?php endif; ?>
              <?php if ($lCli === null && !$l['recipient']): ?><span class="text-secondary">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px] max-w-[280px] truncate" title="<?php echo s((string)($l['subject'] ?? '')); ?>"><?php echo s((string)($l['subject'] ?: '—')); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge($logStatuses, $l['status']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-comunicaciones">
(function () {
  if (window.__csComunicacionesInit) return;
  window.__csComunicacionesInit = true;

  var ACTION = function (a, tab) { return 'router.php?view=correduria_comunicaciones&action=' + a + '&tab=' + (tab || 'registro'); };
  function open(sel, initialFocus) { var m = document.querySelector(sel); if (m && window.CorePines) window.CorePines.openModal(m, { initialFocus: initialFocus }); }
  function closeAll() {
    ['cs-comm-log-modal', 'cs-comm-plan-modal', 'cs-tpl-modal', 'cs-tpl-preview-modal'].forEach(function (id) {
      var m = document.getElementById(id);
      if (m && window.CorePines) window.CorePines.closeModal(m);
    });
  }
  function reloadTab(tab) {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=correduria_comunicaciones&tab=' + tab, { target: '#main-content', swap: 'innerHTML' });
  }

  // ── Registro ──────────────────────────────────────────────────────────────
  window.csCommLogOpen  = function () { var f = document.getElementById('cs-comm-log-form');  if (f) { var cid = f.querySelector('[data-combo-id]'); var cin = f.querySelector('[data-combo-input]'); var pv = cid ? cid.value : '', pn = cin ? cin.value : ''; f.reset(); if (cid) cid.value = pv; if (cin) cin.value = pn; } open('#cs-comm-log-modal', '[name="channel"]'); };
  window.csCommPlanOpen = function () { var f = document.getElementById('cs-comm-plan-form'); if (f) { var cid = f.querySelector('[data-combo-id]'); var cin = f.querySelector('[data-combo-input]'); var pv = cid ? cid.value : '', pn = cin ? cin.value : ''; f.reset(); if (cid) cid.value = pv; if (cin) cin.value = pn; } open('#cs-comm-plan-modal', '[name="channel"]'); };

  window.csCommComplete = function (id, label) {
    csConfirm('Se marcará como <strong>completada</strong> la comunicación planificada <strong>' + label + '</strong>.', function () {
      csPost(ACTION('comm_status'), { id: id, status: 'completada' }, function (j) {
        if (j && j.ok) csReload('#cs-comm-region');
      });
    }, { title: '¿Completar comunicación?', okLabel: 'Sí, completar', danger: false });
  };

  window.csCommDelete = function (id, label) {
    csConfirm('Se eliminará definitivamente la comunicación <strong>' + label + '</strong> del historial.', function () {
      csPost(ACTION('comm_delete'), { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-comm-region');
      });
    }, { title: '¿Eliminar comunicación?' });
  };

  // ── Plantillas ────────────────────────────────────────────────────────────
  function tplSample() {
    var m = document.getElementById('cs-tpl-modal');
    try { return JSON.parse((m && m.getAttribute('data-sample')) || '{}'); } catch (e) { return {}; }
  }
  function tplRender(text, sample) {
    Object.keys(sample).forEach(function (k) { text = text.split('{{' + k + '}}').join(sample[k]); });
    return text;
  }
  function tplLivePreview() {
    var f = document.getElementById('cs-tpl-form');
    if (!f) return;
    var sample = tplSample();
    var subj = f.querySelector('[name=subject]').value;
    var body = f.querySelector('[name=body]').value;
    var es = document.getElementById('cs-tpl-live-subject');
    var eb = document.getElementById('cs-tpl-live-body');
    if (es) es.textContent = subj ? tplRender(subj, sample) : '(sin asunto)';
    if (eb) eb.textContent = tplRender(body, sample);
  }
  function tplFill(data) {
    var f = document.getElementById('cs-tpl-form');
    if (!f) return;
    f.reset();
    f.querySelector('[name=id]').value = data.id || 0;
    f.querySelector('[name=name]').value = data.name || '';
    f.querySelector('[name=channel]').value = data.channel || 'email';
    f.querySelector('[name=trigger_event]').value = data.trigger_event || 'manual';
    f.querySelector('[name=subject]').value = data.subject || '';
    f.querySelector('[name=body]').value = data.body || '';
    f.querySelector('[name=days_before]').value = (data.days_before === '' || data.days_before === undefined) ? '' : data.days_before;
    f.querySelector('input[type=checkbox][name=is_active]').checked = data.is_active === undefined ? true : !!Number(data.is_active);
    var t = document.getElementById('cs-tpl-modal-title');
    if (t) t.textContent = data.id ? 'Editar plantilla' : 'Nueva plantilla';
    tplLivePreview();
  }
  window.csTplNew = function () { tplFill({}); open('#cs-tpl-modal', '[name="name"]'); };

  window.csAutoDelete = function (id, name) {
    csConfirm('Se eliminará la automatización <strong>' + name + '</strong>. El histórico de envíos se conserva.', function () {
      csPost(ACTION('auto_delete', 'automatizaciones'), { id: id }, function (j) {
        if (j && j.ok) reloadTab('automatizaciones');
      });
    }, { title: '¿Eliminar automatización?' });
  };

  // Delegación global (sobrevive a swaps de HTMX)
  document.addEventListener('click', function (e) {
    var card = e.target.closest && e.target.closest('[data-tpl]');
    if (card) {
      var data = {};
      try { data = JSON.parse(card.getAttribute('data-tpl') || '{}'); } catch (err) {}
      if (e.target.closest('[data-tpl-edit]')) { tplFill(data); open('#cs-tpl-modal', '[name="name"]'); return; }
      if (e.target.closest('[data-tpl-preview]')) {
        var n = document.getElementById('cs-tpl-preview-name');
        var ps = document.getElementById('cs-tpl-preview-subject');
        var pb = document.getElementById('cs-tpl-preview-body');
        if (n)  n.textContent  = card.getAttribute('data-tpl-name') || '—';
        if (ps) ps.textContent = card.getAttribute('data-prev-subject') || '(sin asunto)';
        if (pb) pb.textContent = card.getAttribute('data-prev-body') || '';
        open('#cs-tpl-preview-modal');
        return;
      }
      if (e.target.closest('[data-tpl-test]')) {
        csConfirm('Se enviará una <strong>prueba</strong> de «' + (data.name || '') + '» con datos de ejemplo (queda en el registro como «Prueba»).', function () {
          csPost(ACTION('tpl_test', 'plantillas'), { id: data.id }, function (j) {
            if (j && j.ok) reloadTab('plantillas');
          });
        }, { title: '¿Enviar prueba?', okLabel: 'Sí, enviar', danger: false });
        return;
      }
      if (e.target.closest('[data-tpl-del]')) {
        csConfirm('Se eliminará la plantilla <strong>' + (data.name || '') + '</strong>. Las automatizaciones que la usen quedarán sin plantilla.', function () {
          csPost(ACTION('tpl_delete', 'plantillas'), { id: data.id }, function (j) {
            if (j && j.ok) reloadTab('plantillas');
          });
        }, { title: '¿Eliminar plantilla?' });
        return;
      }
    }

    // Insertar variable en el cuerpo (editor de plantillas)
    var vBtn = e.target.closest && e.target.closest('[data-var]');
    if (vBtn && vBtn.closest('#cs-tpl-form')) {
      var ta = document.querySelector('#cs-tpl-form [name=body]');
      if (ta) {
        var v = '{{' + vBtn.getAttribute('data-var') + '}}';
        var st = ta.selectionStart || 0, en = ta.selectionEnd || 0;
        ta.value = ta.value.slice(0, st) + v + ta.value.slice(en);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = st + v.length;
        tplLivePreview();
      }
    }
  });

  document.addEventListener('input', function (e) {
    if (e.target.closest && e.target.closest('#cs-tpl-form')) tplLivePreview();
  });

  document.addEventListener('change', function (e) {
    if (e.target.classList && e.target.classList.contains('cs-auto-toggle')) {
      var box = e.target;
      csPost(ACTION('auto_toggle', 'automatizaciones'), { id: box.value, active: box.checked ? 1 : 0 }, function (j) {
        if (!j || j.ok === false) { box.checked = !box.checked; return; }
        var knob = box.parentElement.querySelector('span > span');
        if (knob) knob.style.transform = 'translateX(' + (box.checked ? '14px' : '0') + ')';
      });
    }
  });

  document.addEventListener('submit', function (e) {
    var map = {
      'cs-comm-log-form':  ['comm_log', 'registro'],
      'cs-comm-plan-form': ['comm_schedule', 'registro'],
      'cs-tpl-form':       ['tpl_save', 'plantillas']
    };
    var act = map[e.target.id];
    if (!act) return;
    e.preventDefault();
    csPost(ACTION(act[0], act[1]), new FormData(e.target), function (j) {
      if (j && j.ok) {
        closeAll();
        if (act[1] === 'registro') csReload('#cs-comm-region'); else reloadTab(act[1]);
      }
    });
  });

  // Sincroniza los hidden cli/pol/sin del form de filtros tras cada swap de región
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg  = document.getElementById('cs-comm-region');
    var form = document.getElementById('cs-comm-filters');
    if (!reg || !form) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['cli', 'pol', 'sin'].forEach(function (k) {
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
<?php if ($tab === 'registro' && !empty($_GET['nuevo']) && cs_can('crear')): ?>
<script data-fragment-script="cs-comm-autopen">
setTimeout(function () { if (window.csCommLogOpen) window.csCommLogOpen(); }, 80);
</script>
<?php endif; ?>
