<?php
/**
 * Grupo Huerta · D6 Compras — PROVEEDORES (listado).
 * Búsqueda en vivo (?partial=table re-renderiza #hue-prov-region sin perder foco),
 * KPIs clicables, filtros con chips, orden, paginación y export CSV/XLS/PDF.
 * Columnas: nombre, NIF, condiciones de pago, puntualidad y calidad (1-5 estrellas)
 * y estado. Alta/edición en modal (fetch JSON → prov_save), cambio de estado por
 * fila (prov_estado), borrado con confirmación (prov_delete) y selección múltiple
 * para cambio de estado en bloque (prov_bulk). Cada fila enlaza a su ficha 360
 * (hue_proveedor_detalle: tarifas, historial de precios, pedidos y facturas).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Estrellas 1-5 (puntualidad / calidad)
$stars = function ($n, string $label) {
    $n = max(0, min(5, (int)$n));
    $h = '<span data-pines-rating-group="1" data-rating-value="' . $n . '" class="inline-flex items-center gap-px" role="img" aria-label="' . s($label . ' ' . $n . ' de 5') . '">';
    for ($i = 1; $i <= 5; $i++) {
        $h .= '<i data-lucide="star" aria-hidden="true" data-star-value="' . $i . '" ' . ui_selected_attribute($i <= $n, 'pressed') . ' class="w-3 h-3"></i>';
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
if (isset(hue_estados_proveedor()[$est])) {
    $where .= ' AND p.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_proveedor()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('nombre', 'asc');
$sortMap = ['nombre' => 'p.nombre', 'nif' => 'p.nif', 'puntualidad' => 'p.puntualidad',
            'calidad' => 'p.calidad', 'estado' => 'p.estado', 'tarifas' => 'n_tarifas'];
$orderBy = ($sortMap[$sortCol] ?? 'p.nombre') . ' ' . $sortDir;
$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_proveedores p WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*,
                            (SELECT COUNT(*) FROM hue_tarifas t WHERE t.proveedor_id = p.id) AS n_tarifas,
                            (SELECT COUNT(*) FROM hue_pedidos pe WHERE pe.proveedor_id = p.id) AS n_pedidos
                       FROM hue_proveedores p WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM hue_proveedores WHERE estado='activo'")->fetchColumn();
$kInact   = (int)$pdo->query("SELECT COUNT(*) FROM hue_proveedores WHERE estado='inactivo'")->fetchColumn();
$kPunt    = (float)$pdo->query("SELECT AVG(puntualidad) FROM hue_proveedores WHERE estado='activo'")->fetchColumn();
$kCal     = (float)$pdo->query("SELECT AVG(calidad) FROM hue_proveedores WHERE estado='activo'")->fetchColumn();

ob_start(); ?>
<div id="hue-prov-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Proveedores activos', 'value' => $kActivos, 'color' => 'emerald', 'icon' => 'truck',      'url' => $urlFn(['est' => 'activo', 'p' => 1], ['q'])],
      ['label' => 'Inactivos',           'value' => $kInact,   'color' => 'slate',   'icon' => 'circle-off', 'url' => $urlFn(['est' => 'inactivo', 'p' => 1], ['q'])],
      ['label' => 'Puntualidad media',   'value' => number_format($kPunt, 1, ',', '.') . ' / 5', 'color' => 'blue',   'icon' => 'clock'],
      ['label' => 'Calidad media',       'value' => number_format($kCal, 1, ',', '.') . ' / 5',  'color' => 'indigo', 'icon' => 'award'],
  ], '#hue-prov-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-prov-region', 'router.php?view=hue_proveedores') ?>

  <div id="hue-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-primary text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="hue-bulk-count">0</span> seleccionados</span>
    <select id="hue-prov-bulk-est" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Cambiar estado a…</option>
      <?php foreach (hue_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="hueProvBulk()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Aplicar</button>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-hue-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"></th>
        <?= hue_th('nombre', 'Proveedor', $sortCol, $sortDir, $urlFn, '#hue-prov-region') ?>
        <?= hue_th('nif', 'NIF', $sortCol, $sortDir, $urlFn, '#hue-prov-region') ?>
        <?= hue_th_plain('Condiciones de pago') ?>
        <?= hue_th('puntualidad', 'Puntualidad', $sortCol, $sortDir, $urlFn, '#hue-prov-region') ?>
        <?= hue_th('calidad', 'Calidad', $sortCol, $sortDir, $urlFn, '#hue-prov-region') ?>
        <?= hue_th('tarifas', 'Tarifas', $sortCol, $sortDir, $urlFn, '#hue-prov-region') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-prov-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(9, 'No hay proveedores que coincidan con los filtros.', 'truck'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=hue_proveedor_detalle&id=' . (int)$r['id'];
            $json   = s(json_encode($r, JSON_UNESCAPED_UNICODE));
            $deleteNameJs = s(json_encode((string)$r['nombre'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20 <?= $r['estado'] === 'inactivo' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2"><input type="checkbox" class="hue-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               data-ds-accent="primary" data-ds-accent-role="text" class="flex items-center gap-2 font-semibold hover:underline">
              <?= hue_avatar((string)$r['nombre']) ?>
              <span><?= s((string)$r['nombre']) ?>
                <?php if (!empty($r['email'])): ?><span class="block text-[11px] font-normal text-secondary"><?= s((string)$r['email']) ?></span><?php endif; ?>
              </span>
            </a>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] tabular-nums"><?= s((string)($r['nif'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($r['condiciones_pago'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= $stars($r['puntualidad'], 'Puntualidad') ?></td>
          <td class="px-3 py-2"><?= $stars($r['calidad'], 'Calidad') ?></td>
          <td class="px-3 py-2 tabular-nums text-secondary"><?= (int)$r['n_tarifas'] ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_proveedor(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Ficha de <?= s((string)$r['nombre']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick='hueProvEdit(<?= $json ?>)' aria-label="Editar <?= s((string)$r['nombre']) ?>" aria-haspopup="dialog" aria-controls="hue-prov-modal" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="hueProvEstado(<?= (int)$r['id'] ?>, '<?= $r['estado'] === 'activo' ? 'inactivo' : 'activo' ?>')" aria-label="<?= $r['estado'] === 'activo' ? 'Desactivar' : 'Activar' ?> <?= s((string)$r['nombre']) ?>" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="<?= $r['estado'] === 'activo' ? 'pause' : 'play' ?>" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="hueProvDelete(<?= (int)$r['id'] ?>, <?= $deleteNameJs ?>)" aria-label="Eliminar <?= s((string)$r['nombre']) ?>" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-prov-region', 'proveedores') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('truck', 'Proveedores', 'Fichas, condiciones de pago y valoración de puntualidad y calidad',
        hue_export_menu('router.php?view=hue_proveedores&action=prov_export', ['q' => $q, 'est' => $est])
        . '<button type="button" aria-haspopup="dialog" aria-controls="hue-prov-modal" onclick="hueProvNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nuevo proveedor</button>') ?>

  <form hx-get="router.php?view=hue_proveedores" hx-target="#hue-prov-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" data-ds-accent="neutral" data-ds-accent-role="text" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nombre, NIF o email…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición -->
  <div id="hue-prov-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-prov-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-prov-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-prov-form" class="core-pines-modal__form" onsubmit="return hueProvSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-prov-modal-title" class="core-pines-modal__title">Nuevo proveedor</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar formulario de proveedor" class="core-pines-modal__close"><i data-lucide="x" aria-hidden="true" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Nombre comercial', true) ?><input name="nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Razón social') ?><input name="razon_social" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('NIF') ?><input name="nif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nif" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Teléfono') ?><input name="telefono" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('Email') ?><input name="email" type="email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="email" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Condiciones de pago') ?><input name="condiciones_pago" placeholder="Ej.: Transferencia a 30 días fin de mes" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('Puntualidad (1-5)') ?><select name="puntualidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= hue_label('Calidad (1-5)') ?><select name="calidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= hue_label('Estado') ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (hue_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-prov">
(function () {
  if (window.__goProvInit) return; window.__goProvInit = true;
  var URL = 'router.php?view=hue_proveedores';
  function modal() { return document.getElementById('hue-prov-modal'); }
  function form()  { return document.getElementById('hue-prov-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.hueProvClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.hueProvNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('hue-prov-modal-title').textContent = 'Nuevo proveedor';
    if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="nombre"]' });
  };
  window.hueProvEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','nombre','razon_social','nif','telefono','email','condiciones_pago','puntualidad','calidad','estado'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('hue-prov-modal-title').textContent = 'Editar proveedor';
    if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="nombre"]' });
  };
  window.hueProvSubmit = function (e) {
    e.preventDefault(); clearErrs();
    huePost(URL + '&action=prov_save', new FormData(form()), function (j) {
      if (j && j.ok) { hueProvClose(); hueReload('#hue-prov-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.hueProvEstado = function (id, estado) {
    huePost(URL + '&action=prov_estado', { id: id, estado: estado }, function (j) { if (j && j.ok !== false) hueReload('#hue-prov-region'); });
  };
  window.hueProvDelete = function (id, name) {
    hueConfirm('Se eliminará el proveedor <strong>' + name + '</strong> y sus tarifas. Los pedidos y facturas existentes lo impiden.', function () {
      huePost(URL + '&action=prov_delete', { id: id }, function (j) { if (j && j.ok !== false) hueReload('#hue-prov-region'); });
    }, { title: '¿Eliminar proveedor?' });
  };
  window.hueProvBulk = function () {
    var ids = hueSelectedIds();
    if (!ids.length) { hueToast('Selecciona al menos un proveedor.', 'error'); return; }
    var estado = document.getElementById('hue-prov-bulk-est').value;
    if (!estado) { hueToast('Elige un estado de destino.', 'error'); return; }
    huePost(URL + '&action=prov_bulk', { ids: ids, op: 'estado', estado: estado }, function (j) { if (j && j.ok !== false) hueReload('#hue-prov-region'); });
  };
})();
</script>
