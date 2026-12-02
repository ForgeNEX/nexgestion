<?php
/**
 * CORECONS · D5 RRHH — TRABAJADORES (plantilla).
 * Listado con búsqueda en vivo (?partial=table re-renderiza #go-trab-region sin
 * perder foco), KPIs clicables, filtros con chips, orden, paginación y export
 * CSV/XLS/PDF. Alta/edición en modal (fetch JSON → trab_save). Cambio de estado
 * y borrado por fila; selección múltiple para estado en bloque (trab_bulk).
 * Cada fila enlaza a la ficha del trabajador (obras_trabajador_detalle).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');
$puedeEditar = go_puede_ver('obras_trabajadores', 'editar');
$puedeEliminar = go_puede_ver('obras_trabajadores', 'eliminar');
$puedeExportar = go_puede_ver('obras_trabajadores', 'exportar');
$puedeBulk = go_puede_ver('obras_trabajadores', 'bulk');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Catálogo de categorías (nombre => label) para filtro, chips y modal
$cats = $pdo->query("SELECT nombre, label FROM go_categorias ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);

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
if (isset(go_estados_trabajador()[$est])) {
    $where .= ' AND t.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_trabajador()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('nombre', 'asc');
$sortMap = ['nombre' => 't.nombre', 'categoria' => 't.categoria', 'coste' => 't.coste_hora',
            'estado' => 't.estado', 'alta' => 't.fecha_alta'];
$orderBy = ($sortMap[$sortCol] ?? 't.nombre') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_trabajadores t WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.* FROM go_trabajadores t WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM go_trabajadores WHERE estado='activo'")->fetchColumn();
$kBaja    = (int)$pdo->query("SELECT COUNT(*) FROM go_trabajadores WHERE estado='baja'")->fetchColumn();
$kJefes   = (int)$pdo->query("SELECT COUNT(*) FROM go_trabajadores WHERE es_jefe_obra=1 AND estado='activo'")->fetchColumn();
$kCoste   = (float)$pdo->query("SELECT AVG(coste_hora) FROM go_trabajadores WHERE estado='activo' AND coste_hora>0")->fetchColumn();

ob_start(); ?>
<div id="go-trab-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => 'Plantilla activa', 'value' => $kActivos, 'color' => 'emerald', 'icon' => 'users',    'url' => $urlFn(['est' => 'activo', 'p' => 1], ['q', 'cat'])],
      ['label' => 'De baja',          'value' => $kBaja,    'color' => 'rose',    'icon' => 'user-minus', 'url' => $urlFn(['est' => 'baja', 'p' => 1], ['q', 'cat'])],
      ['label' => 'Jefes de obra',    'value' => $kJefes,   'color' => 'indigo',  'icon' => 'shield-check'],
      ['label' => 'Coste/hora medio', 'value' => go_money($kCoste), 'color' => 'blue', 'icon' => 'euro'],
  ], '#go-trab-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-trab-region', 'router.php?view=obras_trabajadores') ?>

  <?php if ($puedeBulk): ?><div id="go-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-surface text-primary border border-secondary/10 rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="go-bulk-count">0</span> seleccionados</span>
    <select id="go-trab-bulk-est" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Cambiar estado a…</option>
      <?php foreach (go_estados_trabajador() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="goTrabBulk()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Aplicar</button>
  </div><?php endif; ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?php if ($puedeBulk): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-go-check-all class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>" aria-label="Seleccionar todos los trabajadores"></th><?php endif; ?>
        <?= go_th('nombre', 'Trabajador', $sortCol, $sortDir, $urlFn, '#go-trab-region') ?>
        <?= go_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#go-trab-region') ?>
        <?= go_th('coste', 'Coste/hora', $sortCol, $sortDir, $urlFn, '#go-trab-region') ?>
        <?= go_th_plain('Teléfono') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-trab-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty($puedeBulk ? 7 : 6, 'No hay trabajadores que coincidan con los filtros.', 'users'); ?>
        <?php foreach ($rows as $r):
            $detUrl = 'router.php?view=obras_trabajador_detalle&id=' . (int)$r['id'];
            $editData = array_intersect_key($r, array_flip(['id', 'nombre', 'categoria', 'coste_hora', 'telefono', 'email', 'estado', 'fecha_alta', 'es_jefe_obra']));
            $json   = s(json_encode($editData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/20 <?= $r['estado'] === 'baja' ? 'opacity-60' : '' ?>">
          <?php if ($puedeBulk): ?><td class="px-3 py-2"><input type="checkbox" class="go-row-check <?= s(ui_field_classes('choice', 'sm', 'auto')) ?>" value="<?= (int)$r['id'] ?>" aria-label="Seleccionar <?= s((string)$r['nombre']) ?>"></td><?php endif; ?>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               data-ds-accent="primary" data-ds-accent-role="link" aria-label="Ver ficha de <?= s((string)$r['nombre']) ?>" class="flex items-center gap-2 font-semibold hover:underline">
              <?= go_avatar((string)$r['nombre']) ?>
              <span><?= s((string)$r['nombre']) ?>
                <?php if ((int)$r['es_jefe_obra'] === 1): ?><span class="ml-1 <?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?> align-middle"><i data-lucide="shield-check" class="w-3 h-3"></i>Jefe de obra</span><?php endif; ?>
                <?php if (!empty($r['email'])): ?><span class="block text-[11px] font-normal text-secondary"><?= s((string)$r['email']) ?></span><?php endif; ?>
              </span>
            </a>
          </td>
          <td class="px-3 py-2">
            <span class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>"><i data-lucide="hard-hat" data-ds-accent="primary" data-ds-accent-role="text" aria-hidden="true" class="w-3.5 h-3.5"></i><?= s($cats[$r['categoria']] ?? $r['categoria']) ?></span>
          </td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= go_money((float)$r['coste_hora']) ?><span class="text-[11px] text-secondary font-normal">/h</span></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($r['telefono'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= go_badge(go_estados_trabajador(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Abrir ficha de <?= s((string)$r['nombre']) ?>" title="Ficha" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5"></i></a>
            <?php if ($puedeEditar): ?><button type="button" onclick='goTrabEdit(<?= $json ?>)' aria-label="Editar <?= s((string)$r['nombre']) ?>" title="Editar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
            <?php if ($puedeEliminar): ?><button type="button" onclick="goTrabDelete(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['nombre'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Eliminar <?= s((string)$r['nombre']) ?>" title="Eliminar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-trab-region', 'trabajadores') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?php
  $pageActions = $puedeExportar
      ? go_export_menu('router.php?view=obras_trabajadores&action=trab_export', ['q' => $q, 'cat' => $cat, 'est' => $est])
      : '';
  if ($puedeEditar) $pageActions .= '<button type="button" onclick="goTrabNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nuevo trabajador</button>';
  ?>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('users', 'Trabajadores', 'Plantilla, categorías de oficio, coste/hora y estado', $pageActions) ?>

  <form hx-get="router.php?view=obras_trabajadores" hx-target="#go-trab-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[240px]">
      <i data-lucide="search" aria-hidden="true" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nombre, teléfono o email…" class="<?= s(ui_field_classes('text', 'sm')) ?> pl-10 pr-3">
    </div>
    <select name="cat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las categorías</option>
      <?php foreach ($cats as $k => $lbl): ?><option value="<?= s($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (go_estados_trabajador() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <?php if ($puedeEditar): ?>
  <div id="go-trab-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-trab-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-trab-form" class="core-pines-modal__form" onsubmit="return goTrabSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <div><h3 id="go-trab-modal-title" class="text-xl font-display font-bold text-primary">Nuevo trabajador</h3><p class="mt-1 text-sm text-secondary">Datos laborales y de contacto.</p></div>
          <button type="button" data-core-pines-modal-close="1" onclick="goTrabClose()" aria-label="Cerrar" class="core-pines-modal__close">&times;</button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= go_label('Nombre', true) ?><input name="nombre" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="nombre" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Categoría') ?><select name="categoria" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach ($cats as $k => $lbl): ?><option value="<?= s($k) ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div><?= go_label('Coste/hora (€)') ?><input name="coste_hora" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= go_label('Teléfono') ?><input name="telefono" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= go_label('Email') ?><input name="email" type="email" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= go_label('Fecha de alta') ?><input name="fecha_alta" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= go_label('Estado') ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_estados_trabajador() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><label class="<?= s(ui_field_label_classes('md')) ?> inline-flex items-center gap-2"><input type="checkbox" name="es_jefe_obra" value="1" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"> Es jefe de obra</label></div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" onclick="goTrabClose()" class="<?= s(ui_button_classes('secondary', 'md')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> core-pines-modal__primary-action">Guardar</button>
        </div>
      </form>
    </section>
    </div>
  </div>
  <?php endif; ?>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-trab">
(function () {
  if (window.__goTrabInit) return; window.__goTrabInit = true;
  var URL = 'router.php?view=obras_trabajadores';
  function modal() { return document.getElementById('go-trab-modal'); }
  function form()  { return document.getElementById('go-trab-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function openForm() { if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="nombre"]' }); }

  window.goTrabClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.goTrabNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    if (f.elements['es_jefe_obra']) f.elements['es_jefe_obra'].checked = false;
    document.getElementById('go-trab-modal-title').textContent = 'Nuevo trabajador';
    openForm(); if (window.lucide) lucide.createIcons();
  };
  window.goTrabEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','nombre','categoria','coste_hora','telefono','email','fecha_alta','estado'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    if (f.elements['es_jefe_obra']) f.elements['es_jefe_obra'].checked = String(d.es_jefe_obra) === '1';
    document.getElementById('go-trab-modal-title').textContent = 'Editar trabajador';
    openForm(); if (window.lucide) lucide.createIcons();
  };
  window.goTrabSubmit = function (e) {
    e.preventDefault(); clearErrs();
    goPost(URL + '&action=trab_save', new FormData(form()), function (j) {
      if (j && j.ok) { goTrabClose(); goReload('#go-trab-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.goTrabDelete = function (id, name) {
    name = String(name).replace(/[&<>\"']/g, function (char) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '\"': '&quot;', "'": '&#039;' }[char];
    });
    goConfirm('Se eliminará el trabajador <strong>' + name + '</strong> y sus datos asociados (fichajes, ausencias, EPIs y formación).', function () {
      goPost(URL + '&action=trab_delete', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-trab-region'); });
    }, { title: '¿Eliminar trabajador?' });
  };
  window.goTrabBulk = function () {
    var ids = goSelectedIds();
    if (!ids.length) { goToast('Selecciona al menos un trabajador.', 'error'); return; }
    var estado = document.getElementById('go-trab-bulk-est').value;
    if (!estado) { goToast('Elige un estado de destino.', 'error'); return; }
    goPost(URL + '&action=trab_bulk', { ids: ids, op: 'estado', estado: estado }, function (j) { if (j && j.ok !== false) goReload('#go-trab-region'); });
  };
})();
</script>
