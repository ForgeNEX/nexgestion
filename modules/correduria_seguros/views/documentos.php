<?php
/**
 * MOD-09 · GESTIÓN DOCUMENTAL — repositorio central de documentos.
 * KPIs clicables · búsqueda en tiempo real · filtros con chips · tabla
 * ordenable con icono por tipo, vínculos, caducidad y toggle de portal ·
 * subida drag-and-drop en slide-over · versionado · bulk · export.
 * ?partial=table re-renderiza solo #cs-doc-region (el input no pierde el foco).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_documentos.php';

$flash = $module_action_result ?? null;
cs_require('ver');
$partial = ($_GET['partial'] ?? '') === 'table';

[$where, $params, $chips] = cs_doc_filters($_GET);
// Filtro extra de visibilidad en portal (mismo criterio en doc_export)
$vis = (string)($_GET['vis'] ?? '');
if ($vis === '1' || $vis === '0') {
    $where .= ' AND f.is_client_visible = ' . (int)$vis;
    $chips[] = ['k' => 'vis', 'label' => $vis === '1' ? 'Visibles en portal' : 'Ocultos del portal'];
}

$sortCol = (string)($_GET['s'] ?? 'subido');
$sortDir = (string)($_GET['d'] ?? 'desc');
$orderBy = cs_sort_sql([
    'titulo'    => 'f.original_name',
    'tipo'      => 'd.document_type',
    'tam'       => 'f.size_kb',
    'caducidad' => "COALESCE(d.expiry_date, '9999-12-31')",
    'subido'    => 'd.created_at',
], $sortCol, $sortDir, 'd.created_at');

$perPage = cs_per_page();
[$total, $page, $lastPage, $offset] = cs_page_calc($pdo, 'SELECT COUNT(*) FROM ' . cs_doc_from() . " WHERE {$where}", $params, $perPage);

$st = $pdo->prepare('SELECT d.*, f.original_name, f.stored_name, f.mime_type, f.size_kb, f.is_client_visible,
        u.name AS uploader, p.policy_number, sx.claim_number,
        cl.client_type AS cl_type, cl.first_name AS cl_first, cl.last_name AS cl_last, cl.company_name AS cl_company,
        (SELECT COUNT(*) FROM cs_documents ch WHERE ch.parent_document_id = d.id AND ch.deleted_at IS NULL) AS n_children
        FROM ' . cs_doc_from() . " WHERE {$where} ORDER BY {$orderBy}, d.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$rows = $st->fetchAll();

// KPIs
$kTotal = (int)$pdo->query('SELECT COUNT(*) FROM cs_documents WHERE deleted_at IS NULL')->fetchColumn();
$kProx  = (int)$pdo->query("SELECT COUNT(*) FROM cs_documents WHERE deleted_at IS NULL AND expiry_date IS NOT NULL
                            AND date(expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'")->fetchColumn();
$kCad   = (int)$pdo->query("SELECT COUNT(*) FROM cs_documents WHERE deleted_at IS NULL AND expiry_date IS NOT NULL
                            AND date(expiry_date) < CURRENT_DATE")->fetchColumn();
$kVis   = (int)$pdo->query('SELECT COUNT(*) FROM cs_documents d JOIN cs_files f ON f.id = d.file_id
                            WHERE d.deleted_at IS NULL AND f.is_client_visible = 1')->fetchColumn();
$kMes   = (int)$pdo->query("SELECT COUNT(*) FROM cs_documents WHERE deleted_at IS NULL
                            AND substr(created_at, 1, 7) = '" . date('Y-m') . "'")->fetchColumn();

$urlFn = fn(array $over = [], array $remove = []) => cs_qs('documentos', $over + ['partial' => 'table'], $remove);
$fallbackUrlFn = fn(array $over = [], array $remove = []) => cs_qs('documentos', $over, array_values(array_unique([...$remove, 'partial'])));

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start();
?>
<div id="cs-doc-region" data-url="<?php echo s($urlFn()); ?>">
  <?php
  $coreKpis = [
      [
          'id' => 'documentos_total', 'label' => 'Documentos', 'value' => (string)$kTotal, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['p' => 1], ['q','tp','cli','pol','sin','cad','vis','from','to']),
          'hx' => ['get' => $urlFn(['p' => 1], ['q','tp','cli','pol','sin','cad','vis','from','to']), 'target' => '#cs-doc-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'documentos_caducan_30_dias', 'label' => 'Caducan en 30 días', 'value' => (string)$kProx, 'tone' => 'warning',
          'href' => $fallbackUrlFn(['cad' => 'prox', 'p' => 1], ['vis','from','to']),
          'hx' => ['get' => $urlFn(['cad' => 'prox', 'p' => 1], ['vis','from','to']), 'target' => '#cs-doc-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'documentos_caducados', 'label' => 'Caducados', 'value' => (string)$kCad, 'tone' => 'danger',
          'href' => $fallbackUrlFn(['cad' => 'cad', 'p' => 1], ['vis','from','to']),
          'hx' => ['get' => $urlFn(['cad' => 'cad', 'p' => 1], ['vis','from','to']), 'target' => '#cs-doc-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'documentos_visibles_portal', 'label' => 'Visibles en portal', 'value' => (string)$kVis, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['vis' => '1', 'p' => 1], ['cad','from','to']),
          'hx' => ['get' => $urlFn(['vis' => '1', 'p' => 1], ['cad','from','to']), 'target' => '#cs-doc-region', 'swap' => 'outerHTML'],
      ],
      [
          'id' => 'documentos_subidos_mes', 'label' => 'Subidos este mes', 'value' => (string)$kMes, 'tone' => 'neutral',
          'href' => $fallbackUrlFn(['from' => date('Y-m-01'), 'p' => 1], ['cad','vis','to']),
          'hx' => ['get' => $urlFn(['from' => date('Y-m-01'), 'p' => 1], ['cad','vis','to']), 'target' => '#cs-doc-region', 'swap' => 'outerHTML'],
      ],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; unset($coreKpiCard, $coreKpis); ?>
  </div>

  <?php echo cs_chips($chips, $urlFn, '#cs-doc-region', cs_url('documentos')); ?>

  <?php if (cs_can('editar')): ?>
  <div id="cs-bulk-bar" class="hidden mb-3 flex flex-wrap items-center gap-2 bg-slate-900 text-white rounded-lg px-3.5 py-2.5">
    <span class="text-[12px] font-medium"><span id="cs-bulk-count">0</span> seleccionados</span>
    <span class="w-px h-4 bg-white/20"></span>
    <select id="cs-doc-bulk-vis" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Visibilidad portal…</option>
      <option value="1">Mostrar en portal</option>
      <option value="0">Ocultar del portal</option>
    </select>
    <select id="cs-doc-bulk-type" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar tipo…</option>
      <?php foreach (cs_document_types() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <?php if (cs_can('editar')): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-cs-check-all class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"></th><?php endif; ?>
            <?php
            echo cs_th('titulo', 'Documento', $sortCol, $sortDir, $urlFn, '#cs-doc-region');
            echo cs_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#cs-doc-region');
            echo cs_th_plain('Vinculado a');
            echo cs_th('tam', 'Fichero', $sortCol, $sortDir, $urlFn, '#cs-doc-region');
            echo cs_th('caducidad', 'Caducidad', $sortCol, $sortDir, $urlFn, '#cs-doc-region');
            echo cs_th_plain('Portal');
            echo cs_th('subido', 'Subido', $sortCol, $sortDir, $urlFn, '#cs-doc-region');
            echo cs_th_plain('Acciones', 'right');
            ?>
          </tr>
        </thead>
        <tbody data-auto-animate="1">
          <?php if (!$rows) echo cs_empty(9, 'No hay documentos que coincidan con los filtros.', 'folder-x'); ?>
          <?php foreach ($rows as $d):
              $dt  = cs_document_types()[$d['document_type']] ?? cs_document_types()['otro'];
              $kb  = (int)$d['size_kb'];
              $sizeTxt = $kb >= 1024 ? number_format($kb / 1024, 1, ',', '.') . ' MB' : $kb . ' KB';
              $ext = strtoupper((string)pathinfo((string)$d['stored_name'], PATHINFO_EXTENSION)) ?: '—';
              $clientName = $d['client_id'] ? (($d['cl_type'] ?? '') === 'empresa' ? (string)$d['cl_company'] : trim(($d['cl_first'] ?? '') . ' ' . ($d['cl_last'] ?? ''))) : '';
              $dlUrl = 'router.php?view=correduria_documentos&action=doc_download&id=' . (int)$d['id'];
              $payload = htmlspecialchars(json_encode([
                  'id' => (int)$d['id'], 'title' => (string)$d['original_name'], 'document_type' => (string)$d['document_type'],
                  'client_id' => (int)$d['client_id'], 'policy_id' => (int)$d['policy_id'], 'siniestro_id' => (int)$d['siniestro_id'],
                  'expiry_date' => (string)($d['expiry_date'] ?? ''), 'is_client_visible' => (int)$d['is_client_visible'],
                  'notes' => (string)($d['notes'] ?? ''),
              ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
          ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <?php if (cs_can('editar')): ?><td class="px-3 py-2"><input type="checkbox" class="cs-row-check <?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" value="<?php echo (int)$d['id']; ?>"></td><?php endif; ?>
            <td class="px-3 py-2">
              <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
                  <i data-lucide="<?php echo s($dt['icon']); ?>" class="w-4 h-4 text-indigo-600"></i>
                </span>
                <div class="min-w-0">
                  <p class="font-semibold text-primary truncate max-w-[280px]" title="<?php echo s((string)$d['original_name']); ?>">
                    <?php echo s((string)$d['original_name']); ?>
                    <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?> ml-1">v<?php echo (int)$d['version']; ?></span>
                    <?php if ((int)$d['n_children'] > 0): ?>
                    <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?> ml-1">sustituido</span>
                    <?php endif; ?>
                  </p>
                  <?php if (!empty($d['notes'])): ?><p class="text-[11px] text-secondary truncate max-w-[280px]"><?php echo s((string)$d['notes']); ?></p><?php endif; ?>
                </div>
              </div>
            </td>
            <td class="px-3 py-2"><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="<?php echo s($dt['icon']); ?>" class="w-3.5 h-3.5 text-indigo-500"></i><?php echo s($dt['label']); ?></span></td>
            <td class="px-3 py-2">
              <div class="flex flex-col gap-0.5">
                <?php if ($d['client_id']): $cu = cs_url('cliente_detalle', ['id' => (int)$d['client_id']]); ?>
                <a href="<?php echo s($cu); ?>" hx-get="<?php echo s($cu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="inline-flex items-center gap-1 text-[11.5px] text-indigo-600 hover:underline"><i data-lucide="user" class="w-3 h-3"></i><?php echo s($clientName ?: '#' . (int)$d['client_id']); ?></a>
                <?php endif; ?>
                <?php if ($d['policy_id']): $pu = cs_url('poliza_detalle', ['id' => (int)$d['policy_id']]); ?>
                <a href="<?php echo s($pu); ?>" hx-get="<?php echo s($pu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="inline-flex items-center gap-1 text-[11.5px] text-indigo-600 hover:underline"><i data-lucide="shield" class="w-3 h-3"></i><?php echo s((string)($d['policy_number'] ?: '#' . (int)$d['policy_id'])); ?></a>
                <?php endif; ?>
                <?php if ($d['siniestro_id']): $su = cs_url('siniestro_detalle', ['id' => (int)$d['siniestro_id']]); ?>
                <a href="<?php echo s($su); ?>" hx-get="<?php echo s($su); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="inline-flex items-center gap-1 text-[11.5px] text-indigo-600 hover:underline"><i data-lucide="triangle-alert" class="w-3 h-3"></i><?php echo s((string)($d['claim_number'] ?: '#' . (int)$d['siniestro_id'])); ?></a>
                <?php endif; ?>
                <?php if (!$d['client_id'] && !$d['policy_id'] && !$d['siniestro_id']): ?><span class="text-secondary text-xs">—</span><?php endif; ?>
              </div>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <p class="text-[12px] text-primary font-medium"><?php echo s($sizeTxt); ?></p>
              <p class="text-[10.5px] text-secondary"><?php echo s($ext); ?></p>
            </td>
            <td class="px-3 py-2"><?php echo cs_countdown_chip($d['expiry_date'] ?? null); ?></td>
            <td class="px-3 py-2">
              <?php if (cs_can('editar')): ?>
              <button type="button" onclick="csDocToggleVis(<?php echo (int)$d['id']; ?>, <?php echo $d['is_client_visible'] ? 0 : 1; ?>)"
                      class="relative inline-flex h-5 w-9 items-center rounded-full transition-colors <?php echo $d['is_client_visible'] ? 'bg-emerald-500' : 'bg-slate-300'; ?>"
                      title="<?php echo $d['is_client_visible'] ? 'Visible en el portal del asegurado — clic para ocultar' : 'Oculto del portal — clic para mostrar'; ?>">
                <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform <?php echo $d['is_client_visible'] ? 'translate-x-4' : 'translate-x-0.5'; ?>"></span>
              </button>
              <?php else: ?>
              <span class="text-[11px] font-medium <?php echo $d['is_client_visible'] ? 'text-emerald-600' : 'text-slate-400'; ?>"><?php echo $d['is_client_visible'] ? 'Sí' : 'No'; ?></span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <p class="text-[12px] text-primary"><?php echo s((string)($d['uploader'] ?: '—')); ?></p>
              <p class="text-[10.5px] text-secondary" title="<?php echo s(cs_datetime_es($d['created_at'])); ?>"><?php echo s(cs_date_es($d['created_at'])); ?></p>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="<?php echo s($dlUrl); ?>" target="_blank"
                   class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Descargar"><i data-lucide="download" class="w-4 h-4"></i></a>
                <?php if (cs_can('subir')): ?>
                <button type="button" data-id="<?php echo (int)$d['id']; ?>" data-title="<?php echo s((string)$d['original_name']); ?>" data-version="<?php echo (int)$d['version']; ?>" onclick="csDocOpenNV(this)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Subir nueva versión"><i data-lucide="file-up" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('editar')): ?>
                <button type="button" data-doc="<?php echo $payload; ?>" onclick="csDocOpenEdit(this)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar metadatos"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                <?php endif; ?>
                <?php if (cs_can('eliminar')): ?>
                <button type="button" data-id="<?php echo (int)$d['id']; ?>" data-title="<?php echo s((string)$d['original_name']); ?>" onclick="csDocDelete(this)"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php echo cs_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cs-doc-region', 'documentos'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

// Listas para filtros y modales (solo en render completo)
$clientes = cs_clients_list();
$polizasSel = $pdo->query("SELECT id, policy_number, client_name_cache FROM cs_polizas WHERE deleted_at IS NULL ORDER BY policy_number")->fetchAll();
$siniestrosSel = $pdo->query("SELECT id, claim_number, client_name_cache FROM cs_siniestros WHERE deleted_at IS NULL ORDER BY claim_number")->fetchAll();

// Bloque reutilizable de selects de vínculos (upload + edición)
$linkSelects = function (string $prefix) use ($clientes, $polizasSel, $siniestrosSel): string {
    $fieldClass = s(ui_field_classes('select', 'sm'));
    $h  = '<div>' . cs_label('Asegurado vinculado') . '<select name="client_id" id="' . $prefix . '-cli" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar asegurado" class="' . $fieldClass . '"><option value="0">— Sin vincular —</option>';
    foreach ($clientes as $c) $h .= '<option value="' . (int)$c['id'] . '">' . s(cs_client_name($c)) . '</option>';
    $h .= '</select></div>';
    $h .= '<div>' . cs_label('Póliza vinculada') . '<select name="policy_id" id="' . $prefix . '-pol" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar póliza" class="' . $fieldClass . '"><option value="0">— Sin vincular —</option>';
    foreach ($polizasSel as $p) $h .= '<option value="' . (int)$p['id'] . '">' . s($p['policy_number'] . ' · ' . ($p['client_name_cache'] ?? '')) . '</option>';
    $h .= '</select></div>';
    $h .= '<div>' . cs_label('Siniestro vinculado') . '<select name="siniestro_id" id="' . $prefix . '-sin" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar siniestro" class="' . $fieldClass . '"><option value="0">— Sin vincular —</option>';
    foreach ($siniestrosSel as $sx) $h .= '<option value="' . (int)$sx['id'] . '">' . s($sx['claim_number'] . ' · ' . ($sx['client_name_cache'] ?? '')) . '</option>';
    $h .= '</select></div>';
    return $h;
};
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $actions = '';
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_documentos&action=doc_export',
      array_intersect_key($_GET, array_flip(['q', 'tp', 'cli', 'pol', 'sin', 'cad', 'vis'])));
  if (cs_can('subir')) $actions .= '<button type="button" onclick="csDocOpenUpload()"
      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
      <i data-lucide="upload" class="w-3.5 h-3.5"></i>Subir documento</button>';
  echo cs_page_header('folder-open', 'Gestión Documental', 'Repositorio central con versionado y visibilidad en portal · MOD-09', $actions);
  ?>

  <!-- Barra de búsqueda + filtros (fuera de la región: no pierde el foco) -->
  <form id="cs-doc-filters" hx-get="<?php echo s(cs_url('documentos', ['partial' => 'table'])); ?>"
        hx-target="#cs-doc-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_documentos">
    <input type="hidden" name="partial" value="table">
    <?php foreach (['pol', 'sin', 'from', 'to'] as $keep): if (($_GET[$keep] ?? '') !== ''): ?>
    <input type="hidden" name="<?php echo s($keep); ?>" value="<?php echo s((string)$_GET[$keep]); ?>">
    <?php endif; endforeach; ?>
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por título, asegurado o nº de póliza…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="tp" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach (cs_document_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo ($_GET['tp'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="cli" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar asegurado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> max-w-[190px]">
      <option value="">Asegurado: todos</option>
      <?php foreach ($clientes as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo (int)($_GET['cli'] ?? 0) === (int)$c['id'] ? 'selected' : ''; ?>><?php echo s(cs_client_name($c)); ?></option><?php endforeach; ?>
    </select>
    <select name="cad" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Caducidad: todas</option>
      <option value="prox" <?php echo ($_GET['cad'] ?? '') === 'prox' ? 'selected' : ''; ?>>Caducan en 30 días</option>
      <option value="cad" <?php echo ($_GET['cad'] ?? '') === 'cad' ? 'selected' : ''; ?>>Caducados</option>
    </select>
    <select name="vis" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Portal: todos</option>
      <option value="1" <?php echo $vis === '1' ? 'selected' : ''; ?>>Visibles en portal</option>
      <option value="0" <?php echo $vis === '0' ? 'selected' : ''; ?>>Ocultos del portal</option>
    </select>
  </form>

  <?php echo $regionHtml; ?>

  <?php if (cs_can('subir')): ?>
  <!-- Slide-over de subida -->
  <div id="cs-doc-upload-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex justify-end" onclick="if(event.target===this)csDocCloseModals()">
    <div class="bg-white h-full w-full max-w-lg shadow-2xl border-l border-slate-200 p-5 overflow-y-auto">
      <div class="flex items-center justify-between mb-4">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="upload" class="w-4 h-4 text-indigo-600"></i>Subir documento</p>
        <button type="button" onclick="csDocCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form id="cs-doc-upload-form" onsubmit="return csDocUploadSubmit(event)" class="grid grid-cols-1 gap-3">
        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"
               data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false"
               data-core-filepond-max-files="1" data-core-filepond-max-file-size="20MB"
               data-core-filepond-allow-image-preview="false" data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"
               data-core-filepond-label-idle="Arrastra el archivo aquí o <span class='filepond--label-action'>explora tu equipo</span>"
               data-core-filepond-expected-types="PDF, JPG, PNG, DOCX, XLSX, CSV o TXT">
        <div><?php echo cs_label('Título', true); ?><input type="text" name="title" required maxlength="180" placeholder="Ej. Condiciones particulares póliza AUT-…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Tipo de documento', true); ?>
          <select name="document_type" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_document_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'otro' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select></div>
        <?php echo $linkSelects('up'); ?>
        <div><?php echo cs_label('Fecha de caducidad'); ?><input type="date" name="expiry_date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Notas'); ?><textarea name="notes" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
        <label class="flex items-center gap-2 text-[12.5px] text-slate-600">
          <input type="hidden" name="is_client_visible" value="0">
          <input type="checkbox" name="is_client_visible" value="1" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
          Visible en el portal del asegurado
        </label>
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" onclick="csDocCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Subir</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal nueva versión -->
  <div id="cs-doc-nv-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csDocCloseModals()">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5 my-16">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="file-up" class="w-4 h-4 text-emerald-600"></i>Nueva versión</p>
        <button type="button" onclick="csDocCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[12px] text-secondary mb-3">Sustituye a <strong id="cs-doc-nv-title" class="text-primary"></strong>. La versión anterior se conserva en el historial.</p>
      <form id="cs-doc-nv-form" onsubmit="return csDocNVSubmit(event)" class="grid grid-cols-1 gap-3">
        <input type="hidden" name="id" value="0">
        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"
               data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false"
               data-core-filepond-max-files="1" data-core-filepond-max-file-size="20MB"
               data-core-filepond-allow-image-preview="false" data-core-filepond-accepted-file-types=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.csv,.txt"
               data-core-filepond-label-idle="Arrastra el nuevo archivo o <span class='filepond--label-action'>explora tu equipo</span>"
               data-core-filepond-expected-types="PDF, JPG, PNG, DOCX, XLSX, CSV o TXT">
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" onclick="csDocCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="file-up" class="w-3.5 h-3.5"></i>Subir versión</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php if (cs_can('editar')): ?>
  <!-- Modal edición de metadatos -->
  <div id="cs-doc-edit-modal" class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" onclick="if(event.target===this)csDocCloseModals()">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full p-5 my-10">
      <div class="flex items-center justify-between mb-4">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i>Editar metadatos</p>
        <button type="button" onclick="csDocCloseModals()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form id="cs-doc-edit-form" onsubmit="return csDocEditSubmit(event)" class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <input type="hidden" name="id" value="0">
        <div class="md:col-span-2"><?php echo cs_label('Título', true); ?><input type="text" name="title" required maxlength="180" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Tipo de documento', true); ?>
          <select name="document_type" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_document_types() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select></div>
        <div><?php echo cs_label('Fecha de caducidad'); ?><input type="date" name="expiry_date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <?php echo $linkSelects('ed'); ?>
        <div class="md:col-span-2"><?php echo cs_label('Notas'); ?><textarea name="notes" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
        <label class="md:col-span-2 flex items-center gap-2 text-[12.5px] text-slate-600">
          <input type="hidden" name="is_client_visible" value="0">
          <input type="checkbox" name="is_client_visible" value="1" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
          Visible en el portal del asegurado
        </label>
        <div class="md:col-span-2 flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" onclick="csDocCloseModals()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-documentos">
(function () {
  if (window.__csDocumentosInit) return;
  window.__csDocumentosInit = true;

  var ACTION = function (a) { return 'router.php?view=correduria_documentos&action=' + a; };
  var MODALS = ['cs-doc-upload-modal', 'cs-doc-nv-modal', 'cs-doc-edit-modal'];

  function resetUploadForm(form) {
    if (!form) return;
    form.reset();
    if (window.CoreFilePond) window.CoreFilePond.remount(form);
  }
  function setFormValue(form, name, value) {
    var field = form && form.elements.namedItem(name);
    if (!field) return;
    field.value = value == null ? '' : String(value);
    if (field instanceof HTMLSelectElement && window.CoreSelect) window.CoreSelect.setValue(field, field.value);
  }

  window.csDocCloseModals = function () {
    MODALS.forEach(function (id) { var m = document.getElementById(id); if (m) m.classList.add('hidden'); });
  };
  function show(id) { var m = document.getElementById(id); if (m) m.classList.remove('hidden'); }

  window.csDocOpenUpload = function () {
    var f = document.getElementById('cs-doc-upload-form');
    resetUploadForm(f);
    show('cs-doc-upload-modal');
  };

  window.csDocOpenNV = function (btn) {
    var f = document.getElementById('cs-doc-nv-form');
    if (f) {
      resetUploadForm(f);
      f.elements.id.value = btn.getAttribute('data-id');
    }
    var t = document.getElementById('cs-doc-nv-title');
    if (t) t.textContent = btn.getAttribute('data-title') + ' (v' + btn.getAttribute('data-version') + ')';
    show('cs-doc-nv-modal');
  };

  window.csDocOpenEdit = function (btn) {
    var d = JSON.parse(btn.getAttribute('data-doc'));
    var f = document.getElementById('cs-doc-edit-form');
    if (!f) return;
    f.reset();
    setFormValue(f, 'id', d.id);
    setFormValue(f, 'title', d.title || '');
    setFormValue(f, 'expiry_date', d.expiry_date || '');
    setFormValue(f, 'notes', d.notes || '');
    f.querySelector('input[type=checkbox][name=is_client_visible]').checked = !!d.is_client_visible;
    window.setTimeout(function () {
      setFormValue(f, 'document_type', d.document_type || 'otro');
      setFormValue(f, 'client_id', d.client_id || 0);
      setFormValue(f, 'policy_id', d.policy_id || 0);
      setFormValue(f, 'siniestro_id', d.siniestro_id || 0);
    }, 0);
    show('cs-doc-edit-modal');
  };

  window.addEventListener('core:filepond:addfile', function (event) {
    var detail = event.detail || {};
    var input = detail.input;
    var form = input && input.closest('#cs-doc-upload-form, #cs-doc-nv-form');
    var file = detail.fileItem && detail.fileItem.file;
    var name = file && file.name || (input && input.files[0] && input.files[0].name) || '';
    if (form && form.elements.title && !form.elements.title.value && name) {
      form.elements.title.value = name.replace(/\.[^.]+$/, '');
    }
  });

  window.csDocUploadSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    if (!f.elements.file.files.length) { csToast('Selecciona o arrastra un archivo.', 'error'); return false; }
    csPost(ACTION('doc_upload'), new FormData(f), function (j) {
      if (j && j.ok) { csDocCloseModals(); resetUploadForm(f); csReload('#cs-doc-region'); }
    });
    return false;
  };

  window.csDocNVSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    if (!f.elements.file.files.length) { csToast('Selecciona o arrastra el archivo de la nueva versión.', 'error'); return false; }
    csPost(ACTION('doc_new_version'), new FormData(f), function (j) {
      if (j && j.ok) { csDocCloseModals(); resetUploadForm(f); csReload('#cs-doc-region'); }
    });
    return false;
  };

  window.csDocEditSubmit = function (ev) {
    ev.preventDefault();
    var f = ev.target;
    csPost(ACTION('doc_update'), new FormData(f), function (j) {
      if (j && j.ok) { csDocCloseModals(); csReload('#cs-doc-region'); }
    });
    return false;
  };

  window.csDocToggleVis = function (id, to) {
    csPost(ACTION('doc_update'), { id: id, op: 'visibility', value: to }, function (j) {
      if (j && j.ok) csReload('#cs-doc-region');
    });
  };

  window.csDocDelete = function (btn) {
    var id = btn.getAttribute('data-id'), title = btn.getAttribute('data-title');
    csConfirm('Se eliminará el documento <strong>' + title + '</strong>. Podrás restaurarlo desde Ajustes → Papelera; el fichero físico se conserva.', function () {
      csPost(ACTION('doc_delete'), { id: id }, function (j) {
        if (j && j.ok) csReload('#cs-doc-region');
      });
    }, { title: '¿Eliminar documento?' });
  };

  // Acciones en bloque (delegación: los selects se re-crean con cada partial)
  document.addEventListener('change', function (e) {
    if (e.target.id === 'cs-doc-bulk-vis' && e.target.value !== '') {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost(ACTION('doc_bulk'), { op: 'visibility', value: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-doc-region'); });
    }
    if (e.target.id === 'cs-doc-bulk-type' && e.target.value !== '') {
      var v = e.target.value; e.target.value = '';
      if (window.CoreSelect) window.CoreSelect.setValue(e.target, '');
      csPost(ACTION('doc_bulk'), { op: 'type', type: v, ids: csSelectedIds() },
        function (j) { if (j && j.ok) csReload('#cs-doc-region'); });
    }
  });
})();
</script>
