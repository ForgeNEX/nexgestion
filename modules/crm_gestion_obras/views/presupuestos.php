<?php
/**
 * CORECONS · Presupuestos IA — LISTADO (obras_presupuestos).
 * Listado con KPIs (generados mes, PEC total, ratio de aceptación, ticket medio),
 * filtros (estado/tipo/cliente/importe/fechas + búsqueda por nº o cliente), orden
 * por columna, paginación, selección múltiple (bulk estado/export) y export.
 * Búsqueda en vivo: el form de filtros vive FUERA de la región #go-presupuestos-region
 * (se re-renderiza por outerHTML). Con ?partial=table se emite solo la región.
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + params + chips ─────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (p.numero LIKE ? OR c.name LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_presupuesto()[$est])) {
    $where .= ' AND p.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_presupuesto()[$est]['label']];
}
$tip = (string)($_GET['tip'] ?? '');
if (isset(go_tipos_obra()[$tip])) {
    $where .= ' AND p.tipo_obra = ?'; $params[] = $tip;
    $chips[] = ['k' => 'tip', 'label' => 'Tipo: ' . go_tipos_obra()[$tip]['label']];
}
$cli = (int)($_GET['cli'] ?? 0);
if ($cli > 0) {
    $where .= ' AND p.client_id = ?'; $params[] = $cli;
    $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . go_client_name($cli)];
}
$imin = go_dec($_GET['imin'] ?? '');
if ($imin !== null && $imin > 0) {
    $where .= ' AND p.pec >= ?'; $params[] = $imin;
    $chips[] = ['k' => 'imin', 'label' => 'PEC ≥ ' . go_money($imin)];
}
$desde = trim((string)($_GET['desde'] ?? ''));
if ($desde !== '' && strtotime($desde)) {
    $where .= ' AND date(p.created_at) >= ?'; $params[] = date('Y-m-d', strtotime($desde));
    $chips[] = ['k' => 'desde', 'label' => 'Desde ' . go_date_es($desde)];
}
$hasta = trim((string)($_GET['hasta'] ?? ''));
if ($hasta !== '' && strtotime($hasta)) {
    $where .= ' AND date(p.created_at) <= ?'; $params[] = date('Y-m-d', strtotime($hasta));
    $chips[] = ['k' => 'hasta', 'label' => 'Hasta ' . go_date_es($hasta)];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('fecha', 'desc');
$sortMap = [
    'numero' => 'p.numero', 'cliente' => 'c.name', 'tipo' => 'p.tipo_obra',
    'pec' => 'p.pec', 'estado' => 'p.estado', 'valido' => 'p.valido_hasta',
    'version' => 'p.version', 'fecha' => 'p.created_at',
];
$orderBy = ($sortMap[$sortCol] ?? 'p.created_at') . ' ' . $sortDir;

$perPage = go_per_page();
$countSql = "SELECT COUNT(*) FROM go_presupuestos p LEFT JOIN clients c ON c.id = p.client_id WHERE $where";
$stc = $pdo->prepare($countSql); $stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);

$sql = "SELECT p.*, c.name AS cliente FROM go_presupuestos p
        LEFT JOIN clients c ON c.id = p.client_id
        WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset";
$st = $pdo->prepare($sql); $st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$mesActual = date('Y-m');
$kMes    = (int)$pdo->query("SELECT COUNT(*) FROM go_presupuestos WHERE " . go_sql_month_expr($pdo, 'created_at') . " = '" . $mesActual . "'")->fetchColumn();
$kPec    = (float)$pdo->query("SELECT COALESCE(SUM(pec),0) FROM go_presupuestos")->fetchColumn();
$nAcept  = (int)$pdo->query("SELECT COUNT(*) FROM go_presupuestos WHERE estado='aceptado'")->fetchColumn();
$nCerr   = (int)$pdo->query("SELECT COUNT(*) FROM go_presupuestos WHERE estado IN ('enviado','aceptado','rechazado','caducado')")->fetchColumn();
$ratio   = $nCerr > 0 ? round($nAcept / $nCerr * 100, 1) : 0.0;
$ticket  = (float)$pdo->query("SELECT COALESCE(AVG(pec),0) FROM go_presupuestos WHERE estado='aceptado' AND pec > 0")->fetchColumn();

ob_start(); ?>
<div id="go-presupuestos-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => 'Generados este mes', 'value' => $kMes, 'color' => 'indigo', 'icon' => 'file-plus', 'url' => $urlFn(['desde' => $mesActual . '-01', 'hasta' => date('Y-m-t'), 'p' => 1], ['q'])],
      ['label' => 'PEC total en cartera', 'value' => go_money($kPec), 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Ratio de aceptación', 'value' => go_pct($ratio, 1), 'color' => 'violet', 'icon' => 'percent', 'sub' => $nAcept . ' de ' . $nCerr . ' cerrados', 'url' => $urlFn(['est' => 'aceptado', 'p' => 1], ['q'])],
      ['label' => 'Ticket medio (aceptados)', 'value' => go_money($ticket), 'color' => 'sky', 'icon' => 'receipt'],
  ], '#go-presupuestos-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-presupuestos-region', 'router.php?view=obras_presupuestos') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-go-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"></th>
        <?= go_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('tipo', 'Tipo de obra', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('pec', 'PEC', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('valido', 'Válido hasta', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('version', 'Ver.', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-presupuestos-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(10, 'No hay presupuestos que coincidan con los filtros.'); ?>
        <?php foreach ($rows as $r): ?>
        <?php
          $pid = (int)$r['id'];
          $verUrl  = 'router.php?view=obras_presupuesto_detalle&id=' . $pid;
          $editUrl = 'router.php?view=obras_presupuesto_form&id=' . $pid;
          $puedeEnviar = $r['estado'] === 'borrador';
        ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><input type="checkbox" class="go-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>" value="<?= $pid ?>"></td>
          <td class="px-3 py-2 font-semibold">
            <a href="<?= s($verUrl) ?>" hx-get="<?= s($verUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-700 hover:underline"><?= s($r['numero']) ?></a>
          </td>
          <td class="px-3 py-2"><?= s(go_client_name((int)$r['client_id'])) ?></td>
          <td class="px-3 py-2"><?= go_type_chip($r['tipo_obra']) ?></td>
          <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= go_money($r['pec']) ?></td>
          <td class="px-3 py-2"><?= go_badge(go_estados_presupuesto(), $r['estado']) ?></td>
          <td class="px-3 py-2"><?= $r['valido_hasta'] ? go_countdown_chip($r['valido_hasta']) : '<span class="text-secondary text-xs">—</span>' ?></td>
          <td class="px-3 py-2 text-center text-secondary">v<?= (int)$r['version'] ?></td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(go_date_es($r['created_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <div class="inline-flex items-center gap-0.5">
              <a href="<?= s($verUrl) ?>" hx-get="<?= s($verUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ver detalle" class="p-1.5 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-indigo-600"><i data-lucide="eye" class="w-4 h-4"></i></a>
              <a href="<?= s($editUrl) ?>" hx-get="<?= s($editUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Editar" class="p-1.5 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-indigo-600"><i data-lucide="pencil" class="w-4 h-4"></i></a>
              <button type="button" onclick="goPre.duplicar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="Duplicar (nueva versión)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="copy" class="w-4 h-4"></i></button>
              <?php if ($puedeEnviar): ?>
              <button type="button" onclick="goPre.enviar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="Enviar al cliente" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="send" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <button type="button" onclick="goPre.eliminar(<?= $pid ?>,'<?= s($r['numero']) ?>')" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-presupuestos-region', 'presupuestos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$clientes = go_clients_options();
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('calculator', 'Presupuestos IA', 'Motor de presupuestos con consolidación de precios reales en vivo',
        go_btn('router.php?view=obras_presupuesto_form&nuevo=1', 'plus', 'Nuevo presupuesto')
        . go_btn('router.php?view=obras_banco_precios', 'database', 'Banco de precios', 'secondary')
        . go_export_menu('router.php?view=obras_presupuestos&action=pre_export')) ?>

  <form hx-get="router.php?view=obras_presupuestos" hx-target="#go-presupuestos-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q], input changed delay:500ms from:find input[name=imin]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar nº o cliente…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> min-w-[190px]">
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (go_estados_presupuesto() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="tip" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (go_tipos_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $tip === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="cli" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los clientes</option>
      <?php foreach ($clientes as $id => $name): ?><option value="<?= (int)$id ?>" <?= $cli === (int)$id ? 'selected' : '' ?>><?= s($name) ?></option><?php endforeach; ?>
    </select>
    <input name="imin" value="<?= s((string)($_GET['imin'] ?? '')) ?>" placeholder="PEC mín. €" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-28">
    <input type="date" name="desde" value="<?= s($desde) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Desde">
    <input type="date" name="hasta" value="<?= s($hasta) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Hasta">
  </form>

  <!-- Barra de selección múltiple -->
  <div id="go-bulk-bar" class="hidden items-center gap-3 mb-3 px-3.5 py-2 rounded-xl bg-slate-900 text-white text-[12.5px]">
    <span><strong id="go-bulk-count">0</strong> seleccionados</span>
    <div class="flex items-center gap-2">
      <select id="go-bulk-estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Cambiar estado a…</option>
        <?php foreach (go_estados_presupuesto() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <button type="button" onclick="goPre.bulkEstado()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar</button>
      <button type="button" onclick="goPre.bulkExport()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="download" class="w-3.5 h-3.5"></i>Exportar</button>
    </div>
  </div>

  <?= $region ?>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-presupuestos-list">
(function () {
  if (window.__goPresListInit) return; window.__goPresListInit = true;
  var BASE = 'router.php?view=obras_presupuestos';
  window.goPre = {
    _reload: function () { if (window.goReload) goReload('#go-presupuestos-region'); },
    duplicar: function (id, num) {
      goConfirm('Se creará una copia en borrador de <strong>' + num + '</strong> como nueva versión.', function () {
        goPost(BASE + '&action=pre_duplicar', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { danger: false, title: 'Duplicar presupuesto', okLabel: 'Duplicar' });
    },
    enviar: function (id, num) {
      goConfirm('Marcar <strong>' + num + '</strong> como enviado al cliente.', function () {
        goPost(BASE + '&action=pre_enviar', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { danger: false, title: 'Enviar presupuesto', okLabel: 'Enviar' });
    },
    eliminar: function (id, num) {
      goConfirm('Se eliminará el presupuesto <strong>' + num + '</strong> y sus partidas. Esta acción no se puede deshacer.', function () {
        goPost(BASE + '&action=pre_delete', { id: id }, function (j) { if (j && j.ok !== false) goPre._reload(); });
      }, { title: 'Eliminar presupuesto', okLabel: 'Eliminar' });
    },
    bulkEstado: function () {
      var est = document.getElementById('go-bulk-estado').value;
      var ids = goSelectedIds();
      if (!est) { goToast('Elige un estado.', 'error'); return; }
      if (!ids.length) { goToast('Selecciona al menos uno.', 'error'); return; }
      goPost(BASE + '&action=pre_bulk', { op: 'estado', estado: est, ids: ids }, function (j) { if (j && j.ok !== false) goPre._reload(); });
    },
    bulkExport: function () {
      var ids = goSelectedIds();
      if (!ids.length) { goToast('Selecciona al menos uno.', 'error'); return; }
      var f = document.createElement('form');
      f.method = 'POST'; f.action = BASE + '&action=pre_export'; f.target = '_blank';
      f.innerHTML = '<input type="hidden" name="format" value="csv"><input type="hidden" name="period" value="all">';
      ids.forEach(function (id) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = id; f.appendChild(i); });
      document.body.appendChild(f); f.submit(); f.remove();
    }
  };
})();
</script>
