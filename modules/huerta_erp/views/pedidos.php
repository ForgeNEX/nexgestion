<?php
/**
 * Grupo Huerta · D6 Compras — PEDIDOS DE COMPRA (OC-…).
 * Listado con búsqueda en vivo, KPIs clicables, filtros con chips, orden,
 * paginación y export. Flujo de estados borrador→enviado→recibido→facturado
 * (ped_estado valida transiciones; también enviado→facturado para pedidos
 * facturados sin recepción: en ese caso el coste lo imputa la factura recibida).
 * Al RECIBIR se imputa el coste de materiales a la obra (hue_coste_add, origen
 * 'pedido', idempotente). Alta rápida en modal (ped_save → abre el detalle).
 * Los pedidos con origen 'presupuesto' los crea pre_aceptar como borrador.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$puedeEditar = hue_puede_ver('hue_pedidos', 'editar');
$puedeEliminar = hue_puede_ver('hue_pedidos', 'eliminar');
$puedeExportar = hue_puede_ver('hue_pedidos', 'exportar');

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$provs = $pdo->query("SELECT id, nombre FROM hue_proveedores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obras = hue_obras_options(false);

// Chips de origen del pedido
$origenes = [
    'manual'      => ['label' => 'Manual',           'color' => 'slate',  'icon' => 'pencil'],
    'presupuesto' => ['label' => 'Desde presupuesto','color' => 'violet', 'icon' => 'calculator'],
];

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (pe.numero LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_pedido()[$est])) {
    $where .= ' AND pe.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_pedido()[$est]['label']];
}
$prov = (int)($_GET['prov'] ?? 0);
if ($prov > 0 && isset($provs[$prov])) {
    $where .= ' AND pe.proveedor_id = ?'; $params[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Proveedor: ' . $provs[$prov]];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('fecha', 'desc');
$sortMap = ['numero' => 'pe.numero', 'proveedor' => 'p.nombre', 'importe' => 'pe.importe',
            'fecha' => 'pe.fecha', 'estado' => 'pe.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'pe.fecha') . ' ' . $sortDir;
$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_pedidos pe LEFT JOIN hue_proveedores p ON p.id = pe.proveedor_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$st = $pdo->prepare("SELECT pe.*, p.nombre AS proveedor,
                            (SELECT COUNT(*) FROM hue_pedido_lineas l WHERE l.pedido_id = pe.id) AS n_lineas
                       FROM hue_pedidos pe LEFT JOIN hue_proveedores p ON p.id = pe.proveedor_id
                      WHERE $where ORDER BY $orderBy, pe.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kBorr = (int)$pdo->query("SELECT COUNT(*) FROM hue_pedidos WHERE estado='borrador'")->fetchColumn();
$kEnv  = (int)$pdo->query("SELECT COUNT(*) FROM hue_pedidos WHERE estado='enviado'")->fetchColumn();
$kRecMes = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_pedidos WHERE estado IN ('recibido','facturado') AND " . hue_sql_month_expr($pdo, 'fecha') . " = " . hue_sql_month_expr($pdo, hue_sql_now($pdo)) . "")->fetchColumn();
$kPend = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_pedidos WHERE estado IN ('borrador','enviado')")->fetchColumn();

ob_start(); ?>
<div id="hue-ped-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Borradores',          'value' => $kBorr, 'color' => 'slate', 'icon' => 'file-pen', 'url' => $urlFn(['est' => 'borrador', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Enviados (en curso)', 'value' => $kEnv,  'color' => 'blue',  'icon' => 'send',     'url' => $urlFn(['est' => 'enviado', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Comprado este mes',   'value' => hue_money($kRecMes), 'sub' => 'recibido + facturado', 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Pendiente de recibir','value' => hue_money($kPend), 'sub' => 'borrador + enviado', 'color' => 'orange', 'icon' => 'clock'],
  ], '#hue-ped-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-ped-region', 'router.php?view=hue_pedidos') ?>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-tertiary border-b border-secondary/15"><tr>
        <?= hue_th('numero', 'Nº pedido', $sortCol, $sortDir, $urlFn, '#hue-ped-region') ?>
        <?= hue_th('proveedor', 'Proveedor', $sortCol, $sortDir, $urlFn, '#hue-ped-region') ?>
        <?= hue_th_plain('Obra') ?>
        <?= hue_th_plain('Origen') ?>
        <?= hue_th_plain('Líneas', 'right') ?>
        <?= hue_th('importe', 'Importe', $sortCol, $sortDir, $urlFn, '#hue-ped-region') ?>
        <?= hue_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#hue-ped-region') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-ped-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(9, 'No hay pedidos que coincidan con los filtros.', 'shopping-cart'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=hue_pedido_detalle&id=' . (int)$r['id']; ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/20">
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="font-semibold hover:underline"><?= s((string)$r['numero']) ?></a>
            <?php if (!empty($r['recibido_at'])): ?><span data-ds-accent="success" data-ds-accent-role="text" class="block text-[10.5px]">Recibido <?= s(hue_date_es(substr((string)$r['recibido_at'], 0, 10))) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-[12.5px]"><?= s((string)($r['proveedor'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary"><?= s(hue_obra_label((int)$r['obra_id']) ?: '—') ?></td>
          <td class="px-3 py-2"><?= hue_badge($origenes, $r['origen']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= (int)$r['n_lineas'] ?></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= hue_money((float)$r['importe']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_pedido(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Abrir pedido <?= s((string)$r['numero']) ?>" title="Detalle" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5"></i></a>
            <?php if ($puedeExportar): ?><a href="router.php?view=hue_pedidos&action=ped_pdf&id=<?= (int)$r['id'] ?>" hx-boost="false" target="_blank" aria-label="PDF pedido <?= s((string)$r['numero']) ?>" title="PDF orden de compra" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="printer" aria-hidden="true" class="w-3.5 h-3.5"></i></a><?php endif; ?>
            <?php if ($puedeEliminar && in_array($r['estado'], ['borrador', 'enviado'], true)): ?>
            <button type="button" onclick="huePedDelete(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['numero'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Eliminar pedido <?= s((string)$r['numero']) ?>" title="Eliminar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" data-ds-accent="danger" data-ds-accent-role="text" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-ped-region', 'pedidos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?php
  $pageActions = $puedeExportar ? hue_export_menu('router.php?view=hue_pedidos&action=ped_export', ['q' => $q, 'est' => $est, 'prov' => $prov]) : '';
  if ($puedeEditar) $pageActions .= '<button type="button" onclick="huePedNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nuevo pedido</button>';
  ?>
  <?= hue_page_header('shopping-cart', 'Materiales · Compras', 'Órdenes OC-… con flujo borrador → enviado → recibido → facturado', $pageActions) ?>

  <form hx-get="router.php?view=hue_pedidos" hx-target="#hue-ped-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" aria-hidden="true" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº de pedido o proveedor…" class="<?= s(ui_field_classes('text', 'sm')) ?> pl-10 pr-3">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_pedido() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los proveedores</option>
      <?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>" <?= $prov === (int)$k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal nuevo pedido -->
  <?php if ($puedeEditar): ?>
  <div id="hue-ped-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-ped-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-ped-form" class="core-pines-modal__form" onsubmit="return huePedSubmit(event)">
        <input type="hidden" name="id" value="">
        <header class="core-pines-modal__header">
          <div><h3 id="hue-ped-modal-title" class="core-pines-modal__title">Nuevo pedido de compra</h3><p class="mt-1 text-sm text-secondary">Se crea en borrador; añade líneas desde el detalle.</p></div>
          <button type="button" data-core-pines-modal-close="1" onclick="huePedClose()" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" aria-hidden="true" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 gap-3">
          <div><?= hue_label('Proveedor', true) ?><select name="proveedor_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Elegir proveedor —</option><?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="proveedor_id" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Obra (destino del coste al recibir)') ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Sin obra —</option><?php foreach ($obras as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" onclick="huePedClose()" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Crear pedido</button>
        </footer>
      </form>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-ped">
(function () {
  if (window.__goPedInit) return; window.__goPedInit = true;
  var URL = 'router.php?view=hue_pedidos';
  function modal() { return document.getElementById('hue-ped-modal'); }
  function form()  { return document.getElementById('hue-ped-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.huePedClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.huePedNew = function () {
    var f = form(); f.reset(); clearErrs(); f.elements['id'].value = '';
    window.CorePines.openModal(modal(), { initialFocus: '[name="proveedor_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.huePedSubmit = function (e) {
    e.preventDefault(); clearErrs();
    huePost(URL + '&action=ped_save', new FormData(form()), function (j) {
      if (j && j.ok && j.id) {
        huePedClose();
        if (window.htmx) htmx.ajax('GET', 'router.php?view=hue_pedido_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      } else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.huePedDelete = function (id, numero) {
    numero = String(numero).replace(/[<>]/g, '');
    hueConfirm('Se eliminará el pedido <strong>' + numero + '</strong> y sus líneas. Solo es posible en borrador o enviado (sin coste imputado).', function () {
      huePost(URL + '&action=ped_delete', { id: id }, function (j) { if (j && j.ok !== false) hueReload('#hue-ped-region'); });
    }, { title: '¿Eliminar pedido?' });
  };
})();
</script>
