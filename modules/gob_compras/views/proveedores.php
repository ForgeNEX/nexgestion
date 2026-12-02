<?php
/**
 * NEX Obras · gob_compras — PROVEEDORES (listado).
 * Búsqueda en vivo (?partial=table re-renderiza #gobk-prov-region sin perder foco),
 * KPIs clicables, filtros con chips, orden, paginación y export CSV/XLS/PDF.
 * Columnas: nombre, NIF, condiciones de pago, puntualidad y calidad (1-5 estrellas)
 * y estado. Alta/edición en modal (fetch JSON → prov_save), cambio de estado por
 * fila (prov_estado), borrado con confirmación (prov_delete) y selección múltiple
 * para cambio de estado en bloque (prov_bulk). Cada fila enlaza a su ficha 360
 * (gobk_proveedor_detalle: tarifas, historial de precios, pedidos y facturas).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Estrellas 1-5 (puntualidad / calidad)
$stars = function ($n) {
    $n = max(0, min(5, (int)$n));
    $h = '<span class="inline-flex items-center gap-px" title="' . $n . '/5">';
    for ($i = 1; $i <= 5; $i++) {
        $h .= '<i data-lucide="star" class="w-3 h-3 ' . ($i <= $n ? 'text-amber-500' : 'text-slate-200') . '"></i>';
    }
    return $h . '</span>';
};

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (p.nombre LIKE ? OR p.razon_social LIKE ? OR p.nif LIKE ? OR p.email LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobk_estados_proveedor()[$est])) {
    $where .= ' AND p.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobk_estados_proveedor()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('nombre', 'asc');
$sortMap = ['nombre' => 'p.nombre', 'nif' => 'p.nif', 'puntualidad' => 'p.puntualidad',
            'calidad' => 'p.calidad', 'estado' => 'p.estado', 'tarifas' => 'n_tarifas'];
$orderBy = ($sortMap[$sortCol] ?? 'p.nombre') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_proveedores p WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*,
                            (SELECT COUNT(*) FROM gob_tarifas t WHERE t.proveedor_id = p.id) AS n_tarifas,
                            (SELECT COUNT(*) FROM gob_pedidos pe WHERE pe.proveedor_id = p.id) AS n_pedidos,
                            (SELECT COUNT(*) FROM gob_pedidos pe WHERE pe.proveedor_id = p.id AND pe.estado = 'borrador' AND pe.origen = 'presupuesto') AS n_ped_auto
                       FROM gob_proveedores p WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM gob_proveedores WHERE estado='activo'")->fetchColumn();
$kInact   = (int)$pdo->query("SELECT COUNT(*) FROM gob_proveedores WHERE estado='inactivo'")->fetchColumn();
$kPunt    = (float)$pdo->query("SELECT AVG(puntualidad) FROM gob_proveedores WHERE estado='activo'")->fetchColumn();
$kCal     = (float)$pdo->query("SELECT AVG(calidad) FROM gob_proveedores WHERE estado='activo'")->fetchColumn();
$kPedAuto = (int)$pdo->query("SELECT COUNT(*) FROM gob_pedidos WHERE estado='borrador' AND origen='presupuesto'")->fetchColumn();

ob_start(); ?>
<div id="gobk-prov-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobk-guide-kpis"><?= gob_kpis([
      ['label' => 'Proveedores activos', 'value' => $kActivos, 'color' => 'emerald', 'icon' => 'truck',      'url' => $urlFn(['est' => 'activo', 'p' => 1], ['q'])],
      ['label' => 'Inactivos',           'value' => $kInact,   'color' => 'slate',   'icon' => 'circle-off', 'url' => $urlFn(['est' => 'inactivo', 'p' => 1], ['q'])],
      ['label' => 'Puntualidad media',   'value' => number_format($kPunt, 1, ',', '.') . ' / 5', 'color' => 'blue',   'icon' => 'clock'],
      ['label' => 'Calidad media',       'value' => number_format($kCal, 1, ',', '.') . ' / 5',  'color' => 'indigo', 'icon' => 'award'],
      ['label' => 'Pedidos borrador (auto)', 'value' => $kPedAuto, 'sub' => 'generados al aceptar presupuestos', 'color' => $kPedAuto > 0 ? 'amber' : 'slate', 'icon' => 'wand-sparkles'],
  ], '#gobk-prov-region', 'outerHTML') ?></div>

  <?php if ($kPedAuto > 0): ?>
  <div id="gobk-guide-alerta-auto" class="flex items-center gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5 mb-3 text-[12.5px] text-amber-900">
    <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
    <span>Hay <strong><?= $kPedAuto ?></strong> pedido(s) en <strong>borrador</strong> generados automáticamente al aceptar presupuestos, pendientes de revisar y enviar.</span>
    <a<?= gob_nav_attrs('router.php?view=gobk_pedidos&est=borrador&origen=presupuesto') ?> class="ml-auto font-semibold text-amber-800 hover:underline whitespace-nowrap">Ver pedidos →</a>
  </div>
  <?php endif; ?>

  <?= gob_chips($chips, $urlFn, '#gobk-prov-region', 'router.php?view=gobk_proveedores') ?>

  <div id="gob-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="gob-bulk-count">0</span> seleccionados</span>
    <select id="gobk-prov-bulk-est" class="text-[12px] rounded-lg border-0 bg-slate-700 text-white px-2 py-1.5">
      <option value="">Cambiar estado a…</option>
      <?php foreach (gobk_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="gobkProvBulk()" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-[12px] font-semibold">Aplicar</button>
  </div>

  <div id="gobk-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all class="w-3.5 h-3.5 rounded border-slate-300"></th>
        <?= gob_th('nombre', 'Proveedor', $sortCol, $sortDir, $urlFn, '#gobk-prov-region') ?>
        <?= gob_th('nif', 'NIF', $sortCol, $sortDir, $urlFn, '#gobk-prov-region') ?>
        <?= gob_th_plain('Condiciones de pago') ?>
        <?= gob_th('puntualidad', 'Puntualidad', $sortCol, $sortDir, $urlFn, '#gobk-prov-region') ?>
        <?= gob_th('calidad', 'Calidad', $sortCol, $sortDir, $urlFn, '#gobk-prov-region') ?>
        <?= gob_th('tarifas', 'Tarifas', $sortCol, $sortDir, $urlFn, '#gobk-prov-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobk-prov-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(9, 'No hay proveedores que coincidan con los filtros.', 'truck'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=gobk_proveedor_detalle&id=' . (int)$r['id'];
            $json   = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $r['estado'] === 'inactivo' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2"><input type="checkbox" class="gob-row-check w-3.5 h-3.5 rounded border-slate-300" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a<?= gob_nav_attrs($detUrl) ?>
               class="flex items-center gap-2 font-semibold text-indigo-700 hover:underline">
              <?= gob_avatar((string)$r['nombre']) ?>
              <span><?= s((string)$r['nombre']) ?>
                <?php if (!empty($r['email'])): ?><span class="block text-[11px] font-normal text-secondary"><?= s((string)$r['email']) ?></span><?php endif; ?>
              </span>
            </a>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] tabular-nums"><?= s((string)($r['nif'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($r['condiciones_pago'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= $stars($r['puntualidad']) ?></td>
          <td class="px-3 py-2"><?= $stars($r['calidad']) ?></td>
          <td class="px-3 py-2 tabular-nums text-secondary">
            <?= (int)$r['n_tarifas'] ?>
            <?php if ((int)$r['n_ped_auto'] > 0): ?>
            <a<?= gob_nav_attrs($detUrl . '&tab=pedidos') ?> title="<?= (int)$r['n_ped_auto'] ?> pedido(s) borrador generados automáticamente desde presupuesto — revisar" class="ml-1 inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-700 text-[10px] font-semibold align-middle"><i data-lucide="alert-triangle" class="w-2.5 h-2.5"></i><?= (int)$r['n_ped_auto'] ?></a>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobk_estados_proveedor(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a<?= gob_nav_attrs($detUrl) ?> title="Ficha" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick='gobkProvEdit(<?= $json ?>)' title="Editar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobkProvEstado(<?= (int)$r['id'] ?>, '<?= $r['estado'] === 'activo' ? 'inactivo' : 'activo' ?>')" title="<?= $r['estado'] === 'activo' ? 'Desactivar' : 'Activar' ?>" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-amber-600 hover:border-amber-300"><i data-lucide="<?= $r['estado'] === 'activo' ? 'pause' : 'play' ?>" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobkProvDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['nombre'])) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobk-prov-region', 'proveedores') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('truck', 'Proveedores', 'Fichas, condiciones de pago y valoración de puntualidad y calidad',
        '<span id="gobk-guide-export">' . gob_export_menu('router.php?view=gobk_proveedores&action=gobk_prov_export', ['q' => $q, 'est' => $est]) . '</span>'
        . '<button type="button" id="gobk-guide-nuevo" onclick="gobkProvNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo proveedor</button>'
        . gobk_guide_button('proveedores')) ?>
  <div id="gobk-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_compras') ?></div>

  <form id="gobk-guide-filtros" hx-get="router.php?view=gobk_proveedores" hx-target="#gobk-prov-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]" data-gob-filters="#gobk-prov-region"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nombre, NIF o email…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobk_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <datalist id="gobk-condpago-list">
    <?php foreach (gobk_condiciones_pago() as $v): ?><option value="<?= s($v['label']) ?>"><?php endforeach; ?>
  </datalist>

  <!-- Modal alta/edición -->
  <div id="gobk-prov-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="gobk-prov-form" class="p-5" novalidate onsubmit="return gobkProvSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobk-prov-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo proveedor</h3>
          <button type="button" onclick="gobkProvClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Nombre comercial', true) ?><input name="nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Razón social') ?><input name="razon_social" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('NIF') ?><input name="nif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nif" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Teléfono') ?><input name="telefono" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Email') ?><input name="email" type="email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="email" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Condiciones de pago') ?><input name="condiciones_pago" list="gobk-condpago-list" placeholder="Ej.: Transferencia a 30 días fin de mes" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Puntualidad (1-5)') ?><select name="puntualidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= gob_label('Calidad (1-5)') ?><select name="calidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= gob_label('Estado') ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobk_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkProvClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobk-guide-steps-proveedores">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.proveedores = [
  { sel: null, title: 'Proveedores', text: 'Fichas de todos tus proveedores de materiales y servicios: condiciones de pago, valoración de puntualidad y calidad, y acceso directo a sus tarifas, pedidos y facturas.' },
  { sel: '#gobk-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Proveedores activos/inactivos, puntualidad y calidad media (sobre 5) y pedidos en borrador generados automáticamente al aceptar presupuestos. Haz clic en «Activos» o «Inactivos» para filtrar la tabla.' },
  { sel: '#gobk-guide-alerta-auto', title: 'Pedidos borrador pendientes', text: 'Cuando un presupuesto se acepta, el sistema genera automáticamente pedidos de compra en borrador para agilizar la contratación. Este aviso te recuerda revisarlos y enviarlos: mientras estén en borrador no llegan al proveedor.' },
  { sel: '#gobk-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre, NIF o email, y filtra por estado (activo/inactivo). Los resultados se actualizan solos, sin recargar la página.' },
  { sel: '#gobk-guide-tabla', title: 'Listado de proveedores', text: 'Puntualidad y calidad se muestran en estrellas (1-5) y alimentan el «score» del comparador de precios. La columna Tarifas cuenta cuántos materiales tiene tarificados este proveedor; el aviso ⚠ indica pedidos borrador automáticos pendientes de revisar.' },
  { sel: '#gobk-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El ojo abre la ficha 360 del proveedor (tarifas, historial de precios, pedidos, facturas y evaluaciones); el lápiz edita sus datos; el icono de pausa/play activa o desactiva el proveedor; la papelera lo elimina (bloqueado si tiene pedidos o facturas).' },
  { sel: '#gob-bulk-bar', title: 'Selección múltiple', text: 'Marca varios proveedores con las casillas de la izquierda: aparecerá esta barra para cambiar el estado de todos a la vez.' },
  { sel: '#gobk-guide-nuevo', title: 'Nuevo proveedor', text: 'Da de alta un proveedor con sus datos de contacto, NIF, condiciones de pago y valoración inicial de puntualidad y calidad.' },
  { sel: '#gobk-guide-export', title: 'Exportar', text: 'Descarga el listado de proveedores, con los filtros aplicados, en Excel o PDF.' },
  { sel: '#gobk-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Compras: catálogos, integraciones con otros módulos y opciones avanzadas.' }
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-prov">
(function () {
  if (window.__gobkProvInit) return; window.__gobkProvInit = true;
  var URL = 'router.php?view=gobk_proveedores';
  function modal() { return document.getElementById('gobk-prov-modal'); }
  function form()  { return document.getElementById('gobk-prov-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.gobkProvClose = function () { modal().classList.add('hidden'); };
  window.gobkProvNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('gobk-prov-modal-title').textContent = 'Nuevo proveedor';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkProvEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','nombre','razon_social','nif','telefono','email','condiciones_pago','puntualidad','calidad','estado'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('gobk-prov-modal-title').textContent = 'Editar proveedor';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkProvSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobk_prov_save', new FormData(form()), function (j) {
      if (j && j.ok) { gobkProvClose(); gobReload('#gobk-prov-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobkProvEstado = function (id, estado) {
    gobPost(URL + '&action=gobk_prov_estado', { id: id, estado: estado }, function (j) { if (j && j.ok !== false) gobReload('#gobk-prov-region'); });
  };
  window.gobkProvDelete = function (id, name) {
    gobConfirm('Se eliminará el proveedor <strong>' + name + '</strong> y sus tarifas. Los pedidos y facturas existentes lo impiden.', function () {
      gobPost(URL + '&action=gobk_prov_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobk-prov-region'); });
    }, { title: '¿Eliminar proveedor?' });
  };
  window.gobkProvBulk = function () {
    var ids = gobSelectedIds();
    if (!ids.length) { gobToast('Selecciona al menos un proveedor.', 'error'); return; }
    var estado = document.getElementById('gobk-prov-bulk-est').value;
    if (!estado) { gobToast('Elige un estado de destino.', 'error'); return; }
    gobPost(URL + '&action=gobk_prov_bulk', { ids: ids, op: 'estado', estado: estado }, function (j) { if (j && j.ok !== false) gobReload('#gobk-prov-region'); });
  };
})();
</script>
