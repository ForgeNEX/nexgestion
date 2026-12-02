<?php
/**
 * NEX Obras · gob_mercado_precios · Estudios de precios (gobm_mercado).
 *
 * Listado de las búsquedas guardadas. Desde aquí se lanza una búsqueda nueva
 * (concepto + ubicación + unidad), que crea el estudio y trae los resultados
 * reales de internet en un solo paso.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$aj      = gobm_ajustes();

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (titulo LIKE ? OR concepto LIKE ? OR municipio LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobm_estados_estudio()[$est])) {
    $where .= ' AND estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobm_estados_estudio()[$est]['label']];
}

[$sortCol, $sortDir] = gob_sort('actualizado', 'desc');
$sortMap = ['titulo' => 'titulo', 'concepto' => 'concepto', 'ubicacion' => 'municipio', 'estado' => 'estado',
            'resultados' => 'n_resultados', 'precios' => 'n_precios', 'medio' => 'precio_medio', 'actualizado' => 'updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 'updated_at') . ' ' . $sortDir;

$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_mp_estudios WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT * FROM gob_mp_estudios WHERE $where ORDER BY $orderBy, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$kEst  = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_estudios')->fetchColumn();
$kPre  = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios')->fetchColumn();
$kVer  = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios WHERE verificado = 1')->fetchColumn();
$kBan  = (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios WHERE banco_id > 0')->fetchColumn();

ob_start(); ?>
<div id="gobm-est-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobm-guide-kpis"><?= gob_kpis([
      ['label' => 'Estudios guardados', 'value' => $kEst, 'color' => 'indigo', 'icon' => 'search'],
      ['label' => 'Precios recogidos', 'value' => $kPre, 'color' => 'sky', 'icon' => 'euro'],
      ['label' => 'Verificados', 'value' => $kVer, 'color' => 'emerald', 'icon' => 'shield-check'],
      ['label' => 'En banco de precios', 'value' => $kBan, 'color' => 'violet', 'icon' => 'database'],
  ], '#gobm-est-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobm-est-region', 'router.php?view=gobm_mercado') ?>

  <div id="gobm-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>"></th>
        <?= gob_th('titulo', 'Estudio', $sortCol, $sortDir, $urlFn, '#gobm-est-region') ?>
        <?= gob_th('ubicacion', 'Ubicación', $sortCol, $sortDir, $urlFn, '#gobm-est-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobm-est-region') ?>
        <?= gob_th('resultados', 'Fuentes', $sortCol, $sortDir, $urlFn, '#gobm-est-region') ?>
        <?= gob_th('precios', 'Precios', $sortCol, $sortDir, $urlFn, '#gobm-est-region') ?>
        <?= gob_th_plain('Horquilla') ?>
        <?= gob_th('actualizado', 'Actualizado', $sortCol, $sortDir, $urlFn, '#gobm-est-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(9, 'Todavía no hay estudios de precios. Pulsa «Nueva búsqueda» para empezar.', 'search'); ?>
        <?php foreach ($rows as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><input type="checkbox" class="gob-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a href="admin.php?view=gobm_estudio_detalle&id=<?= (int)$r['id'] ?>"
               hx-get="router.php?view=gobm_estudio_detalle&id=<?= (int)$r['id'] ?>"
               hx-target="#main-content" hx-swap="innerHTML"
               hx-push-url="admin.php?view=gobm_estudio_detalle&id=<?= (int)$r['id'] ?>"
               class="font-semibold text-indigo-600 hover:underline"><?= s($r['titulo']) ?></a>
            <div class="text-[11.5px] text-slate-400"><?= s($r['concepto']) ?> · <?= s(gobm_unidad_label((string)$r['unidad'])) ?></div>
          </td>
          <td class="px-3 py-2 text-secondary"><?= s($r['municipio'] ?: ($r['provincia'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobm_estados_estudio(), (string)$r['estado']) ?></td>
          <td class="px-3 py-2 text-secondary"><?= (int)$r['n_resultados'] ?></td>
          <td class="px-3 py-2 font-semibold"><?= (int)$r['n_precios'] ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if ((float)$r['precio_medio'] > 0): ?>
              <span class="font-semibold"><?= gob_money((float)$r['precio_medio'], '') ?></span>
              <span class="text-[11px] text-slate-400">(<?= gob_money((float)$r['precio_min'], '') ?>–<?= gob_money((float)$r['precio_max'], '') ?>)</span>
              <span class="text-[11px] text-slate-400">/<?= s(gobm_unidad_label((string)$r['unidad'])) ?></span>
            <?php else: ?><span class="text-slate-300">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap text-[12px]"><?= s(gob_ago((string)$r['updated_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick="gobmEst.buscar(<?= (int)$r['id'] ?>)" title="Relanzar la búsqueda en internet"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="refresh-cw" class="w-4 h-4"></i></button>
            <button type="button" onclick='gobmEst.edit(<?= json_encode($r, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmEst.del(<?= (int)$r['id'] ?>,'<?= s(addslashes((string)$r['titulo'])) ?>')" title="Eliminar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobm-est-region', 'estudios') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_mercado_precios" x-ignore x-data="gobmEstUI()"
     @gobm-est-edit.window="openEdit($event.detail)" @gobm-est-new.window="openNew()">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('search', 'Estudios de precios de mercado',
        'Busca precios reales de construcción por concepto y ubicación, y guárdalos para tus presupuestos',
        '<span id="gobm-guide-nueva"><button type="button" onclick="gobmEst.new()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva búsqueda</button></span>'
        . '<span id="gobm-guide-precios">' . gob_btn('router.php?view=gobm_precios', 'euro', 'Ver todos los precios', 'secondary') . '</span>'
        . '<span id="gobm-guide-export">' . gob_export_menu('router.php?view=gobm_mercado&action=gobm_est_export') . '</span>'
        . gob_catalog_gear('gob_mercado_precios')
        . gobm_guide_button('estudios')) ?>

  <?php if (!gobm_banco_disponible($pdo)): ?>
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[12.5px] text-amber-800 flex items-start gap-2">
      <i data-lucide="triangle-alert" class="w-4 h-4 mt-0.5 shrink-0"></i>
      <span>El módulo <strong>Presupuestos IA</strong> no está instalado, así que todavía no se pueden promocionar precios al Banco de precios.
      Puedes investigar y guardar todo lo que quieras: al instalarlo, los precios seguirán aquí esperando.</span>
    </div>
  <?php endif; ?>

  <form id="gobm-guide-filtros" hx-get="router.php?view=gobm_mercado" hx-target="#gobm-est-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar estudio, concepto o municipio…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> min-w-[240px]">
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobm_estados_estudio() as $k => $v): ?>
        <option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Barra de acciones masivas -->
  <div gob-bulk-bar class="hidden fixed bottom-5 left-1/2 -translate-x-1/2 z-[200] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3 text-[12.5px]">
    <span><strong data-gob-bulk-count>0</strong> seleccionados</span>
    <select id="gobm-bulk-estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <?php foreach (gobm_estados_estudio() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="gobmEst.bulkEstado()" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-500 font-semibold">Cambiar estado</button>
    <button type="button" onclick="gobmEst.bulkDel()" class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-500 font-semibold">Eliminar</button>
  </div>

  <!-- Modal: nueva búsqueda / edición -->
  <div x-show="formOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="formOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-1" x-text="form.id ? 'Editar estudio' : 'Nueva búsqueda de precios'"></h3>
      <p class="text-[11.5px] text-slate-500 mb-3 leading-snug" x-show="!form.id">
        Ejemplo: concepto <em>movimiento de tierras</em>, unidad <em>m³</em>, municipio <em>Carmona</em>, provincia <em>Sevilla</em>.
        Se buscará en internet y se guardarán las páginas encontradas.
      </p>
      <form hx-boost="false" @submit.prevent="enviar($event.target)">
        <input type="hidden" name="id" :value="form.id">
        <div class="grid grid-cols-2 gap-3">
          <div class="col-span-2"><?= gob_label('Concepto a buscar', true) ?>
            <input name="concepto" x-model="form.concepto" required placeholder="movimiento de tierras" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div><?= gob_label('Unidad') ?>
            <select name="unidad" x-model="form.unidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (gobm_unidades() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= gob_label('Tipo de obra') ?>
            <select name="tipo_obra" x-model="form.tipo_obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= gob_label('Municipio') ?>
            <input name="municipio" x-model="form.municipio" placeholder="Carmona" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div><?= gob_label('Provincia') ?>
            <input name="provincia" x-model="form.provincia" placeholder="<?= s($aj['provincia_def']) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div class="col-span-2" x-show="form.id"><?= gob_label('Consulta que se lanza al buscador') ?>
            <input name="consulta" x-model="form.consulta" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            <p class="text-[11px] text-slate-400 mt-1">Déjalo vacío para que se genere solo a partir de los campos de arriba.</p>
          </div>
          <div class="col-span-2" x-show="form.id"><?= gob_label('Notas') ?>
            <textarea name="notas" x-model="form.notas" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
          </div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" @click="formOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" :disabled="enviando" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> disabled:opacity-70 disabled:cursor-wait">
            <i data-lucide="search" class="w-3.5 h-3.5" :class="enviando && 'animate-pulse'"></i><span x-text="enviando ? (form.id ? 'Guardando…' : 'Buscando en internet…') : (form.id ? 'Guardar' : 'Buscar en internet')"></span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobm-guide-steps-estudios">
window.gobmGuideSteps = window.gobmGuideSteps || {};
window.gobmGuideSteps.estudios = [
  { sel: null, title: 'Estudios de precios de mercado', text: 'Aquí se guarda TODO el trabajo de investigación de precios: cada búsqueda que haces («movimiento de tierras en Carmona»), las páginas que se encontraron y los precios que se sacaron de ellas. Nada se pierde entre sesiones y todo se puede volver a consultar.' },
  { sel: '#gobm-guide-kpis', title: 'Indicadores', text: 'Cuántos estudios llevas, cuántos precios has recogido, cuántos ha revisado una persona y cuántos ya están en el Banco de precios alimentando los presupuestos.' },
  { sel: '#gobm-guide-nueva', title: 'Nueva búsqueda', text: 'Escribe el concepto (movimiento de tierras), la unidad (m³) y la ubicación (Carmona, Sevilla). El módulo busca en internet de verdad, guarda las páginas encontradas y te deja extraer los precios de cada una.' },
  { sel: '#gobm-guide-tabla', title: 'Tus estudios', text: 'Cada fila es una búsqueda guardada, con las fuentes consultadas, los precios obtenidos y su horquilla. El icono de recarga vuelve a buscar en internet y añade solo lo que sea nuevo, sin duplicar lo anterior.' },
  { sel: '#gobm-guide-precios', title: 'Todos los precios', text: 'La lista acumulada de precios de todos los estudios, filtrable por concepto, unidad y ubicación. Es la lista de precios actuales que irás ampliando.' },
  { sel: '#gobm-guide-export', title: 'Exportar', text: 'Descarga tus estudios en Excel o PDF con los filtros aplicados.' }
];
</script>
<?= gobm_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobm-est">
(function () {
  if (window.__gobmEstInit === 2) return; window.__gobmEstInit = 2; // versionado: el shell no recarga

  var VACIO = { id: '', concepto: '', unidad: 'm2', tipo_obra: 'reforma_integral', municipio: '', provincia: '', consulta: '', notas: '' };

  window.gobmEstUI = function () {
    return {
      formOpen: false,
      enviando: false,
      form: Object.assign({}, VACIO),
      openNew: function () { this.form = Object.assign({}, VACIO); this.formOpen = true; },
      // Envío por JSON (gobPost) y no por el re-render del core: la búsqueda
      // tarda y el usuario acababa en el Dashboard sin saber qué había pasado.
      // Ahora ve «Buscando en internet…» y termina en la ficha del estudio.
      enviar: function (f) {
        if (this.enviando) return;
        var self = this, edita = !!this.form.id;
        this.enviando = true;
        var url = 'router.php?view=gobm_mercado&action=' + (edita ? 'gobm_est_save' : 'gobm_buscar');
        var p = gobPost(url, new FormData(f), function (j) {
          self.enviando = false;
          var id = j && (j.estudio_id || j.id);
          if (!edita && id) { self.formOpen = false; gobGo('router.php?view=gobm_estudio_detalle&id=' + id); return; }
          if (j && j.ok !== false) { self.formOpen = false; if (window.gobReload) gobReload('#gobm-est-region'); }
        });
        if (p && p.then) p.then(function () { self.enviando = false; });
      },
      openEdit: function (r) {
        this.form = { id: r.id, concepto: r.concepto, unidad: r.unidad, tipo_obra: r.tipo_obra,
                      municipio: r.municipio || '', provincia: r.provincia || '',
                      consulta: r.consulta || '', notas: r.notas || '' };
        this.formOpen = true;
      }
    };
  };

  function seleccionados() {
    return Array.prototype.slice.call(document.querySelectorAll('.gob-row-check:checked')).map(function (c) { return c.value; });
  }

  window.gobmEst = {
    new: function () { window.dispatchEvent(new CustomEvent('gobm-est-new')); },
    edit: function (r) { window.dispatchEvent(new CustomEvent('gobm-est-edit', { detail: r })); },
    buscar: function (id) {
      gobToast('Buscando en internet…', 'info');
      gobPost('router.php?view=gobm_mercado&action=gobm_buscar', { id: id }, function (j) {
        if (j && j.ok !== false && window.gobReload) gobReload('#gobm-est-region');
      });
    },
    del: function (id, titulo) {
      gobConfirm('Eliminar el estudio <strong>' + titulo + '</strong>. Los precios que ya extrajiste se conservan en «Precios de mercado».', function () {
        gobPost('router.php?view=gobm_mercado&action=gobm_est_delete', { id: id }, function (j) {
          if (j && j.ok !== false && window.gobReload) gobReload('#gobm-est-region');
        });
      }, { title: 'Eliminar estudio', okLabel: 'Eliminar' });
    },
    bulkEstado: function () {
      var ids = seleccionados();
      if (!ids.length) return;
      var sel = document.getElementById('gobm-bulk-estado');
      gobPost('router.php?view=gobm_mercado&action=gobm_est_bulk', { op: 'estado', estado: sel ? sel.value : '', ids: ids }, function (j) {
        if (j && j.ok !== false && window.gobReload) gobReload('#gobm-est-region');
      });
    },
    bulkDel: function () {
      var ids = seleccionados();
      if (!ids.length) return;
      gobConfirm('Eliminar <strong>' + ids.length + '</strong> estudio(s). Sus precios se conservan.', function () {
        gobPost('router.php?view=gobm_mercado&action=gobm_est_bulk', { op: 'eliminar', ids: ids }, function (j) {
          if (j && j.ok !== false && window.gobReload) gobReload('#gobm-est-region');
        });
      }, { title: 'Eliminar estudios', okLabel: 'Eliminar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('gobmEstUI');
</script>
