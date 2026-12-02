<?php
/**
 * NEX Obras · gob_mercado_precios · Precios de mercado (gobm_precios).
 *
 * La lista acumulada de TODO lo recogido, venga del estudio que venga: es el
 * activo que va creciendo. Filtrable por concepto, unidad, ubicación y
 * fiabilidad, con resumen agregado por concepto y promoción al Banco de precios.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$bancoOn = gobm_banco_disponible($pdo);

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$where = '1=1'; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (concepto LIKE ? OR descripcion LIKE ? OR fuente_nombre LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$uni = (string)($_GET['uni'] ?? '');
if (isset(gobm_unidades()[$uni])) {
    $where .= ' AND unidad = ?'; $params[] = $uni;
    $chips[] = ['k' => 'uni', 'label' => 'Unidad: ' . gobm_unidad_label($uni)];
}
$muni = trim((string)($_GET['muni'] ?? ''));
if ($muni !== '') {
    $where .= ' AND municipio = ?'; $params[] = $muni;
    $chips[] = ['k' => 'muni', 'label' => 'Ubicación: ' . $muni];
}
$fia = (string)($_GET['fia'] ?? '');
if (isset(gobm_fiabilidades()[$fia])) {
    $where .= ' AND fiabilidad = ?'; $params[] = $fia;
    $chips[] = ['k' => 'fia', 'label' => 'Fiabilidad: ' . gobm_fiabilidades()[$fia]['label']];
}
if ((string)($_GET['ver'] ?? '') === '1') { $where .= ' AND verificado = 1'; $chips[] = ['k' => 'ver', 'label' => 'Solo verificados']; }
if ((string)($_GET['ban'] ?? '') === '1') { $where .= ' AND banco_id > 0';  $chips[] = ['k' => 'ban', 'label' => 'Solo en banco']; }

[$sortCol, $sortDir] = gob_sort('concepto', 'asc');
$sortMap = ['concepto' => 'concepto', 'unidad' => 'unidad', 'medio' => 'precio_medio', 'ubicacion' => 'municipio',
            'fiabilidad' => 'fiabilidad', 'metodo' => 'metodo', 'fecha' => 'updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 'concepto') . ' ' . $sortDir;

$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_mp_precios WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT * FROM gob_mp_precios WHERE $where ORDER BY $orderBy, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$kTotal = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios')->fetchColumn();
$kVer   = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios WHERE verificado = 1')->fetchColumn();
$kBan   = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios WHERE banco_id > 0')->fetchColumn();
$kMuni  = (int)$pdo->query("SELECT COUNT(DISTINCT municipio) FROM gob_mp_precios WHERE municipio IS NOT NULL AND municipio <> ''")->fetchColumn();

$resumen    = $partial ? [] : gobm_resumen_por_concepto($pdo, ['municipio' => $muni ?: null, 'unidad' => $uni ?: null]);
$municipios = $partial ? [] : gobm_municipios_con_datos($pdo);

ob_start(); ?>
<div id="gobm-pre-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobm-guide-pkpis"><?= gob_kpis([
      ['label' => 'Precios recogidos', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'euro'],
      ['label' => 'Verificados', 'value' => $kVer, 'color' => 'emerald', 'icon' => 'shield-check', 'url' => $urlFn(['ver' => '1', 'p' => 1])],
      ['label' => 'En banco de precios', 'value' => $kBan, 'color' => 'violet', 'icon' => 'database', 'url' => $urlFn(['ban' => '1', 'p' => 1])],
      ['label' => 'Ubicaciones cubiertas', 'value' => $kMuni, 'color' => 'sky', 'icon' => 'map-pin'],
  ], '#gobm-pre-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobm-pre-region', 'router.php?view=gobm_precios') ?>

  <div id="gobm-guide-ptabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>"></th>
        <?= gob_th('concepto', 'Concepto', $sortCol, $sortDir, $urlFn, '#gobm-pre-region') ?>
        <?= gob_th_plain('Horquilla', 'right') ?>
        <?= gob_th('unidad', 'Ud.', $sortCol, $sortDir, $urlFn, '#gobm-pre-region') ?>
        <?= gob_th('ubicacion', 'Ubicación', $sortCol, $sortDir, $urlFn, '#gobm-pre-region') ?>
        <?= gob_th('fiabilidad', 'Fiabilidad', $sortCol, $sortDir, $urlFn, '#gobm-pre-region') ?>
        <?= gob_th('metodo', 'Método', $sortCol, $sortDir, $urlFn, '#gobm-pre-region') ?>
        <?= gob_th_plain('Fuente') ?>
        <?= gob_th('fecha', 'Actualizado', $sortCol, $sortDir, $urlFn, '#gobm-pre-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'Todavía no hay precios recogidos. Lanza un estudio de precios o impórtalos desde un CSV.', 'euro'); ?>
        <?php foreach ($rows as $p): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><input type="checkbox" class="gob-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>" value="<?= (int)$p['id'] ?>"></td>
          <td class="px-3 py-2 max-w-sm">
            <span class="font-medium"><?= s($p['concepto']) ?></span>
            <?php if ((int)$p['verificado'] === 1): ?>
              <i data-lucide="badge-check" class="w-3.5 h-3.5 inline text-emerald-500" title="Verificado"></i>
            <?php else: ?>
              <span class="text-[10.5px] text-amber-600 font-semibold ml-1">sin verificar</span>
            <?php endif; ?>
            <div class="text-[11px] text-slate-400">
              <?= (int)$p['incluye_iva'] === 1 ? 'IVA incl.' : 'sin IVA' ?> ·
              <?= (int)$p['incluye_mo'] === 1 ? 'con MO' : 'solo material' ?>
              <?php if ($p['fecha_vigencia']): ?> · vigente <?= s(gob_date_es((string)$p['fecha_vigencia'])) ?><?php endif; ?>
            </div>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <span class="font-bold"><?= gob_money((float)$p['precio_medio'], '') ?></span>
            <?php if ((float)$p['precio_max'] - (float)$p['precio_min'] > 0.005): ?>
              <div class="text-[11px] text-slate-400"><?= gob_money((float)$p['precio_min'], '') ?>–<?= gob_money((float)$p['precio_max'], '') ?></div>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary"><?= s(gobm_unidad_label((string)$p['unidad'])) ?></td>
          <td class="px-3 py-2 text-secondary"><?= s($p['municipio'] ?: '—') ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobm_fiabilidades(), (string)$p['fiabilidad']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobm_metodos(), (string)$p['metodo']) ?></td>
          <td class="px-3 py-2 max-w-[150px]">
            <?php if ($p['fuente_url']): ?>
              <a href="<?= s($p['fuente_url']) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
                 class="text-indigo-600 hover:underline text-[12px]"><?= s($p['fuente_nombre'] ?: 'origen') ?></a>
            <?php else: ?>
              <span class="text-[12px] text-slate-500"><?= s($p['fuente_nombre'] ?: '—') ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?= s(gob_ago((string)$p['updated_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($bancoOn): ?>
              <button type="button" onclick="gobmPre.promover(<?= (int)$p['id'] ?>)"
                      title="<?= (int)$p['banco_id'] > 0 ? 'Actualizar en el Banco de precios' : 'Promocionar al Banco de precios' ?>"
                      class="p-1.5 rounded-lg hover:bg-slate-100 <?= (int)$p['banco_id'] > 0 ? 'text-violet-600' : 'text-slate-500 hover:text-violet-600' ?>">
                <i data-lucide="database" class="w-4 h-4"></i></button>
            <?php endif; ?>
            <button type="button" onclick='gobmPre.edit(<?= json_encode($p, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmPre.del(<?= (int)$p['id'] ?>)" title="Eliminar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobm-pre-region', 'precios') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_mercado_precios" x-ignore x-data="gobmPreUI()" @gobm-precio-edit.window="openPrecio($event.detail)">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('euro', 'Precios de mercado',
        'Todo lo recogido en los estudios, listo para usarse en presupuestos',
        '<span id="gobm-guide-pnuevo"><button type="button" onclick="gobmPre.new()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo precio</button></span>'
        . '<span id="gobm-guide-pimport"><button type="button" @click="importOpen=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar</button></span>'
        . '<span id="gobm-guide-pexport">' . gob_export_menu('router.php?view=gobm_precios&action=gobm_precio_export') . '</span>'
        . gobm_guide_button('precios'),
        'router.php?view=gobm_mercado', 'Volver a estudios') ?>

  <!-- Resumen agregado por concepto: la "lista de precios actuales" -->
  <div id="gobm-guide-presumen" class="bg-surface rounded-xl border border-slate-200 mb-4" x-data="{ open: <?= $resumen ? 'true' : 'false' ?> }">
    <button type="button" @click="open = !open" class="w-full flex items-center justify-between px-4 py-2.5 text-left">
      <span class="flex items-center gap-2 text-[13px] font-bold text-primary">
        <i data-lucide="list-checks" class="w-4 h-4 text-emerald-500"></i>Lista de precios por concepto y ubicación
        <span class="text-slate-400 font-normal">(<?= count($resumen) ?>)</span>
      </span>
      <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''"></i>
    </button>
    <div x-show="open" x-cloak class="px-4 pb-4 border-t border-slate-100">
      <?php if (!$resumen): ?>
        <p class="text-[12px] text-slate-400 pt-3">Sin datos agregados todavía: recoge algunos precios y aquí verás la horquilla consolidada de cada concepto por ubicación.</p>
      <?php else: ?>
        <p class="text-[11.5px] text-slate-400 pt-3 pb-2 leading-snug">
          Consolidado de todos los registros con el mismo concepto, unidad y ubicación. Cuantas más fuentes tenga, más fiable es la horquilla.
        </p>
        <div class="overflow-x-auto max-h-80 overflow-y-auto"><table class="w-full text-[12.5px]">
          <thead class="bg-slate-50 border-b border-slate-200 sticky top-0"><tr>
            <?= gob_th_plain('Concepto') ?><?= gob_th_plain('Ud.') ?><?= gob_th_plain('Ubicación') ?>
            <?= gob_th_plain('Registros') ?><?= gob_th_plain('Mín.', 'right') ?><?= gob_th_plain('Medio', 'right') ?>
            <?= gob_th_plain('Máx.', 'right') ?><?= gob_th_plain('Último dato') ?>
          </tr></thead>
          <tbody>
            <?php foreach ($resumen as $r): ?>
            <tr class="border-b border-slate-100">
              <td class="px-3 py-1.5 font-medium"><?= s($r['concepto']) ?></td>
              <td class="px-3 py-1.5 text-secondary"><?= s(gobm_unidad_label((string)$r['unidad'])) ?></td>
              <td class="px-3 py-1.5 text-secondary"><?= s($r['municipio'] ?: '—') ?></td>
              <td class="px-3 py-1.5 text-secondary"><?= (int)$r['n'] ?></td>
              <td class="px-3 py-1.5 text-right text-secondary"><?= gob_money((float)$r['pmin'], '') ?></td>
              <td class="px-3 py-1.5 text-right font-semibold"><?= gob_money((float)$r['pmed'], '') ?></td>
              <td class="px-3 py-1.5 text-right text-secondary"><?= gob_money((float)$r['pmax'], '') ?></td>
              <td class="px-3 py-1.5 text-secondary text-[11.5px]"><?= s(gob_ago((string)$r['ult'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>

  <form id="gobm-guide-pfiltros" hx-get="router.php?view=gobm_precios" hx-target="#gobm-pre-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar concepto o fuente…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> min-w-[220px]">
    <select name="uni" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las unidades</option>
      <?php foreach (gobm_unidades() as $k => $v): ?>
        <option value="<?= s($k) ?>" <?= $uni === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="muni" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las ubicaciones</option>
      <?php foreach ($municipios as $m): ?>
        <option value="<?= s($m) ?>" <?= $muni === $m ? 'selected' : '' ?>><?= s($m) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="fia" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Toda fiabilidad</option>
      <?php foreach (gobm_fiabilidades() as $k => $v): ?>
        <option value="<?= s($k) ?>" <?= $fia === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Barra de acciones masivas -->
  <div gob-bulk-bar class="hidden fixed bottom-5 left-1/2 -translate-x-1/2 z-[200] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3 text-[12.5px]">
    <span><strong data-gob-bulk-count>0</strong> seleccionados</span>
    <button type="button" onclick="gobmPre.bulkVerificar()" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 font-semibold">Marcar verificados</button>
    <?php if ($bancoOn): ?>
      <button type="button" onclick="gobmPre.bulkPromover()" class="px-2.5 py-1 rounded-lg bg-violet-600 hover:bg-violet-500 font-semibold">Al banco de precios</button>
    <?php endif; ?>
    <button type="button" onclick="gobmPre.bulkDel()" class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-500 font-semibold">Eliminar</button>
  </div>

  <?= gobm_precio_modal_html(null, 'gobm_precios') ?>

  <!-- Modal importación -->
  <div x-show="importOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="importOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-1">Importar precios</h3>
      <p class="text-[11.5px] text-slate-500 mb-3 leading-snug">
        Una partida por línea, separada por <code>;</code> o tabulador:<br>
        <code>concepto;unidad;precio[;mínimo;máximo;municipio;fuente]</code><br>
        Ejemplo: <code>Excavación en tierras;m3;8,50;7,20;9,90;Carmona;Tarifa Áridos del Sur</code><br>
        Los importes admiten formato español (<code>2.500,75</code>). La primera línea se ignora si es cabecera.
      </p>
      <form hx-post="router.php?view=gobm_precios&action=gobm_precio_import" hx-target="#main-content" hx-swap="innerHTML"
            hx-encoding="multipart/form-data">
        <div class="grid grid-cols-2 gap-3 mb-3">
          <div><?= gob_label('Ubicación por defecto') ?>
            <input name="municipio" placeholder="Carmona" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div><?= gob_label('Fiabilidad') ?>
            <select name="fiabilidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (gobm_fiabilidades() as $k => $v): ?>
                <option value="<?= s($k) ?>" <?= $k === 'media' ? 'selected' : '' ?>><?= s($v['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2"><?= gob_label('Nombre de la fuente') ?>
            <input name="fuente_nombre" placeholder="Tarifa proveedor mayo 2026" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div class="col-span-2"><?= gob_label('Fichero CSV (opcional)') ?>
            <input type="file" name="fichero" accept=".csv,.txt" class="<?= htmlspecialchars(ui_field_classes('file', 'sm'), ENT_QUOTES) ?>">
          </div>
        </div>
        <textarea name="datos" rows="8" placeholder="Excavación en tierras;m3;8,50&#10;Relleno y compactado;m3;12,00"
                  class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm', 'block', 'mono'), ENT_QUOTES) ?>"></textarea>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" @click="importOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Importar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobm-guide-steps-precios">
window.gobmGuideSteps = window.gobmGuideSteps || {};
window.gobmGuideSteps.precios = [
  { sel: null, title: 'Precios de mercado', text: 'La lista acumulada de todos los precios que has recogido, vengan del estudio que vengan o los hayas metido a mano. Es el fondo que va creciendo con el tiempo.' },
  { sel: '#gobm-guide-presumen', title: 'Lista por concepto y ubicación', text: 'Consolida todos los registros del mismo concepto en la misma ubicación: cuántas fuentes lo respaldan y qué horquilla mínimo/medio/máximo sale. Cuantos más registros, más fiable.' },
  { sel: '#gobm-guide-pfiltros', title: 'Filtros', text: 'Busca por concepto o fuente y filtra por unidad, ubicación y fiabilidad. Los indicadores de arriba también filtran al pulsarlos.' },
  { sel: '#gobm-guide-ptabla', title: 'Detalle de cada precio', text: 'Cada fila guarda de dónde salió (enlace a la página original), cómo se obtuvo y si lo ha revisado una persona. El icono de base de datos lo promociona al Banco de precios de Presupuestos IA.' },
  { sel: '#gobm-guide-pimport', title: 'Importar', text: 'Vuelca una tarifa de proveedor o una descarga en CSV: concepto;unidad;precio, admitiendo formato español de números.' },
  { sel: '#gobm-guide-pexport', title: 'Exportar', text: 'Descarga la lista filtrada en Excel o PDF, con la URL de origen de cada precio.' }
];
</script>
<?= gobm_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobm-pre">
(function () {
  if (window.__gobmPreInit) return; window.__gobmPreInit = true;

  var VISTA = 'router.php?view=gobm_precios';

  window.gobmPreUI = function () {
    return {
      precioOpen: false, importOpen: false, precio: {},
      openPrecio: function (p) { this.precio = p || {}; this.precioOpen = true; }
    };
  };

  function seleccionados() {
    return Array.prototype.slice.call(document.querySelectorAll('.gob-row-check:checked')).map(function (c) { return c.value; });
  }
  function recargar() { if (window.gobReload) gobReload('#gobm-pre-region'); }

  window.gobmPre = {
    new: function () { window.dispatchEvent(new CustomEvent('gobm-precio-edit', { detail: {} })); },
    edit: function (p) { window.dispatchEvent(new CustomEvent('gobm-precio-edit', { detail: p })); },
    promover: function (id) {
      gobPost(VISTA + '&action=gobm_precio_promover_lista', { id: id }, function (j) { if (j && j.ok !== false) recargar(); });
    },
    del: function (id) {
      gobConfirm('Eliminar este precio de mercado.', function () {
        gobPost(VISTA + '&action=gobm_precio_delete_lista', { id: id }, function (j) { if (j && j.ok !== false) recargar(); });
      }, { title: 'Eliminar precio', okLabel: 'Eliminar' });
    },
    bulkVerificar: function () {
      var ids = seleccionados(); if (!ids.length) return;
      gobPost(VISTA + '&action=gobm_precio_bulk', { op: 'verificar', valor: '1', ids: ids }, function () { recargar(); });
    },
    bulkPromover: function () {
      var ids = seleccionados(); if (!ids.length) return;
      gobConfirm('Promocionar <strong>' + ids.length + '</strong> precio(s) al Banco de precios de Presupuestos IA.', function () {
        gobPost(VISTA + '&action=gobm_precio_bulk', { op: 'promover', ids: ids }, function () { recargar(); });
      }, { title: 'Promocionar al banco', okLabel: 'Promocionar' });
    },
    bulkDel: function () {
      var ids = seleccionados(); if (!ids.length) return;
      gobConfirm('Eliminar <strong>' + ids.length + '</strong> precio(s).', function () {
        gobPost(VISTA + '&action=gobm_precio_bulk', { op: 'eliminar', ids: ids }, function () { recargar(); });
      }, { title: 'Eliminar precios', okLabel: 'Eliminar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('gobmPreUI');
</script>
