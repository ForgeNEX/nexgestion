<?php
/**
 * NEX Obras · gob_presupuestos · Banco de precios (gobp_banco_precios).
 * Banco propio + bancos externos importados (BC3/FIEBDC/PREOC) sobre gob_precios.
 * Es la 4ª fuente de la cascada del motor (gob_precio_material). Ofrece CRUD
 * (gobp_banco_save/gobp_banco_delete), importación por texto BC3/CSV (gobp_banco_import) y
 * exportación (gobp_banco_export). Búsqueda en vivo con la región #go-banco-region.
 *
 * Formato de importación aceptado (documentado también en la UI):
 *   · CSV  → codigo;descripcion;unidad;precio        (una partida por línea)
 *   · BC3  → líneas FIEBDC del tipo:  ~C|CODIGO|UD|DESCRIPCION|PRECIO|
 *            (se leen los registros ~C| ; el resto de líneas se ignora)
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobp_presupuestos_ensure_columns($pdo);
gob_clients_ensure_columns();

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$preciosM2 = $partial ? [] : gobp_precios_m2_por_ubicacion($pdo);

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (codigo LIKE ? OR descripcion LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$fte = (string)($_GET['fte'] ?? '');
if (isset(gobp_fuentes_banco()[$fte])) {
    $where .= ' AND fuente = ?'; $params[] = $fte;
    $chips[] = ['k' => 'fte', 'label' => 'Fuente: ' . gobp_fuentes_banco()[$fte]['label']];
}

[$sortCol, $sortDir] = gob_sort('codigo', 'asc');
$sortMap = ['codigo' => 'codigo', 'descripcion' => 'descripcion', 'unidad' => 'unidad', 'precio' => 'precio_base', 'fuente' => 'fuente', 'fecha' => 'updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 'codigo') . ' ' . $sortDir;

$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_precios WHERE $where"); $stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT * FROM gob_precios WHERE $where ORDER BY $orderBy, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$kTotal  = (int)$pdo->query('SELECT COUNT(*) FROM gob_precios')->fetchColumn();
$kPropio = (int)$pdo->query("SELECT COUNT(*) FROM gob_precios WHERE fuente='propio'")->fetchColumn();
$kExt    = $kTotal - $kPropio;
$kMedia  = (float)$pdo->query("SELECT COALESCE(AVG(precio_base),0) FROM gob_precios WHERE precio_base > 0")->fetchColumn();

ob_start(); ?>
<div id="go-banco-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobp-guide-kpis"><?= gob_kpis([
      ['label' => 'Partidas en banco', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'database'],
      ['label' => 'Banco propio', 'value' => $kPropio, 'color' => 'emerald', 'icon' => 'book-open', 'url' => $urlFn(['fte' => 'propio', 'p' => 1], ['q'])],
      ['label' => 'Importadas (externas)', 'value' => $kExt, 'color' => 'violet', 'icon' => 'file-down'],
      ['label' => 'Precio medio', 'value' => gob_money($kMedia), 'color' => 'sky', 'icon' => 'euro'],
  ], '#go-banco-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-banco-region', 'router.php?view=gobp_banco_precios') ?>

  <div id="gobp-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('codigo', 'Código', $sortCol, $sortDir, $urlFn, '#go-banco-region') ?>
        <?= gob_th('descripcion', 'Descripción', $sortCol, $sortDir, $urlFn, '#go-banco-region') ?>
        <?= gob_th('unidad', 'Ud.', $sortCol, $sortDir, $urlFn, '#go-banco-region') ?>
        <?= gob_th('precio', 'Precio base', $sortCol, $sortDir, $urlFn, '#go-banco-region') ?>
        <?= gob_th('fuente', 'Fuente', $sortCol, $sortDir, $urlFn, '#go-banco-region') ?>
        <?= gob_th('fecha', 'Actualizado', $sortCol, $sortDir, $urlFn, '#go-banco-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(7, 'El banco de precios está vacío o no hay coincidencias.'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-mono text-[12px] font-semibold"><?= s($r['codigo']) ?></td>
          <td class="px-3 py-2 max-w-md"><?= s($r['descripcion']) ?></td>
          <td class="px-3 py-2 text-secondary"><?= s(gobp_unidades()[$r['unidad']]['label'] ?? $r['unidad']) ?></td>
          <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= gob_money($r['precio_base']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobp_fuentes_banco(), $r['fuente']) ?></td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_date_es($r['updated_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick="goBanco.historico(<?= (int)$r['id'] ?>)" title="Histórico de precio" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trending-up" class="w-4 h-4"></i></button>
            <button type="button" onclick='goBanco.edit(<?= json_encode($r, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
            <button type="button" onclick="goBanco.del(<?= (int)$r['id'] ?>,'<?= s($r['codigo']) ?>')" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-banco-region', 'partidas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_presupuestos" x-ignore x-data="goBancoUI()" @go-banco-edit.window="openEdit($event.detail)" @go-banco-new.window="openNew()">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('database', 'Banco de precios', 'Base de precios propia y bancos externos (BC3 · FIEBDC · PREOC) para el motor',
        '<span id="gobp-guide-nueva">' . '<button type="button" onclick="goBanco.new()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva partida</button>' . '</span>'
        . '<span id="gobp-guide-importar">' . '<button type="button" onclick="goBanco.importar()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar</button>' . '</span>'
        . '<span id="gobp-guide-export">' . gob_export_menu('router.php?view=gobp_banco_precios&action=gobp_banco_export') . '</span>'
        . gobp_guide_button('banco')) ?>

  <!-- Precios orientativos €/m² por ubicación y tipo de obra (histórico propio) -->
  <div id="gobp-guide-m2" class="bg-surface rounded-xl border border-slate-200 mb-4" x-data="{ open: <?= $preciosM2 ? 'true' : 'false' ?> }">
    <button type="button" @click="open = !open" class="w-full flex items-center justify-between px-4 py-2.5 text-left">
      <span class="flex items-center gap-2 text-[13px] font-bold text-primary"><i data-lucide="map-pin" class="w-4 h-4 text-violet-500"></i>Precios orientativos por m² (histórico de presupuestos)</span>
      <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''"></i>
    </button>
    <div x-show="open" x-cloak class="px-4 pb-4 border-t border-slate-100">
      <?php if (!$preciosM2): ?>
        <p class="text-[12px] text-slate-400 pt-3">Todavía no hay presupuestos con la <strong>superficie (m²)</strong> informada. Rellena ese campo (paso 1, opcional) al crear o editar un presupuesto para que aparezcan aquí precios orientativos reales por ubicación y tipo de obra.</p>
      <?php else: ?>
        <p class="text-[11.5px] text-slate-400 pt-3 pb-2 leading-snug">Calculado a partir de los presupuestos anteriores que llevan superficie informada (PEC ÷ m²). Orientativo, no sustituye al motor de precios real.</p>
        <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr>
            <?= gob_th_plain('Ubicación') ?>
            <?= gob_th_plain('Tipo de obra') ?>
            <?= gob_th_plain('Presupuestos') ?>
            <?= gob_th_plain('Mín. €/m²') ?>
            <?= gob_th_plain('Medio €/m²') ?>
            <?= gob_th_plain('Máx. €/m²') ?>
          </tr></thead>
          <tbody>
            <?php foreach ($preciosM2 as $r): ?>
            <tr class="border-b border-slate-100">
              <td class="px-3 py-1.5 font-medium"><?= s($r['zona']) ?></td>
              <td class="px-3 py-1.5"><?= gob_badge(gob_tipos_obra(), $r['tipo_obra']) ?></td>
              <td class="px-3 py-1.5 text-secondary"><?= (int)$r['n'] ?></td>
              <td class="px-3 py-1.5 text-secondary"><?= gob_money($r['min']) ?></td>
              <td class="px-3 py-1.5 font-semibold"><?= gob_money($r['avg']) ?></td>
              <td class="px-3 py-1.5 text-secondary"><?= gob_money($r['max']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>

  <form id="gobp-guide-filtros" hx-get="router.php?view=gobp_banco_precios" hx-target="#go-banco-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input id="gobp-banco-filtro-q" name="q" value="<?= s($q) ?>" aria-label="Buscar código o descripción" placeholder="Buscar código o descripción…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[220px]">
    <select id="gobp-banco-filtro-fte" name="fte" aria-label="Filtrar por fuente" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todas las fuentes</option>
      <?php foreach (gobp_fuentes_banco() as $k => $v): ?><option value="<?= $k ?>" <?= $fte === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición -->
  <div id="go-banco-form-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-banco-form-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-lg">
      <header class="core-pines-modal__header"><h3 id="go-banco-form-title" class="text-[14px] font-bold text-slate-900" x-text="form.id ? 'Editar partida del banco' : 'Nueva partida del banco'"></h3></header>
      <form class="core-pines-modal__form" hx-post="router.php?view=gobp_banco_precios&action=gobp_banco_save" hx-target="#main-content" hx-swap="innerHTML">
        <div class="core-pines-modal__body grid grid-cols-2 gap-3 p-5">
        <input type="hidden" name="id" :value="form.id">
        <div class="grid grid-cols-2 gap-3">
          <div><label for="gobp-banco-codigo" class="<?= s(ui_field_label_classes('sm')) ?>">Código <span class="text-red-500">*</span></label><input id="gobp-banco-codigo" name="codigo" x-model="form.codigo" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><label for="gobp-banco-unidad" class="<?= s(ui_field_label_classes('sm')) ?>">Unidad</label>
            <select id="gobp-banco-unidad" name="unidad" x-model="form.unidad" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gobp_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2"><label for="gobp-banco-descripcion" class="<?= s(ui_field_label_classes('sm')) ?>">Descripción <span class="text-red-500">*</span></label><input id="gobp-banco-descripcion" name="descripcion" x-model="form.descripcion" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><label for="gobp-banco-precio" class="<?= s(ui_field_label_classes('sm')) ?>">Precio base € <span class="text-red-500">*</span></label><input id="gobp-banco-precio" name="precio_base" x-model="form.precio_base" required inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><label for="gobp-banco-fuente" class="<?= s(ui_field_label_classes('sm')) ?>">Fuente</label>
            <select id="gobp-banco-fuente" name="fuente" x-model="form.fuente" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gobp_fuentes_banco() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        </div>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </section></div>
  </div>

  <!-- Modal histórico de evolución de precio -->
  <div id="go-banco-hist-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-banco-hist-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-lg">
      <header class="core-pines-modal__header"><h3 id="go-banco-hist-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="trending-up" class="w-4 h-4 text-violet-500"></i>Evolución de precio</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3"><span x-text="hist.codigo"></span> — <span x-text="hist.descripcion"></span></p>
      <template x-if="hist.loading"><p class="text-[12px] text-slate-400 py-4 text-center">Cargando…</p></template>
      <template x-if="!hist.loading && hist.rows.length === 0"><p class="text-[12px] text-slate-400 py-4 text-center" x-text="hist.msg"></p></template>
      <div x-show="!hist.loading && hist.rows.length" x-html="hist.sparkline" class="mb-3"></div>
      <div class="max-h-52 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded-lg" x-show="!hist.loading && hist.rows.length">
        <template x-for="(row, idx) in hist.rows.slice().reverse()" :key="idx">
          <div class="flex items-center justify-between px-3 py-1.5 text-[12px]">
            <span class="text-slate-500" x-text="row.fecha"></span>
            <span class="font-semibold" x-text="row.precio_nuevo_fmt"></span>
            <span class="text-[10.5px] text-slate-400" x-text="row.origen"></span>
          </div>
        </template>
      </div>
      </div><div class="core-pines-modal__footer flex justify-end"><button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button></div>
    </section></div>
  </div>

  <!-- Modal importación -->
  <div id="go-banco-import-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="go-banco-import-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="go-banco-import-title" class="text-[14px] font-bold text-slate-900">Importar precios (BC3 / CSV)</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[11.5px] text-slate-500 mb-3 leading-snug">
        Pega el contenido del fichero. Formatos aceptados:<br>
        · <strong>CSV</strong>: <code>codigo;descripcion;unidad;precio</code> (una partida por línea)<br>
        · <strong>BC3 / FIEBDC</strong>: registros <code>~C|CODIGO|UD|DESCRIPCION|PRECIO|</code> (el resto de líneas se ignora).
      </p>
      <form class="core-pines-modal__form" hx-post="router.php?view=gobp_banco_precios&action=gobp_banco_import" hx-target="#main-content" hx-swap="innerHTML">
        <div class="grid grid-cols-2 gap-3 mb-3">
          <div><label for="gobp-banco-formato" class="<?= s(ui_field_label_classes('sm')) ?>">Formato</label>
            <select id="gobp-banco-formato" name="formato" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="csv">CSV</option>
              <option value="bc3">BC3 / FIEBDC (~C|)</option>
            </select>
          </div>
          <div><label for="gobp-banco-import-fuente" class="<?= s(ui_field_label_classes('sm')) ?>">Etiquetar como fuente</label>
            <select id="gobp-banco-import-fuente" name="fuente" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gobp_fuentes_banco() as $k => $v): ?><option value="<?= $k ?>" <?= $k === 'bc3' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <label for="gobp-banco-import-contenido" class="<?= s(ui_field_label_classes('sm')) ?>">Contenido del fichero <span class="text-red-500">*</span></label>
        <textarea id="gobp-banco-import-contenido" name="contenido" rows="9" required placeholder="~C|E01|m2|Demolición de tabique|8,50|&#10;E02;Guarnecido de yeso;m2;6,20" class="<?= s(ui_field_classes('textarea', 'sm', 'block', 'mono')) ?>"></textarea>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Importar</button>
        </div>
      </form>
      </div>
    </section></div>
  </div>
</div>
<script data-fragment-script="gobp-guide-steps-banco">
window.gobpGuideSteps = window.gobpGuideSteps || {};
window.gobpGuideSteps.banco = [
  { sel: null, title: 'Banco de precios', text: 'Es la ÚLTIMA fuente de la cascada del motor de precios (tras tarifa de proveedor, catálogo propio e histórico de presupuestos aceptados). Aquí conviven tu banco propio y los bancos externos que importes en formato BC3/FIEBDC o CSV.' },
  { sel: '#gobp-guide-kpis', title: 'Indicadores rápidos', text: 'Partidas totales, cuántas son de banco propio frente a importadas de fuentes externas, y el precio medio del banco.' },
  { sel: '#gobp-guide-m2', title: 'Precios orientativos por m²', text: 'Calculado con TUS presupuestos anteriores que llevan la superficie (m²) informada: PEC dividido entre m², agrupado por ubicación (zona del cliente) y tipo de obra. Es orientativo, no sustituye al motor de precios real de cada partida.' },
  { sel: '#gobp-guide-filtros', title: 'Buscador y filtros', text: 'Busca por código o descripción, y filtra por fuente (propio, BC3, FIEBDC, PREOC…).' },
  { sel: '#gobp-guide-tabla', title: 'Listado del banco', text: 'El icono de tendencia abre el histórico de evolución de ese precio en el tiempo, con un gráfico simple.' },
  { sel: '#gobp-guide-nueva', title: 'Nueva partida', text: 'Da de alta una partida manualmente en tu banco propio, con código, descripción, unidad y precio base.' },
  { sel: '#gobp-guide-importar', title: 'Importar', text: 'Pega el contenido de un fichero CSV (código;descripción;unidad;precio) o BC3/FIEBDC (registros ~C|CÓDIGO|UD|DESCRIPCIÓN|PRECIO|) para dar de alta muchas partidas a la vez, etiquetadas con la fuente que elijas.' },
  { sel: '#gobp-guide-export', title: 'Exportar', text: 'Descarga el banco de precios (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobp_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-banco">
(function () {
  if (window.__goBancoInit) return; window.__goBancoInit = true;
  function openCoreModal(id, focus) {
    var el = document.getElementById(id);
    if (el && window.CorePines && typeof window.CorePines.openModal === 'function') {
      window.CorePines.openModal(el, focus ? { initialFocus: focus } : {});
    }
  }
  function setCoreModalData(id, key, value) {
    var el = document.getElementById(id);
    var data = (el && window.Alpine && typeof window.Alpine.$data === 'function') ? window.Alpine.$data(el) : null;
    if (data) data[key] = value;
  }
  window.goBancoUI = function () {
    return {
      form: { id: '', codigo: '', descripcion: '', unidad: 'ud', precio_base: '', fuente: 'propio' },
      hist: { loading: true, codigo: '', descripcion: '', rows: [], msg: '', sparkline: '' },
      openNew: function () { this.form = { id: '', codigo: '', descripcion: '', unidad: 'ud', precio_base: '', fuente: 'propio' }; setCoreModalData('go-banco-form-modal', 'form', this.form); openCoreModal('go-banco-form-modal', '#gobp-banco-codigo'); },
      openEdit: function (r) { this.form = { id: r.id, codigo: r.codigo, descripcion: r.descripcion, unidad: r.unidad, precio_base: r.precio_base, fuente: r.fuente }; setCoreModalData('go-banco-form-modal', 'form', this.form); openCoreModal('go-banco-form-modal', '#gobp-banco-codigo'); },
      openHistorico: function (itemId) {
        var self = this;
        Object.assign(this.hist, { loading: true, codigo: '', descripcion: '', rows: [], msg: '', sparkline: '' });
        setCoreModalData('go-banco-hist-modal', 'hist', this.hist);
        openCoreModal('go-banco-hist-modal');
        fetch('router.php?view=gobp_banco_precios&action=gobp_banco_historico&ajax=1&item_id=' + itemId, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            var rows = (j && j.rows) || [];
            var nextHist = { loading: false, codigo: (j && j.codigo) || '', descripcion: (j && j.descripcion) || '', rows: rows, msg: (j && j.msg) || '', sparkline: goBanco._sparkline(rows) };
            Object.assign(self.hist, nextHist);
            var modalData = window.Alpine && window.Alpine.$data(document.getElementById('go-banco-hist-modal'));
            if (modalData && modalData.hist && modalData.hist !== self.hist) Object.assign(modalData.hist, nextHist);
          })
          .catch(function () {
            self.hist.loading = false;
            var modalData = window.Alpine && window.Alpine.$data(document.getElementById('go-banco-hist-modal'));
            if (modalData && modalData.hist) modalData.hist.loading = false;
            gobToast('No se pudo cargar el histórico.', 'error');
          });
      }
    };
  };
  window.goBanco = {
    new: function () { window.dispatchEvent(new CustomEvent('go-banco-new')); },
    edit: function (r) { window.dispatchEvent(new CustomEvent('go-banco-edit', { detail: r })); },
    importar: function () { openCoreModal('go-banco-import-modal', '#gobp-banco-formato'); },
    historico: function (itemId) {
      var el = document.querySelector('[data-module-root="gob_presupuestos"][x-data]');
      var d = (el && window.Alpine) ? Alpine.$data(el) : null;
      if (d) d.openHistorico(itemId);
    },
    _sparkline: function (rows) {
      if (!rows || rows.length < 2) return '';
      var vals = rows.map(function (r) { return r.precio_nuevo; });
      var min = Math.min.apply(null, vals), max = Math.max.apply(null, vals);
      var w = 460, h = 60, pad = 6;
      var pts = vals.map(function (v, i) {
        var x = pad + (i / (vals.length - 1)) * (w - 2 * pad);
        var y = max === min ? h / 2 : (h - pad) - ((v - min) / (max - min)) * (h - 2 * pad);
        return x.toFixed(1) + ',' + y.toFixed(1);
      }).join(' ');
      return '<svg viewBox="0 0 ' + w + ' ' + h + '" class="w-full h-14"><polyline points="' + pts + '" fill="none" stroke="#8b5cf6" stroke-width="2"/></svg>';
    },
    del: function (id, cod) {
      gobConfirm('Eliminar la partida <strong>' + cod + '</strong> del banco de precios.', function () {
        gobPost('router.php?view=gobp_banco_precios&action=gobp_banco_delete', { id: id }, function (j) { if (j && j.ok !== false && window.gobReload) gobReload('#go-banco-region'); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('goBancoUI');
</script>
