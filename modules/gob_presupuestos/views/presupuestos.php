<?php
/**
 * NEX Obras · gob_presupuestos · Presupuestos IA — LISTADO (gobp_presupuestos).
 * Listado con KPIs (generados mes, PEC total, ratio de aceptación, ticket medio),
 * filtros (estado/tipo/cliente/importe/fechas + búsqueda por nº o cliente), orden
 * por columna, paginación, selección múltiple (bulk estado/export) y export.
 * Búsqueda en vivo: el form de filtros vive FUERA de la región #go-presupuestos-region
 * (se re-renderiza por outerHTML). Con ?partial=table se emite solo la región.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$flujoAprobacionList = gobp_flujo_aprobacion_activo();
$permissionGroupId = isset($current_group_id) ? (int)$current_group_id : null;
$canBudgetAction = static fn(string $permission): bool => isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_presupuestos', 'gobp_presupuestos.' . $permission, $permissionGroupId);
$canFormAction = static fn(string $permission): bool => isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_presupuestos', 'gobp_presupuesto_form.' . $permission, $permissionGroupId);
$canEdit = $canBudgetAction('editar') && $canFormAction('editar');
$canCreate = $canBudgetAction('crear') && $canFormAction('crear');
$canDelete = $canBudgetAction('eliminar');
$canExport = $canBudgetAction('exportar');
$canBulk = $canBudgetAction('bulk');
$canDuplicate = $canBudgetAction('duplicar');
$canSend = $canBudgetAction('enviar');
$canApprove = $canBudgetAction('aprobar');
$canBank = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_presupuestos', 'gobp_banco_precios.ver', $permissionGroupId);
$canSelectRows = $canBulk || $canExport;

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + params + chips ─────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (p.numero LIKE ? OR c.name LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobp_estados_presupuesto()[$est])) {
    $where .= ' AND p.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobp_estados_presupuesto()[$est]['label']];
}
$tip = (string)($_GET['tip'] ?? '');
if (isset(gob_tipos_obra()[$tip])) {
    $where .= ' AND p.tipo_obra = ?'; $params[] = $tip;
    $chips[] = ['k' => 'tip', 'label' => 'Tipo: ' . gob_tipos_obra()[$tip]['label']];
}
$cli = (int)($_GET['cli'] ?? 0);
if ($cli > 0) {
    $where .= ' AND p.client_id = ?'; $params[] = $cli;
    $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . gob_client_name($cli)];
}
$imin = gob_dec($_GET['imin'] ?? '');
if ($imin !== null && $imin > 0) {
    $where .= ' AND p.pec >= ?'; $params[] = $imin;
    $chips[] = ['k' => 'imin', 'label' => 'PEC ≥ ' . gob_money($imin)];
}
$desde = trim((string)($_GET['desde'] ?? ''));
if ($desde !== '' && strtotime($desde)) {
    $where .= ' AND date(p.created_at) >= ?'; $params[] = date('Y-m-d', strtotime($desde));
    $chips[] = ['k' => 'desde', 'label' => 'Desde ' . gob_date_es($desde)];
}
$hasta = trim((string)($_GET['hasta'] ?? ''));
if ($hasta !== '' && strtotime($hasta)) {
    $where .= ' AND date(p.created_at) <= ?'; $params[] = date('Y-m-d', strtotime($hasta));
    $chips[] = ['k' => 'hasta', 'label' => 'Hasta ' . gob_date_es($hasta)];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = [
    'numero' => 'p.numero', 'cliente' => 'c.name', 'tipo' => 'p.tipo_obra',
    'pec' => 'p.pec', 'estado' => 'p.estado', 'valido' => 'p.valido_hasta',
    'version' => 'p.version', 'fecha' => 'p.created_at',
];
$orderBy = ($sortMap[$sortCol] ?? 'p.created_at') . ' ' . $sortDir;

$perPage = gob_per_page();
$countSql = "SELECT COUNT(*) FROM gob_presupuestos p LEFT JOIN clients c ON c.id = p.client_id WHERE $where";
$stc = $pdo->prepare($countSql); $stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$sql = "SELECT p.*, c.name AS cliente FROM gob_presupuestos p
        LEFT JOIN clients c ON c.id = p.client_id
        WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset";
$st = $pdo->prepare($sql); $st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
$tableColumnCount = 9 + ($canSelectRows ? 1 : 0);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$mesActual = date('Y-m');
$kMes    = (int)$pdo->query("SELECT COUNT(*) FROM gob_presupuestos WHERE " . gob_sql_month_expr($pdo, 'created_at') . " = '" . $mesActual . "'")->fetchColumn();
$kPec    = (float)$pdo->query("SELECT COALESCE(SUM(pec),0) FROM gob_presupuestos")->fetchColumn();
$nAcept  = (int)$pdo->query("SELECT COUNT(*) FROM gob_presupuestos WHERE estado='aceptado'")->fetchColumn();
$nCerr   = (int)$pdo->query("SELECT COUNT(*) FROM gob_presupuestos WHERE estado IN ('enviado','aceptado','rechazado','caducado')")->fetchColumn();
$ratio   = $nCerr > 0 ? round($nAcept / $nCerr * 100, 1) : 0.0;
$ticket  = (float)$pdo->query("SELECT COALESCE(AVG(pec),0) FROM gob_presupuestos WHERE estado='aceptado' AND pec > 0")->fetchColumn();

ob_start(); ?>
<div id="go-presupuestos-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobp-guide-kpis"><?= gob_kpis([
      ['label' => 'Generados este mes', 'value' => $kMes, 'color' => 'indigo', 'icon' => 'file-plus', 'url' => $urlFn(['desde' => $mesActual . '-01', 'hasta' => date('Y-m-t'), 'p' => 1], ['q'])],
      ['label' => 'PEC total en cartera', 'value' => gob_money($kPec), 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Ratio de aceptación', 'value' => gob_pct($ratio, 1), 'color' => 'violet', 'icon' => 'percent', 'sub' => $nAcept . ' de ' . $nCerr . ' cerrados', 'url' => $urlFn(['est' => 'aceptado', 'p' => 1], ['q'])],
      ['label' => 'Ticket medio (aceptados)', 'value' => gob_money($ticket), 'color' => 'sky', 'icon' => 'receipt'],
  ], '#go-presupuestos-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-presupuestos-region', 'router.php?view=gobp_presupuestos') ?>

  <div id="gobp-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php if ($canSelectRows): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all aria-label="Seleccionar todos los presupuestos visibles" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"></th><?php endif; ?>
        <?= gob_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('tipo', 'Tipo de obra', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('pec', 'PEC', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('valido', 'Válido hasta', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('version', 'Ver.', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty($tableColumnCount, 'No hay presupuestos que coincidan con los filtros.'); ?>
        <?php foreach ($rows as $r): ?>
        <?php
          $pid = (int)$r['id'];
          $verUrl  = 'router.php?view=gobp_presupuesto_detalle&id=' . $pid;
          $editUrl = 'router.php?view=gobp_presupuesto_form&id=' . $pid;
          $puedeEnviar  = $r['estado'] === 'borrador';
          $puedeAprobar = $r['estado'] === 'pendiente_aprobacion';
          $labelEnviarRow = ($flujoAprobacionList && $puedeEnviar) ? 'Solicitar aprobación' : 'Enviar al cliente';
        ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <?php if ($canSelectRows): ?><td class="px-3 py-2"><input type="checkbox" aria-label="Seleccionar presupuesto <?= s($r['numero']) ?>" class="gob-row-check <?= s(ui_field_classes('choice', 'sm', 'auto')) ?>" value="<?= $pid ?>"></td><?php endif; ?>
          <td class="px-3 py-2 font-semibold">
            <a href="<?= s($verUrl) ?>" hx-get="<?= s($verUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-700 hover:underline"><?= s($r['numero']) ?></a>
          </td>
          <td class="px-3 py-2"><?= s(gob_client_name((int)$r['client_id'])) ?></td>
          <td class="px-3 py-2"><?= gob_type_chip($r['tipo_obra']) ?></td>
          <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= gob_money($r['pec']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobp_estados_presupuesto(), $r['estado']) ?></td>
          <td class="px-3 py-2"><?= $r['valido_hasta'] ? gob_countdown_chip($r['valido_hasta']) : '<span class="text-secondary text-xs">—</span>' ?></td>
          <td class="px-3 py-2 text-center text-secondary">v<?= (int)$r['version'] ?></td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_date_es($r['created_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <div class="inline-flex items-center gap-0.5">
              <a href="<?= s($verUrl) ?>" hx-get="<?= s($verUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ver detalle" aria-label="Ver presupuesto <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="eye" class="w-4 h-4"></i></a>
              <?php if ($canEdit): ?><a href="<?= s($editUrl) ?>" hx-get="<?= s($editUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Editar" aria-label="Editar presupuesto <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></a><?php endif; ?>
              <?php if ($canDuplicate): ?><button type="button" onclick="goPre.duplicar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="Duplicar (nueva versión)" aria-label="Duplicar presupuesto <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="copy" class="w-4 h-4"></i></button><?php endif; ?>
              <?php if ($puedeAprobar && $canApprove): ?>
              <button type="button" onclick="goPre.aprobar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="Aprobar" aria-label="Aprobar presupuesto <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="shield-check" class="w-4 h-4"></i></button>
              <?php elseif ($puedeEnviar && $canSend && $canExport): ?>
              <button type="button" onclick="goPre.openEnviarPreview(<?= $pid ?>,'<?= s($r['numero']) ?>','<?= s($labelEnviarRow) ?>')" title="<?= s($labelEnviarRow) ?>" aria-label="<?= s($labelEnviarRow) ?> · <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="send" class="w-4 h-4"></i></button>
              <?php elseif ($puedeEnviar && $canSend): ?>
              <button type="button" onclick="goPre.enviar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="<?= s($labelEnviarRow) ?>" aria-label="<?= s($labelEnviarRow) ?> · <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="send" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <?php if ($canDelete): ?><button type="button" onclick="goPre.eliminar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="Eliminar" aria-label="Eliminar presupuesto <?= s($r['numero']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button><?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-presupuestos-region', 'presupuestos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$clientes = gob_clients_options();
?>
<div data-module-root="gob_presupuestos" x-data="{ pvUrl: '', pvId: 0, pvLabel: 'Enviar' }">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?php
  $pageActions = '';
  if ($canCreate) $pageActions .= '<span id="gobp-guide-nuevo">' . gob_btn('router.php?view=gobp_presupuesto_form&nuevo=1', 'plus', 'Nuevo presupuesto') . '</span>';
  if ($canBank) $pageActions .= '<span id="gobp-guide-banco">' . gob_btn('router.php?view=gobp_banco_precios', 'database', 'Banco de precios', 'secondary') . '</span>';
  if ($canExport) $pageActions .= '<span id="gobp-guide-export">' . gob_export_menu('router.php?view=gobp_presupuestos&action=gobp_pre_export') . '</span>';
  $pageActions .= gobp_guide_button('presupuestos');
  echo gob_page_header('calculator', 'Presupuestos IA', 'Motor de presupuestos con consolidación de precios reales en vivo', $pageActions);
  ?>
  <div id="gobp-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_presupuestos') ?></div>

  <form id="gobp-guide-filtros" hx-get="router.php?view=gobp_presupuestos" hx-target="#go-presupuestos-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q], input changed delay:500ms from:find input[name=imin]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <label for="go-pres-filter-q" class="sr-only">Buscar por número o cliente</label>
    <input id="go-pres-filter-q" name="q" value="<?= s($q) ?>" placeholder="Buscar nº o cliente…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[190px]">
    <label for="go-pres-filter-est" class="sr-only">Filtrar por estado</label>
    <select id="go-pres-filter-est" name="est" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobp_estados_presupuesto() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <label for="go-pres-filter-tip" class="sr-only">Filtrar por tipo de obra</label>
    <select id="go-pres-filter-tip" name="tip" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $tip === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <label for="go-pres-filter-cli" class="sr-only">Filtrar por cliente</label>
    <select id="go-pres-filter-cli" name="cli" data-core-select data-core-select-search="true" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="0">Todos los clientes</option>
      <?php foreach ($clientes as $id => $name): ?><option value="<?= (int)$id ?>" <?= $cli === (int)$id ? 'selected' : '' ?>><?= s($name) ?></option><?php endforeach; ?>
    </select>
    <label for="go-pres-filter-imin" class="sr-only">PEC mínimo en euros</label>
    <input id="go-pres-filter-imin" name="imin" inputmode="decimal" value="<?= s((string)($_GET['imin'] ?? '')) ?>" placeholder="PEC mín. €" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-28">
    <div class="flex items-center gap-1"><label for="go-pres-filter-desde" class="<?= s(ui_field_label_classes('sm')) ?> shrink-0">Desde</label><input id="go-pres-filter-desde" data-core-datepicker type="date" name="desde" value="<?= s($desde) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>"></div>
    <div class="flex items-center gap-1"><label for="go-pres-filter-hasta" class="<?= s(ui_field_label_classes('sm')) ?> shrink-0">Hasta</label><input id="go-pres-filter-hasta" data-core-datepicker type="date" name="hasta" value="<?= s($hasta) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>"></div>
  </form>

  <!-- Barra de selección múltiple -->
  <?php if ($canSelectRows): ?><div id="gob-bulk-bar" class="hidden items-center gap-3 mb-3 px-3.5 py-2 rounded-xl bg-slate-900 text-white text-[12.5px]">
    <span><strong id="gob-bulk-count">0</strong> seleccionados</span>
    <div class="flex items-center gap-2">
      <?php if ($canBulk): ?><label for="go-bulk-estado" class="sr-only">Estado nuevo</label>
      <select id="go-bulk-estado" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
        <option value="">Cambiar estado a…</option>
        <?php foreach (gobp_estados_presupuesto() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <button type="button" onclick="goPre.bulkEstado()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Aplicar estado</button><?php endif; ?>
      <?php if ($canExport): ?><button type="button" data-action="bulk-export" onclick="goPre.bulkExport()" aria-label="Exportar presupuestos seleccionados" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="download" class="w-3.5 h-3.5"></i>Exportar</button><?php endif; ?>
    </div>
  </div><?php endif; ?>

  <?= $region ?>

  <!-- Vista previa del PDF antes de confirmar el envío/solicitud de aprobación -->
  <?php if ($canSend && $canExport): ?>
  <div id="go-pre-preview-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-pre-preview-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <h3 id="go-pre-preview-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i>Vista previa antes de <span x-text="pvLabel.toLowerCase()"></span></h3>
        <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" aria-label="Cerrar vista previa"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <div class="core-pines-modal__body p-5">
        <p class="text-[12px] text-secondary mb-3">Documento con los datos reales de la empresa. Revisa antes de confirmar.</p>
        <iframe :src="pvUrl" title="Vista previa del presupuesto" class="w-full border border-secondary/20 rounded-lg h-[60vh]"></iframe>
      </div>
      <div class="core-pines-modal__footer flex justify-end gap-2">
        <button id="go-pre-preview-cancel" type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
        <button type="button" onclick="goPre.confirmarEnvio(this)" class="<?= s(ui_button_classes('primary', 'sm')) ?>" x-text="pvLabel + ' — Confirmar'"></button>
      </div>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= gob_shared_js() ?>
<script data-fragment-script="gobp-guide-steps-presupuestos">
window.gobpGuideSteps = window.gobpGuideSteps || {};
window.gobpGuideSteps.presupuestos = [
  { sel: null, title: 'Presupuestos IA', text: 'Motor de presupuestos: cada partida consolida su precio en vivo con una cascada de fuentes reales (tarifa de proveedor → catálogo propio → histórico de presupuestos aceptados → banco de precios), nunca un precio inventado por la IA.' },
  { sel: '#gobp-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Presupuestos generados este mes, PEC total en cartera, ratio de aceptación (aceptados sobre cerrados: enviados+aceptados+rechazados+caducados) y ticket medio de los aceptados. Haz clic en «Generados este mes» o «Ratio de aceptación» para filtrar la tabla.' },
  { sel: '#gobp-guide-filtros', title: 'Buscador y filtros', text: 'Busca por número o cliente, y combina con estado, tipo de obra, cliente, PEC mínimo y rango de fechas de creación. La tabla se actualiza sola.' },
  { sel: '#gobp-guide-tabla', title: 'Listado de presupuestos', text: '«PEC» es el presupuesto de ejecución por contrata (el importe final al cliente). «Válido hasta» muestra una cuenta atrás; «Ver.» indica la versión (cada duplicado sube de versión, encadenado al original).' },
  { sel: '#gobp-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'Ojo: ver el detalle completo. Lápiz: editar en el asistente. Copiar: duplica el presupuesto como nueva versión en borrador. Además, según el estado: escudo para aprobar (flujo de aprobación interna) o avión de papel para enviar/solicitar aprobación. Papelera: elimina el presupuesto y sus partidas (no se puede deshacer).' },
  { sel: '#gob-bulk-bar', title: 'Selección múltiple', text: 'Marca varios presupuestos con las casillas de la izquierda: aparece esta barra para cambiar el estado de todos a la vez o exportarlos juntos.' },
  { sel: '#gobp-guide-nuevo', title: 'Nuevo presupuesto', text: 'Abre el asistente en 5 pasos: datos generales, memoria de calidades opcional (extrae capítulos/partidas de un documento), capítulos y partidas, márgenes (con PEM/PEC recalculado en vivo) y revisión final.' },
  { sel: '#gobp-guide-banco', title: 'Banco de precios', text: 'Accede a la base de precios propia y a los bancos externos importados (BC3/FIEBDC/PREOC): es la última fuente de la cascada del motor de precios.' },
  { sel: '#gobp-guide-export', title: 'Exportar', text: 'Descarga el listado de presupuestos, con los filtros aplicados, en Excel o PDF.' },
  { sel: '#gobp-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Presupuestos IA: catálogos, integraciones y opciones avanzadas.' }
];
</script>
<?= gobp_guide_engine_js() ?>
<script data-fragment-script="go-presupuestos-list">
(function () {
  if (window.__goPresListInit) return; window.__goPresListInit = true;
  var BASE = 'router.php?view=gobp_presupuestos';
  function alpineData() { var el = document.querySelector('[data-module-root="gob_presupuestos"][x-data]'); return (el && window.Alpine) ? Alpine.$data(el) : null; }
  function closePreviewModal() {
    var modal = document.getElementById('go-pre-preview-modal');
    if (modal && window.CorePines && typeof window.CorePines.closeModal === 'function') window.CorePines.closeModal(modal);
  }
  window.goPre = {
    _reload: function () { if (window.gobReload) gobReload('#go-presupuestos-region'); },
    openEnviarPreview: function (id, num, label) {
      var d = alpineData(); if (!d) return;
      var modal = document.getElementById('go-pre-preview-modal');
      if (!modal || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
      d.pvId = id; d.pvLabel = label || 'Enviar'; d.pvUrl = BASE + '&action=gobp_pre_pdf&id=' + id;
      window.CorePines.openModal(modal, { initialFocus: '#go-pre-preview-cancel' });
    },
    confirmarEnvio: function () {
      var d = alpineData(); if (!d || !d.pvId) return;
      closePreviewModal();
      gobPost(BASE + '&action=gobp_pre_enviar', { id: d.pvId }, function (j) { if (j && j.ok !== false) goPre._reload(); });
    },
    aprobar: function (id, num) {
      gobConfirm('Aprobar <strong>' + num + '</strong> y marcarlo como enviado al cliente.', function () {
        gobPost(BASE + '&action=gobp_pre_aprobar', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { danger: false, title: 'Aprobar presupuesto', okLabel: 'Aprobar' });
    },
    duplicar: function (id, num) {
      gobConfirm('Se creará una copia en borrador de <strong>' + num + '</strong> como nueva versión.', function () {
        gobPost(BASE + '&action=gobp_pre_duplicar', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { danger: false, title: 'Duplicar presupuesto', okLabel: 'Duplicar' });
    },
    enviar: function (id, num) {
      gobConfirm('Marcar <strong>' + num + '</strong> como enviado al cliente.', function () {
        gobPost(BASE + '&action=gobp_pre_enviar', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { danger: false, title: 'Enviar presupuesto', okLabel: 'Enviar' });
    },
    eliminar: function (id, num) {
      gobConfirm('Se eliminará el presupuesto <strong>' + num + '</strong> y sus partidas. Esta acción no se puede deshacer.', function () {
        gobPost(BASE + '&action=gobp_pre_delete', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { title: 'Eliminar presupuesto', okLabel: 'Eliminar' });
    },
    bulkEstado: function () {
      var est = document.getElementById('go-bulk-estado').value;
      var ids = gobSelectedIds();
      if (!est) { gobToast('Elige un estado.', 'error'); return; }
      if (!ids.length) { gobToast('Selecciona al menos uno.', 'error'); return; }
      gobPost(BASE + '&action=gobp_pre_bulk', { op: 'estado', estado: est, ids: ids }, function (j) { if (j && j.ok !== false) goPre._reload(); });
    },
    bulkExport: function () {
      var ids = gobSelectedIds();
      if (!ids.length) { gobToast('Selecciona al menos uno.', 'error'); return; }
      var f = document.createElement('form');
      f.method = 'POST'; f.action = BASE + '&action=gobp_pre_export'; f.target = '_blank';
      [['format', 'csv'], ['period', 'all']].forEach(function (pair) {
        var input = document.createElement('input');
        input.type = 'hidden'; input.name = pair[0]; input.value = pair[1]; f.appendChild(input);
      });
      ids.forEach(function (id) {
        var input = document.createElement('input');
        input.type = 'hidden'; input.name = 'ids[]'; input.value = id; f.appendChild(input);
      });
      document.body.appendChild(f); f.submit(); f.remove();
    }
  };
})();
</script>
