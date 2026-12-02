<?php
/**
 * NEX Obras · gob_mercado_precios · Modal de alta/edición de un precio de
 * mercado, COMPARTIDO por la vista de detalle del estudio y la lista global de
 * precios (mismo formulario, misma acción, distinto contexto).
 *
 * Se usa desde la lib con gobm_precio_modal_html(); el estado lo lleva Alpine en
 * la vista contenedora (precioOpen / precio).
 */

if (!function_exists('gobm_precio_modal_html')) {
    /**
     * @param array|null $estudio Estudio de contexto (rellena ubicación y unidad
     *                            por defecto al dar de alta desde su detalle).
     * @param string     $vista   Vista que aloja el modal (determina la acción).
     */
    function gobm_precio_modal_html(?array $estudio = null, string $vista = 'gobm_estudio_detalle'): string
    {
        $accion = $vista === 'gobm_precios' ? 'gobm_precio_save_lista' : 'gobm_precio_save';
        $estId  = (int)($estudio['id'] ?? 0);
        $muniDef = (string)($estudio['municipio'] ?? '');
        $provDef = (string)($estudio['provincia'] ?? gobm_ajustes()['provincia_def']);
        $uniDef  = (string)($estudio['unidad'] ?? 'ud');
        $tipoDef = (string)($estudio['tipo_obra'] ?? 'reforma_integral');

        ob_start(); ?>
<div x-show="precioOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="precioOpen=false">
  <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5 max-h-[92vh] overflow-y-auto">
    <h3 class="text-[14px] font-bold text-slate-900 mb-1" x-text="precio.id ? 'Editar precio de mercado' : 'Nuevo precio de mercado'"></h3>
    <p class="text-[11.5px] text-slate-500 mb-3 leading-snug">
      Si solo conoces un importe, ponlo en <strong>Precio medio</strong> y deja mínimo y máximo vacíos.
      Un precio editado a mano pasa a constar como «introducido a mano».
    </p>
    <form hx-post="router.php?view=<?= s($vista) ?>&amp;action=<?= s($accion) ?>" hx-target="#main-content" hx-swap="innerHTML">
      <input type="hidden" name="id" :value="precio.id || ''">
      <input type="hidden" name="estudio_id" :value="precio.estudio_id || '<?= $estId ?: '' ?>'">
      <div class="grid grid-cols-2 gap-3">
        <div class="col-span-2"><?= gob_label('Concepto', true) ?>
          <input name="concepto" x-model="precio.concepto" required placeholder="Excavación en tierras con medios mecánicos"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div class="col-span-2"><?= gob_label('Descripción') ?>
          <textarea name="descripcion" x-model="precio.descripcion" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        <div><?= gob_label('Precio mínimo €') ?>
          <input name="precio_min" x-model="precio.precio_min" inputmode="decimal" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div><?= gob_label('Precio medio €', true) ?>
          <input name="precio_medio" x-model="precio.precio_medio" inputmode="decimal" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div><?= gob_label('Precio máximo €') ?>
          <input name="precio_max" x-model="precio.precio_max" inputmode="decimal" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div><?= gob_label('Unidad') ?>
          <select name="unidad" x-model="precio.unidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gobm_unidades() as $k => $v): ?>
              <option value="<?= s($k) ?>" <?= $k === $uniDef ? 'selected' : '' ?>><?= s($v['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><?= gob_label('Municipio') ?>
          <input name="municipio" x-model="precio.municipio" value="<?= s($muniDef) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div><?= gob_label('Provincia') ?>
          <input name="provincia" x-model="precio.provincia" value="<?= s($provDef) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div><?= gob_label('Tipo de obra') ?>
          <select name="tipo_obra" x-model="precio.tipo_obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gob_tipos_obra() as $k => $v): ?>
              <option value="<?= s($k) ?>" <?= $k === $tipoDef ? 'selected' : '' ?>><?= s($v['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><?= gob_label('Vigente desde') ?>
          <input name="fecha_vigencia" x-model="precio.fecha_vigencia" placeholder="<?= s(date('d/m/Y')) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div><?= gob_label('Fiabilidad') ?>
          <select name="fiabilidad" x-model="precio.fiabilidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gobm_fiabilidades() as $k => $v): ?>
              <option value="<?= s($k) ?>" <?= $k === 'media' ? 'selected' : '' ?>><?= s($v['label']) ?> — <?= s($v['ayuda']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><?= gob_label('Nombre de la fuente') ?>
          <input name="fuente_nombre" x-model="precio.fuente_nombre" placeholder="Tarifa Áridos del Sur, mayo 2026" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div class="col-span-2"><?= gob_label('URL de la fuente') ?>
          <input name="fuente_url" x-model="precio.fuente_url" placeholder="https://…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div class="col-span-2 flex flex-wrap items-center gap-4 pt-1">
          <label class="flex items-center gap-1.5 text-[12.5px] text-slate-600">
            <input type="checkbox" name="incluye_iva" value="1" :checked="precio.incluye_iva == 1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">IVA incluido
          </label>
          <label class="flex items-center gap-1.5 text-[12.5px] text-slate-600">
            <input type="checkbox" name="incluye_mo" value="1" :checked="precio.id ? precio.incluye_mo == 1 : true" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">Incluye mano de obra
          </label>
          <label class="flex items-center gap-1.5 text-[12.5px] text-slate-600">
            <input type="checkbox" name="verificado" value="1" :checked="precio.verificado == 1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">Verificado por mí
          </label>
        </div>
        <div class="col-span-2"><?= gob_label('Notas') ?>
          <textarea name="notas" x-model="precio.notas" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
      </div>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" @click="precioOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar precio</button>
      </div>
    </form>
  </div>
</div>
<?php
        return (string)ob_get_clean();
    }
}
