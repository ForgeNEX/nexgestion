<?php
/**
 * NEX Obras · gob_compras — FACTURAS DE PROVEEDOR (gob_facturas direccion='recibida').
 * Registro con nº del proveedor, obra, pedido opcional, base/IVA/total, condición
 * de pago (a entrega/por hito/30/60 días), estado y vencimiento (chip cuenta
 * atrás). Alta/edición en modal (facp_save). Marcar PAGADA (facp_estado) fija
 * pagada_at, crea el movimiento de tesorería (pago realizado) e imputa el coste
 * de materiales a la obra (gob_coste_add origen 'factura_prov') SOLO si su pedido
 * ligado no imputó ya el coste al recibirse — evita la doble imputación.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Degradación obligatoria: gob_facturas pertenece a gob_finanzas ──────────
// Sin Control financiero instalado no hay dónde registrar facturas recibidas:
// empty-state honesto, sin botones de acción (gobk_facp_* repite el probe).
if (!gob_table_exists($pdo, 'gob_facturas') || !gob_module_active('gob_finanzas')) {
    ?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?>
  <?= gob_page_header('receipt', 'Facturas de proveedor', 'Registro de facturas recibidas: al pagar se genera el movimiento de tesorería y el coste real') ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center text-secondary">
    <i data-lucide="receipt" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
    <p class="text-[13px] font-semibold text-primary mb-1">Instala Control financiero para registrar facturas de proveedor</p>
    <p class="text-[12px] max-w-lg mx-auto">Las facturas recibidas viven en la tabla compartida <strong>gob_facturas</strong> del módulo
      <strong>Control financiero (gob_finanzas)</strong>. Con él instalado, esta vista funciona completa: registro con base/IVA,
      vencimientos, marcado de pago con movimiento de tesorería e imputación del coste de materiales a la obra.</p>
  </div>
</div>
<?= gob_shared_js() ?>
    <?php
    return;
}

$provs   = $pdo->query("SELECT id, nombre FROM gob_proveedores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obras   = gob_obras_options(false);
$pedidos = $pdo->query("SELECT id, numero FROM gob_pedidos ORDER BY id DESC")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = "f.direccion = 'recibida'"; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (f.numero LIKE ? OR p.nombre LIKE ? OR f.concepto LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobk_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobk_estados_factura()[$est]['label']];
}
$prov = (int)($_GET['prov'] ?? 0);
if ($prov > 0 && isset($provs[$prov])) {
    $where .= ' AND f.proveedor_id = ?'; $params[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Proveedor: ' . $provs[$prov]];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['numero' => 'f.numero', 'proveedor' => 'p.nombre', 'total' => 'f.total',
            'fecha' => 'f.fecha', 'vencimiento' => 'f.vencimiento', 'estado' => 'f.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'f.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_facturas f LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT f.*, p.nombre AS proveedor, pe.numero AS pedido_numero
                       FROM gob_facturas f
                       LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id
                       LEFT JOIN gob_pedidos pe ON pe.id = f.pedido_id
                      WHERE $where ORDER BY $orderBy, f.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kPend    = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion='recibida' AND estado='emitida'")->fetchColumn();
$kPendN   = (int)$pdo->query("SELECT COUNT(*) FROM gob_facturas WHERE direccion='recibida' AND estado='emitida'")->fetchColumn();
$kPagMes  = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion='recibida' AND estado='pagada' AND " . gob_sql_month_expr($pdo, 'pagada_at') . " = " . gob_sql_month_expr($pdo, gob_sql_now($pdo)) . "")->fetchColumn();
$kVencidas = (int)$pdo->query("SELECT COUNT(*) FROM gob_facturas WHERE direccion='recibida' AND estado != 'pagada' AND vencimiento IS NOT NULL AND date(vencimiento) < " . gob_sql_today($pdo) . "")->fetchColumn();
$kTotal   = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion='recibida'")->fetchColumn();

ob_start(); ?>
<div id="gobk-facp-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobk-guide-kpis"><?= gob_kpis([
      ['label' => 'Pendientes de pago', 'value' => gob_money($kPend), 'sub' => $kPendN . ' facturas registradas', 'color' => 'orange', 'icon' => 'clock', 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Pagado este mes',    'value' => gob_money($kPagMes), 'color' => 'emerald', 'icon' => 'check-check', 'url' => $urlFn(['est' => 'pagada', 'p' => 1], ['q', 'prov'])],
      ['label' => 'Vencidas sin pagar', 'value' => $kVencidas, 'color' => $kVencidas > 0 ? 'red' : 'emerald', 'icon' => 'triangle-alert'],
      ['label' => 'Total registrado',   'value' => gob_money($kTotal), 'color' => 'indigo', 'icon' => 'receipt'],
  ], '#gobk-facp-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobk-facp-region', 'router.php?view=gobk_facturas_proveedor') ?>

  <div id="gobk-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('numero', 'Nº factura', $sortCol, $sortDir, $urlFn, '#gobk-facp-region') ?>
        <?= gob_th('proveedor', 'Proveedor', $sortCol, $sortDir, $urlFn, '#gobk-facp-region') ?>
        <?= gob_th_plain('Obra / Pedido') ?>
        <?= gob_th_plain('Base', 'right') ?>
        <?= gob_th_plain('IVA', 'right') ?>
        <?= gob_th('total', 'Total', $sortCol, $sortDir, $urlFn, '#gobk-facp-region') ?>
        <?= gob_th_plain('Condición') ?>
        <?= gob_th('vencimiento', 'Vencimiento', $sortCol, $sortDir, $urlFn, '#gobk-facp-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobk-facp-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'No hay facturas de proveedor que coincidan.', 'receipt'); ?>
        <?php foreach ($rows as $r):
            $json = s(json_encode(['id' => $r['id'], 'numero' => $r['numero'], 'proveedor_id' => $r['proveedor_id'],
                                   'obra_id' => $r['obra_id'], 'pedido_id' => $r['pedido_id'], 'concepto' => $r['concepto'],
                                   'base' => $r['base'], 'iva_pct' => $r['iva_pct'], 'condicion_pago' => $r['condicion_pago'],
                                   'fecha' => $r['fecha'], 'vencimiento' => $r['vencimiento']], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$r['numero']) ?></span>
            <?php if (!empty($r['concepto'])): ?><span class="block text-[11px] text-secondary truncate max-w-[220px]"><?= s((string)$r['concepto']) ?></span><?php endif; ?></td>
          <td class="px-3 py-2 text-[12.5px]"><?= s((string)($r['proveedor'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-[11.5px] text-secondary">
            <?= s(gob_obra_label((int)$r['obra_id']) ?: 'Sin obra') ?>
            <?php if (!empty($r['pedido_numero'])): ?><span class="block"><a<?= gob_nav_attrs('router.php?view=gobk_pedido_detalle&id=' . ((int)$r['pedido_id'])) ?> class="text-indigo-600 hover:underline"><?= s((string)$r['pedido_numero']) ?></a></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= gob_money((float)$r['base']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= gob_money((float)$r['iva']) ?> <span class="text-[10.5px]">(<?= gob_pct((float)$r['iva_pct'], 0) ?>)</span></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$r['total']) ?></td>
          <td class="px-3 py-2"><?= $r['condicion_pago'] ? gob_badge(gobk_condiciones_pago(), $r['condicion_pago']) : '<span class="text-secondary text-[11px]">—</span>' ?></td>
          <td class="px-3 py-2"><?= $r['estado'] === 'pagada' ? '<span class="text-[11px] text-secondary">Pagada ' . s(gob_date_es(substr((string)$r['pagada_at'], 0, 10))) . '</span>' : gob_countdown_chip($r['vencimiento']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobk_estados_factura(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] !== 'pagada'): ?>
            <button type="button" onclick="gobkFacpPagar(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['numero'])) ?>', <?= $r['pedido_id'] ? 1 : 0 ?>)" title="Marcar pagada" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-emerald-200 text-emerald-600 hover:bg-emerald-50 hover:border-emerald-300"><i data-lucide="check-check" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick='gobkFacpEdit(<?= $json ?>)' title="Editar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobkFacpDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['numero'])) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php else: ?>
            <span class="inline-flex items-center gap-1 text-[11px] text-secondary" title="Pagada: tesorería y coste registrados"><i data-lucide="lock" class="w-3 h-3"></i></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobk-facp-region', 'facturas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('receipt', 'Facturas de proveedor', 'Registro de facturas recibidas: al pagar se genera el movimiento de tesorería y el coste real',
        '<span id="gobk-guide-export">' . gob_export_menu('router.php?view=gobk_facturas_proveedor&action=gobk_facp_export', ['q' => $q, 'est' => $est, 'prov' => $prov]) . '</span>'
        . '<button type="button" id="gobk-guide-nuevo" onclick="gobkFacpNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar factura</button>'
        . gobk_guide_button('facturas_proveedor')) ?>

  <form id="gobk-guide-filtros" hx-get="router.php?view=gobk_facturas_proveedor" hx-target="#gobk-facp-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]" data-gob-filters="#gobk-facp-region"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, proveedor o concepto…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobk_estados_factura() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los proveedores</option>
      <?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>" <?= $prov === (int)$k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <div id="gobk-guide-pago-info" class="flex items-start gap-2.5 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 mt-4">
    <i data-lucide="book-open-check" class="w-4 h-4 text-indigo-600 mt-0.5 shrink-0"></i>
    <p class="text-[12px] text-slate-600 leading-snug"><strong>Al marcar pagada:</strong> se fija pagada_at, se registra un
      movimiento de <strong>tesorería</strong> (pago realizado) y se imputa el coste de materiales a la obra
      (gob_costes, origen «factura_prov») <strong>solo si el pedido ligado no imputó ya</strong> el coste al recibirse
      — así nunca se cuenta dos veces la misma compra.</p>
  </div>

  <!-- Modal alta/edición -->
  <div id="gobk-facp-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="gobk-facp-form" class="p-5" onsubmit="return gobkFacpSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobk-facp-modal-title" class="text-[15px] font-bold text-slate-900">Registrar factura de proveedor</h3>
          <button type="button" onclick="gobkFacpClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Nº factura del proveedor', true) ?><input name="numero" placeholder="A-2026/1234" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="numero" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Proveedor', true) ?><select name="proveedor_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Elegir —</option><?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="proveedor_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Sin obra —</option><?php foreach ($obras as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Pedido ligado (opcional)') ?><select name="pedido_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Sin pedido —</option><?php foreach ($pedidos as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= gob_label('Concepto') ?><input name="concepto" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Base imponible (€)', true) ?><input name="base" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="base" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('IVA') ?><select name="iva_pct" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="21">21%</option><option value="10">10%</option><option value="0">0% (exenta)</option></select></div>
          <div><?= gob_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px]"><p data-err="fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Condición de pago') ?><select name="condicion_pago" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobk_condiciones_pago() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === '30_dias' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= gob_label('Vencimiento') ?><input name="vencimiento" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p class="text-[10.5px] text-secondary mt-1">Vacío = se calcula por la condición de pago (a entrega/hito → fecha; 30/60 días → fecha + plazo).</p></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkFacpClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobk-guide-steps-facturas-proveedor">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.facturas_proveedor = [
  { sel: null, title: 'Facturas de proveedor', text: 'Registro de las facturas que te emiten tus proveedores (dirección «recibida» en la tabla compartida de facturas de Control financiero). Al marcarlas pagadas se genera el movimiento de tesorería y, si procede, el coste real de la obra.' },
  { sel: '#gobk-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Importe pendiente de pago, lo pagado este mes, facturas vencidas sin pagar y el total registrado. Haz clic en «Pendientes» o «Pagado este mes» para filtrar la tabla.' },
  { sel: '#gobk-guide-filtros', title: 'Buscador y filtros', text: 'Busca por número de factura, proveedor o concepto, y filtra por estado o proveedor.' },
  { sel: '#gobk-guide-tabla', title: 'Listado de facturas', text: 'Base, IVA y total, condición de pago y un chip de cuenta atrás hasta el vencimiento (o «Pagada» con su fecha). El candado en la columna de acciones indica que una factura pagada ya no se puede editar ni eliminar.' },
  { sel: '#gobk-guide-pago-info', title: 'Qué pasa al marcar pagada', text: 'Se fija la fecha de pago, se registra un movimiento de tesorería (pago realizado) y se imputa el coste de materiales a la obra — pero SOLO si el pedido ligado no imputó ya ese coste al recibirse, para no contar la compra dos veces.' },
  { sel: '#gobk-guide-nuevo', title: 'Registrar factura', text: 'Da de alta una factura recibida: proveedor, obra, pedido ligado (opcional), base imponible, IVA, condición de pago y vencimiento (si lo dejas vacío, se calcula según la condición de pago elegida).' },
  { sel: '#gobk-guide-export', title: 'Exportar', text: 'Descarga el listado de facturas, con los filtros aplicados, en Excel o PDF.' }
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-facp">
(function () {
  if (window.__gobkFacpInit) return; window.__gobkFacpInit = true;
  var URL = 'router.php?view=gobk_facturas_proveedor';
  function modal() { return document.getElementById('gobk-facp-modal'); }
  function form()  { return document.getElementById('gobk-facp-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.gobkFacpClose = function () { modal().classList.add('hidden'); };
  window.gobkFacpNew = function () {
    var f = form(); f.reset(); clearErrs(); f.elements['id'].value = '';
    document.getElementById('gobk-facp-modal-title').textContent = 'Registrar factura de proveedor';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkFacpEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','numero','proveedor_id','obra_id','pedido_id','concepto','iva_pct','condicion_pago','fecha','vencimiento'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    f.elements['base'].value = d.base != null ? String(d.base).replace('.', ',') : '';
    document.getElementById('gobk-facp-modal-title').textContent = 'Editar factura';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkFacpSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobk_facp_save', new FormData(form()), function (j) {
      if (j && j.ok) { gobkFacpClose(); gobReload('#gobk-facp-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobkFacpPagar = function (id, numero, tienePedido) {
    var msg = 'Se marcará pagada la factura <strong>' + numero + '</strong>: se creará el pago en tesorería (realizado)' +
      (tienePedido ? ' y se imputará el coste a la obra solo si su pedido ligado no lo imputó ya al recibirse.' : ' y se imputará el coste de materiales a la obra si la tiene.');
    gobConfirm(msg, function () {
      gobPost(URL + '&action=gobk_facp_estado', { id: id, estado: 'pagada' }, function (j) { if (j && j.ok !== false) gobReload('#gobk-facp-region'); });
    }, { title: '¿Marcar pagada?', danger: false, okLabel: 'Sí, pagar' });
  };
  window.gobkFacpDelete = function (id, numero) {
    gobConfirm('Se eliminará la factura <strong>' + numero + '</strong>. Las pagadas no se pueden eliminar (tesorería y coste ya registrados).', function () {
      gobPost(URL + '&action=gobk_facp_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobk-facp-region'); });
    }, { title: '¿Eliminar factura?' });
  };
})();
</script>
