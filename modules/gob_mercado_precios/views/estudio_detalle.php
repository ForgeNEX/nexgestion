<?php
/**
 * NEX Obras · gob_mercado_precios · Detalle de un estudio (gobm_estudio_detalle).
 *
 * Dos bloques: las FUENTES encontradas en internet (capturar → extraer →
 * descartar) y los PRECIOS obtenidos de ellas, con su promoción al Banco de
 * precios de Presupuestos IA.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$e     = $id > 0 ? gob_fetch('gob_mp_estudios', $id) : null;

if (!$e) {
    echo '<div data-module-root="gob_mercado_precios">'
       . gob_page_header('search-x', 'Estudio no encontrado', 'Puede que se haya eliminado', '',
                         'router.php?view=gobm_mercado', 'Volver a estudios')
       . '<div class="bg-surface rounded-xl border border-slate-200 p-8 text-center text-[13px] text-slate-500">'
       . 'Ese estudio de precios ya no existe.</div></div>';
    return;
}

$st = $pdo->prepare('SELECT * FROM gob_mp_resultados WHERE estudio_id = ? ORDER BY
                     CASE estado WHEN ? THEN 1 ELSE 0 END, posicion ASC, id ASC');
$st->execute([$id, 'descartado']);
$resultados = $st->fetchAll(PDO::FETCH_ASSOC);

$st = $pdo->prepare('SELECT * FROM gob_mp_precios WHERE estudio_id = ? ORDER BY precio_medio ASC, id DESC');
$st->execute([$id]);
$precios = $st->fetchAll(PDO::FETCH_ASSOC);

$bancoOn   = gobm_banco_disponible($pdo);
$iaOn      = gobm_ai_available();
$pendientes = 0;
foreach ($resultados as $r) { if ($r['estado'] === 'nuevo') $pendientes++; }

$ubi = trim((string)($e['municipio'] ?? '') . (($e['municipio'] ?? '') && ($e['provincia'] ?? '') ? ', ' : '') . (string)($e['provincia'] ?? ''));
?>
<div data-module-root="gob_mercado_precios" x-ignore x-data="gobmDetUI()" @gobm-precio-edit.window="openPrecio($event.detail)">
  <?= gob_flash_toast($flash) ?>
  <?= gob_page_header('search', s($e['titulo']),
        'Concepto: ' . s($e['concepto']) . ' · ' . s(gobm_unidad_label((string)$e['unidad'])) . ($ubi !== '' ? ' · ' . s($ubi) : ''),
        '<span id="gobm-guide-rebuscar"><button type="button" onclick="gobmDet.buscar(' . $id . ')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Buscar en internet</button></span>'
        . '<span id="gobm-guide-manual"><button type="button" onclick="gobmDet.nuevoPrecio()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir precio a mano</button></span>'
        . '<a hx-boost="false" target="_blank" href="router.php?view=gobm_estudio_detalle&action=gobm_est_informe&id=' . $id . '" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="printer" class="w-3.5 h-3.5"></i>Informe</a>'
        . gobm_guide_button('detalle'),
        'router.php?view=gobm_mercado', 'Volver a estudios') ?>

  <!-- Ficha del estudio -->
  <div id="gobm-guide-ficha" class="grid grid-cols-1 lg:grid-cols-4 gap-3 mb-4">
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5 lg:col-span-2">
      <div class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold mb-1">Consulta lanzada al buscador</div>
      <div class="text-[13px] font-mono text-slate-700 break-words"><?= s($e['consulta']) ?></div>
      <div class="text-[11.5px] text-slate-400 mt-2">
        <?= s(gobm_proveedores()[(string)$e['proveedor']]['label'] ?? (string)$e['proveedor']) ?>
        <?php if ($e['buscado_at']): ?> · última búsqueda <?= s(gob_ago((string)$e['buscado_at'])) ?><?php endif; ?>
      </div>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <div class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold mb-1">Horquilla obtenida</div>
      <?php if ((float)$e['precio_medio'] > 0): ?>
        <div class="text-[18px] font-bold text-slate-900"><?= gob_money((float)$e['precio_medio']) ?><span class="text-[12px] font-normal text-slate-400">/<?= s(gobm_unidad_label((string)$e['unidad'])) ?></span></div>
        <div class="text-[11.5px] text-slate-400">de <?= gob_money((float)$e['precio_min']) ?> a <?= gob_money((float)$e['precio_max']) ?></div>
      <?php else: ?>
        <div class="text-[13px] text-slate-400 pt-1">Sin precios todavía</div>
      <?php endif; ?>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <div class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold mb-1">Estado</div>
      <div class="mb-2"><?= gob_badge(gobm_estados_estudio(), (string)$e['estado']) ?></div>
      <select onchange="gobmDet.estado(<?= $id ?>, this.value)" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
        <?php foreach (gobm_estados_estudio() as $k => $v): ?>
          <option value="<?= s($k) ?>" <?= (string)$e['estado'] === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <?php if (!$iaOn): ?>
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[12.5px] text-amber-800 flex items-start gap-2">
      <i data-lucide="triangle-alert" class="w-4 h-4 mt-0.5 shrink-0"></i>
      <span>La <strong>IA no está disponible</strong> (sin clave o sin saldo). La extracción usará el detector automático de patrones,
      que saca menos partidas y necesita revisión. Nunca se inventará un precio.</span>
    </div>
  <?php endif; ?>

  <!-- FUENTES ENCONTRADAS -->
  <div id="gobm-guide-fuentes" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-5">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-200">
      <h3 class="text-[13px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="globe" class="w-4 h-4 text-indigo-500"></i>Fuentes encontradas en internet
        <span class="text-slate-400 font-normal">(<?= count($resultados) ?>)</span>
      </h3>
      <?php if ($pendientes > 0): ?>
        <button type="button" onclick="gobmDet.capturarTodos(<?= $id ?>)"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12px] font-semibold hover:bg-indigo-100">
          <i data-lucide="download" class="w-3.5 h-3.5"></i>Capturar las <?= $pendientes ?> pendientes
        </button>
      <?php endif; ?>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('#') ?>
        <?= gob_th_plain('Página') ?>
        <?= gob_th_plain('Estado') ?>
        <?= gob_th_plain('Precios') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$resultados) echo gob_empty(5, 'Todavía no se ha ejecutado ninguna búsqueda. Pulsa «Buscar en internet».', 'globe'); ?>
        <?php foreach ($resultados as $r): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $r['estado'] === 'descartado' ? 'opacity-50' : '' ?>">
          <td class="px-3 py-2 text-slate-400"><?= (int)$r['posicion'] ?></td>
          <td class="px-3 py-2 max-w-lg">
            <a href="<?= s($r['url']) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
               class="font-medium text-indigo-600 hover:underline"><?= s($r['titulo'] ?: $r['dominio']) ?></a>
            <div class="text-[11.5px] text-slate-400"><?= s($r['dominio']) ?>
              <?php if ($r['snippet']): ?> — <?= s(mb_substr((string)$r['snippet'], 0, 120)) ?>…<?php endif; ?>
            </div>
            <?php if ($r['msg']): ?><div class="text-[11.5px] text-amber-600 mt-0.5"><?= s($r['msg']) ?></div><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobm_estados_resultado(), (string)$r['estado']) ?></td>
          <td class="px-3 py-2 font-semibold"><?= (int)$r['n_precios'] ?: '<span class="text-slate-300">—</span>' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick="gobmDet.capturar(<?= (int)$r['id'] ?>)" title="Descargar la página"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="download" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmDet.extraer(<?= (int)$r['id'] ?>)" title="Extraer precios del texto capturado"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="euro" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmDet.descartar(<?= (int)$r['id'] ?>)" title="Descartar esta fuente"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="eye-off" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmDet.borrarRes(<?= (int)$r['id'] ?>)" title="Eliminar del estudio"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- PRECIOS OBTENIDOS -->
  <div id="gobm-guide-precios-est" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-200">
      <h3 class="text-[13px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="euro" class="w-4 h-4 text-emerald-500"></i>Precios obtenidos
        <span class="text-slate-400 font-normal">(<?= count($precios) ?>)</span>
      </h3>
      <?php if ($precios && $bancoOn): ?>
        <button type="button" onclick="gobmDet.promoverTodos()"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-violet-200 bg-violet-50 text-violet-700 text-[12px] font-semibold hover:bg-violet-100">
          <i data-lucide="database" class="w-3.5 h-3.5"></i>Promocionar todos al banco
        </button>
      <?php endif; ?>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Concepto') ?>
        <?= gob_th_plain('Mín.', 'right') ?>
        <?= gob_th_plain('Medio', 'right') ?>
        <?= gob_th_plain('Máx.', 'right') ?>
        <?= gob_th_plain('Ud.') ?>
        <?= gob_th_plain('Fuente') ?>
        <?= gob_th_plain('Fiabilidad') ?>
        <?= gob_th_plain('Método') ?>
        <?= gob_th_plain('Banco') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$precios) echo gob_empty(10, 'Sin precios todavía: captura una fuente y pulsa el icono € para extraerlos, o añade uno a mano.', 'euro'); ?>
        <?php foreach ($precios as $p): ?>
        <tr class="border-b border-slate-100 hover:bg-emerald-50/30" data-gobm-precio-id="<?= (int)$p['id'] ?>">
          <td class="px-3 py-2 max-w-sm">
            <span class="font-medium"><?= s($p['concepto']) ?></span>
            <?php if ((int)$p['verificado'] === 1): ?>
              <i data-lucide="badge-check" class="w-3.5 h-3.5 inline text-emerald-500" title="Verificado por una persona"></i>
            <?php endif; ?>
            <?php if ($p['descripcion']): ?>
              <div class="text-[11.5px] text-slate-400"><?= s(mb_substr((string)$p['descripcion'], 0, 130)) ?></div>
            <?php endif; ?>
            <div class="text-[11px] text-slate-400 mt-0.5">
              <?= (int)$p['incluye_iva'] === 1 ? 'IVA incluido' : 'sin IVA' ?> ·
              <?= (int)$p['incluye_mo'] === 1 ? 'con mano de obra' : 'solo material' ?>
            </div>
          </td>
          <td class="px-3 py-2 text-right text-secondary whitespace-nowrap"><?= gob_money((float)$p['precio_min'], '') ?></td>
          <td class="px-3 py-2 text-right font-bold whitespace-nowrap"><?= gob_money((float)$p['precio_medio'], '') ?></td>
          <td class="px-3 py-2 text-right text-secondary whitespace-nowrap"><?= gob_money((float)$p['precio_max'], '') ?></td>
          <td class="px-3 py-2 text-secondary"><?= s(gobm_unidad_label((string)$p['unidad'])) ?></td>
          <td class="px-3 py-2 max-w-[160px]">
            <?php if ($p['fuente_url']): ?>
              <a href="<?= s($p['fuente_url']) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
                 class="text-indigo-600 hover:underline text-[12px]"><?= s($p['fuente_nombre'] ?: 'ver origen') ?></a>
            <?php else: ?>
              <span class="text-[12px] text-slate-500"><?= s($p['fuente_nombre'] ?: '—') ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobm_fiabilidades(), (string)$p['fiabilidad']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobm_metodos(), (string)$p['metodo']) ?></td>
          <td class="px-3 py-2">
            <?php if ((int)$p['banco_id'] > 0): ?>
              <span class="text-[11px] font-semibold text-violet-600" title="Promocionado el <?= s(gob_datetime_es((string)$p['promovido_at'])) ?>">
                <?= s(gobm_codigo_banco($p)) ?></span>
            <?php else: ?><span class="text-slate-300">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($bancoOn): ?>
              <button type="button" onclick="gobmDet.promover(<?= (int)$p['id'] ?>)" title="Promocionar al Banco de precios"
                      class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="database" class="w-4 h-4"></i></button>
            <?php endif; ?>
            <button type="button" onclick='gobmDet.editPrecio(<?= json_encode($p, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmDet.borrarPrecio(<?= (int)$p['id'] ?>)" title="Eliminar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Modal precio -->
  <?= gobm_precio_modal_html($e) ?>
</div>
<script data-fragment-script="gobm-guide-steps-detalle">
window.gobmGuideSteps = window.gobmGuideSteps || {};
window.gobmGuideSteps.detalle = [
  { sel: null, title: 'Detalle del estudio', text: 'Aquí se trabaja una búsqueda concreta: primero las páginas que encontró internet, y debajo los precios que se han sacado de ellas. Cada precio guarda de qué página salió, para que puedas comprobarlo.' },
  { sel: '#gobm-guide-ficha', title: 'Ficha del estudio', text: 'La consulta exacta que se lanzó al buscador (auditable), la horquilla de precios obtenida y el estado del estudio.' },
  { sel: '#gobm-guide-rebuscar', title: 'Buscar en internet', text: 'Vuelve a lanzar la búsqueda. Solo añade las páginas NUEVAS: lo que ya tenías no se duplica, así puedes repetirla dentro de unos meses para ver cómo han cambiado los precios.' },
  { sel: '#gobm-guide-fuentes', title: 'Fuentes encontradas', text: 'Cada fila es una página real. «Capturar» (flecha) descarga su texto; el icono € extrae de ese texto los precios; el ojo tachado descarta la fuente sin borrarla. El título es un enlace a la página original.' },
  { sel: '#gobm-guide-precios-est', title: 'Precios obtenidos', text: 'La horquilla mínimo/medio/máximo de cada partida, con su fuente enlazada, su fiabilidad y cómo se obtuvo. Los precios NO verificados llevan esa marca hasta que una persona los revisa.' },
  { sel: '#gobm-guide-manual', title: 'Añadir precio a mano', text: 'Si tienes una tarifa en papel, un correo de proveedor o simplemente prefieres teclearlo, este botón lo guarda igual que los demás, marcado como introducido a mano.' }
];
</script>
<?= gobm_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobm-det">
(function () {
  if (window.__gobmDetInit) return; window.__gobmDetInit = true;

  var VISTA = 'router.php?view=gobm_estudio_detalle';

  window.gobmDetUI = function () {
    return {
      precioOpen: false,
      precio: {},
      openPrecio: function (p) { this.precio = p; this.precioOpen = true; }
    };
  };

  function recargar() { if (window.gobReload) gobReload('#main-content'); else location.reload(); }

  window.gobmDet = {
    buscar: function (id) {
      gobToast('Buscando en internet…', 'info');
      gobPost(VISTA + '&action=gobm_buscar_detalle', { id: id }, function () { recargar(); });
    },
    estado: function (id, estado) {
      gobPost(VISTA + '&action=gobm_est_estado_detalle', { id: id, estado: estado }, function () {});
    },
    capturar: function (id) {
      gobToast('Descargando la página…', 'info');
      gobPost(VISTA + '&action=gobm_res_capturar', { id: id }, function () { recargar(); });
    },
    capturarTodos: function (estudioId) {
      gobToast('Descargando las páginas pendientes…', 'info');
      gobPost(VISTA + '&action=gobm_res_capturar', { op: 'todos', estudio_id: estudioId }, function () { recargar(); });
    },
    extraer: function (id) {
      gobToast('Extrayendo precios del texto…', 'info');
      gobPost(VISTA + '&action=gobm_res_extraer', { id: id }, function () { recargar(); });
    },
    descartar: function (id) {
      gobPost(VISTA + '&action=gobm_res_estado', { id: id, estado: 'descartado' }, function () { recargar(); });
    },
    borrarRes: function (id) {
      gobConfirm('Eliminar esta fuente del estudio. Los precios ya extraídos de ella se conservan.', function () {
        gobPost(VISTA + '&action=gobm_res_delete', { id: id }, function () { recargar(); });
      }, { title: 'Eliminar fuente', okLabel: 'Eliminar' });
    },
    promover: function (id) {
      gobPost(VISTA + '&action=gobm_precio_promover', { id: id }, function () { recargar(); });
    },
    promoverTodos: function () {
      var ids = Array.prototype.slice.call(document.querySelectorAll('[data-gobm-precio-id]')).map(function (el) { return el.getAttribute('data-gobm-precio-id'); });
      gobConfirm('Promocionar TODOS los precios de este estudio al Banco de precios de Presupuestos IA.', function () {
        gobPost(VISTA + '&action=gobm_precio_promover', { ids: ids }, function () { recargar(); });
      }, { title: 'Promocionar al banco', okLabel: 'Promocionar' });
    },
    borrarPrecio: function (id) {
      gobConfirm('Eliminar este precio.', function () {
        gobPost(VISTA + '&action=gobm_precio_delete', { id: id }, function () { recargar(); });
      }, { title: 'Eliminar precio', okLabel: 'Eliminar' });
    },
    nuevoPrecio: function () { window.dispatchEvent(new CustomEvent('gobm-precio-edit', { detail: {} })); },
    editPrecio: function (p) { window.dispatchEvent(new CustomEvent('gobm-precio-edit', { detail: p })); }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('gobmDetUI');
</script>
