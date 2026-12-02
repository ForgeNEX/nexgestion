<?php
/**
 * Grupo Huerta · Plantillas de presupuesto (hue_plantillas).
 * Maestro-detalle sobre hue_plantillas + hue_plantilla_partidas: a la izquierda
 * la lista de plantillas (nombre, tipo de obra, márgenes por defecto, nº de
 * partidas); a la derecha la plantilla seleccionada (?id=) con sus partidas
 * agrupadas por capítulo (código, unidad, cantidad de referencia, mano de obra
 * categoría+horas, material opcional de hue_materiales, orden).
 * Acciones: plt_save (alta/edición), plt_delete, plt_duplicar (copia plantilla
 * + partidas), plt_partida_save, plt_partida_delete.
 * El asistente de presupuestos (paso 1 del wizard) parte de estas plantillas.
 */

require_once __DIR__ . '/../includes/ui.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$plantillas = $pdo->query(
    'SELECT p.*, (SELECT COUNT(*) FROM hue_plantilla_partidas pp WHERE pp.plantilla_id = p.id) AS n_partidas
     FROM hue_plantillas p ORDER BY p.nombre'
)->fetchAll(PDO::FETCH_ASSOC);

$selId = (int)($_GET['id'] ?? 0);
$sel = null;
foreach ($plantillas as $p) { if ((int)$p['id'] === $selId) { $sel = $p; break; } }
if ($sel === null && $plantillas) { $sel = $plantillas[0]; $selId = (int)$sel['id']; }

$partidas = [];
if ($sel) {
    $st = $pdo->prepare('SELECT pp.*, m.codigo AS mat_codigo, m.nombre AS mat_nombre
                         FROM hue_plantilla_partidas pp
                         LEFT JOIN hue_materiales m ON m.id = pp.material_id
                         WHERE pp.plantilla_id = ? ORDER BY pp.orden, pp.id');
    $st->execute([$selId]);
    $partidas = $st->fetchAll(PDO::FETCH_ASSOC);
}
// Agrupar por capítulo conservando el orden
$capitulos = [];
foreach ($partidas as $pp) { $capitulos[$pp['capitulo']][] = $pp; }

$categoriasMo = $pdo->query('SELECT nombre, label FROM hue_categorias ORDER BY label')->fetchAll(PDO::FETCH_ASSOC);
$materiales   = $pdo->query('SELECT id, codigo, nombre FROM hue_materiales ORDER BY codigo')->fetchAll(PDO::FETCH_ASSOC);

ob_start(); ?>
<div id="hue-plt-region" data-url="<?= s(hue_qs(['partial' => 'table'])) ?>">
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

    <!-- MAESTRO · lista de plantillas -->
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30 flex items-center justify-between">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="layout-template" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Plantillas (<?= count($plantillas) ?>)</p>
      </div>
      <?php if (!$plantillas): ?>
        <div class="px-4 py-8 text-center text-secondary text-[12.5px]">
          <i data-lucide="layout-template" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>
          No hay plantillas todavía. Crea la primera con «Nueva plantilla».
        </div>
      <?php endif; ?>
      <?php foreach ($plantillas as $p): $activa = (int)$p['id'] === $selId; ?>
      <a href="router.php?view=hue_plantillas&id=<?= (int)$p['id'] ?>"
         hx-get="router.php?view=hue_plantillas&id=<?= (int)$p['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         <?= ui_selected_attribute($activa, 'current') ?> class="<?= s(ui_selectable_classes('row')) ?> block px-3.5 py-3 border-b border-secondary/5">
        <div class="flex items-center justify-between gap-2">
          <p class="text-[13px] font-semibold text-primary truncate"><?= s($p['nombre']) ?></p>
          <span class="<?= s(ui_badge_classes($activa ? 'info' : 'neutral', 'soft', 'xs')) ?>"><?= (int)$p['n_partidas'] ?></span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 mt-1">
          <?= hue_type_chip($p['tipo_obra']) ?>
          <span class="text-[10.5px] text-tertiary">GG <?= hue_pct($p['gg_pct'], 1) ?> · BI <?= hue_pct($p['bi_pct'], 1) ?> · Ind. <?= hue_pct($p['indirectos_pct'], 1) ?></span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- DETALLE · plantilla seleccionada -->
    <div class="lg:col-span-2">
      <?php if (!$sel): ?>
        <div class="bg-surface rounded-xl border border-secondary/10 px-4 py-10 text-center text-secondary text-[12.5px]">
          <i data-lucide="mouse-pointer-click" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>
          Selecciona una plantilla o crea una nueva para ver sus partidas.
        </div>
      <?php else: ?>
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/30 flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="layout-template" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i><?= s($sel['nombre']) ?></p>
            <p class="text-[11px] text-secondary mt-0.5"><?= s(hue_type_label($sel['tipo_obra'])) ?> · <?= count($partidas) ?> partidas · creada <?= s(hue_date_es($sel['created_at'])) ?></p>
          </div>
          <div class="flex items-center gap-1.5">
            <button type="button" onclick='huePlt.edit(<?= json_encode($sel, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i>Editar</button>
            <button type="button" onclick="huePlt.dup(<?= $selId ?>,'<?= s($sel['nombre']) ?>')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>
            <button type="button" onclick="huePlt.del(<?= $selId ?>,'<?= s($sel['nombre']) ?>')" class="<?= s(ui_button_classes('danger', 'sm')) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>
          </div>
        </div>
        <div class="px-4 py-2.5 flex flex-wrap items-center gap-4 text-[12px] text-secondary border-b border-secondary/10">
          <span>Márgenes por defecto del asistente:</span>
          <span class="font-semibold text-primary">GG <?= hue_pct($sel['gg_pct'], 1) ?></span>
          <span class="font-semibold text-primary">BI <?= hue_pct($sel['bi_pct'], 1) ?></span>
          <span class="font-semibold text-primary">Indirectos <?= hue_pct($sel['indirectos_pct'], 1) ?></span>
        </div>

        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
            <?= hue_th_plain('Orden') ?>
            <?= hue_th_plain('Código') ?>
            <?= hue_th_plain('Descripción') ?>
            <?= hue_th_plain('Ud.') ?>
            <?= hue_th_plain('Cant. ref.') ?>
            <?= hue_th_plain('Mano de obra') ?>
            <?= hue_th_plain('Material') ?>
            <?= hue_th_plain('Acciones', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$partidas) echo hue_empty(8, 'Esta plantilla no tiene partidas todavía. Añade la primera.', 'list-plus'); ?>
            <?php foreach ($capitulos as $capNombre => $caps): ?>
            <tr class="bg-neutral/30 border-b border-secondary/10">
              <td colspan="8" class="px-3 py-1.5 text-[11.5px] font-bold text-primary uppercase tracking-wide"><i data-lucide="folder" data-ds-accent="primary" data-ds-accent-role="text" class="w-3 h-3 inline-block mr-1"></i><?= s($capNombre) ?> <span class="font-normal text-secondary normal-case">(<?= count($caps) ?>)</span></td>
            </tr>
            <?php foreach ($caps as $pp): ?>
            <tr class="border-b border-secondary/5 hover:bg-neutral/20">
              <td class="px-3 py-2 text-tertiary text-[11.5px]"><?= (int)$pp['orden'] ?></td>
              <td class="px-3 py-2 font-mono text-[11.5px] text-secondary"><?= $pp['codigo'] !== '' ? s($pp['codigo']) : '—' ?></td>
              <td class="px-3 py-2 max-w-sm"><?= s($pp['descripcion']) ?></td>
              <td class="px-3 py-2 text-secondary"><?= s(hue_unidades()[$pp['unidad']]['label'] ?? $pp['unidad']) ?></td>
              <td class="px-3 py-2 whitespace-nowrap"><?= rtrim(rtrim(number_format((float)$pp['cantidad_ref'], 2, ',', '.'), '0'), ',') ?></td>
              <td class="px-3 py-2 text-secondary whitespace-nowrap text-[12px]">
                <?php $catLabel = ''; foreach ($categoriasMo as $c) { if ($c['nombre'] === $pp['categoria_mo']) { $catLabel = $c['label']; break; } } ?>
                <?= $pp['categoria_mo'] ? s($catLabel ?: $pp['categoria_mo']) . ' · ' . rtrim(rtrim(number_format((float)$pp['horas_mo'], 2, ',', '.'), '0'), ',') . ' h' : '—' ?>
              </td>
              <td class="px-3 py-2 text-secondary text-[12px] max-w-[160px] truncate" title="<?= s((string)$pp['mat_nombre']) ?>"><?= $pp['material_id'] ? s($pp['mat_codigo']) : '—' ?></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <button type="button" aria-label="Editar partida" onclick='huePlt.editPartida(<?= json_encode($pp, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                <button type="button" aria-label="Eliminar partida" onclick="huePlt.delPartida(<?= (int)$pp['id'] ?>)" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
              </td>
            </tr>
            <?php endforeach; endforeach; ?>
          </tbody>
        </table></div>
        <div class="px-4 py-3 border-t border-secondary/10">
          <button type="button" onclick="huePlt.newPartida()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="list-plus" class="w-3.5 h-3.5"></i>Añadir partida</button>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp">
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('layout-template', 'Plantillas de presupuesto', 'Capítulos y partidas predefinidos por tipo de obra con márgenes por defecto',
        '<button type="button" onclick="huePlt.newPlt()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva plantilla</button>') ?>

  <div data-ds-tone="info" class="flex items-start gap-2 rounded-lg px-3 py-2 mb-3">
    <i data-lucide="wand-sparkles" data-ds-accent="info" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[11.5px] leading-snug"><strong>El asistente de presupuestos parte de estas plantillas.</strong> Al elegir una en el paso 1 del wizard, sus capítulos y partidas se precargan con el precio consolidado en vivo por el motor (material por cascada de fuentes, mano de obra por coste/hora real de la categoría) y sus márgenes por defecto.</p>
  </div>

  <?= $region ?>

  <!-- Modal plantilla (alta/edición) -->
  <div id="hue-plt-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-plt-modal-title" class="core-pines-modal core-pines-modal--settings" x-data="huePltTemplateUI()" @hue-plt-edit.window="open($event.detail)">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-plt-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <h3 id="hue-plt-modal-title" class="core-pines-modal__title" x-text="plt.id ? 'Editar plantilla' : 'Nueva plantilla'"></h3>
        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar plantilla" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <form class="core-pines-modal__form" hx-post="router.php?view=hue_plantillas&action=plt_save<?= $selId ? '&id=' . $selId : '' ?>" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" :value="plt.id">
        <div class="core-pines-modal__body grid grid-cols-2 gap-3">
          <div class="col-span-2"><?= hue_label('Nombre', true) ?><input name="nombre" x-model="plt.nombre" required class="<?= hue_input_cls([], 'nombre') ?>"></div>
          <div class="col-span-2"><?= hue_label('Tipo de obra') ?>
            <select name="tipo_obra" x-model="plt.tipo_obra" class="<?= hue_input_cls([], 'tipo_obra', 'select') ?>">
              <?php foreach (hue_tipos_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= hue_label('GG % por defecto', true) ?><input name="gg_pct" x-model="plt.gg_pct" required inputmode="decimal" class="<?= hue_input_cls([], 'gg_pct') ?>"></div>
          <div><?= hue_label('BI % por defecto', true) ?><input name="bi_pct" x-model="plt.bi_pct" required inputmode="decimal" class="<?= hue_input_cls([], 'bi_pct') ?>"></div>
          <div><?= hue_label('Indirectos % por defecto', true) ?><input name="indirectos_pct" x-model="plt.indirectos_pct" required inputmode="decimal" class="<?= hue_input_cls([], 'indirectos_pct') ?>"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>

  <!-- Modal partida (alta/edición) -->
  <div id="hue-plt-partida-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-plt-partida-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide" x-data="huePltPartidaUI()" @hue-plt-partida.window="open($event.detail)">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-plt-partida-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <h3 id="hue-plt-partida-modal-title" class="core-pines-modal__title" x-text="par.id ? 'Editar partida de la plantilla' : 'Nueva partida de la plantilla'"></h3>
        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar partida" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
      </header>
      <form class="core-pines-modal__form" hx-post="router.php?view=hue_plantillas&action=plt_partida_save&id=<?= $selId ?>" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" :value="par.id">
        <input type="hidden" name="plantilla_id" value="<?= $selId ?>">
        <div class="core-pines-modal__body grid grid-cols-3 gap-3">
          <div><?= hue_label('Capítulo', true) ?><input name="capitulo" x-model="par.capitulo" required list="hue-plt-caps" class="<?= hue_input_cls([], 'capitulo') ?>">
            <datalist id="hue-plt-caps"><?php foreach (array_keys($capitulos) as $c): ?><option value="<?= s($c) ?>"></option><?php endforeach; ?></datalist></div>
          <div><?= hue_label('Código') ?><input name="codigo" x-model="par.codigo" placeholder="CAT-001 (opcional)" class="<?= hue_input_cls([], 'codigo') ?>"></div>
          <div><?= hue_label('Orden') ?><input name="orden" x-model="par.orden" inputmode="numeric" placeholder="auto" class="<?= hue_input_cls([], 'orden') ?>"></div>
          <div class="col-span-3"><?= hue_label('Descripción', true) ?><input name="descripcion" x-model="par.descripcion" required class="<?= hue_input_cls([], 'descripcion') ?>"></div>
          <div><?= hue_label('Unidad') ?>
            <select name="unidad" x-model="par.unidad" class="<?= hue_input_cls([], 'unidad', 'select') ?>">
              <?php foreach (hue_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select></div>
          <div><?= hue_label('Cantidad de referencia', true) ?><input name="cantidad_ref" x-model="par.cantidad_ref" required inputmode="decimal" class="<?= hue_input_cls([], 'cantidad_ref') ?>"></div>
          <div><?= hue_label('Horas de mano de obra / ud.') ?><input name="horas_mo" x-model="par.horas_mo" inputmode="decimal" class="<?= hue_input_cls([], 'horas_mo') ?>"></div>
          <div><?= hue_label('Categoría de mano de obra') ?>
            <select name="categoria_mo" x-model="par.categoria_mo" class="<?= hue_input_cls([], 'categoria_mo', 'select') ?>">
              <option value="">— sin mano de obra —</option>
              <?php foreach ($categoriasMo as $c): ?><option value="<?= s($c['nombre']) ?>"><?= s($c['label']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="col-span-2"><?= hue_label('Material (opcional, el motor consolida su precio)') ?>
            <select name="material_id" x-model="par.material_id" class="<?= hue_input_cls([], 'material_id', 'select') ?>">
              <option value="0">— sin material —</option>
              <?php foreach ($materiales as $m): ?><option value="<?= (int)$m['id'] ?>"><?= s($m['codigo'] . ' · ' . $m['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar partida</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-plt">
(function () {
  if (window.__goPltInit) return; window.__goPltInit = true;
  window.huePltTemplateUI = function () {
    return {
      plt: { id: '', nombre: '', tipo_obra: 'reforma_integral', gg_pct: '13', bi_pct: '6', indirectos_pct: '3' },
      open: function (p) {
        this.plt = p ? { id: p.id, nombre: p.nombre, tipo_obra: p.tipo_obra, gg_pct: p.gg_pct, bi_pct: p.bi_pct, indirectos_pct: p.indirectos_pct }
                     : { id: '', nombre: '', tipo_obra: 'reforma_integral', gg_pct: '13', bi_pct: '6', indirectos_pct: '3' };
        window.CorePines.openModal('hue-plt-modal', { initialFocus: '[name="nombre"]' });
      }
    };
  };
  window.huePltPartidaUI = function () {
    return {
      par: { id: '', capitulo: '', codigo: '', descripcion: '', unidad: 'ud', cantidad_ref: '1', categoria_mo: '', horas_mo: '0', material_id: '0', orden: '' },
      open: function (r) {
        this.par = r ? { id: r.id, capitulo: r.capitulo, codigo: r.codigo || '', descripcion: r.descripcion, unidad: r.unidad, cantidad_ref: r.cantidad_ref, categoria_mo: r.categoria_mo || '', horas_mo: r.horas_mo, material_id: String(r.material_id || 0), orden: r.orden }
                     : { id: '', capitulo: '', codigo: '', descripcion: '', unidad: 'ud', cantidad_ref: '1', categoria_mo: '', horas_mo: '0', material_id: '0', orden: '' };
        window.CorePines.openModal('hue-plt-partida-modal', { initialFocus: '[name="capitulo"]' });
      }
    };
  };
  window.huePlt = {
    newPlt: function () { window.dispatchEvent(new CustomEvent('hue-plt-edit', { detail: null })); },
    edit: function (p) { window.dispatchEvent(new CustomEvent('hue-plt-edit', { detail: p })); },
    newPartida: function () { window.dispatchEvent(new CustomEvent('hue-plt-partida', { detail: null })); },
    editPartida: function (r) { window.dispatchEvent(new CustomEvent('hue-plt-partida', { detail: r })); },
    dup: function (id, nombre) {
      hueConfirm('Se creará una copia de <strong>' + nombre + '</strong> con todas sus partidas.', function () {
        if (window.htmx) htmx.ajax('POST', 'router.php?view=hue_plantillas&action=plt_duplicar', { values: { id: id }, target: '#main-content', swap: 'innerHTML' });
      }, { title: 'Duplicar plantilla', okLabel: 'Duplicar', danger: false });
    },
    del: function (id, nombre) {
      hueConfirm('Eliminar la plantilla <strong>' + nombre + '</strong> y todas sus partidas. Los presupuestos ya generados no se ven afectados.', function () {
        if (window.htmx) htmx.ajax('POST', 'router.php?view=hue_plantillas&action=plt_delete', { values: { id: id }, target: '#main-content', swap: 'innerHTML' });
      }, { title: 'Eliminar plantilla', okLabel: 'Eliminar' });
    },
    delPartida: function (id) {
      hueConfirm('Eliminar esta partida de la plantilla.', function () {
        huePost('router.php?view=hue_plantillas&action=plt_partida_delete', { id: id }, function (j) { if (j && j.ok !== false && window.hueReload) hueReload('#hue-plt-region'); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    }
  };
})();
</script>
