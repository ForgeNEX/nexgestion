<?php
/**
 * MOD-16 · CUMPLIMIENTO NORMATIVO DGSFP/RGPD.
 * Tab «Documentos»: registro de documentación normativa (IPID, cuestionarios,
 * adecuación, RGPD…) con KPIs, filtros, entrega, firma y adjuntos.
 * Tab «RGPD»: consentimientos de la cartera con acciones en bloque.
 * Tab «Registro DGSFP»: resumen de obligaciones del mediador con estado calculado.
 * ?partial=table re-renderiza #cs-cum-region · ?partial=rgpd re-renderiza #cs-rgpd-region.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

$flash   = $module_action_result ?? null;
$partial = (string)($_GET['partial'] ?? '');

$tab = (string)($_GET['tab'] ?? 'documentos');
if (!in_array($tab, ['documentos', 'rgpd', 'dgsfp'], true)) $tab = 'documentos';
if ($partial === 'table') $tab = 'documentos';
if ($partial === 'rgpd')  $tab = 'rgpd';

$scopeDoc = cs_role() === 'agente' ? ' AND EXISTS (SELECT 1 FROM cs_clients sc WHERE sc.id = d.client_id AND sc.agent_id = ' . cs_agent_id() . ')' : '';
$scopeCli = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';

// % RGPD sobre clientes activos (se usa en KPIs, tab RGPD y checklist DGSFP)
$rgpdTot = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo'{$scopeCli}")->fetchColumn();
$rgpdCon = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo' AND gdpr_consent = 1{$scopeCli}")->fetchColumn();
$rgpdPct = $rgpdTot > 0 ? (int)round($rgpdCon / $rgpdTot * 100) : 0;

// ═══════════════════════════════════════════════════════════════════════════
// TAB DOCUMENTOS · datos + región partial
// ═══════════════════════════════════════════════════════════════════════════
$regionHtml = '';
if ($tab === 'documentos') {
    [$where, $params, $chips] = cs_cum_filters($_GET);
    $sortCol = (string)($_GET['s'] ?? 'creado');
    $sortDir = (string)($_GET['d'] ?? 'desc');
    $orderBy = cs_sort_sql([
        'tipo' => 'd.doc_type', 'cliente' => 'd.client_name_cache', 'estado' => 'd.status',
        'entregado' => 'd.issued_date', 'firmado' => 'd.signed_date',
        'caducidad' => 'd.expiry_date', 'creado' => 'd.created_at',
    ], $sortCol, $sortDir, 'd.created_at');

    $perPage = cs_per_page();
    [$total, $page, $lastPage, $offset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_compliance_docs d WHERE {$where}", $params, $perPage);

    $st = $pdo->prepare("SELECT d.*, p.policy_number, f.original_name AS file_name
            FROM cs_compliance_docs d
            LEFT JOIN cs_polizas p ON p.id = d.policy_id
            LEFT JOIN cs_files f   ON f.id = d.file_id
            WHERE {$where} ORDER BY {$orderBy}, d.id DESC LIMIT {$perPage} OFFSET {$offset}");
    $st->execute($params);
    $rows = $st->fetchAll();

    // KPIs
    $kPend = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs d WHERE d.status = 'pendiente'{$scopeDoc}")->fetchColumn();
    $kEntr = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs d WHERE d.status = 'entregado'{$scopeDoc}")->fetchColumn();
    $kFirm = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs d WHERE d.status = 'firmado'{$scopeDoc}")->fetchColumn();
    $kCad  = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs d WHERE (d.status = 'caducado' OR (d.expiry_date IS NOT NULL AND date(d.expiry_date) <= '" . date('Y-m-d', strtotime('+30 days')) . "')){$scopeDoc}")->fetchColumn();

    $urlFn = fn(array $over = [], array $remove = []) => cs_qs('cumplimiento', $over + ['partial' => 'table', 'tab' => 'documentos'], $remove);
    $fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('cumplimiento', $over + ['tab' => 'documentos'], array_values(array_unique([...$remove, 'partial'])));

    ob_start();
    ?>
<div id="cs-cum-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'cumplimiento_pendientes', 'label' => 'Pendientes de entrega', 'value' => (string)$kPend, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['st' => 'pendiente', 'p' => 1], ['q','cli','pol','tp','fi','cad']),
          'hx' => ['get' => $urlFn(['st' => 'pendiente', 'p' => 1], ['q','cli','pol','tp','fi','cad']), 'target' => '#cs-cum-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cumplimiento_entregados', 'label' => 'Entregados sin firmar', 'value' => (string)$kEntr, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['st' => 'entregado', 'p' => 1], ['q','cli','pol','tp','fi','cad']),
          'hx' => ['get' => $urlFn(['st' => 'entregado', 'p' => 1], ['q','cli','pol','tp','fi','cad']), 'target' => '#cs-cum-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cumplimiento_firmados', 'label' => 'Firmados vigentes', 'value' => (string)$kFirm, 'tone' => 'success',
          'href' => $fallbackUrlFn(['st' => 'firmado', 'p' => 1], ['q','cli','pol','tp','fi','cad']),
          'hx' => ['get' => $urlFn(['st' => 'firmado', 'p' => 1], ['q','cli','pol','tp','fi','cad']), 'target' => '#cs-cum-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cumplimiento_caducados', 'label' => 'Caducados o caducan <30d', 'value' => (string)$kCad, 'tone' => 'danger',
          'href' => $fallbackUrlFn(['cad' => 'alerta', 'p' => 1], ['q','cli','pol','tp','st','fi']),
          'hx' => ['get' => $urlFn(['cad' => 'alerta', 'p' => 1], ['q','cli','pol','tp','st','fi']), 'target' => '#cs-cum-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'cumplimiento_rgpd_cobertura', 'label' => '% asegurados con RGPD', 'value' => $rgpdPct . ' %',
          'tone' => $rgpdPct >= 100 ? 'success' : 'warning', 'hint' => $rgpdCon . ' de ' . $rgpdTot . ' asegurados activos',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-cum-region', cs_url('cumplimiento', ['tab' => 'documentos'])); ?>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10">
          <tr>
            <?php
            echo cs_th('tipo', 'Documento', $sortCol, $sortDir, $urlFn, '#cs-cum-region');
            echo cs_th('cliente', 'Asegurado', $sortCol, $sortDir, $urlFn, '#cs-cum-region');
            echo cs_th_plain('Póliza');
            echo cs_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cs-cum-region');
            echo cs_th('entregado', 'Entregado', $sortCol, $sortDir, $urlFn, '#cs-cum-region');
            echo cs_th('firmado', 'Firmado', $sortCol, $sortDir, $urlFn, '#cs-cum-region');
            echo cs_th('caducidad', 'Caducidad', $sortCol, $sortDir, $urlFn, '#cs-cum-region');
            echo cs_th_plain('Fichero');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(9, 'No hay documentos de cumplimiento que coincidan con los filtros.', 'scale'); ?>
          <?php foreach ($rows as $d):
              $cliUrl = cs_url('cliente_detalle', ['id' => (int)$d['client_id']]);
              $tplUrl = 'router.php?view=correduria_cumplimiento&action=cum_template&type=' . rawurlencode($d['doc_type'])
                      . '&client_id=' . (int)$d['client_id'] . ($d['policy_id'] ? '&policy_id=' . (int)$d['policy_id'] : '');
              $payload = htmlspecialchars(json_encode([
                  'id' => (int)$d['id'], 'doc_type' => (string)$d['doc_type'], 'client_id' => (int)$d['client_id'],
                  'policy_id' => (int)$d['policy_id'], 'status' => (string)$d['status'],
                  'expiry_date' => (string)($d['expiry_date'] ?? ''), 'notes' => (string)($d['notes'] ?? ''),
              ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
          ?>
          <tr class="border-b border-secondary/10 hover:bg-neutral transition-colors">
            <td class="px-3 py-2"><?php echo cs_cum_type_chip($d['doc_type']); ?></td>
            <td class="px-3 py-2">
              <a href="<?php echo s($cliUrl); ?>" hx-get="<?php echo s($cliUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-primary hover:text-tertiary"><?php echo s((string)($d['client_name_cache'] ?: '#' . $d['client_id'])); ?></a>
            </td>
            <td class="px-3 py-2">
              <?php if ($d['policy_id']): $polUrl = cs_url('poliza_detalle', ['id' => (int)$d['policy_id']]); ?>
              <a href="<?php echo s($polUrl); ?>" hx-get="<?php echo s($polUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center gap-1 text-[12px] text-tertiary hover:underline">
                <i data-lucide="shield" class="w-3 h-3"></i><?php echo s((string)($d['policy_number'] ?: '#' . $d['policy_id'])); ?></a>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php echo cs_badge(cs_compliance_statuses(), $d['status']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?php echo cs_date_es($d['issued_date']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?php echo cs_date_es($d['signed_date']); ?></td>
            <td class="px-3 py-2"><?php echo cs_countdown_chip($d['expiry_date']); ?></td>
            <td class="px-3 py-2">
              <?php if ($d['file_id']): ?>
              <a href="router.php?view=correduria_cumplimiento&action=file_download&id=<?php echo (int)$d['file_id']; ?>" target="_blank"
                 class="inline-flex items-center gap-1 text-[11.5px] text-tertiary hover:underline max-w-[160px] truncate" title="<?php echo s((string)$d['file_name']); ?>">
                <i data-lucide="paperclip" class="w-3 h-3 shrink-0"></i><?php echo s((string)($d['file_name'] ?: 'adjunto')); ?></a>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($tplUrl); ?>" target="_blank"
                   class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Plantilla imprimible"><i data-lucide="printer" class="w-4 h-4"></i></a>
                <?php if (cs_can('gestionar')): ?>
                <?php if ($d['status'] !== 'firmado'): ?>
                <button type="button" onclick="csCumSend(<?php echo (int)$d['id']; ?>, '<?php echo s(addslashes((string)$d['client_name_cache'])); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Entregar al asegurado"><i data-lucide="send" class="w-4 h-4"></i></button>
                <button type="button" data-id="<?php echo (int)$d['id']; ?>" data-label="<?php echo s(cs_compliance_types()[$d['doc_type']] ?? $d['doc_type']); ?>" onclick="csCumOpenSign(this)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Registrar firma"><i data-lucide="pen-line" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <button type="button" data-doc="<?php echo $payload; ?>" onclick="csCumOpenEdit(this)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                <button type="button" data-id="<?php echo (int)$d['id']; ?>" data-label="<?php echo s((cs_compliance_types()[$d['doc_type']] ?? $d['doc_type']) . ' · ' . $d['client_name_cache']); ?>" onclick="csCumDelete(this)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-cum-region', 'documentos'); ?>
  </div>
</div>
    <?php
    $regionHtml = ob_get_clean();
    if ($partial === 'table') { echo $regionHtml; return; }
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB RGPD · datos + región partial
// ═══════════════════════════════════════════════════════════════════════════
$rgpdHtml = '';
if ($tab === 'rgpd') {
    $gWhere = ["c.deleted_at IS NULL", "c.status = 'activo'"]; $gParams = []; $gChips = [];
    $gq = trim((string)($_GET['q'] ?? ''));
    if ($gq !== '') {
        $gWhere[] = "(" . cs_sql_name_concat('c.first_name', 'c.last_name') . " LIKE ? OR c.company_name LIKE ? OR c.nif LIKE ? OR c.email LIKE ?)";
        $like = '%' . $gq . '%';
        array_push($gParams, $like, $like, $like, $like);
        $gChips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $gq];
    }
    $g = trim((string)($_GET['g'] ?? ''));
    if ($g === 'con')      { $gWhere[] = 'c.gdpr_consent = 1'; $gChips[] = ['k' => 'g', 'label' => 'Con consentimiento']; }
    elseif ($g === 'sin')  { $gWhere[] = 'c.gdpr_consent = 0'; $gChips[] = ['k' => 'g', 'label' => 'Sin consentimiento']; }
    if (cs_role() === 'agente') { $gWhere[] = 'c.agent_id = ?'; $gParams[] = cs_agent_id(); }
    $gWhereSql = implode(' AND ', $gWhere);

    $perPage = cs_per_page();
    [$gTotal, $gPage, $gLast, $gOffset] = cs_page_calc($pdo, "SELECT COUNT(*) FROM cs_clients c WHERE {$gWhereSql}", $gParams, $perPage);

    $st = $pdo->prepare("SELECT c.*,
            (SELECT d.status FROM cs_compliance_docs d WHERE d.client_id = c.id AND d.doc_type = 'consentimiento_rgpd' ORDER BY d.id DESC LIMIT 1) AS rgpd_doc_status,
            a.first_name AS ag_first, a.last_name AS ag_last
            FROM cs_clients c LEFT JOIN cs_agents a ON a.id = c.agent_id
            WHERE {$gWhereSql} ORDER BY c.gdpr_consent ASC, COALESCE(c.company_name, c.last_name) LIMIT {$perPage} OFFSET {$gOffset}");
    $st->execute($gParams);
    $gRows = $st->fetchAll();

    $gUrlFn = fn(array $over = [], array $remove = []) => cs_qs('cumplimiento', $over + ['partial' => 'rgpd', 'tab' => 'rgpd'], $remove);
    $gFallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('cumplimiento', $over + ['tab' => 'rgpd'], array_values(array_unique([...$remove, 'partial'])));

    ob_start();
    ?>
<div id="cs-rgpd-region" data-url="<?php echo s($gUrlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'rgpd_asegurados_activos', 'label' => 'Asegurados activos', 'value' => (string)$rgpdTot, 'tone' => 'neutral',
          'href' => $gFallbackUrlFn(['p' => 1], ['q','g']),
          'hx' => ['get' => $gUrlFn(['p' => 1], ['q','g']), 'target' => '#cs-rgpd-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'rgpd_consentimiento', 'label' => 'Con consentimiento', 'value' => (string)$rgpdCon, 'tone' => 'success',
          'href' => $gFallbackUrlFn(['g' => 'con', 'p' => 1], ['q']),
          'hx' => ['get' => $gUrlFn(['g' => 'con', 'p' => 1], ['q']), 'target' => '#cs-rgpd-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'rgpd_sin_consentimiento', 'label' => 'Sin consentimiento', 'value' => (string)($rgpdTot - $rgpdCon), 'tone' => 'danger',
          'href' => $gFallbackUrlFn(['g' => 'sin', 'p' => 1], ['q']),
          'hx' => ['get' => $gUrlFn(['g' => 'sin', 'p' => 1], ['q']), 'target' => '#cs-rgpd-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'rgpd_cobertura', 'label' => 'Cobertura RGPD', 'value' => $rgpdPct . ' %',
          'tone' => $rgpdPct >= 100 ? 'success' : 'warning', 'hint' => 'Objetivo: 100 % de la cartera activa',
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($gChips, $gUrlFn, '#cs-rgpd-region', cs_url('cumplimiento', ['tab' => 'rgpd'])); ?>

  <?php if (cs_can('gestionar')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionados</span>
    <span class="w-px h-4 bg-white/20"></span>
    <button type="button" onclick="csCumGrantOpen(csSelectedIds())" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
      <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Registrar consentimiento
    </button>
    <button type="button" onclick="csCumRevoke(csSelectedIds())" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
      <i data-lucide="shield-off" class="w-3.5 h-3.5"></i> Revocar
    </button>
  </div>
  <?php endif; ?>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral/40 border-b border-secondary/10">
          <tr>
            <?php if (cs_can('gestionar')): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-cs-check-all class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"></th><?php endif; ?>
            <?php
            echo cs_th_plain('Asegurado');
            echo cs_th_plain('NIF');
            echo cs_th_plain('Contacto');
            echo cs_th_plain('Agente');
            echo cs_th_plain('Consentimiento RGPD');
            echo cs_th_plain('Documento');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$gRows) echo cs_empty(8, 'No hay asegurados que coincidan con los filtros.', 'user-x'); ?>
          <?php foreach ($gRows as $c):
              $name = cs_client_name($c);
              $cliUrl = cs_url('cliente_detalle', ['id' => (int)$c['id']]); ?>
          <tr class="border-b border-secondary/10 hover:bg-neutral transition-colors">
            <?php if (cs_can('gestionar')): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$c['id']; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <a href="<?php echo s($cliUrl); ?>" hx-get="<?php echo s($cliUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="flex items-center gap-2 font-semibold text-primary hover:text-tertiary"><?php echo cs_avatar($name); ?><?php echo s($name); ?></a>
            </td>
            <td class="px-3 py-2 text-secondary font-mono text-[12px]"><?php echo s((string)$c['nif']); ?></td>
            <td class="px-3 py-2">
              <p class="text-[12px] text-primary"><?php echo s((string)$c['email']); ?></p>
              <p class="text-[11px] text-secondary"><?php echo s((string)$c['phone_mobile']); ?></p>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo s(trim(($c['ag_first'] ?? '') . ' ' . ($c['ag_last'] ?? '')) ?: '—'); ?></td>
            <td class="px-3 py-2">
              <?php if ((int)$c['gdpr_consent']): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="check-circle-2" class="w-3 h-3"></i>Sí · <?php echo cs_date_es($c['gdpr_consent_date']); ?></span>
              <?php else: ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="circle-alert" class="w-3 h-3"></i>No</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php echo $c['rgpd_doc_status'] !== null
                  ? cs_badge(cs_compliance_statuses(), $c['rgpd_doc_status'])
                  : '<span class="text-secondary text-xs">Sin documento</span>'; ?>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if (cs_can('gestionar')): ?>
                <button type="button" onclick="csCumRequest(<?php echo (int)$c['id']; ?>, '<?php echo s(addslashes($name)); ?>')"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Solicitar consentimiento"><i data-lucide="send" class="w-4 h-4"></i></button>
                <?php if (!(int)$c['gdpr_consent']): ?>
                <button type="button" onclick="csCumGrantOpen([<?php echo (int)$c['id']; ?>])"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Registrar consentimiento"><i data-lucide="shield-check" class="w-4 h-4"></i></button>
                <?php else: ?>
                <button type="button" onclick="csCumRevoke([<?php echo (int)$c['id']; ?>])"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Revocar consentimiento"><i data-lucide="shield-off" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php endif; ?>
                <a href="router.php?view=correduria_cumplimiento&action=cum_template&type=consentimiento_rgpd&client_id=<?php echo (int)$c['id']; ?>" target="_blank"
                   class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Plantilla de consentimiento"><i data-lucide="printer" class="w-4 h-4"></i></a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($gTotal, $gPage, $gLast, $gOffset, $perPage, $gUrlFn, '#cs-rgpd-region', 'asegurados'); ?>
  </div>
</div>
    <?php
    $rgpdHtml = ob_get_clean();
    if ($partial === 'rgpd') { echo $rgpdHtml; return; }
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB REGISTRO DGSFP · datos
// ═══════════════════════════════════════════════════════════════════════════
if ($tab === 'dgsfp') {
    $regNo  = (string)cs_setting_get('dgsfp_registration', '');
    $rcProf = (string)cs_setting_get('dgsfp_rc_policy', '');
    $finCap = (string)cs_setting_get('dgsfp_financial_capacity', '');

    $polTot = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas p WHERE p.deleted_at IS NULL AND p.status = 'activa'" . cs_scope_sql('p'))->fetchColumn();
    $polIpid = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas p WHERE p.deleted_at IS NULL AND p.status = 'activa'" . cs_scope_sql('p') . "
                                 AND EXISTS (SELECT 1 FROM cs_compliance_docs d WHERE d.policy_id = p.id AND d.doc_type IN ('ipid','dip') AND d.status = 'firmado')")->fetchColumn();
    $ipidPct = $polTot > 0 ? (int)round($polIpid / $polTot * 100) : 100;
    $nCaducados  = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs d WHERE d.status = 'caducado'{$scopeDoc}")->fetchColumn();
    $nPendientes = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs d WHERE d.status = 'pendiente'{$scopeDoc}")->fetchColumn();
}

// Listas para filtros y modales (solo en render completo)
$clientes = cs_clients_list();
$polizasSel = $pdo->query("SELECT id, client_id, policy_number, client_name_cache FROM cs_polizas WHERE deleted_at IS NULL ORDER BY policy_number")->fetchAll();

$polOptions = function (string $selId) use ($polizasSel): string {
    $h = '<select name="policy_id" id="' . s($selId) . '" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar póliza" class="' . s(ui_field_classes('select', 'sm')) . '"><option value="0">— Sin vincular —</option>';
    foreach ($polizasSel as $p) {
        $h .= '<option value="' . (int)$p['id'] . '" data-cli="' . (int)$p['client_id'] . '">' . s($p['policy_number'] . ' · ' . ($p['client_name_cache'] ?? '')) . '</option>';
    }
    return $h . '</select>';
};
$cliOptions = function (string $selId, bool $optional = false) use ($clientes): string {
    $h = '<select name="client_id" id="' . s($selId) . '" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar asegurado" class="' . s(ui_field_classes('select', 'sm')) . '">'
       . ($optional ? '<option value="0">— Sin asegurado (plantilla en blanco) —</option>' : '<option value="0">— Selecciona asegurado —</option>');
    foreach ($clientes as $c) $h .= '<option value="' . (int)$c['id'] . '">' . s(cs_client_name($c)) . '</option>';
    return $h . '</select>';
};
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if (cs_can('ver')) {
      $actions .= '<button type="button" onclick="csCumOpenTpl()"
          class="' . s(ui_button_classes('secondary', 'sm')) . ' inline-flex items-center gap-1.5">
          <i data-lucide="file-plus-2" class="w-3.5 h-3.5"></i>Generar plantilla</button>';
  }
  if ($tab === 'documentos' && cs_can('exportar')) {
      $actions .= cs_export_menu('router.php?view=correduria_cumplimiento&action=cum_export',
          array_intersect_key($_GET, array_flip(['q', 'cli', 'pol', 'tp', 'st', 'fi', 'cad'])));
  }
  if (cs_can('gestionar')) {
      $actions .= '<button type="button" onclick="csCumOpenNew()"
          class="' . s(ui_button_classes('primary', 'sm')) . ' inline-flex items-center gap-1.5">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo documento</button>';
  }
  echo cs_page_header('scale', 'Cumplimiento DGSFP', 'Documentación normativa IDD/RGPD y obligaciones del mediador · MOD-16', $actions);

  echo cs_tabs([
      'documentos' => ['label' => 'Documentos', 'icon' => 'files',        'url' => cs_url('cumplimiento', ['tab' => 'documentos'])],
      'rgpd'       => ['label' => 'RGPD',       'icon' => 'shield-check', 'url' => cs_url('cumplimiento', ['tab' => 'rgpd']), 'count' => $rgpdTot - $rgpdCon],
      'dgsfp'      => ['label' => 'Registro DGSFP', 'icon' => 'landmark', 'url' => cs_url('cumplimiento', ['tab' => 'dgsfp'])],
  ], $tab);
  ?>

  <?php if ($tab === 'documentos'): ?>
  <!-- Filtros (fuera de la región: no pierden foco al re-renderizar) -->
  <form id="cs-cum-filters" hx-get="<?php echo s(cs_url('cumplimiento', ['partial' => 'table', 'tab' => 'documentos'])); ?>"
        hx-target="#cs-cum-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_cumplimiento">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="tab" value="documentos">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por asegurado o notas…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="cli" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar asegurado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> max-w-[190px]">
      <option value="">Asegurado: todos</option>
      <?php foreach ($clientes as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo (int)($_GET['cli'] ?? 0) === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s(cs_client_name($c)); ?></option><?php endforeach; ?>
    </select>
    <select name="tp" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_compliance_types() as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
    </select>
    <select name="st" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_compliance_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['st'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="fi" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Fichero: todos</option>
      <option value="con" <?php echo ($_GET['fi'] ?? '') === 'con' ? 'selected' : ''; ?>>Con fichero</option>
      <option value="sin" <?php echo ($_GET['fi'] ?? '') === 'sin' ? 'selected' : ''; ?>>Sin fichero</option>
    </select>
    <select name="cad" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Caducidad: todas</option>
      <option value="prox" <?php echo ($_GET['cad'] ?? '') === 'prox' ? 'selected' : ''; ?>>Caducan en 30 días</option>
      <option value="cad" <?php echo ($_GET['cad'] ?? '') === 'cad' ? 'selected' : ''; ?>>Caducados</option>
      <option value="alerta" <?php echo ($_GET['cad'] ?? '') === 'alerta' ? 'selected' : ''; ?>>Caducados o caducan &lt;30d</option>
    </select>
  </form>

  <?php echo $regionHtml; ?>

  <?php elseif ($tab === 'rgpd'): ?>
  <!-- Filtros RGPD (fuera de la región) -->
  <form id="cs-rgpd-filters" hx-get="<?php echo s(cs_url('cumplimiento', ['partial' => 'rgpd', 'tab' => 'rgpd'])); ?>"
        hx-target="#cs-rgpd-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_cumplimiento">
    <input type="hidden" name="partial" value="rgpd">
    <input type="hidden" name="tab" value="rgpd">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por nombre, NIF o email…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="g" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Consentimiento: todos</option>
      <option value="con" <?php echo ($_GET['g'] ?? '') === 'con' ? 'selected' : ''; ?>>Con consentimiento</option>
      <option value="sin" <?php echo ($_GET['g'] ?? '') === 'sin' ? 'selected' : ''; ?>>Sin consentimiento</option>
    </select>
  </form>

  <?php echo $rgpdHtml; ?>

  <?php else: /* ── Tab Registro DGSFP ── */ ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 space-y-4">

      <!-- Datos registrales -->
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-3 border-b border-secondary/10 bg-neutral/20">
          <p class="text-[13px] font-bold text-primary flex items-center gap-2"><i data-lucide="landmark" class="w-4 h-4 text-tertiary"></i>Datos registrales del mediador</p>
          <span class="text-[10.5px] text-secondary">Real Decreto-ley 3/2020 · IDD</span>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-3 gap-3">
          <div class="bg-neutral rounded-lg p-3">
            <p class="text-[10.5px] uppercase tracking-wide font-semibold text-secondary mb-1">Nº registro DGSFP</p>
            <?php if ($regNo !== ''): ?>
            <p class="text-[15px] font-bold text-primary font-mono"><?php echo s($regNo); ?></p>
            <?php else: ?>
            <p class="text-[12.5px] font-semibold text-orange-600 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3.5 h-3.5"></i>No configurado</p>
            <?php endif; ?>
          </div>
          <div class="bg-neutral rounded-lg p-3">
            <p class="text-[10.5px] uppercase tracking-wide font-semibold text-secondary mb-1">RC profesional</p>
            <?php if ($rcProf !== ''): ?>
            <p class="text-[12.5px] font-semibold text-primary"><?php echo s($rcProf); ?></p>
            <?php else: ?>
            <p class="text-[12.5px] font-semibold text-orange-600 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3.5 h-3.5"></i>No configurada</p>
            <?php endif; ?>
          </div>
          <div class="bg-neutral rounded-lg p-3">
            <p class="text-[10.5px] uppercase tracking-wide font-semibold text-secondary mb-1">Capacidad financiera</p>
            <?php if ($finCap !== ''): ?>
            <p class="text-[12.5px] font-semibold text-primary"><?php echo s($finCap); ?></p>
            <?php else: ?>
            <p class="text-[12.5px] font-semibold text-orange-600 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3.5 h-3.5"></i>No configurada</p>
            <?php endif; ?>
          </div>
        </div>
        <?php if (cs_can('gestionar')): ?>
        <div class="px-4 pb-4">
          <details class="group">
            <summary class="cursor-pointer text-[12px] font-semibold text-tertiary hover:underline inline-flex items-center gap-1">
              <i data-lucide="pencil" class="w-3.5 h-3.5"></i>Editar datos registrales
            </summary>
            <form onsubmit="return csCumDgsfpSave(event)" class="mt-3 grid grid-cols-1 md:grid-cols-3 gap-3 bg-neutral rounded-lg p-3 border border-secondary/15">
              <div><?php echo cs_label('Nº registro DGSFP'); ?>
                <input type="text" name="settings[dgsfp_registration]" value="<?php echo s($regNo); ?>" placeholder="Ej. J-0000"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div><?php echo cs_label('Póliza de RC profesional'); ?>
                <input type="text" name="settings[dgsfp_rc_policy]" value="<?php echo s($rcProf); ?>" placeholder="Aseguradora · nº póliza · capital"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div><?php echo cs_label('Capacidad financiera'); ?>
                <input type="text" name="settings[dgsfp_financial_capacity]" value="<?php echo s($finCap); ?>" placeholder="Aval / seguro de caución · importe"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
              <div class="md:col-span-3 flex justify-end">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar</button>
              </div>
            </form>
          </details>
        </div>
        <?php endif; ?>
      </div>

      <!-- Checklist de obligaciones -->
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/20">
          <p class="text-[13px] font-bold text-primary flex items-center gap-2"><i data-lucide="clipboard-check" class="w-4 h-4 text-tertiary"></i>Checklist de obligaciones · estado calculado</p>
        </div>
        <div class="divide-y divide-secondary/10">
          <?php
          $checkRow = function (bool $ok, string $title, string $detail, ?string $url = null, string $urlLabel = 'Revisar') {
              $h = '<div class="flex items-start gap-3 px-4 py-3">';
              $h .= $ok
                  ? '<span class="w-6 h-6 rounded-full bg-emerald-50 border border-emerald-200 flex items-center justify-center shrink-0 mt-0.5"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600"></i></span>'
                  : '<span class="w-6 h-6 rounded-full bg-orange-50 border border-orange-200 flex items-center justify-center shrink-0 mt-0.5"><i data-lucide="triangle-alert" class="w-3.5 h-3.5 text-orange-500"></i></span>';
              $h .= '<div class="flex-1 min-w-0"><p class="text-[12.5px] font-semibold ' . ($ok ? 'text-primary' : 'text-orange-700') . '">' . s($title) . '</p>'
                  . '<p class="text-[11.5px] text-secondary mt-0.5">' . $detail . '</p></div>';
              if ($url !== null && !$ok) {
                  $h .= '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                          class="shrink-0 text-[11.5px] font-semibold text-tertiary hover:underline mt-1">' . s($urlLabel) . ' →</a>';
              }
              echo $h . '</div>';
          };
          $checkRow($regNo !== '', 'Inscripción en el registro administrativo de la DGSFP',
              $regNo !== '' ? 'Clave de inscripción consignada: <strong>' . s($regNo) . '</strong>.' : 'Consigna la clave de inscripción del mediador (obligatoria en toda la documentación y publicidad).');
          $checkRow($rcProf !== '', 'Seguro de responsabilidad civil profesional',
              $rcProf !== '' ? s($rcProf) : 'Acredita la póliza de RC profesional exigida al corredor (art. 157 RD-ley 3/2020).');
          $checkRow($finCap !== '', 'Capacidad financiera',
              $finCap !== '' ? s($finCap) : 'Acredita la capacidad financiera (4 % de las primas cobradas por cuenta de las aseguradoras).');
          $checkRow($polTot === 0 || $ipidPct >= 100, 'IPID/DIP firmado en pólizas activas',
              $polTot === 0 ? 'No hay pólizas activas en cartera.'
                  : '<strong>' . $polIpid . ' de ' . $polTot . '</strong> pólizas activas (' . $ipidPct . ' %) tienen IPID o DIP firmado.',
              cs_url('cumplimiento', ['tab' => 'documentos', 'tp' => 'ipid']));
          $checkRow($rgpdPct >= 100, 'Consentimientos RGPD de la cartera activa',
              '<strong>' . $rgpdCon . ' de ' . $rgpdTot . '</strong> asegurados activos (' . $rgpdPct . ' %) con consentimiento registrado.',
              cs_url('cumplimiento', ['tab' => 'rgpd', 'g' => 'sin']));
          $checkRow($nCaducados === 0, 'Documentos normativos caducados',
              $nCaducados === 0 ? 'Ningún documento caducado.' : '<strong>' . $nCaducados . '</strong> documento(s) caducados pendientes de renovar.',
              cs_url('cumplimiento', ['tab' => 'documentos', 'cad' => 'cad']));
          $checkRow($nPendientes === 0, 'Documentos pendientes de entrega',
              $nPendientes === 0 ? 'Toda la documentación generada está entregada.' : '<strong>' . $nPendientes . '</strong> documento(s) sin entregar al asegurado.',
              cs_url('cumplimiento', ['tab' => 'documentos', 'st' => 'pendiente']));
          ?>
        </div>
      </div>
    </div>

    <div class="space-y-4">
      <!-- Accesos rápidos -->
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="zap" class="w-3.5 h-3.5 text-tertiary"></i>Accesos rápidos</p>
        </div>
        <div class="p-2">
          <?php
          $quick = [
              ['file-clock',   'Documentos pendientes de entrega', cs_url('cumplimiento', ['tab' => 'documentos', 'st' => 'pendiente'])],
              ['file-warning', 'Caducados o caducan en 30 días',   cs_url('cumplimiento', ['tab' => 'documentos', 'cad' => 'alerta'])],
              ['shield-off',   'Asegurados sin consentimiento RGPD', cs_url('cumplimiento', ['tab' => 'rgpd', 'g' => 'sin'])],
              ['files',        'Todo el registro documental',      cs_url('cumplimiento', ['tab' => 'documentos'])],
              ['settings',     'Ajustes del CRM',                  cs_url('ajustes')],
          ];
          foreach ($quick as [$qi, $ql, $qu]): ?>
          <a href="<?php echo s($qu); ?>" hx-get="<?php echo s($qu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="flex items-center gap-2.5 px-2.5 py-2 rounded-lg hover:bg-tertiary/10 text-[12.5px] text-primary transition-colors">
            <i data-lucide="<?php echo s($qi); ?>" class="w-4 h-4 text-tertiary"></i><?php echo s($ql); ?>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-secondary ml-auto"></i>
          </a>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Marco normativo -->
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="book-open" class="w-3.5 h-3.5 text-tertiary"></i>Marco normativo del corredor</p>
        </div>
        <ul class="p-3.5 space-y-2">
          <?php foreach ([
              'Real Decreto-ley 3/2020 — distribución de seguros (transposición IDD): análisis objetivo, información precontractual y documento de adecuación.',
              'Reglamento de Ejecución (UE) 2017/1469 — formato normalizado del IPID.',
              'RGPD (UE) 2016/679 y LOPDGDD 3/2018 — consentimiento y derechos de los interesados.',
              'Ley 50/1980 de Contrato de Seguro — deber de declaración del riesgo (art. 10) y oposición a la prórroga (art. 22).',
              'Supervisión: Dirección General de Seguros y Fondos de Pensiones (DGSFP).',
          ] as $norm): ?>
          <li class="flex items-start gap-2 text-[11.5px] text-secondary leading-snug">
            <i data-lucide="scale" class="w-3.5 h-3.5 text-secondary shrink-0 mt-0.5"></i><?php echo s($norm); ?>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if (cs_can('gestionar')): ?>
  <!-- Modal alta/edición de documento -->
  <div id="cs-cum-save-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csCumCloseModals()">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 max-w-xl w-full p-5 my-10">
      <div class="flex items-center justify-between mb-4">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="scale" class="w-4 h-4 text-tertiary"></i><span id="cs-cum-save-title">Nuevo documento</span></p>
        <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form id="cs-cum-save-form" onsubmit="return csCumSaveSubmit(event)" class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <input type="hidden" name="id" value="0">
        <div><?php echo cs_label('Tipo de documento', true); ?>
          <select name="doc_type" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_compliance_types() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
          </select></div>
        <div><?php echo cs_label('Estado'); ?>
          <select name="status" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_compliance_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select></div>
        <div><?php echo cs_label('Asegurado', true); ?><?php echo $cliOptions('cs-cum-save-cli'); ?></div>
        <div><?php echo cs_label('Póliza (opcional)'); ?><?php echo $polOptions('cs-cum-save-pol'); ?></div>
        <div><?php echo cs_label('Fecha de caducidad'); ?><input type="date" name="expiry_date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div class="md:col-span-2"><?php echo cs_label('Notas'); ?><textarea name="notes" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
        <div class="md:col-span-2">
          <p class="text-[12.5px] font-semibold text-secondary mb-1">Adjunto opcional</p>
          <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"
                 data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false"
                 data-core-filepond-max-files="1" data-core-filepond-max-file-size="20MB"
                 data-core-filepond-allow-image-preview="false" data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"
                 data-core-filepond-label-idle="Arrastra el archivo aquí o <span class='filepond--label-action'>explora tu equipo</span>"
                 data-core-filepond-expected-types="PDF, JPG, PNG, DOCX, XLSX, CSV o TXT" aria-describedby="cs-cum-file-help">
          <p class="text-[11px] text-secondary mt-1" id="cs-cum-file-help">PDF, JPG, JPEG, PNG, DOCX, XLSX, CSV o TXT · máx. 20 MB</p>
        </div>
        <div class="md:col-span-2 flex justify-end gap-2 pt-2 border-t border-secondary/10">
          <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal firma -->
  <div id="cs-cum-sign-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csCumCloseModals()">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 max-w-md w-full p-5 my-16">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="pen-line" class="w-4 h-4 text-emerald-600"></i>Registrar firma</p>
        <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-3">Documento: <strong id="cs-cum-sign-label" class="text-primary"></strong>. Si es un consentimiento RGPD se sincronizará la ficha del asegurado.</p>
      <form id="cs-cum-sign-form" onsubmit="return csCumSignSubmit(event)" class="grid grid-cols-1 gap-3">
        <input type="hidden" name="id" value="0">
        <div><?php echo cs_label('Fecha de firma', true); ?><input type="date" name="signed_date" required value="<?php echo date('Y-m-d'); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Firmante'); ?><input type="text" name="signer" maxlength="120" placeholder="Nombre de quien firma (opcional)" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div class="flex justify-end gap-2 pt-2 border-t border-secondary/10">
          <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><i data-lucide="pen-line" class="w-3.5 h-3.5"></i>Firmar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal consentimiento RGPD en bloque -->
  <div id="cs-cum-grant-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csCumCloseModals()">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 max-w-md w-full p-5 my-16">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="shield-check" class="w-4 h-4 text-emerald-600"></i>Registrar consentimiento RGPD</p>
        <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-3">Se marcará el consentimiento en <strong id="cs-cum-grant-count" class="text-primary">0</strong> asegurado(s) y se creará/actualizará su documento de consentimiento como firmado.</p>
      <form id="cs-cum-grant-form" onsubmit="return csCumGrantSubmit(event)" class="grid grid-cols-1 gap-3">
        <div><?php echo cs_label('Fecha del consentimiento', true); ?><input type="date" name="date" required value="<?php echo date('Y-m-d'); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div class="flex justify-end gap-2 pt-2 border-t border-secondary/10">
          <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><i data-lucide="shield-check" class="w-3.5 h-3.5"></i>Registrar</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- Modal generar plantilla -->
  <div id="cs-cum-tpl-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csCumCloseModals()">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 max-w-md w-full p-5 my-16">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="file-plus-2" class="w-4 h-4 text-tertiary"></i>Generar plantilla normativa</p>
        <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-3">Abre el documento imprimible con los datos del asegurado y la póliza seleccionados (o en blanco para rellenar a mano).</p>
      <form id="cs-cum-tpl-form" onsubmit="return csCumTplSubmit(event)" class="grid grid-cols-1 gap-3">
        <div><?php echo cs_label('Tipo de documento', true); ?>
          <select name="type" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_compliance_types() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
          </select></div>
        <div><?php echo cs_label('Asegurado'); ?><?php echo $cliOptions('cs-cum-tpl-cli', true); ?></div>
        <div><?php echo cs_label('Póliza (opcional)'); ?><?php echo $polOptions('cs-cum-tpl-pol'); ?></div>
        <div class="flex justify-end gap-2 pt-2 border-t border-secondary/10">
          <button type="button" onclick="csCumCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><i data-lucide="printer" class="w-3.5 h-3.5"></i>Generar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-cumplimiento">
(function () {
  if (window.__csCumplimientoInit) return;
  window.__csCumplimientoInit = true;

  var ACTION = function (a) { return 'router.php?view=correduria_cumplimiento&action=' + a; };
  var MODALS = ['cs-cum-save-modal', 'cs-cum-sign-modal', 'cs-cum-grant-modal', 'cs-cum-tpl-modal'];

  function resetCumForm(form) {
    if (!form) return;
    form.reset();
    if (window.CoreFilePond) window.CoreFilePond.remount(form);
  }
  function setCumFormValue(form, name, value) {
    var field = form && form.elements.namedItem(name);
    if (!field) return;
    field.value = value == null ? '' : String(value);
    if (field instanceof HTMLSelectElement && window.CoreSelect) window.CoreSelect.setValue(field, field.value);
  }

  window.csCumCloseModals = function () {
    MODALS.forEach(function (id) { var m = document.getElementById(id); if (m) m.classList.add('hidden'); });
  };
  function show(id) { var m = document.getElementById(id); if (m) m.classList.remove('hidden'); }

  // ── Documentos ─────────────────────────────────────────────────────────────
  window.csCumOpenNew = function () {
    var f = document.getElementById('cs-cum-save-form');
    if (!f) return csToast('No tienes permiso para gestionar documentos.', 'error');
    resetCumForm(f);
    f.elements.id.value = 0;
    window.setTimeout(function () { setCumFormValue(f, 'status', 'pendiente'); }, 0);
    var t = document.getElementById('cs-cum-save-title'); if (t) t.textContent = 'Nuevo documento';
    show('cs-cum-save-modal');
  };

  window.csCumOpenEdit = function (btn) {
    var d = JSON.parse(btn.getAttribute('data-doc'));
    var f = document.getElementById('cs-cum-save-form');
    if (!f) return;
    resetCumForm(f);
    f.elements.id.value = d.id;
    f.elements.expiry_date.value = d.expiry_date || '';
    f.elements.notes.value = d.notes || '';
    window.setTimeout(function () {
      setCumFormValue(f, 'doc_type', d.doc_type || 'otros');
      setCumFormValue(f, 'status', d.status || 'pendiente');
      setCumFormValue(f, 'client_id', d.client_id || 0);
      setCumFormValue(f, 'policy_id', d.policy_id || 0);
    }, 0);
    var t = document.getElementById('cs-cum-save-title'); if (t) t.textContent = 'Editar documento #' + d.id;
    show('cs-cum-save-modal');
  };

  window.csCumSaveSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    if (!parseInt(f.elements.client_id.value, 10)) { csToast('Selecciona el asegurado del documento.', 'error'); return false; }
    csPost(ACTION('cum_save'), new FormData(f), function (j) {
      if (j && j.ok) { csCumCloseModals(); resetCumForm(f); csReload('#cs-cum-region'); }
    });
    return false;
  };

  window.csCumSend = function (id, name) {
    csConfirm('Se marcará el documento como <strong>entregado</strong> a ' + (name || 'el asegurado') +
      ' y se registrará la comunicación (plantilla de email si existe).', function () {
      csPost(ACTION('cum_send'), { id: id }, function (j) { if (j && j.ok) csReload('#cs-cum-region'); });
    }, { title: '¿Entregar documento?', danger: false, okLabel: 'Sí, entregar' });
  };

  window.csCumOpenSign = function (btn) {
    var f = document.getElementById('cs-cum-sign-form');
    if (!f) return;
    f.reset();
    f.elements.id.value = btn.getAttribute('data-id');
    var l = document.getElementById('cs-cum-sign-label');
    if (l) l.textContent = btn.getAttribute('data-label') || '';
    show('cs-cum-sign-modal');
  };

  window.csCumSignSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    csPost(ACTION('cum_sign'), new FormData(f), function (j) {
      if (j && j.ok) { csCumCloseModals(); csReload('#cs-cum-region'); }
    });
    return false;
  };

  window.csCumDelete = function (btn) {
    var id = btn.getAttribute('data-id'), label = btn.getAttribute('data-label');
    csConfirm('Se eliminará definitivamente el registro <strong>' + label + '</strong> (quedará rastro en auditoría; el fichero adjunto se conserva).', function () {
      csPost(ACTION('cum_delete'), { id: id }, function (j) { if (j && j.ok) csReload('#cs-cum-region'); });
    }, { title: '¿Eliminar documento?' });
  };

  // ── Plantillas ─────────────────────────────────────────────────────────────
  window.csCumOpenTpl = function () {
    var f = document.getElementById('cs-cum-tpl-form');
    if (f) f.reset();
    show('cs-cum-tpl-modal');
  };
  window.csCumTplSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    var url = ACTION('cum_template') + '&type=' + encodeURIComponent(f.elements.type.value);
    var cli = parseInt(f.elements.client_id.value, 10);
    var pol = parseInt(f.elements.policy_id.value, 10);
    if (cli) url += '&client_id=' + cli;
    if (pol) url += '&policy_id=' + pol;
    window.open(url, '_blank');
    csCumCloseModals();
    return false;
  };

  // ── RGPD ───────────────────────────────────────────────────────────────────
  window.csCumGrantOpen = function (ids) {
    ids = (ids || []).filter(Boolean);
    if (!ids.length) return csToast('Selecciona al menos un asegurado.', 'error');
    var f = document.getElementById('cs-cum-grant-form');
    if (!f) return;
    f.dataset.ids = JSON.stringify(ids);
    var c = document.getElementById('cs-cum-grant-count');
    if (c) c.textContent = ids.length;
    show('cs-cum-grant-modal');
  };
  window.csCumGrantSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    var ids = JSON.parse(f.dataset.ids || '[]');
    csPost(ACTION('cum_gdpr_bulk'), { op: 'grant', date: f.elements.date.value, ids: ids }, function (j) {
      if (j && j.ok) { csCumCloseModals(); csReload('#cs-rgpd-region'); }
    });
    return false;
  };
  window.csCumRevoke = function (ids) {
    ids = (ids || []).filter(Boolean);
    if (!ids.length) return csToast('Selecciona al menos un asegurado.', 'error');
    csConfirm('Se revocará el consentimiento RGPD de <strong>' + ids.length + '</strong> asegurado(s) y su documento volverá a estado pendiente.', function () {
      csPost(ACTION('cum_gdpr_bulk'), { op: 'revoke', ids: ids }, function (j) {
        if (j && j.ok) csReload('#cs-rgpd-region');
      });
    }, { title: '¿Revocar consentimiento?' });
  };
  window.csCumRequest = function (clientId, name) {
    csConfirm('Se enviará la solicitud de consentimiento RGPD a <strong>' + name + '</strong> y su documento quedará como entregado.', function () {
      csPost(ACTION('cum_send'), { op: 'request_gdpr', client_id: clientId }, function (j) {
        if (j && j.ok) csReload('#cs-rgpd-region');
      });
    }, { title: '¿Solicitar consentimiento?', danger: false, okLabel: 'Sí, solicitar' });
  };

  // ── Registro DGSFP ─────────────────────────────────────────────────────────
  window.csCumDgsfpSave = function (ev) {
    ev.preventDefault();
    csPost(ACTION('settings_save'), new FormData(ev.target), function (j) {
      if (j && j.ok && window.htmx) {
        htmx.ajax('GET', 'router.php?view=correduria_cumplimiento&tab=dgsfp', { target: '#main-content', swap: 'innerHTML' });
      }
    });
    return false;
  };
})();
</script>
