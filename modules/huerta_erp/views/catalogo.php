<?php
/**
 * Grupo Huerta · Catálogo propio de precios (hue_catalogo).
 * CRUD sobre hue_catalogo (código único, descripción, unidad, precio, categoría):
 * es la fuente PRIORIDAD 2 del motor de precios (hue_precio_material: tras las
 * tarifas de proveedor y antes del histórico/banco externo). Búsqueda en vivo,
 * orden, paginación y chips sobre la región #hue-cat-region; alta/edición en
 * modal (cat_save), borrado (cat_delete), import CSV idempotente por código
 * (cat_import) y export (cat_export).
 *
 * Formato de importación: codigo;descripcion;unidad;precio;categoria
 * (cabecera opcional; si el código existe se ACTUALIZA en vez de duplicar).
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');
$puedeEditar = hue_puede_ver('hue_catalogo', 'editar');
$puedeEliminar = hue_puede_ver('hue_catalogo', 'eliminar');
$puedeImportar = hue_puede_ver('hue_catalogo', 'importar');
$puedeExportar = hue_puede_ver('hue_catalogo', 'exportar');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (codigo LIKE ? OR descripcion LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$cat = (string)($_GET['cat'] ?? '');
if (isset(hue_categorias_material()[$cat])) {
    $where .= ' AND categoria = ?'; $params[] = $cat;
    $chips[] = ['k' => 'cat', 'label' => 'Categoría: ' . hue_categorias_material()[$cat]['label']];
}

[$sortCol, $sortDir] = hue_sort('codigo', 'asc');
$sortMap = ['codigo' => 'codigo', 'descripcion' => 'descripcion', 'unidad' => 'unidad', 'precio' => 'precio', 'categoria' => 'categoria', 'fecha' => 'updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 'codigo') . ' ' . $sortDir;

$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_catalogo WHERE $where"); $stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);

$st = $pdo->prepare("SELECT * FROM hue_catalogo WHERE $where ORDER BY $orderBy, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$kTotal = (int)$pdo->query('SELECT COUNT(*) FROM hue_catalogo')->fetchColumn();
$kCats  = (int)$pdo->query('SELECT COUNT(DISTINCT categoria) FROM hue_catalogo')->fetchColumn();
$kMedia = (float)$pdo->query('SELECT COALESCE(AVG(precio),0) FROM hue_catalogo WHERE precio > 0')->fetchColumn();
$kRec   = (int)$pdo->query("SELECT COUNT(*) FROM hue_catalogo WHERE updated_at >= " . hue_sql_datetime_add_days($pdo, -30))->fetchColumn();

// Categorías de material (gestión: modal alta/edición/borrado) con nº de usos.
hue_categorias_material_ensure_schema($pdo);
$catRows = [];
try { $catRows = $pdo->query('SELECT * FROM hue_categorias_material ORDER BY label')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$catUso = [];
try {
    foreach ($pdo->query('SELECT categoria, COUNT(*) c FROM hue_catalogo GROUP BY categoria') as $r) $catUso[$r['categoria']] = ($catUso[$r['categoria']] ?? 0) + (int)$r['c'];
    foreach ($pdo->query('SELECT categoria, COUNT(*) c FROM hue_materiales GROUP BY categoria') as $r) $catUso[$r['categoria']] = ($catUso[$r['categoria']] ?? 0) + (int)$r['c'];
} catch (Throwable $e) {}

ob_start(); ?>
<div id="hue-cat-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Partidas en catálogo', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'book-open'],
      ['label' => 'Categorías en uso', 'value' => $kCats, 'color' => 'violet', 'icon' => 'tags'],
      ['label' => 'Precio medio', 'value' => hue_money($kMedia), 'color' => 'sky', 'icon' => 'euro'],
      ['label' => 'Actualizadas (30 días)', 'value' => $kRec, 'color' => 'emerald', 'icon' => 'refresh-cw'],
  ], '#hue-cat-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-cat-region', 'router.php?view=hue_catalogo') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th('codigo', 'Código', $sortCol, $sortDir, $urlFn, '#hue-cat-region') ?>
        <?= hue_th('descripcion', 'Descripción', $sortCol, $sortDir, $urlFn, '#hue-cat-region') ?>
        <?= hue_th('unidad', 'Ud.', $sortCol, $sortDir, $urlFn, '#hue-cat-region') ?>
        <?= hue_th('precio', 'Precio', $sortCol, $sortDir, $urlFn, '#hue-cat-region') ?>
        <?= hue_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#hue-cat-region') ?>
        <?= hue_th('fecha', 'Actualizado', $sortCol, $sortDir, $urlFn, '#hue-cat-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(7, 'El catálogo está vacío o no hay coincidencias.'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/20">
          <td class="px-3 py-2 font-mono text-[12px] font-semibold"><?= s($r['codigo']) ?></td>
          <td class="px-3 py-2 max-w-md"><?= s($r['descripcion']) ?></td>
          <td class="px-3 py-2 text-secondary"><?= s(hue_unidades()[$r['unidad']]['label'] ?? $r['unidad']) ?></td>
          <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= hue_money($r['precio']) ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_categorias_material(), $r['categoria']) ?></td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(hue_date_es($r['updated_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($puedeEditar): ?><button type="button" onclick='hueCat.edit(<?= s(json_encode(array_intersect_key($r, array_flip(['id', 'codigo', 'descripcion', 'unidad', 'precio', 'categoria'])), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)' aria-label="Editar partida <?= s((string)$r['codigo']) ?>" title="Editar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-4 h-4"></i></button><?php endif; ?>
            <?php if ($puedeEliminar): ?><button type="button" onclick="hueCat.del(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['codigo'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Eliminar partida <?= s((string)$r['codigo']) ?>" title="Eliminar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-4 h-4"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-cat-region', 'partidas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp">
  <?php
  $pageActions = '';
  if ($puedeEditar) $pageActions .= '<button type="button" onclick="hueCat.openNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nueva partida</button>';
  $pageActions .= '<button type="button" onclick="hueCat.openCategories()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="tags" aria-hidden="true" class="w-3.5 h-3.5"></i>Categorías</button>';
  if ($puedeImportar) $pageActions .= '<button type="button" onclick="hueCat.openImport()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="upload" aria-hidden="true" class="w-3.5 h-3.5"></i>Importar CSV</button>';
  if ($puedeExportar) $pageActions .= hue_export_menu('router.php?view=hue_catalogo&action=cat_export', ['q' => $q, 'cat' => $cat]);
  ?>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('book-open', 'Catálogo de partidas', 'Catálogo propio de partidas y precios de la empresa', $pageActions) ?>

  <div class="flex items-start gap-2 bg-neutral/30 border border-secondary/10 rounded-lg px-3 py-2 mb-3">
    <i data-lucide="zap" data-ds-accent="info" data-ds-accent-role="text" aria-hidden="true" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[11.5px] text-secondary leading-snug"><strong>Fuente de precios del motor (prioridad 2, tras tarifas de proveedor).</strong> Cuando una partida de presupuesto no tiene tarifa de proveedor vigente, el motor toma el precio de este catálogo al instante; después caería al histórico de presupuestos aceptados y al banco externo.</p>
  </div>

  <form hx-get="router.php?view=hue_catalogo" hx-target="#hue-cat-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" aria-label="Buscar código o descripción" placeholder="Buscar código o descripción…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[220px]">
    <select name="cat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las categorías</option>
      <?php foreach (hue_categorias_material() as $k => $v): ?><option value="<?= $k ?>" <?= $cat === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <?php if ($puedeEditar): ?>
  <div id="hue-cat-item-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide" x-data="hueCatItemUI()" @hue-cat-new.window="openNew()" @hue-cat-edit.window="openEdit($event.detail)">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="hue-cat-item-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-cat-item-modal-title" class="text-xl font-display font-bold text-primary" x-text="form.id ? 'Editar partida del catálogo' : 'Nueva partida del catálogo'"></h3></div>
        <button type="button" data-core-pines-modal-close="1" onclick="hueCat.closeItem()" aria-label="Cerrar" class="core-pines-modal__close">&times;</button></header>
      <form hx-post="router.php?view=hue_catalogo&action=cat_save" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
        <input type="hidden" name="id" :value="form.id">
        <div class="core-pines-modal__body grid grid-cols-2 gap-3">
          <div><?= hue_label('Código (único)', true) ?><input name="codigo" x-model="form.codigo" required class="<?= hue_input_cls([], 'codigo') ?>"></div>
          <div><?= hue_label('Unidad') ?>
            <select name="unidad" x-model="form.unidad" class="<?= hue_input_cls([], 'unidad', 'select') ?>">
              <?php foreach (hue_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2"><?= hue_label('Descripción', true) ?><input name="descripcion" x-model="form.descripcion" required class="<?= hue_input_cls([], 'descripcion') ?>"></div>
          <div><?= hue_label('Precio €', true) ?><input name="precio" x-model="form.precio" required inputmode="decimal" class="<?= hue_input_cls([], 'precio') ?>"></div>
          <div><?= hue_label('Categoría') ?>
            <select name="categoria" x-model="form.categoria" class="<?= hue_input_cls([], 'categoria', 'select') ?>">
              <?php foreach (hue_categorias_material() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="px-5"><p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="zap" aria-hidden="true" class="w-3 h-3"></i>Al guardar, el motor de presupuestos usa el nuevo precio al instante (queda auditado).</p></div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" onclick="hueCat.closeItem()" class="<?= s(ui_button_classes('secondary', 'md')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> core-pines-modal__primary-action">Guardar</button>
        </div>
      </form>
    </section></div>
  </div>
  <?php endif; ?>

  <?php if ($puedeImportar): ?>
  <div id="hue-cat-import-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="hue-cat-import-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-cat-import-modal-title" class="text-xl font-display font-bold text-primary">Importar catálogo (CSV)</h3></div>
        <button type="button" data-core-pines-modal-close="1" onclick="hueCat.closeImport()" aria-label="Cerrar" class="core-pines-modal__close">&times;</button></header>
      <form hx-post="router.php?view=hue_catalogo&action=cat_import" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
        <div class="core-pines-modal__body">
      <p class="text-[11.5px] text-secondary mb-3 leading-snug">
        Pega el contenido del fichero. Formato con cabecera opcional:<br>
        <code>codigo;descripcion;unidad;precio;categoria</code> (una partida por línea)<br>
        La importación es <strong>idempotente por código</strong>: si el código ya existe se actualiza la partida en vez de duplicarla.
      </p>
        <textarea name="contenido" rows="9" required placeholder="codigo;descripcion;unidad;precio;categoria&#10;CAT-020;Impermeabilización de terraza con lámina asfáltica;m2;24,80;albanileria" class="<?= s(ui_field_classes('textarea', 'sm', 'block', 'mono')) ?>"></textarea></div>
        <div class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" onclick="hueCat.closeImport()" class="<?= s(ui_button_classes('secondary', 'md')) ?> core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> core-pines-modal__primary-action">Importar</button></div>
      </form>
    </section></div>
  </div>
  <?php endif; ?>

  <div id="hue-cat-categories-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide" x-data="hueCatCategoriesUI()" @hue-cat-categories.window="openCategories()">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="hue-cat-categories-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-cat-categories-modal-title" class="text-xl font-display font-bold text-primary">Categorías de material</h3></div>
        <button type="button" data-core-pines-modal-close="1" @click="catFormOpen=false" onclick="hueCat.closeCategories()" aria-label="Cerrar" class="core-pines-modal__close">&times;</button></header>
      <div class="core-pines-modal__body">
      <div x-show="!catFormOpen">
        <div class="max-h-80 overflow-y-auto divide-y divide-secondary/10 border border-secondary/10 rounded-lg mb-3">
          <?php if (!$catRows) echo '<p class="px-3 py-4 text-[12px] text-secondary">No hay categorías creadas.</p>'; ?>
          <?php foreach ($catRows as $cr): ?>
          <div class="flex items-center justify-between gap-2 px-3 py-2">
            <div class="flex items-center gap-2 min-w-0">
              <?= hue_badge(hue_categorias_material(), $cr['nombre']) ?>
              <span class="text-[11px] text-secondary shrink-0"><?= (int)($catUso[$cr['nombre']] ?? 0) ?> uso(s)</span>
            </div>
            <div class="flex items-center gap-1 shrink-0">
              <?php if ($puedeEditar): ?><button type="button" @click='openCatEdit(<?= s(json_encode(array_intersect_key($cr, array_flip(['id', 'nombre', 'label', 'color'])), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)' aria-label="Editar categoría <?= s((string)$cr['label']) ?>" title="Editar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
              <?php if ($cr['nombre'] !== 'general'): ?>
              <?php if ($puedeEliminar): ?><button type="button" onclick="hueCat.delCat(<?= (int)$cr['id'] ?>, <?= s(json_encode((string)$cr['label'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" aria-label="Eliminar categoría <?= s((string)$cr['label']) ?>" title="Eliminar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php if ($puedeEditar): ?><button type="button" @click="openCatNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nueva categoría</button><?php endif; ?>
      </div>

      <?php if ($puedeEditar): ?><div x-show="catFormOpen">
        <h4 class="text-[12.5px] font-semibold text-primary mb-2" x-text="catForm.id ? 'Editar categoría' : 'Nueva categoría'"></h4>
        <form hx-post="router.php?view=hue_catalogo&action=cat_cat_save" hx-target="#main-content" hx-swap="innerHTML">
          <input type="hidden" name="id" :value="catForm.id">
          <div class="grid grid-cols-2 gap-3">
            <div class="col-span-2" x-show="!catForm.id"><?= hue_label('Identificador', true) ?><input name="nombre" x-model="catForm.nombre" placeholder="p. ej. carpinteria_metalica" class="<?= hue_input_cls([], 'nombre') ?>"><p class="text-[10.5px] text-tertiary mt-1">Se genera a partir del nombre si lo dejas vacío. No se puede cambiar después.</p></div>
            <div class="col-span-2"><?= hue_label('Nombre', true) ?><input name="label" x-model="catForm.label" required class="<?= hue_input_cls([], 'label') ?>"></div>
            <div class="col-span-2"><?= hue_label('Color') ?>
              <select name="color" x-model="catForm.color" class="<?= hue_input_cls([], 'color', 'select') ?>">
                <?php foreach (['emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'purple', 'fuchsia', 'lime', 'amber', 'orange', 'yellow', 'red', 'rose', 'slate'] as $c): ?><option value="<?= $c ?>"><?= ucfirst($c) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" @click="catFormOpen=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
          </div>
        </form>
      </div><?php endif; ?>
      </div>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-cat">
(function () {
  if (window.__goCatInit) return; window.__goCatInit = true;
  window.hueCatItemUI = function () {
    return {
      form: { id: '', codigo: '', descripcion: '', unidad: 'ud', precio: '', categoria: 'general' },
      openNew: function () { this.form = { id: '', codigo: '', descripcion: '', unidad: 'ud', precio: '', categoria: 'general' }; window.hueCat.openModal('hue-cat-item-modal', '[name="codigo"]'); },
      openEdit: function (r) { this.form = { id: r.id, codigo: r.codigo, descripcion: r.descripcion, unidad: r.unidad, precio: r.precio, categoria: r.categoria }; window.hueCat.openModal('hue-cat-item-modal', '[name="codigo"]'); }
    };
  };
  window.hueCatCategoriesUI = function () {
    return {
      catFormOpen: false,
      catForm: { id: '', nombre: '', label: '', color: 'slate' },
      openCategories: function () { this.catFormOpen = false; window.hueCat.openModal('hue-cat-categories-modal'); },
      openCatNew: function () { this.catForm = { id: '', nombre: '', label: '', color: 'slate' }; this.catFormOpen = true; },
      openCatEdit: function (r) { this.catForm = { id: r.id, nombre: r.nombre, label: r.label, color: r.color }; this.catFormOpen = true; }
    };
  };
  window.hueCat = {
    openModal: function (id, initialFocus) {
      var root = document.getElementById(id);
      if (root && window.CorePines) window.CorePines.openModal(root, initialFocus ? { initialFocus: initialFocus } : {});
    },
    closeModal: function (id) {
      var root = document.getElementById(id);
      if (root && window.CorePines) window.CorePines.closeModal(root);
    },
    openNew: function () { window.dispatchEvent(new CustomEvent('hue-cat-new')); },
    openCategories: function () { window.dispatchEvent(new CustomEvent('hue-cat-categories')); },
    openImport: function () { window.hueCat.openModal('hue-cat-import-modal', '[name="contenido"]'); },
    closeItem: function () { window.hueCat.closeModal('hue-cat-item-modal'); },
    closeImport: function () { window.hueCat.closeModal('hue-cat-import-modal'); },
    closeCategories: function () { window.hueCat.closeModal('hue-cat-categories-modal'); },
    escapeHtml: function (value) {
      return String(value).replace(/[&<>\"']/g, function (char) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '\"': '&quot;', "'": '&#039;' }[char];
      });
    },
    edit: function (r) { window.dispatchEvent(new CustomEvent('hue-cat-edit', { detail: r })); },
    del: function (id, cod) {
      cod = window.hueCat.escapeHtml(cod);
      hueConfirm('Eliminar la partida <strong>' + cod + '</strong> del catálogo. El motor dejará de usarla como fuente prioridad 2.', function () {
        huePost('router.php?view=hue_catalogo&action=cat_delete', { id: id }, function (j) { if (j && j.ok !== false && window.hueReload) hueReload('#hue-cat-region'); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    },
    delCat: function (id, label) {
      label = window.hueCat.escapeHtml(label);
      hueConfirm('Eliminar la categoría <strong>' + label + '</strong>. Solo es posible si ninguna partida o material la usa.', function () {
        huePost('router.php?view=hue_catalogo&action=cat_cat_delete', { id: id }, function (j) {
          if (j && j.ok !== false && window.hueReload) window.hueReload('#main-content');
        });
      }, { title: 'Eliminar categoría', okLabel: 'Eliminar' });
    }
  };
})();
</script>
