<?php
/**
 * NEX Obras · gob_presupuestos · Catálogo propio de precios (gobp_catalogo).
 * CRUD sobre gob_catalogo (código único, descripción, unidad, precio, categoría):
 * es la fuente PRIORIDAD 2 del motor de precios (gob_precio_material: tras las
 * tarifas de proveedor y antes del histórico/banco externo). Búsqueda en vivo,
 * orden, paginación y chips sobre la región #go-cat-region; alta/edición en
 * modal (gobp_cat_save), borrado (gobp_cat_delete), import CSV idempotente por código
 * (gobp_cat_import) y export (gobp_cat_export).
 *
 * Formato de importación: codigo;descripcion;unidad;precio;categoria
 * (cabecera opcional; si el código existe se ACTUALIZA en vez de duplicar).
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$permissionGroupId = isset($current_group_id) ? (int)$current_group_id : null;
$canCatalogAction = static fn(string $permission): bool => isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_presupuestos', 'gobp_catalogo.' . $permission, $permissionGroupId);
$canEdit = $canCatalogAction('editar');
$canDelete = $canCatalogAction('eliminar');
$canImport = $canCatalogAction('importar');
$canExport = $canCatalogAction('exportar');
$canBulk = $canCatalogAction('bulk');
$canCompare = $canCatalogAction('ver');
$hasCompras = gob_module_active('gob_compras');
$canManageCategories = $hasCompras && ($canEdit || $canDelete);
$fieldLabel = static function (string $text, string $for, bool $required = false, bool $visuallyHidden = false): string {
    $classes = ui_field_label_classes('sm') . ($visuallyHidden ? ' sr-only' : '');
    return '<label for="' . s($for) . '" class="' . s($classes) . '">' . s($text)
        . ($required ? ' <span aria-hidden="true" class="text-red-500">*</span>' : '') . '</label>';
};

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (codigo LIKE ? OR descripcion LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$cat = (string)($_GET['cat'] ?? '');
if (isset(gob_categorias_material()[$cat])) {
    $where .= ' AND categoria = ?'; $params[] = $cat;
    $chips[] = ['k' => 'cat', 'label' => 'Categoría: ' . gob_categorias_material()[$cat]['label']];
}

[$sortCol, $sortDir] = gob_sort('codigo', 'asc');
$sortMap = ['codigo' => 'codigo', 'descripcion' => 'descripcion', 'unidad' => 'unidad', 'precio' => 'precio', 'categoria' => 'categoria', 'fecha' => 'updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 'codigo') . ' ' . $sortDir;

$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_catalogo WHERE $where"); $stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT * FROM gob_catalogo WHERE $where ORDER BY $orderBy, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
$showRowActions = $canCompare || $canEdit || $canDelete;
$tableColumnCount = 6 + ($canBulk ? 1 : 0) + ($showRowActions ? 1 : 0);

$kTotal = (int)$pdo->query('SELECT COUNT(*) FROM gob_catalogo')->fetchColumn();
$kCats  = (int)$pdo->query('SELECT COUNT(DISTINCT categoria) FROM gob_catalogo')->fetchColumn();
$kMedia = (float)$pdo->query('SELECT COALESCE(AVG(precio),0) FROM gob_catalogo WHERE precio > 0')->fetchColumn();
$kRec   = (int)$pdo->query("SELECT COUNT(*) FROM gob_catalogo WHERE updated_at >= " . gob_sql_datetime_add_days($pdo, -30))->fetchColumn();

// Categorías de material (gestión: modal alta/edición/borrado) con nº de usos.
gob_categorias_material_ensure_schema($pdo);
$catRows = [];
try { $catRows = $pdo->query('SELECT * FROM gob_categorias_material ORDER BY label')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$catUso = [];
try {
    foreach ($pdo->query('SELECT categoria, COUNT(*) c FROM gob_catalogo GROUP BY categoria') as $r) $catUso[$r['categoria']] = ($catUso[$r['categoria']] ?? 0) + (int)$r['c'];
    foreach ($pdo->query('SELECT categoria, COUNT(*) c FROM gob_materiales GROUP BY categoria') as $r) $catUso[$r['categoria']] = ($catUso[$r['categoria']] ?? 0) + (int)$r['c'];
} catch (Throwable $e) {}

ob_start(); ?>
<div id="go-cat-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobp-guide-kpis"><?= gob_kpis([
      ['label' => 'Partidas en catálogo', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'book-open'],
      ['label' => 'Categorías en uso', 'value' => $kCats, 'color' => 'violet', 'icon' => 'tags'],
      ['label' => 'Precio medio', 'value' => gob_money($kMedia), 'color' => 'sky', 'icon' => 'euro'],
      ['label' => 'Actualizadas (30 días)', 'value' => $kRec, 'color' => 'emerald', 'icon' => 'refresh-cw'],
  ], '#go-cat-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-cat-region', 'router.php?view=gobp_catalogo') ?>

  <div id="gobp-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php if ($canBulk): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all aria-label="Seleccionar todas las partidas visibles" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"></th><?php endif; ?>
        <?= gob_th('codigo', 'Código', $sortCol, $sortDir, $urlFn, '#go-cat-region') ?>
        <?= gob_th('descripcion', 'Descripción', $sortCol, $sortDir, $urlFn, '#go-cat-region') ?>
        <?= gob_th('unidad', 'Ud.', $sortCol, $sortDir, $urlFn, '#go-cat-region') ?>
        <?= gob_th('precio', 'Precio', $sortCol, $sortDir, $urlFn, '#go-cat-region') ?>
        <?= gob_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#go-cat-region') ?>
        <?= gob_th('fecha', 'Actualizado', $sortCol, $sortDir, $urlFn, '#go-cat-region') ?>
        <?php if ($showRowActions) echo gob_th_plain('Acciones', 'right'); ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty($tableColumnCount, 'El catálogo está vacío o no hay coincidencias.'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <?php if ($canBulk): ?><td class="px-3 py-2"><input type="checkbox" aria-label="Seleccionar partida <?= s($r['codigo']) ?>" class="gob-row-check <?= s(ui_field_classes('choice', 'sm', 'auto')) ?>" value="<?= (int)$r['id'] ?>"></td><?php endif; ?>
          <td class="px-3 py-2 font-mono text-[12px] font-semibold"><?= s($r['codigo']) ?></td>
          <td class="px-3 py-2 max-w-md"><?= s($r['descripcion']) ?></td>
          <td class="px-3 py-2 text-secondary"><?= s(gobp_unidades()[$r['unidad']]['label'] ?? $r['unidad']) ?></td>
          <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= gob_money($r['precio']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gob_categorias_material(), $r['categoria']) ?></td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_date_es($r['updated_at'])) ?></td>
          <?php if ($showRowActions): ?><td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($canCompare): ?><button type="button" onclick="goCat.comparar(<?= (int)$r['id'] ?>)" title="Comparar con banco/tarifas de proveedores" aria-label="Comparar precios de <?= s($r['codigo']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="scale" class="w-4 h-4"></i></button><?php endif; ?>
            <?php if ($canEdit): ?><button type="button" onclick='goCat.edit(<?= json_encode($r, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" aria-label="Editar partida <?= s($r['codigo']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button><?php endif; ?>
            <?php if ($canDelete): ?><button type="button" onclick="goCat.del(<?= (int)$r['id'] ?>,'<?= s($r['codigo']) ?>')" title="Eliminar" aria-label="Eliminar partida <?= s($r['codigo']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button><?php endif; ?>
          </td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-cat-region', 'partidas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_presupuestos" x-ignore x-data="goCatUI()" @go-cat-edit.window="openEdit($event.detail)">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?php
  $pageActions = '';
  if ($canEdit) $pageActions .= '<span id="gobp-guide-nueva"><button type="button" @click="openNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva partida</button></span>';
  if ($canManageCategories) $pageActions .= '<span id="gobp-guide-categorias"><button type="button" @click="openCategories()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="tags" class="w-3.5 h-3.5"></i>Categorías</button></span>';
  if ($canImport) $pageActions .= '<span id="gobp-guide-importar"><button type="button" @click="openImport()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar CSV</button></span>';
  if ($canExport) $pageActions .= '<span id="gobp-guide-export">' . gob_export_menu('router.php?view=gobp_catalogo&action=gobp_cat_export', ['q' => $q, 'cat' => $cat]) . '</span>';
  $pageActions .= gobp_guide_button('catalogo');
  echo gob_page_header('book-open', 'Catálogo de precios', 'Catálogo propio de partidas y precios de la empresa', $pageActions);
  ?>

  <div id="gobp-guide-prioridad" class="flex items-start gap-2 bg-sky-50 border border-sky-100 rounded-lg px-3 py-2 mb-3">
    <i data-lucide="zap" class="w-4 h-4 text-sky-500 mt-0.5 shrink-0"></i>
    <p class="text-[11.5px] text-sky-900 leading-snug"><strong>Fuente de precios del motor (prioridad 2, tras tarifas de proveedor).</strong> Cuando una partida de presupuesto no tiene tarifa de proveedor vigente, el motor toma el precio de este catálogo al instante; después caería al histórico de presupuestos aceptados y al banco externo.</p>
  </div>

  <form id="gobp-guide-filtros" hx-get="router.php?view=gobp_catalogo" hx-target="#go-cat-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <?= $fieldLabel('Buscar código o descripción', 'go-cat-filter-q', false, true) ?>
    <input id="go-cat-filter-q" name="q" value="<?= s($q) ?>" placeholder="Buscar código o descripción…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[220px]">
    <label for="go-cat-filter-category" class="sr-only">Filtrar por categoría</label>
    <select id="go-cat-filter-category" name="cat" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todas las categorías</option>
      <?php foreach (gob_categorias_material() as $k => $v): ?><option value="<?= $k ?>" <?= $cat === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <!-- Barra de selección múltiple: edición masiva de precio -->
  <?php if ($canBulk): ?><div id="gob-bulk-bar" class="hidden items-center gap-3 mb-3 px-3.5 py-2 rounded-xl bg-slate-900 text-white text-[12.5px]">
    <span><strong id="gob-bulk-count">0</strong> seleccionadas</span>
    <div class="flex items-center gap-2">
      <?= $fieldLabel('Tipo de incremento', 'go-cat-bulk-modo', false, true) ?>
      <select id="go-cat-bulk-modo" aria-label="Tipo de incremento" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
        <option value="pct">Incremento %</option>
        <option value="fijo">Incremento fijo €</option>
      </select>
      <?= $fieldLabel('Valor del incremento', 'go-cat-bulk-valor', false, true) ?>
      <input id="go-cat-bulk-valor" type="number" step="any" placeholder="valor" aria-label="Valor del incremento" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-24">
      <button type="button" onclick="goCat.bulkAplicar()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Aplicar a precio</button>
    </div>
  </div><?php endif; ?>

  <?= $region ?>

  <!-- Modal comparativa: banco de precios + tarifas de proveedores (solo lectura) -->
  <?php if ($canCompare): ?><div id="go-cat-compare-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-cat-compare-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-lg">
      <header class="core-pines-modal__header"><h3 id="go-cat-compare-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="scale" class="w-4 h-4 text-emerald-500"></i>Comparativa de precios</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3"><span x-text="cmp.codigo"></span> — <span x-text="cmp.descripcion"></span></p>
      <template x-if="cmp.loading"><p class="text-[12px] text-slate-400 py-4 text-center">Comparando…</p></template>
      <div class="space-y-1.5" x-show="!cmp.loading">
        <div class="flex items-center justify-between px-3 py-2 rounded-lg border border-slate-200">
          <span class="text-[12.5px] font-medium">Catálogo propio</span>
          <span class="text-[13px] font-bold" x-text="cmp.precio_propio_fmt"></span>
        </div>
        <div class="flex items-center justify-between px-3 py-2 rounded-lg border" :class="cmp.banco ? 'border-amber-200 bg-amber-50' : 'border-slate-200'">
          <span class="text-[12.5px] font-medium">Banco de precios</span>
          <span class="text-[13px] font-bold" x-text="cmp.banco ? cmp.banco.precio_fmt : 'Sin dato'"></span>
        </div>
        <div class="flex items-center justify-between px-3 py-2 rounded-lg border" :class="cmp.proveedor ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200'" x-show="cmp.compras_activo">
          <span class="text-[12.5px] font-medium">Mejor tarifa proveedor <span class="text-[10.5px] text-slate-400" x-text="cmp.proveedor ? cmp.proveedor.proveedor : ''"></span></span>
          <span class="text-[13px] font-bold" x-text="cmp.proveedor ? cmp.proveedor.precio_fmt : 'Sin dato'"></span>
        </div>
        <p class="text-[11px] text-slate-400" x-show="!cmp.compras_activo">Módulo Compras (tarifas de proveedor) no está instalado.</p>
      </div>
      </div><div class="core-pines-modal__footer flex justify-end"><button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cerrar</button></div>
    </section></div>
  </div><?php endif; ?>

  <!-- Modal alta/edición -->
  <?php if ($canEdit): ?><div id="go-cat-form-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-cat-form-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-lg">
      <header class="core-pines-modal__header"><h3 id="go-cat-form-title" class="text-[14px] font-bold text-slate-900" x-text="form.id ? 'Editar partida del catálogo' : 'Nueva partida del catálogo'"></h3></header>
      <form class="core-pines-modal__form" @submit.prevent="savePartida($event)">
        <input type="hidden" name="id" :value="form.id">
        <div class="core-pines-modal__body grid grid-cols-2 gap-3 p-5">
          <div><?= $fieldLabel('Código (único)', 'go-cat-form-codigo', true) ?><input id="go-cat-form-codigo" name="codigo" x-model="form.codigo" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Unidad', 'go-cat-form-unidad') ?>
            <select id="go-cat-form-unidad" name="unidad" x-model="form.unidad" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gobp_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2"><?= $fieldLabel('Descripción', 'go-cat-form-descripcion', true) ?><input id="go-cat-form-descripcion" name="descripcion" x-model="form.descripcion" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Precio €', 'go-cat-form-precio', true) ?><input id="go-cat-form-precio" name="precio" x-model="form.precio" required inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Categoría', 'go-cat-form-categoria') ?>
            <select id="go-cat-form-categoria" name="categoria" x-model="form.categoria" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gob_categorias_material() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-2 px-5 flex items-center gap-1"><i data-lucide="zap" class="w-3 h-3"></i>Al guardar, el motor de presupuestos usa el nuevo precio al instante (queda auditado).</p>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
        </div>
      </form>
    </section></div>
  </div><?php endif; ?>

  <!-- Modal importación CSV -->
  <?php if ($canImport): ?><div id="go-cat-import-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-cat-import-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="go-cat-import-title" class="text-[14px] font-bold text-slate-900">Importar catálogo (CSV)</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[11.5px] text-slate-500 mb-3 leading-snug">
        Carga el fichero <strong>.csv</strong> con el selector (se vuelca aquí abajo) o pega el contenido a mano. Formato con cabecera opcional:<br>
        <code>codigo;descripcion;unidad;precio;categoria</code> (una partida por línea)<br>
        Separador <code>;</code>, <code>,</code> o tabulador · precios en formato español (<code>24,80</code>) o con punto decimal.<br>
        La importación es <strong>idempotente por código</strong>: si el código ya existe se actualiza la partida en vez de duplicarla. Al terminar verás cuántas se han creado, actualizado y descartado.
      </p>
      <form class="core-pines-modal__form" hx-post="router.php?view=gobp_catalogo&action=gobp_cat_import" hx-target="#main-content" hx-swap="innerHTML">
        <div class="flex flex-wrap items-center gap-2 mb-2">
          <?= $fieldLabel('Elegir fichero CSV o TXT', 'go-cat-file-picker', false, true) ?>
          <input id="go-cat-file-picker" type="file" accept=".csv,.txt,text/csv,text/plain" aria-label="Elegir fichero CSV o TXT" onchange="goCat.cargarFichero(event)" class="<?= s(ui_field_classes('file', 'sm', 'auto')) ?>">
          <span class="text-[11px] text-slate-400" id="go-cat-file-info">Ningún fichero cargado</span>
        </div>
        <?= $fieldLabel('Contenido CSV', 'go-cat-import-content', true) ?>
        <textarea id="go-cat-import-content" name="contenido" rows="9" required placeholder="codigo;descripcion;unidad;precio;categoria&#10;CAT-020;Impermeabilización de terraza con lámina asfáltica;m2;24,80;albanileria" class="<?= s(ui_field_classes('textarea', 'sm', 'block', 'mono')) ?>"></textarea>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Importar</button>
        </div>
      </form>
      </div>
    </section></div>
  </div><?php endif; ?>

  <!-- Modal gestión de categorías -->
  <?php if ($canManageCategories): ?><div id="go-cat-categories-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-cat-categories-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-lg">
      <header class="core-pines-modal__header">
        <h3 id="go-cat-categories-title" class="text-[14px] font-bold text-slate-900">Categorías de material</h3>
        <button type="button" data-core-pines-modal-close="1" @click="catFormOpen=false" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" aria-label="Cerrar categorías"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>

      <div class="core-pines-modal__body p-5" x-show="!catFormOpen">
        <div class="max-h-80 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded-lg mb-3">
          <?php if (!$catRows) echo '<p class="px-3 py-4 text-[12px] text-secondary">No hay categorías creadas.</p>'; ?>
          <?php foreach ($catRows as $cr): ?>
          <div class="flex items-center justify-between gap-2 px-3 py-2">
            <div class="flex items-center gap-2 min-w-0">
              <?= gob_badge(gob_categorias_material(), $cr['nombre']) ?>
              <span class="text-[11px] text-secondary shrink-0"><?= (int)($catUso[$cr['nombre']] ?? 0) ?> uso(s)</span>
            </div>
            <div class="flex items-center gap-1 shrink-0">
              <?php if ($canEdit): ?><button type="button" @click='openCatEdit(<?= json_encode($cr, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" aria-label="Editar categoría <?= s($cr['label']) ?>" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button><?php endif; ?>
              <?php if ($canDelete && $cr['nombre'] !== 'general'): ?>
              <button type="button" onclick="goCat.delCat(<?= (int)$cr['id'] ?>,'<?= s($cr['label']) ?>')" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php if ($canEdit): ?><button type="button" @click="openCatNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva categoría</button><?php endif; ?>
      </div>

      <?php if ($canEdit): ?><div class="core-pines-modal__body p-5 pt-0" x-show="catFormOpen">
        <h4 class="text-[12.5px] font-semibold text-slate-700 mb-2" x-text="catForm.id ? 'Editar categoría' : 'Nueva categoría'"></h4>
        <form class="core-pines-modal__form" hx-post="router.php?view=gobp_catalogo&action=gobp_cat_cat_save" hx-target="#main-content" hx-swap="innerHTML">
          <input type="hidden" name="id" :value="catForm.id">
          <div class="grid grid-cols-2 gap-3">
            <div class="col-span-2" x-show="!catForm.id"><?= $fieldLabel('Identificador', 'go-cat-category-name', true) ?><input id="go-cat-category-name" name="nombre" x-model="catForm.nombre" placeholder="p. ej. carpinteria_metalica" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p class="<?= s(ui_field_help_classes('sm')) ?>">Se genera a partir del nombre si lo dejas vacío. No se puede cambiar después.</p></div>
            <div class="col-span-2"><?= $fieldLabel('Nombre', 'go-cat-category-label', true) ?><input id="go-cat-category-label" name="label" x-model="catForm.label" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
            <div class="col-span-2"><?= $fieldLabel('Color', 'go-cat-category-color') ?>
              <select id="go-cat-category-color" name="color" x-model="catForm.color" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
                <?php foreach (['emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'purple', 'fuchsia', 'lime', 'amber', 'orange', 'yellow', 'red', 'rose', 'slate'] as $c): ?><option value="<?= $c ?>"><?= ucfirst($c) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="core-pines-modal__footer flex justify-end gap-2">
            <button type="button" @click="catFormOpen=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
          </div>
        </form>
      </div><?php endif; ?>
    </section></div>
  </div><?php endif; ?>
</div>
<script data-fragment-script="gobp-guide-steps-catalogo">
window.gobpGuideSteps = window.gobpGuideSteps || {};
window.gobpGuideSteps.catalogo = [
  { sel: null, title: 'Catálogo de precios', text: 'Catálogo propio de partidas de la empresa: código único, descripción, unidad, precio y categoría. Es la fuente de PRIORIDAD 2 del motor de precios, justo después de las tarifas de proveedor.' },
  { sel: '#gobp-guide-prioridad', title: 'Su lugar en la cascada de precios', text: 'Si una partida de presupuesto no tiene tarifa de proveedor vigente, el motor toma el precio de aquí al instante; si tampoco hay entrada en el catálogo, cae al histórico de presupuestos aceptados y, por último, al banco externo.' },
  { sel: '#gobp-guide-kpis', title: 'Indicadores rápidos', text: 'Partidas totales, categorías distintas en uso, precio medio y cuántas partidas se han actualizado en los últimos 30 días.' },
  { sel: '#gobp-guide-filtros', title: 'Buscador y filtros', text: 'Busca por código o descripción y filtra por categoría de material.' },
  { sel: '#gobp-guide-tabla', title: 'Listado del catálogo', text: 'La balanza compara el precio de esa partida con el banco de precios y, si el módulo de Compras está activo, con la mejor tarifa de proveedor disponible.' },
  { sel: '#gob-bulk-bar', title: 'Edición masiva de precio', text: 'Marca varias partidas con las casillas de la izquierda: aparece esta barra para aplicar un incremento porcentual o fijo en euros a todas a la vez.' },
  { sel: '#gobp-guide-nueva', title: 'Nueva partida', text: 'Da de alta una partida en el catálogo propio. Al guardar, el motor de presupuestos usa el nuevo precio de inmediato.' },
  { sel: '#gobp-guide-categorias', title: 'Categorías', text: 'Gestiona las categorías de material (crear, renombrar, eliminar). Una categoría solo se puede eliminar si ninguna partida del catálogo ni ningún material la está usando.' },
  { sel: '#gobp-guide-importar', title: 'Importar CSV', text: 'Carga o pega un CSV con formato «código;descripción;unidad;precio;categoría». La importación es idempotente por código: si el código ya existe se actualiza la partida en vez de duplicarla.' },
  { sel: '#gobp-guide-export', title: 'Exportar', text: 'Descarga el catálogo (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobp_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-cat">
(function () {
  if (window.__goCatInit) return; window.__goCatInit = true;
  function openCoreModal(id, focus) {
    var el = document.getElementById(id);
    if (el && window.CorePines && typeof window.CorePines.openModal === 'function') {
      window.CorePines.openModal(el, focus ? { initialFocus: focus } : {});
    }
  }
  function closeCoreModal(id) {
    var el = document.getElementById(id);
    if (el && window.CorePines && typeof window.CorePines.closeModal === 'function') window.CorePines.closeModal(el);
  }
  window.goCatUI = function () {
    return {
      catFormOpen: false,
      form: { id: '', codigo: '', descripcion: '', unidad: 'ud', precio: '', categoria: 'general' },
      catForm: { id: '', nombre: '', label: '', color: 'slate' },
      cmp: { loading: true, codigo: '', descripcion: '', precio_propio_fmt: '', banco: null, proveedor: null, compras_activo: false },
      /** Guarda por fetch y solo ante éxito cierra el diálogo y refresca la región. */
      savePartida: function (e) {
        var self = this;
        gobPost('router.php?view=gobp_catalogo&action=gobp_cat_save', new FormData(e.target), function (j) {
          if (j && j.ok !== false && !(j && j.errors)) {
            closeCoreModal('go-cat-form-modal');
            if (window.gobReload) gobReload('#go-cat-region');
          }
        });
        return false;
      },
      openNew: function () { this.form = { id: '', codigo: '', descripcion: '', unidad: 'ud', precio: '', categoria: 'general' }; openCoreModal('go-cat-form-modal', '#go-cat-form-codigo'); },
      openEdit: function (r) { this.form = { id: r.id, codigo: r.codigo, descripcion: r.descripcion, unidad: r.unidad, precio: r.precio, categoria: r.categoria }; openCoreModal('go-cat-form-modal', '#go-cat-form-codigo'); },
      openImport: function () { openCoreModal('go-cat-import-modal', '#go-cat-import-content'); },
      openCategories: function () { this.catFormOpen = false; openCoreModal('go-cat-categories-modal'); },
      closeCategories: function () { this.catFormOpen = false; closeCoreModal('go-cat-categories-modal'); },
      openCatNew: function () { this.catForm = { id: '', nombre: '', label: '', color: 'slate' }; this.catFormOpen = true; },
      openCatEdit: function (r) { this.catForm = { id: r.id, nombre: r.nombre, label: r.label, color: r.color }; this.catFormOpen = true; },
      openComparar: function (id) {
        var self = this;
        this.cmp = { loading: true, codigo: '', descripcion: '', precio_propio_fmt: '', banco: null, proveedor: null, compras_activo: false };
        openCoreModal('go-cat-compare-modal');
        fetch('router.php?view=gobp_catalogo&action=gobp_cat_comparar&ajax=1&id=' + id, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { self.cmp = Object.assign({ loading: false }, j || {}); })
          .catch(function () { self.cmp.loading = false; gobToast('No se pudo comparar.', 'error'); });
      }
    };
  };
  window.goCat = {
    edit: function (r) { window.dispatchEvent(new CustomEvent('go-cat-edit', { detail: r })); },
    /** Vuelca el .csv elegido en el textarea del modal (lectura en cliente: no
     *  hay subida de fichero, así que no dependemos de uploads del servidor). */
    cargarFichero: function (ev) {
      var f = ev && ev.target && ev.target.files && ev.target.files[0];
      var info = document.getElementById('go-cat-file-info');
      if (!f) { if (info) info.textContent = 'Ningún fichero cargado'; return; }
      var rd = new FileReader();
      rd.onload = function () {
        var txt = String(rd.result || '');
        var ta = ev.target.form ? ev.target.form.querySelector('textarea[name=contenido]') : null;
        if (ta) ta.value = txt;
        var n = txt.split(/\r\n|\r|\n/).filter(function (l) { return l.trim() !== ''; }).length;
        if (info) info.textContent = f.name + ' · ' + n + ' línea(s)';
      };
      rd.onerror = function () { gobToast('No se pudo leer el fichero.', 'error'); };
      rd.readAsText(f, 'UTF-8');
    },
    comparar: function (id) {
      var el = document.querySelector('[data-module-root="gob_presupuestos"][x-data]');
      var d = (el && window.Alpine) ? Alpine.$data(el) : null;
      if (d) d.openComparar(id);
    },
    bulkAplicar: function () {
      var ids = gobSelectedIds();
      var modo = document.getElementById('go-cat-bulk-modo').value;
      var valor = document.getElementById('go-cat-bulk-valor').value;
      if (!ids.length) { gobToast('Selecciona al menos una partida.', 'error'); return; }
      if (!valor) { gobToast('Indica el incremento a aplicar.', 'error'); return; }
      gobConfirm('Aplicar un incremento de <strong>' + valor + (modo === 'fijo' ? ' €' : '%') + '</strong> al precio de ' + ids.length + ' partida(s) seleccionadas.', function () {
        gobPost('router.php?view=gobp_catalogo&action=gobp_cat_bulk', { ids: ids, modo: modo, valor: valor }, function (j) { if (j && j.ok !== false && window.gobReload) gobReload('#go-cat-region'); });
      }, { danger: false, title: 'Edición masiva de precio', okLabel: 'Aplicar' });
    },
    del: function (id, cod) {
      gobConfirm('Eliminar la partida <strong>' + cod + '</strong> del catálogo. El motor dejará de usarla como fuente prioridad 2.', function () {
        gobPost('router.php?view=gobp_catalogo&action=gobp_cat_delete', { id: id }, function (j) { if (j && j.ok !== false && window.gobReload) gobReload('#go-cat-region'); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    },
    delCat: function (id, label) {
      gobConfirm('Eliminar la categoría <strong>' + label + '</strong>. Solo es posible si ninguna partida o material la usa.', function () {
        gobPost('router.php?view=gobp_catalogo&action=gobp_cat_cat_delete', { id: id }, function (j) {
          // NUNCA window.location.href: en producción es una URL de admin.php
          // (shell completo) y se inyectaría la página entera dentro de
          // #main-content, duplicando ids. Recargamos el fragmento.
          if (j && j.ok !== false && window.htmx) {
            var p = new URLSearchParams(window.location.search || '');
            p.delete('action'); p.delete('partial');
            p.set('view', 'gobp_catalogo');
            htmx.ajax('GET', 'router.php?' + p.toString(), { target: '#main-content', swap: 'innerHTML' });
          }
        });
      }, { title: 'Eliminar categoría', okLabel: 'Eliminar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('goCatUI');
</script>
