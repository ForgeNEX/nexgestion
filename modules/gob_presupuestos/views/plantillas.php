<?php
/**
 * NEX Obras · gob_presupuestos · Plantillas de presupuesto (gobp_plantillas).
 * Maestro-detalle sobre gob_plantillas + gob_plantilla_partidas: a la izquierda
 * la lista de plantillas (nombre, tipo de obra, márgenes por defecto, nº de
 * partidas); a la derecha la plantilla seleccionada (?id=) con sus partidas
 * agrupadas por capítulo (código, unidad, cantidad de referencia, mano de obra
 * categoría+horas, material opcional de gob_materiales, orden).
 * Acciones: gobp_plt_save (alta/edición), gobp_plt_delete, gobp_plt_duplicar (copia plantilla
 * + partidas), gobp_plt_partida_save, gobp_plt_partida_delete.
 * El asistente de presupuestos (paso 1 del wizard) parte de estas plantillas.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// Columna favorita (0/1): idempotente para instalaciones anteriores a v1.2.0.
gobp_plantillas_ensure_schema($pdo);
$hayFavorita = gob_column_exists($pdo, 'gob_plantillas', 'favorita');

$plantillas = $pdo->query(
    'SELECT p.*, (SELECT COUNT(*) FROM gob_plantilla_partidas pp WHERE pp.plantilla_id = p.id) AS n_partidas
     FROM gob_plantillas p ORDER BY ' . ($hayFavorita ? 'p.favorita DESC, ' : '') . 'p.nombre'
)->fetchAll(PDO::FETCH_ASSOC);
$nFavoritas = 0;
foreach ($plantillas as $p) { if ((int)($p['favorita'] ?? 0) === 1) $nFavoritas++; }

$selId = (int)($_GET['id'] ?? 0);
$sel = null;
foreach ($plantillas as $p) { if ((int)$p['id'] === $selId) { $sel = $p; break; } }
if ($sel === null && $plantillas) { $sel = $plantillas[0]; $selId = (int)$sel['id']; }

// gob_materiales es del módulo Compras: probe obligatorio, si no está instalado
// la plantilla sigue funcionando sin el nombre del material ligado (antes esta
// vista reventaba con un fatal en una instalación sin gob_compras).
$hasMat = gob_table_exists($pdo, 'gob_materiales');

$partidas = [];
if ($sel) {
    $selMat  = $hasMat ? 'm.codigo AS mat_codigo, m.nombre AS mat_nombre' : 'NULL AS mat_codigo, NULL AS mat_nombre';
    $joinMat = $hasMat ? ' LEFT JOIN gob_materiales m ON m.id = pp.material_id' : '';
    $st = $pdo->prepare("SELECT pp.*, $selMat
                         FROM gob_plantilla_partidas pp$joinMat
                         WHERE pp.plantilla_id = ? ORDER BY pp.orden, pp.id");
    $st->execute([$selId]);
    $partidas = $st->fetchAll(PDO::FETCH_ASSOC);
}
// Agrupar por capítulo conservando el orden
$capitulos = [];
foreach ($partidas as $pp) { $capitulos[$pp['capitulo']][] = $pp; }

$categoriasMo = $pdo->query('SELECT nombre, label FROM gob_categorias ORDER BY label')->fetchAll(PDO::FETCH_ASSOC);
// Sin gob_compras no hay banco de materiales: selector vacío, no fatal.
$materiales   = $hasMat
    ? $pdo->query('SELECT id, codigo, nombre FROM gob_materiales ORDER BY codigo')->fetchAll(PDO::FETCH_ASSOC)
    : [];
$clientesGen  = gob_clients_options();
$fieldLabel = static function (string $text, string $for, bool $required = false): string {
    return '<label for="' . s($for) . '" class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
        . ($required ? ' <span aria-hidden="true" class="text-red-500">*</span>' : '') . '</label>';
};

ob_start(); ?>
<div id="go-plt-region" data-url="<?= s(gob_qs(['partial' => 'table'])) ?>">
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

    <!-- MAESTRO · lista de plantillas -->
    <div id="gobp-guide-lista" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60 flex items-center justify-between">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="layout-template" class="w-3.5 h-3.5 text-indigo-500"></i>Plantillas (<?= count($plantillas) ?>)</p>
        <?php if ($nFavoritas > 0): ?><span class="text-[10.5px] font-semibold text-amber-600 flex items-center gap-1"><i data-lucide="star" class="w-3 h-3"></i><?= $nFavoritas ?> favorita(s)</span><?php endif; ?>
      </div>
      <?php if (!$plantillas): ?>
        <div class="px-4 py-8 text-center text-secondary text-[12.5px]">
          <i data-lucide="layout-template" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
          No hay plantillas todavía. Crea la primera con «Nueva plantilla».
        </div>
      <?php endif; ?>
      <?php foreach ($plantillas as $p): $activa = (int)$p['id'] === $selId; $fav = (int)($p['favorita'] ?? 0) === 1; ?>
      <div class="flex items-start border-b border-slate-100 transition-colors <?= $activa ? 'bg-indigo-50/70 border-l-2 border-l-indigo-500' : 'hover:bg-slate-50 border-l-2 border-l-transparent' ?>">
        <!-- Estrella FUERA del <a> (un botón dentro de un enlace es HTML inválido y
             el clic navegaría en vez de alternar la favorita). -->
        <button type="button" onclick="goPlt.favorita(<?= (int)$p['id'] ?>,'<?= s($p['nombre']) ?>',<?= $fav ? 1 : 0 ?>)"
                title="<?= $fav ? 'Quitar de favoritas' : 'Marcar como favorita (sube al principio)' ?>"
                class="mt-3 ml-2 p-1 rounded-lg hover:bg-white <?= $fav ? 'text-amber-500' : 'text-slate-300 hover:text-amber-500' ?>">
          <i data-lucide="star" class="w-4 h-4" <?= $fav ? 'fill="currentColor"' : '' ?>></i>
        </button>
        <a href="router.php?view=gobp_plantillas&id=<?= (int)$p['id'] ?>"
           hx-get="router.php?view=gobp_plantillas&id=<?= (int)$p['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="block flex-1 min-w-0 px-2.5 py-3">
          <div class="flex items-center justify-between gap-2">
            <p class="text-[13px] font-semibold text-primary truncate"><?= s($p['nombre']) ?></p>
            <span class="<?= s(ui_badge_classes($activa ? 'special' : 'neutral', 'soft', 'xs')) ?>"><?= (int)$p['n_partidas'] ?></span>
          </div>
          <div class="flex flex-wrap items-center gap-1.5 mt-1">
            <?= gob_type_chip($p['tipo_obra']) ?>
            <span class="text-[10.5px] text-slate-400">GG <?= gob_pct($p['gg_pct'], 1) ?> · BI <?= gob_pct($p['bi_pct'], 1) ?> · Ind. <?= gob_pct($p['indirectos_pct'], 1) ?></span>
          </div>
        </a>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- DETALLE · plantilla seleccionada -->
    <div class="lg:col-span-2">
      <?php if (!$sel): ?>
        <div class="bg-surface rounded-xl border border-slate-200 px-4 py-10 text-center text-secondary text-[12.5px]">
          <i data-lucide="mouse-pointer-click" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
          Selecciona una plantilla o crea una nueva para ver sus partidas.
        </div>
      <?php else: ?>
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
        <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60 flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="layout-template" class="w-4 h-4 text-indigo-500"></i><?= s($sel['nombre']) ?>
              <?php if ((int)($sel['favorita'] ?? 0) === 1): ?><span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="star" class="w-3 h-3" fill="currentColor"></i>Favorita</span><?php endif; ?>
            </p>
            <p class="text-[11px] text-secondary mt-0.5"><?= s(gob_type_label($sel['tipo_obra'])) ?> · <?= count($partidas) ?> partidas · creada <?= s(gob_date_es($sel['created_at'])) ?></p>
          </div>
          <div id="gobp-guide-acciones-plantilla" class="flex items-center gap-1.5">
            <button type="button" onclick="goPlt.generar(<?= $selId ?>,'<?= s($sel['nombre']) ?>')" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[12px] font-semibold bg-indigo-600 text-white hover:bg-indigo-500 border-indigo-600"><i data-lucide="wand-sparkles" class="w-3.5 h-3.5"></i>Generar presupuesto</button>
            <button type="button" onclick='goPlt.edit(<?= json_encode($sel, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i>Editar</button>
            <button type="button" onclick="goPlt.favorita(<?= $selId ?>,'<?= s($sel['nombre']) ?>',<?= (int)($sel['favorita'] ?? 0) === 1 ? 1 : 0 ?>)" <?= ui_selected_attribute((int)($sel['favorita'] ?? 0) === 1, 'pressed') ?> class="<?= s(ui_button_classes((int)($sel['favorita'] ?? 0) === 1 ? 'primary' : 'secondary', 'sm')) ?>"><i data-lucide="star" class="w-3.5 h-3.5" <?= (int)($sel['favorita'] ?? 0) === 1 ? 'fill="currentColor"' : '' ?>></i><?= (int)($sel['favorita'] ?? 0) === 1 ? 'Quitar favorita' : 'Marcar favorita' ?></button>
            <button type="button" onclick="goPlt.dup(<?= $selId ?>,'<?= s($sel['nombre']) ?>')" title="Crear una variante: copia la plantilla con todas sus partidas" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>
            <button type="button" onclick="goPlt.del(<?= $selId ?>,'<?= s($sel['nombre']) ?>')" class="<?= s(ui_button_classes('danger', 'sm')) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>
          </div>
        </div>
        <div id="gobp-guide-margenes" class="px-4 py-2.5 flex flex-wrap items-center gap-4 text-[12px] text-secondary border-b border-slate-100">
          <span>Márgenes por defecto del asistente:</span>
          <span class="font-semibold text-primary">GG <?= gob_pct($sel['gg_pct'], 1) ?></span>
          <span class="font-semibold text-primary">BI <?= gob_pct($sel['bi_pct'], 1) ?></span>
          <span class="font-semibold text-primary">Indirectos <?= gob_pct($sel['indirectos_pct'], 1) ?></span>
        </div>

        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr>
            <?= gob_th_plain('Orden') ?>
            <?= gob_th_plain('Código') ?>
            <?= gob_th_plain('Descripción') ?>
            <?= gob_th_plain('Ud.') ?>
            <?= gob_th_plain('Cant. ref.') ?>
            <?= gob_th_plain('Mano de obra') ?>
            <?= gob_th_plain('Material') ?>
            <?= gob_th_plain('Acciones', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$partidas) echo gob_empty(8, 'Esta plantilla no tiene partidas todavía. Añade la primera.', 'list-plus'); ?>
            <?php foreach ($capitulos as $capNombre => $caps): ?>
            <tr class="bg-indigo-50/60 border-b border-indigo-100">
              <td colspan="8" class="px-3 py-1.5 text-[11.5px] font-bold text-indigo-800 uppercase tracking-wide"><i data-lucide="folder" class="w-3 h-3 inline-block mr-1"></i><?= s($capNombre) ?> <span class="font-normal text-indigo-400 normal-case">(<?= count($caps) ?>)</span></td>
            </tr>
            <?php foreach ($caps as $pp): ?>
            <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
              <td class="px-3 py-2 text-slate-400 text-[11.5px]"><?= (int)$pp['orden'] ?></td>
              <td class="px-3 py-2 font-mono text-[11.5px] text-secondary"><?= $pp['codigo'] !== '' ? s($pp['codigo']) : '—' ?></td>
              <td class="px-3 py-2 max-w-sm"><?= s($pp['descripcion']) ?></td>
              <td class="px-3 py-2 text-secondary"><?= s(gobp_unidades()[$pp['unidad']]['label'] ?? $pp['unidad']) ?></td>
              <td class="px-3 py-2 whitespace-nowrap"><?= rtrim(rtrim(number_format((float)$pp['cantidad_ref'], 2, ',', '.'), '0'), ',') ?></td>
              <td class="px-3 py-2 text-secondary whitespace-nowrap text-[12px]">
                <?php $catLabel = ''; foreach ($categoriasMo as $c) { if ($c['nombre'] === $pp['categoria_mo']) { $catLabel = $c['label']; break; } } ?>
                <?= $pp['categoria_mo'] ? s($catLabel ?: $pp['categoria_mo']) . ' · ' . rtrim(rtrim(number_format((float)$pp['horas_mo'], 2, ',', '.'), '0'), ',') . ' h' : '—' ?>
              </td>
              <td class="px-3 py-2 text-secondary text-[12px] max-w-[160px] truncate" title="<?= s((string)$pp['mat_nombre']) ?>"><?= $pp['material_id'] ? s($pp['mat_codigo']) : '—' ?></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <button type="button" onclick='goPlt.editPartida(<?= json_encode($pp, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
                <button type="button" onclick="goPlt.delPartida(<?= (int)$pp['id'] ?>)" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
              </td>
            </tr>
            <?php endforeach; endforeach; ?>
          </tbody>
        </table></div>
        <div class="px-4 py-3 border-t border-slate-100">
          <button type="button" id="gobp-guide-anadir-partida" onclick="goPlt.newPartida()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-indigo-300 text-[12.5px] font-semibold text-indigo-600 hover:bg-indigo-50"><i data-lucide="list-plus" class="w-3.5 h-3.5"></i>Añadir partida</button>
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
<div data-module-root="gob_presupuestos" x-ignore x-data="goPltUI()" @go-plt-edit.window="openPlt($event.detail)" @go-plt-partida.window="openPartida($event.detail)">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('layout-template', 'Plantillas de presupuesto', 'Capítulos y partidas predefinidos por tipo de obra con márgenes por defecto',
        '<span id="gobp-guide-nueva-plantilla">' . '<button type="button" @click="openPlt(null)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva plantilla</button>' . '</span>'
        . gobp_guide_button('plantillas')) ?>

  <div id="gobp-guide-intro" class="flex items-start gap-2 bg-indigo-50 border border-indigo-100 rounded-lg px-3 py-2 mb-3">
    <i data-lucide="wand-sparkles" class="w-4 h-4 text-indigo-500 mt-0.5 shrink-0"></i>
    <p class="text-[11.5px] text-indigo-900 leading-snug"><strong>El asistente de presupuestos parte de estas plantillas.</strong> Al elegir una en el paso 1 del wizard, sus capítulos y partidas se precargan con el precio consolidado en vivo por el motor (material por cascada de fuentes, mano de obra por coste/hora real de la categoría) y sus márgenes por defecto.</p>
  </div>

  <?= $region ?>

  <!-- Modal plantilla (alta/edición) -->
  <div id="gobp-plt-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-plt-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-lg">
      <header class="core-pines-modal__header"><h3 id="gobp-plt-modal-title" class="text-[14px] font-bold text-slate-900" x-text="plt.id ? 'Editar plantilla' : 'Nueva plantilla'"></h3></header>
      <form class="core-pines-modal__form" hx-post="router.php?view=gobp_plantillas&action=gobp_plt_save<?= $selId ? '&id=' . $selId : '' ?>" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" :value="plt.id">
        <div class="core-pines-modal__body grid grid-cols-2 gap-3 p-5">
          <div class="col-span-2"><?= $fieldLabel('Nombre', 'gobp-plt-nombre', true) ?><input id="gobp-plt-nombre" name="nombre" x-model="plt.nombre" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div class="col-span-2"><?= $fieldLabel('Tipo de obra', 'gobp-plt-tipo-obra') ?>
            <select id="gobp-plt-tipo-obra" name="tipo_obra" x-model="plt.tipo_obra" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= $fieldLabel('GG % por defecto', 'gobp-plt-gg', true) ?><input id="gobp-plt-gg" name="gg_pct" x-model="plt.gg_pct" required inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('BI % por defecto', 'gobp-plt-bi', true) ?><input id="gobp-plt-bi" name="bi_pct" x-model="plt.bi_pct" required inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Indirectos % por defecto', 'gobp-plt-indirectos', true) ?><input id="gobp-plt-indirectos" name="indirectos_pct" x-model="plt.indirectos_pct" required inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
        </div>
      </form>
    </section></div>
  </div>

  <!-- Modal: cliente para "Generar presupuesto desde esta plantilla" -->
  <div id="gobp-gen-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-gen-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-md">
      <header class="core-pines-modal__header"><h3 id="gobp-gen-modal-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="wand-sparkles" class="w-4 h-4 text-indigo-500"></i>Generar presupuesto</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3">Desde la plantilla <strong x-text="gen.nombre"></strong>. Elige el cliente para crear el presupuesto en borrador con los capítulos, partidas y márgenes de la plantilla.</p>
      <?= $fieldLabel('Cliente', 'gobp-gen-cliente', true) ?>
      <select id="gobp-gen-cliente" x-model="gen.client_id" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
        <option value="0">— selecciona un cliente —</option>
        <?php foreach ($clientesGen as $cid => $cname): ?><option value="<?= (int)$cid ?>"><?= s($cname) ?></option><?php endforeach; ?>
      </select>
      </div><div class="core-pines-modal__footer flex justify-end gap-2">
        <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
        <button type="button" onclick="goPlt.confirmarGenerar()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Generar presupuesto</button>
      </div>
    </section></div>
  </div>

  <!-- Modal partida (alta/edición) -->
  <div id="gobp-par-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-par-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="gobp-par-modal-title" class="text-[14px] font-bold text-slate-900" x-text="par.id ? 'Editar partida de la plantilla' : 'Nueva partida de la plantilla'"></h3></header>
      <form class="core-pines-modal__form" hx-post="router.php?view=gobp_plantillas&action=gobp_plt_partida_save&id=<?= $selId ?>" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" :value="par.id">
        <input type="hidden" name="plantilla_id" value="<?= $selId ?>">
        <div class="core-pines-modal__body grid grid-cols-3 gap-3 p-5">
          <div><?= $fieldLabel('Capítulo', 'gobp-par-capitulo', true) ?><input id="gobp-par-capitulo" name="capitulo" x-model="par.capitulo" required list="go-plt-caps" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <datalist id="go-plt-caps"><?php foreach (array_keys($capitulos) as $c): ?><option value="<?= s($c) ?>"></option><?php endforeach; ?></datalist></div>
          <div><?= $fieldLabel('Código', 'gobp-par-codigo') ?><input id="gobp-par-codigo" name="codigo" x-model="par.codigo" placeholder="CAT-001 (opcional)" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Orden', 'gobp-par-orden') ?><input id="gobp-par-orden" name="orden" x-model="par.orden" inputmode="numeric" placeholder="auto" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div class="col-span-3"><?= $fieldLabel('Descripción', 'gobp-par-descripcion', true) ?><input id="gobp-par-descripcion" name="descripcion" x-model="par.descripcion" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Unidad', 'gobp-par-unidad') ?>
            <select id="gobp-par-unidad" name="unidad" x-model="par.unidad" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gobp_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select></div>
          <div><?= $fieldLabel('Cantidad de referencia', 'gobp-par-cantidad', true) ?><input id="gobp-par-cantidad" name="cantidad_ref" x-model="par.cantidad_ref" required inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Horas de mano de obra / ud.', 'gobp-par-horas') ?><input id="gobp-par-horas" name="horas_mo" x-model="par.horas_mo" inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Categoría de mano de obra', 'gobp-par-categoria') ?>
            <select id="gobp-par-categoria" name="categoria_mo" x-model="par.categoria_mo" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="">— sin mano de obra —</option>
              <?php foreach ($categoriasMo as $c): ?><option value="<?= s($c['nombre']) ?>"><?= s($c['label']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="col-span-2"><?= $fieldLabel('Material (opcional, el motor consolida su precio)', 'gobp-par-material') ?>
            <select id="gobp-par-material" name="material_id" x-model="par.material_id" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="0">— sin material —</option>
              <?php foreach ($materiales as $m): ?><option value="<?= (int)$m['id'] ?>"><?= s($m['codigo'] . ' · ' . $m['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        </div>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar partida</button>
        </div>
      </form>
    </section></div>
  </div>
</div>
<script data-fragment-script="gobp-guide-steps-plantillas">
window.gobpGuideSteps = window.gobpGuideSteps || {};
window.gobpGuideSteps.plantillas = [
  { sel: null, title: 'Plantillas de presupuesto', text: 'Capítulos y partidas predefinidos por tipo de obra, con márgenes (GG/BI/indirectos) por defecto. El asistente de presupuestos parte de estas plantillas en su paso 1.' },
  { sel: '#gobp-guide-intro', title: 'Cómo se usan', text: 'Al elegir una plantilla en el paso 1 del asistente, sus capítulos y partidas se precargan con el precio consolidado en vivo por el motor (material por la cascada de fuentes, mano de obra por el coste/hora real de la categoría) y sus márgenes por defecto.' },
  { sel: '#gobp-guide-lista', title: 'Lista de plantillas', text: 'La estrella marca una plantilla como favorita: sube al principio de esta lista y también del selector del asistente, para tenerla siempre a mano.' },
  { sel: '#gobp-guide-acciones-plantilla', title: 'Acciones de la plantilla', text: '«Generar presupuesto» crea directamente un presupuesto en borrador para un cliente con las partidas de esta plantilla. «Duplicar» crea una variante con todas sus partidas para adaptarla sin tocar la original.' },
  { sel: '#gobp-guide-margenes', title: 'Márgenes por defecto', text: 'Gastos generales (GG), beneficio industrial (BI) e indirectos que se aplican automáticamente cuando el asistente parte de esta plantilla; se pueden ajustar igualmente en el paso 4 del wizard.' },
  { sel: '#gobp-guide-anadir-partida', title: 'Añadir partida', text: 'Da de alta una partida de la plantilla: capítulo, código, unidad, cantidad de referencia, mano de obra (categoría y horas) y, opcionalmente, un material del catálogo de Compras para que el motor consolide su precio.' },
  { sel: '#gobp-guide-nueva-plantilla', title: 'Nueva plantilla', text: 'Crea una plantilla vacía indicando el tipo de obra y sus márgenes por defecto; luego añádele capítulos y partidas.' }
];
</script>
<?= gobp_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-plt">
(function () {
  if (window.__goPltInit) return; window.__goPltInit = true;
  function openModal(id, initialFocus) {
    var modal = document.getElementById(id);
    if (modal && window.CorePines) window.CorePines.openModal(modal, { initialFocus: initialFocus });
  }
  window.goPltUI = function () {
    return {
      plt: { id: '', nombre: '', tipo_obra: 'reforma_integral', gg_pct: '13', bi_pct: '6', indirectos_pct: '3' },
      par: { id: '', capitulo: '', codigo: '', descripcion: '', unidad: 'ud', cantidad_ref: '1', categoria_mo: '', horas_mo: '0', material_id: '0', orden: '' },
      gen: { id: '', nombre: '', client_id: '0' },
      openPlt: function (p) {
        this.plt = p ? { id: p.id, nombre: p.nombre, tipo_obra: p.tipo_obra, gg_pct: p.gg_pct, bi_pct: p.bi_pct, indirectos_pct: p.indirectos_pct }
                     : { id: '', nombre: '', tipo_obra: 'reforma_integral', gg_pct: '13', bi_pct: '6', indirectos_pct: '3' };
        openModal('gobp-plt-modal', '[name="nombre"]');
      },
      openPartida: function (r) {
        this.par = r ? { id: r.id, capitulo: r.capitulo, codigo: r.codigo || '', descripcion: r.descripcion, unidad: r.unidad, cantidad_ref: r.cantidad_ref, categoria_mo: r.categoria_mo || '', horas_mo: r.horas_mo, material_id: String(r.material_id || 0), orden: r.orden }
                     : { id: '', capitulo: '', codigo: '', descripcion: '', unidad: 'ud', cantidad_ref: '1', categoria_mo: '', horas_mo: '0', material_id: '0', orden: '' };
        openModal('gobp-par-modal', '[name="capitulo"]');
      }
    };
  };
  // OJO: mounts/sidebar_link.php también lleva data-module-root="gob_presupuestos"
  // y se pinta ANTES que #main-content, así que el selector DEBE filtrar por
  // [x-data] para quedarse con la raíz Alpine de la vista y no con el <a> del
  // sidebar (ese era el motivo de que "Generar presupuesto" no hiciera nada).
  function alpineData() { var el = document.querySelector('[data-module-root="gob_presupuestos"][x-data]'); return (el && window.Alpine) ? Alpine.$data(el) : null; }
  window.goPlt = {
    edit: function (p) { window.dispatchEvent(new CustomEvent('go-plt-edit', { detail: p })); },
    generar: function (id, nombre) {
      var d = alpineData();
      if (!d) { gobToast('No se pudo abrir el selector de cliente.', 'error'); return; }
      d.gen = { id: id, nombre: nombre, client_id: '0' };
      openModal('gobp-gen-modal', '#gobp-gen-cliente');
    },
    confirmarGenerar: function () {
      var d = alpineData();
      if (!d) { gobToast('No se pudo leer el cliente seleccionado.', 'error'); return; }
      if (!d.gen.client_id || d.gen.client_id === '0') { gobToast('Selecciona un cliente.', 'error'); return; }
      if (window.htmx) htmx.ajax('POST', 'router.php?view=gobp_plantillas&action=gobp_plt_generar', { values: { plantilla_id: d.gen.id, client_id: d.gen.client_id }, target: '#main-content', swap: 'innerHTML' });
    },
    /** Alterna la plantilla como favorita y refresca SOLO la región (las
     *  favoritas se reordenan arriba). Sin confirmación: es reversible. */
    favorita: function (id, nombre, fav) {
      gobPost('router.php?view=gobp_plantillas&action=gobp_plt_favorita', { id: id, valor: fav ? 0 : 1 }, function (j) {
        if (j && j.ok !== false && window.gobReload) gobReload('#go-plt-region');
      });
    },
    newPartida: function () { window.dispatchEvent(new CustomEvent('go-plt-partida', { detail: null })); },
    editPartida: function (r) { window.dispatchEvent(new CustomEvent('go-plt-partida', { detail: r })); },
    dup: function (id, nombre) {
      gobConfirm('Se creará una copia de <strong>' + nombre + '</strong> con todas sus partidas.', function () {
        if (window.htmx) htmx.ajax('POST', 'router.php?view=gobp_plantillas&action=gobp_plt_duplicar', { values: { id: id }, target: '#main-content', swap: 'innerHTML' });
      }, { title: 'Duplicar plantilla', okLabel: 'Duplicar', danger: false });
    },
    del: function (id, nombre) {
      gobConfirm('Eliminar la plantilla <strong>' + nombre + '</strong> y todas sus partidas. Los presupuestos ya generados no se ven afectados.', function () {
        if (window.htmx) htmx.ajax('POST', 'router.php?view=gobp_plantillas&action=gobp_plt_delete', { values: { id: id }, target: '#main-content', swap: 'innerHTML' });
      }, { title: 'Eliminar plantilla', okLabel: 'Eliminar' });
    },
    delPartida: function (id) {
      gobConfirm('Eliminar esta partida de la plantilla.', function () {
        gobPost('router.php?view=gobp_plantillas&action=gobp_plt_partida_delete', { id: id }, function (j) { if (j && j.ok !== false && window.gobReload) gobReload('#go-plt-region'); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('goPltUI');
</script>
