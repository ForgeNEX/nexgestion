<?php
/**
 * NEX Obras · gob_compras — PEDIDOS DE COMPRA (OC-…).
 * Listado con búsqueda en vivo, KPIs clicables, filtros con chips, orden,
 * paginación y export. Flujo de estados borrador→enviado→recibido→facturado
 * (ped_estado valida transiciones; también enviado→facturado para pedidos
 * facturados sin recepción: en ese caso el coste lo imputa la factura recibida).
 * Al RECIBIR se imputa el coste de materiales a la obra (gob_coste_add, origen
 * 'pedido', idempotente). Alta rápida en modal (ped_save → abre el detalle).
 * Los pedidos con origen 'presupuesto' los crea pre_aceptar como borrador.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$provs = $pdo->query("SELECT id, nombre FROM gob_proveedores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obras = gob_obras_options(false);

// Chips de origen del pedido (compartido con la ficha/listado de proveedores
// para destacar los borradores auto-generados al aceptar un presupuesto).
$origenes = gobk_origenes_pedido();

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (pe.numero LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobk_estados_pedido()[$est])) {
    $where .= ' AND pe.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobk_estados_pedido()[$est]['label']];
}
$prov = (int)($_GET['prov'] ?? 0);
if ($prov > 0 && isset($provs[$prov])) {
    $where .= ' AND pe.proveedor_id = ?'; $params[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Proveedor: ' . $provs[$prov]];
}
$origen = (string)($_GET['origen'] ?? '');
if (isset($origenes[$origen])) {
    $where .= ' AND pe.origen = ?'; $params[] = $origen;
    $chips[] = ['k' => 'origen', 'label' => 'Origen: ' . $origenes[$origen]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['numero' => 'pe.numero', 'proveedor' => 'p.nombre', 'importe' => 'pe.importe',
            'fecha' => 'pe.fecha', 'estado' => 'pe.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'pe.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_pedidos pe LEFT JOIN gob_proveedores p ON p.id = pe.proveedor_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT pe.*, p.nombre AS proveedor,
                            (SELECT COUNT(*) FROM gob_pedido_lineas l WHERE l.pedido_id = pe.id) AS n_lineas
                       FROM gob_pedidos pe LEFT JOIN gob_proveedores p ON p.id = pe.proveedor_id
                      WHERE $where ORDER BY $orderBy, pe.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kBorr = (int)$pdo->query("SELECT COUNT(*) FROM gob_pedidos WHERE estado='borrador'")->fetchColumn();
$kEnv  = (int)$pdo->query("SELECT COUNT(*) FROM gob_pedidos WHERE estado='enviado'")->fetchColumn();
$kRecMes = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM gob_pedidos WHERE estado IN ('recibido','facturado') AND " . gob_sql_month_expr($pdo, 'fecha') . " = " . gob_sql_month_expr($pdo, gob_sql_now($pdo)) . "")->fetchColumn();
$kPend = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM gob_pedidos WHERE estado IN ('borrador','enviado')")->fetchColumn();

ob_start(); ?>
<div id="gobk-ped-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobk-guide-kpis"><?= gob_kpis([
      ['label' => 'Borradores',          'value' => $kBorr, 'color' => 'slate', 'icon' => 'file-pen', 'url' => $urlFn(['est' => 'borrador', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Enviados (en curso)', 'value' => $kEnv,  'color' => 'blue',  'icon' => 'send',     'url' => $urlFn(['est' => 'enviado', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Comprado este mes',   'value' => gob_money($kRecMes), 'sub' => 'recibido + facturado', 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Pendiente de recibir','value' => gob_money($kPend), 'sub' => 'borrador + enviado', 'color' => 'orange', 'icon' => 'clock'],
  ], '#gobk-ped-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobk-ped-region', 'router.php?view=gobk_pedidos') ?>

  <div id="gobk-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('numero', 'Nº pedido', $sortCol, $sortDir, $urlFn, '#gobk-ped-region') ?>
        <?= gob_th('proveedor', 'Proveedor', $sortCol, $sortDir, $urlFn, '#gobk-ped-region') ?>
        <?= gob_th_plain('Obra') ?>
        <?= gob_th_plain('Origen') ?>
        <?= gob_th_plain('Líneas', 'right') ?>
        <?= gob_th('importe', 'Importe', $sortCol, $sortDir, $urlFn, '#gobk-ped-region') ?>
        <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#gobk-ped-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobk-ped-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(9, 'No hay pedidos que coincidan con los filtros.', 'shopping-cart'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=gobk_pedido_detalle&id=' . (int)$r['id'];
            $pendienteAuto = $r['origen'] === 'presupuesto' && $r['estado'] === 'borrador'; ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $pendienteAuto ? 'bg-violet-50/50' : '' ?>">
          <td class="px-3 py-2">
            <a<?= gob_nav_attrs($detUrl) ?> class="font-semibold text-indigo-700 hover:underline"><?= s((string)$r['numero']) ?></a>
            <?php if (!empty($r['recibido_at'])): ?><span class="block text-[10.5px] text-emerald-600">Recibido <?= s(gob_date_es(substr((string)$r['recibido_at'], 0, 10))) ?></span><?php endif; ?>
            <?php if ($pendienteAuto): ?><span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'xs'), ENT_QUOTES) ?> mt-0.5" title="Generado automáticamente al aceptar el presupuesto — revisar y enviar"><i data-lucide="wand-sparkles" class="w-2.5 h-2.5"></i>Auto: revisar</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-[12.5px]"><?= s((string)($r['proveedor'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary"><?= s(gob_obra_label((int)$r['obra_id']) ?: '—') ?></td>
          <td class="px-3 py-2"><?= gob_badge($origenes, $r['origen']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= (int)$r['n_lineas'] ?></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= gob_money((float)$r['importe']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobk_estados_pedido(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a<?= gob_nav_attrs($detUrl) ?> title="Detalle" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <a href="router.php?view=gobk_pedidos&action=gobk_ped_pdf&id=<?= (int)$r['id'] ?>" hx-boost="false" target="_blank" title="PDF orden de compra" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="printer" class="w-3.5 h-3.5"></i></a>
            <?php if (in_array($r['estado'], ['borrador', 'enviado'], true)): ?>
            <button type="button" onclick="gobkPedDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['numero'])) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobk-ped-region', 'pedidos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('shopping-cart', 'Pedidos de compra', 'Órdenes OC-… con flujo borrador → enviado → recibido → facturado',
        '<span id="gobk-guide-export">' . gob_export_menu('router.php?view=gobk_pedidos&action=gobk_ped_export', ['q' => $q, 'est' => $est, 'prov' => $prov]) . '</span>'
        . '<button type="button" id="gobk-guide-nuevo" onclick="gobkPedNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo pedido</button>'
        . gobk_guide_button('pedidos')) ?>

  <form id="gobk-guide-filtros" hx-get="router.php?view=gobk_pedidos" hx-target="#gobk-ped-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]" data-gob-filters="#gobk-ped-region"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº de pedido o proveedor…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobk_estados_pedido() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los proveedores</option>
      <?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>" <?= $prov === (int)$k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="origen" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cualquier origen</option>
      <?php foreach ($origenes as $k => $v): ?><option value="<?= s($k) ?>" <?= $origen === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal nuevo pedido -->
  <div id="gobk-ped-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobk-ped-form" class="p-5" onsubmit="return gobkPedSubmit(event)">
        <input type="hidden" name="id" value="">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Nuevo pedido de compra</h3>
          <button type="button" onclick="gobkPedClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 gap-3">
          <div><?= gob_label('Proveedor', true) ?><select name="proveedor_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Elegir proveedor —</option><?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="proveedor_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra (destino del coste al recibir)') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Sin obra —</option><?php foreach ($obras as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px]"><p data-err="fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Se crea como borrador con numeración OC automática; las líneas se añaden en el detalle.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkPedClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Crear pedido</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobk-guide-steps-pedidos">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.pedidos = [
  { sel: null, title: 'Pedidos de compra', text: 'Órdenes de compra (OC-…) con un flujo de estados borrador → enviado → recibido → facturado. Al marcar «recibido» se imputa automáticamente el coste de los materiales a la obra destino.' },
  { sel: '#gobk-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Pedidos en borrador y enviados (en curso), lo comprado este mes (recibido + facturado) y lo pendiente de recibir (borrador + enviado). Haz clic en «Borradores» o «Enviados» para filtrar la tabla.' },
  { sel: '#gobk-guide-filtros', title: 'Buscador y filtros', text: 'Busca por número de pedido o proveedor, y filtra por estado, proveedor u origen (manual o generado automáticamente al aceptar un presupuesto).' },
  { sel: '#gobk-guide-tabla', title: 'Listado de pedidos', text: 'La etiqueta violeta «Auto: revisar» marca pedidos en borrador generados automáticamente al aceptar un presupuesto, pendientes de revisar y enviar. El ojo abre el detalle; la impresora genera el PDF de la orden de compra.' },
  { sel: '#gobk-guide-nuevo', title: 'Nuevo pedido', text: 'Crea un pedido en borrador eligiendo proveedor, obra destino (donde se imputará el coste al recibir) y fecha; las líneas de materiales se añaden después en el detalle.' },
  { sel: '#gobk-guide-export', title: 'Exportar', text: 'Descarga el listado de pedidos, con los filtros aplicados, en Excel o PDF.' }
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-ped">
(function () {
  if (window.__gobkPedInit) return; window.__gobkPedInit = true;
  var URL = 'router.php?view=gobk_pedidos';
  function modal() { return document.getElementById('gobk-ped-modal'); }
  function form()  { return document.getElementById('gobk-ped-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.gobkPedClose = function () { modal().classList.add('hidden'); };
  window.gobkPedNew = function () {
    var f = form(); f.reset(); clearErrs(); f.elements['id'].value = '';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkPedSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobk_ped_save', new FormData(form()), function (j) {
      if (j && j.ok && j.id) {
        gobkPedClose();
        if (window.htmx) htmx.ajax('GET', 'router.php?view=gobk_pedido_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      } else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobkPedDelete = function (id, numero) {
    gobConfirm('Se eliminará el pedido <strong>' + numero + '</strong> y sus líneas. Solo es posible en borrador o enviado (sin coste imputado).', function () {
      gobPost(URL + '&action=gobk_ped_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobk-ped-region'); });
    }, { title: '¿Eliminar pedido?' });
  };
})();
</script>
