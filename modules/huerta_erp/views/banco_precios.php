<?php
/**
 * Grupo Huerta · Banco de precios (hue_banco_precios).
 * Banco propio + bancos externos importados (BC3/FIEBDC/PREOC) sobre hue_precios.
 * Es la 4ª fuente de la cascada del motor (hue_precio_material). Ofrece CRUD
 * (banco_save/banco_delete), importación por texto BC3/CSV (banco_import) y
 * exportación (banco_export). Búsqueda en vivo con la región #hue-banco-region.
 *
 * Formato de importación aceptado (documentado también en la UI):
 *   · CSV  → codigo;descripcion;unidad;precio        (una partida por línea)
 *   · BC3  → líneas FIEBDC del tipo:  ~C|CODIGO|UD|DESCRIPCION|PRECIO|
 *            (se leen los registros ~C| ; el resto de líneas se ignora)
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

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
$fte = (string)($_GET['fte'] ?? '');
if (isset(hue_fuentes_banco()[$fte])) {
    $where .= ' AND fuente = ?'; $params[] = $fte;
    $chips[] = ['k' => 'fte', 'label' => 'Fuente: ' . hue_fuentes_banco()[$fte]['label']];
}

[$sortCol, $sortDir] = hue_sort('codigo', 'asc');
$sortMap = ['codigo' => 'codigo', 'descripcion' => 'descripcion', 'unidad' => 'unidad', 'precio' => 'precio_base', 'fuente' => 'fuente', 'fecha' => 'updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 'codigo') . ' ' . $sortDir;

$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_precios WHERE $where"); $stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);

$st = $pdo->prepare("SELECT * FROM hue_precios WHERE $where ORDER BY $orderBy, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$kTotal  = (int)$pdo->query('SELECT COUNT(*) FROM hue_precios')->fetchColumn();
$kPropio = (int)$pdo->query("SELECT COUNT(*) FROM hue_precios WHERE fuente='propio'")->fetchColumn();
$kExt    = $kTotal - $kPropio;
$kMedia  = (float)$pdo->query("SELECT COALESCE(AVG(precio_base),0) FROM hue_precios WHERE precio_base > 0")->fetchColumn();

ob_start(); ?>
<div id="hue-banco-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Partidas en banco', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'database'],
      ['label' => 'Banco propio', 'value' => $kPropio, 'color' => 'emerald', 'icon' => 'book-open', 'url' => $urlFn(['fte' => 'propio', 'p' => 1], ['q'])],
      ['label' => 'Importadas (externas)', 'value' => $kExt, 'color' => 'violet', 'icon' => 'file-down'],
      ['label' => 'Precio medio', 'value' => hue_money($kMedia), 'color' => 'sky', 'icon' => 'euro'],
  ], '#hue-banco-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-banco-region', 'router.php?view=hue_banco_precios') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= hue_th('codigo', 'Código', $sortCol, $sortDir, $urlFn, '#hue-banco-region') ?>
        <?= hue_th('descripcion', 'Descripción', $sortCol, $sortDir, $urlFn, '#hue-banco-region') ?>
        <?= hue_th('unidad', 'Ud.', $sortCol, $sortDir, $urlFn, '#hue-banco-region') ?>
        <?= hue_th('precio', 'Precio base', $sortCol, $sortDir, $urlFn, '#hue-banco-region') ?>
        <?= hue_th('fuente', 'Fuente', $sortCol, $sortDir, $urlFn, '#hue-banco-region') ?>
        <?= hue_th('fecha', 'Actualizado', $sortCol, $sortDir, $urlFn, '#hue-banco-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(7, 'El banco de precios está vacío o no hay coincidencias.'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-mono text-[12px] font-semibold"><?= s($r['codigo']) ?></td>
          <td class="px-3 py-2 max-w-md"><?= s($r['descripcion']) ?></td>
          <td class="px-3 py-2 text-secondary"><?= s(hue_unidades()[$r['unidad']]['label'] ?? $r['unidad']) ?></td>
          <td class="px-3 py-2 font-semibold whitespace-nowrap"><?= hue_money($r['precio_base']) ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_fuentes_banco(), $r['fuente']) ?></td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(hue_date_es($r['updated_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='hueBanco.edit(<?= json_encode($r, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
            <button type="button" onclick="hueBanco.del(<?= (int)$r['id'] ?>,'<?= s($r['codigo']) ?>')" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-banco-region', 'partidas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data="hueBancoUI()" @hue-banco-edit.window="openEdit($event.detail)">
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('database', 'Banco de precios', 'Base de precios propia y bancos externos (BC3 · FIEBDC · PREOC) para el motor',
        '<button type="button" @click="openNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva partida</button>'
        . '<button type="button" @click="importOpen=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar</button>'
        . hue_export_menu('router.php?view=hue_banco_precios&action=banco_export')) ?>

  <form hx-get="router.php?view=hue_banco_precios" hx-target="#hue-banco-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar código o descripción…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[220px]">
    <select name="fte" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las fuentes</option>
      <?php foreach (hue_fuentes_banco() as $k => $v): ?><option value="<?= $k ?>" <?= $fte === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición -->
  <div x-show="formOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="formOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-3" x-text="form.id ? 'Editar partida del banco' : 'Nueva partida del banco'"></h3>
      <form hx-post="router.php?view=hue_banco_precios&action=banco_save" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" :value="form.id">
        <div class="grid grid-cols-2 gap-3">
          <div><?= hue_label('Código', true) ?><input name="codigo" x-model="form.codigo" required class="<?= hue_input_cls([], 'codigo') ?>"></div>
          <div><?= hue_label('Unidad') ?>
            <select name="unidad" x-model="form.unidad" class="<?= hue_input_cls([], 'unidad', 'select') ?>">
              <?php foreach (hue_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2"><?= hue_label('Descripción', true) ?><input name="descripcion" x-model="form.descripcion" required class="<?= hue_input_cls([], 'descripcion') ?>"></div>
          <div><?= hue_label('Precio base €', true) ?><input name="precio_base" x-model="form.precio_base" required class="<?= hue_input_cls([], 'precio_base') ?>"></div>
          <div><?= hue_label('Fuente') ?>
            <select name="fuente" x-model="form.fuente" class="<?= hue_input_cls([], 'fuente', 'select') ?>">
              <?php foreach (hue_fuentes_banco() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" @click="formOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal importación -->
  <div x-show="importOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="importOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-1">Importar precios (BC3 / CSV)</h3>
      <p class="text-[11.5px] text-slate-500 mb-3 leading-snug">
        Pega el contenido del fichero. Formatos aceptados:<br>
        · <strong>CSV</strong>: <code>codigo;descripcion;unidad;precio</code> (una partida por línea)<br>
        · <strong>BC3 / FIEBDC</strong>: registros <code>~C|CODIGO|UD|DESCRIPCION|PRECIO|</code> (el resto de líneas se ignora).
      </p>
      <form hx-post="router.php?view=hue_banco_precios&action=banco_import" hx-target="#main-content" hx-swap="innerHTML">
        <div class="grid grid-cols-2 gap-3 mb-3">
          <div><?= hue_label('Formato') ?>
            <select name="formato" class="<?= hue_input_cls([], 'formato', 'select') ?>">
              <option value="csv">CSV</option>
              <option value="bc3">BC3 / FIEBDC (~C|)</option>
            </select>
          </div>
          <div><?= hue_label('Etiquetar como fuente') ?>
            <select name="fuente" class="<?= hue_input_cls([], 'fuente', 'select') ?>">
              <?php foreach (hue_fuentes_banco() as $k => $v): ?><option value="<?= $k ?>" <?= $k === 'bc3' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <textarea name="contenido" rows="9" required placeholder="~C|E01|m2|Demolición de tabique|8,50|&#10;E02;Guarnecido de yeso;m2;6,20" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm', 'block', 'mono'), ENT_QUOTES) ?>"></textarea>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" @click="importOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Importar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-banco">
(function () {
  if (window.__goBancoInit) return; window.__goBancoInit = true;
  window.hueBancoUI = function () {
    return {
      formOpen: false, importOpen: false,
      form: { id: '', codigo: '', descripcion: '', unidad: 'ud', precio_base: '', fuente: 'propio' },
      openNew: function () { this.form = { id: '', codigo: '', descripcion: '', unidad: 'ud', precio_base: '', fuente: 'propio' }; this.formOpen = true; },
      openEdit: function (r) { this.form = { id: r.id, codigo: r.codigo, descripcion: r.descripcion, unidad: r.unidad, precio_base: r.precio_base, fuente: r.fuente }; this.formOpen = true; }
    };
  };
  window.hueBanco = {
    edit: function (r) { window.dispatchEvent(new CustomEvent('hue-banco-edit', { detail: r })); },
    del: function (id, cod) {
      hueConfirm('Eliminar la partida <strong>' + cod + '</strong> del banco de precios.', function () {
        huePost('router.php?view=hue_banco_precios&action=banco_delete', { id: id }, function (j) { if (j && j.ok !== false && window.hueReload) hueReload('#hue-banco-region'); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    }
  };
})();
</script>
