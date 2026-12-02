<?php
/**
 * NEX Obras · gob_rrhh — TRABAJADORES (plantilla).
 * Listado con búsqueda en vivo (?partial=table re-renderiza #gobh-trab-region sin
 * perder foco), KPIs clicables, filtros con chips, orden, paginación y export
 * CSV/XLS/PDF. Alta/edición en modal (fetch JSON → trab_save). Cambio de estado
 * y borrado por fila; selección múltiple para estado en bloque (trab_bulk).
 * Cada fila enlaza a la ficha del trabajador (gobh_trabajador_detalle).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Catálogo de categorías (nombre => label) para filtro, chips y modal
$cats = $pdo->query("SELECT nombre, label FROM gob_categorias ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.nombre LIKE ? OR t.telefono LIKE ? OR t.email LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$cat = (string)($_GET['cat'] ?? '');
if ($cat !== '' && isset($cats[$cat])) {
    $where .= ' AND t.categoria = ?'; $params[] = $cat;
    $chips[] = ['k' => 'cat', 'label' => 'Categoría: ' . $cats[$cat]];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobh_estados_trabajador()[$est])) {
    $where .= ' AND t.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobh_estados_trabajador()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('nombre', 'asc');
$sortMap = ['nombre' => 't.nombre', 'categoria' => 't.categoria', 'coste' => 't.coste_hora',
            'estado' => 't.estado', 'alta' => 't.fecha_alta'];
$orderBy = ($sortMap[$sortCol] ?? 't.nombre') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_trabajadores t WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.* FROM gob_trabajadores t WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM gob_trabajadores WHERE estado='activo'")->fetchColumn();
$kBaja    = (int)$pdo->query("SELECT COUNT(*) FROM gob_trabajadores WHERE estado='baja'")->fetchColumn();
$kJefes   = (int)$pdo->query("SELECT COUNT(*) FROM gob_trabajadores WHERE es_jefe_obra=1 AND estado='activo'")->fetchColumn();
$kCoste   = (float)$pdo->query("SELECT AVG(coste_hora) FROM gob_trabajadores WHERE estado='activo' AND coste_hora>0")->fetchColumn();

ob_start(); ?>
<div id="gobh-trab-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Plantilla activa', 'value' => $kActivos, 'color' => 'emerald', 'icon' => 'users',    'url' => $urlFn(['est' => 'activo', 'p' => 1], ['q', 'cat'])],
      ['label' => 'De baja',          'value' => $kBaja,    'color' => 'rose',    'icon' => 'user-minus', 'url' => $urlFn(['est' => 'baja', 'p' => 1], ['q', 'cat'])],
      ['label' => 'Jefes de obra',    'value' => $kJefes,   'color' => 'indigo',  'icon' => 'shield-check'],
      ['label' => 'Coste/hora medio', 'value' => gob_money($kCoste), 'color' => 'blue', 'icon' => 'euro'],
  ], '#gobh-trab-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobh-trab-region', 'router.php?view=gobh_trabajadores') ?>

  <div id="gob-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="gob-bulk-count">0</span> seleccionados</span>
    <select id="gobh-trab-bulk-est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cambiar estado a…</option>
      <?php foreach (gobh_estados_trabajador() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="gobhTrabBulk()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex">Aplicar</button>
  </div>

  <div id="gobh-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"></th>
        <?= gob_th('nombre', 'Trabajador', $sortCol, $sortDir, $urlFn, '#gobh-trab-region') ?>
        <?= gob_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#gobh-trab-region') ?>
        <?= gob_th('coste', 'Coste/hora', $sortCol, $sortDir, $urlFn, '#gobh-trab-region') ?>
        <?= gob_th_plain('Teléfono') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobh-trab-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(7, 'No hay trabajadores que coincidan con los filtros.', 'users'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=gobh_trabajador_detalle&id=' . (int)$r['id'];
            $json   = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $r['estado'] === 'baja' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2"><input type="checkbox" class="gob-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="flex items-center gap-2 font-semibold text-indigo-700 hover:underline">
              <?= gob_avatar((string)$r['nombre']) ?>
              <span><?= s((string)$r['nombre']) ?>
                <?php if ((int)$r['es_jefe_obra'] === 1): ?><span class="ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 border border-indigo-200 text-indigo-700 text-[10px] font-semibold align-middle"><i data-lucide="shield-check" class="w-3 h-3"></i>Jefe de obra</span><?php endif; ?>
                <?php if (!empty($r['email'])): ?><span class="block text-[11px] font-normal text-secondary"><?= s((string)$r['email']) ?></span><?php endif; ?>
              </span>
            </a>
          </td>
          <td class="px-3 py-2">
            <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="hard-hat" class="w-3.5 h-3.5 text-indigo-500"></i><?= s($cats[$r['categoria']] ?? $r['categoria']) ?></span>
          </td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= gob_money((float)$r['coste_hora']) ?><span class="text-[11px] text-secondary font-normal">/h</span></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($r['telefono'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobh_estados_trabajador(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ficha" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick='gobhTrabEdit(<?= $json ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobhTrabDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['nombre'])) ?>')" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobh-trab-region', 'trabajadores') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('users', 'Trabajadores', 'Plantilla, categorías de oficio, coste/hora y estado',
        '<span id="gobh-guide-export">' . gob_export_menu('router.php?view=gobh_trabajadores&action=gobh_trab_export', ['q' => $q, 'cat' => $cat, 'est' => $est]) . '</span>'
        . '<button type="button" id="gobh-guide-nuevo" onclick="gobhTrabNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo trabajador</button>'
        . gobh_guide_button('trabajadores')) ?>
  <div id="gobh-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_rrhh') ?></div>

  <form id="gobh-guide-filtros" hx-get="router.php?view=gobh_trabajadores" hx-target="#gobh-trab-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nombre, teléfono o email…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="cat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las categorías</option>
      <?php foreach ($cats as $k => $lbl): ?><option value="<?= s($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobh_estados_trabajador() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición -->
  <div id="gobh-trab-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="gobh-trab-form" class="p-5" onsubmit="return gobhTrabSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobh-trab-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo trabajador</h3>
          <button type="button" onclick="gobhTrabClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Nombre', true) ?><input name="nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Categoría') ?><select name="categoria" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach ($cats as $k => $lbl): ?><option value="<?= s($k) ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Coste/hora (€)') ?><input name="coste_hora" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Teléfono') ?><input name="telefono" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Email') ?><input name="email" type="email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Fecha de alta') ?><input name="fecha_alta" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Estado') ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobh_estados_trabajador() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><label class="inline-flex items-center gap-2 text-[12.5px] text-slate-600"><input type="checkbox" name="es_jefe_obra" value="1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Es jefe de obra</label></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhTrabClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
<script data-fragment-script="gobh-guide-steps-trabajadores">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.trabajadores = [
  { sel: null, title: 'Trabajadores', text: 'Plantilla de la obra: cada trabajador tiene una categoría de oficio, un coste/hora y un estado. Esta lista es la base de fichajes, partes diarios, coste/hora real y EPIs/PRL.' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores rápidos', text: 'Plantilla activa, trabajadores de baja, cuántos son jefes de obra y el coste/hora medio de los activos con coste informado. Haz clic en «Plantilla activa» o «De baja» para filtrar la tabla.' },
  { sel: '#gobh-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre, teléfono o email, y combina con categoría de oficio y estado. Los resultados se actualizan solos.' },
  { sel: '#gobh-guide-tabla', title: 'Listado de trabajadores', text: 'El coste/hora mostrado es el guardado en la ficha del trabajador (o su override específico si lo tiene). El icono de escudo junto al nombre marca a los jefes de obra.' },
  { sel: '#gobh-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El ojo abre la ficha completa (documentos, EPIs y formación PRL), el lápiz edita los datos básicos en una ventana emergente y la papelera elimina al trabajador junto con sus fichajes, ausencias, EPIs y formación asociados.' },
  { sel: '#gob-bulk-bar', title: 'Selección múltiple', text: 'Marca varios trabajadores con las casillas de la izquierda: esta barra flotante permite cambiar el estado de todos a la vez, por ejemplo dar de baja a un grupo.' },
  { sel: '#gobh-guide-nuevo', title: 'Nuevo trabajador', text: 'Da de alta un trabajador con su categoría de oficio y coste/hora. Ese coste/hora es el que se imputa por defecto al validar sus fichajes, salvo que tenga un ajuste individual en Coste/hora real.' },
  { sel: '#gobh-guide-export', title: 'Exportar', text: 'Descarga la plantilla (con los filtros aplicados) en Excel o PDF.' },
  { sel: '#gobh-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de RRHH: categorías de oficio, radio admitido para verificar fichajes por geolocalización y otras opciones avanzadas.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<script data-fragment-script="gobh-trab">
(function () {
  if (window.__gobhTrabInit) return; window.__gobhTrabInit = true;
  var URL = 'router.php?view=gobh_trabajadores';
  function modal() { return document.getElementById('gobh-trab-modal'); }
  function form()  { return document.getElementById('gobh-trab-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.gobhTrabClose = function () { modal().classList.add('hidden'); };
  window.gobhTrabNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    if (f.elements['es_jefe_obra']) f.elements['es_jefe_obra'].checked = false;
    document.getElementById('gobh-trab-modal-title').textContent = 'Nuevo trabajador';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobhTrabEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','nombre','categoria','coste_hora','telefono','email','fecha_alta','estado'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    if (f.elements['es_jefe_obra']) f.elements['es_jefe_obra'].checked = String(d.es_jefe_obra) === '1';
    document.getElementById('gobh-trab-modal-title').textContent = 'Editar trabajador';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobhTrabSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobh_trab_save', new FormData(form()), function (j) {
      if (j && j.ok) { gobhTrabClose(); gobReload('#gobh-trab-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobhTrabDelete = function (id, name) {
    gobConfirm('Se eliminará el trabajador <strong>' + name + '</strong> y sus datos asociados (fichajes, ausencias, EPIs y formación).', function () {
      gobPost(URL + '&action=gobh_trab_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobh-trab-region'); });
    }, { title: '¿Eliminar trabajador?' });
  };
  window.gobhTrabBulk = function () {
    var ids = gobSelectedIds();
    if (!ids.length) { gobToast('Selecciona al menos un trabajador.', 'error'); return; }
    var estado = document.getElementById('gobh-trab-bulk-est').value;
    if (!estado) { gobToast('Elige un estado de destino.', 'error'); return; }
    gobPost(URL + '&action=gobh_trab_bulk', { ids: ids, op: 'estado', estado: estado }, function (j) { if (j && j.ok !== false) gobReload('#gobh-trab-region'); });
  };
})();
</script>
