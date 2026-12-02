<?php
/**
 * Grupo Huerta · Presupuesto — ASISTENTE (hue_presupuesto_form).
 * Wizard de 5 pasos (Alpine, navegación client-side; un único pre_save al final o
 * guardado como borrador):
 *   1 · Datos generales (cliente, tipo de obra, origen, validez, plantilla opcional)
 *   2 · Memoria de calidades opcional (POST a pre_memoria: extrae capítulos/partidas)
 *   3 · Capítulos y partidas (cada partida con su precio y fuente visibles)
 *   4 · Márgenes GG/BI/indirectos/margen → PEM/PEC recalculan EN VIVO (replica
 *       hue_calc_totales en JS: cada concepto = PEM × %/100 y PEC = suma)
 *   5 · Revisión y generar
 * La estructura de capítulos/partidas viaja a pre_save en un campo JSON (estructura).
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/engine.php';
hue_require('crear');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$pre   = $id > 0 ? hue_fetch('hue_presupuestos', $id) : null;

// ── Estado inicial del wizard (edición precargada o valores por defecto) ─────
$initial = [
    'id'             => $pre ? (int)$pre['id'] : 0,
    'client_id'      => $pre ? (int)$pre['client_id'] : 0,
    'tipo_obra'      => $pre ? (string)$pre['tipo_obra'] : 'reforma_integral',
    'origen'         => $pre ? (string)$pre['origen'] : 'manual',
    'valido_hasta'   => $pre ? (string)($pre['valido_hasta'] ?? '') : date('Y-m-d', strtotime('+30 days')),
    'plantilla_id'   => $pre ? (int)($pre['plantilla_id'] ?? 0) : 0,
    'notas'          => $pre ? (string)($pre['notas'] ?? '') : '',
    'gg_pct'         => $pre ? (float)$pre['gg_pct'] : 13.0,
    'bi_pct'         => $pre ? (float)$pre['bi_pct'] : 6.0,
    'indirectos_pct' => $pre ? (float)$pre['indirectos_pct'] : 3.0,
    'margen_pct'     => $pre ? (float)$pre['margen_pct'] : 0.0,
    'capitulos'      => [],
];

if ($pre) {
    $stCap = $pdo->prepare('SELECT * FROM hue_presupuesto_capitulos WHERE presupuesto_id = ? ORDER BY orden, id');
    $stCap->execute([$id]);
    foreach ($stCap->fetchAll(PDO::FETCH_ASSOC) as $cap) {
        $stPar = $pdo->prepare('SELECT * FROM hue_presupuesto_partidas WHERE capitulo_id = ? ORDER BY orden, id');
        $stPar->execute([(int)$cap['id']]);
        $parts = [];
        foreach ($stPar->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $parts[] = [
                'codigo' => (string)$p['codigo'], 'descripcion' => (string)$p['descripcion'],
                'unidad' => (string)$p['unidad'], 'cantidad' => (float)$p['cantidad'],
                'precio_material' => (float)$p['precio_material'], 'precio_mano_obra' => (float)$p['precio_mano_obra'],
                'precio_indirecto' => (float)$p['precio_indirecto'], 'horas_mo' => (float)$p['horas_mo'],
                'categoria_mo' => (string)($p['categoria_mo'] ?? ''), 'fuente_precio' => (string)$p['fuente_precio'],
            ];
        }
        $initial['capitulos'][] = ['codigo' => (string)$cap['codigo'], 'nombre' => (string)$cap['nombre'], 'partidas' => $parts];
    }
}

$clientes  = hue_clients_options();
$plantillas = $pdo->query('SELECT id, nombre, tipo_obra FROM hue_plantillas ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
$unidadesJson = json_encode(array_keys(hue_unidades()));
$titulo = $pre ? ('Editar ' . $pre['numero']) : 'Nuevo presupuesto';
?>
<div data-module-root="huerta_erp" x-data="huePreForm(<?= s(json_encode($initial, JSON_UNESCAPED_UNICODE)) ?>)">
  <?= hue_flash_toast($flash) ?>
  <?= hue_page_header('calculator', s($titulo), 'Asistente de presupuesto en 5 pasos con precios consolidados en vivo', '', 'router.php?view=hue_presupuestos', 'Presupuestos') ?>

  <!-- Barra de pasos -->
  <div class="flex items-center gap-1 mb-5 overflow-x-auto">
    <template x-for="(s, i) in steps" :key="i">
      <div class="flex items-center shrink-0">
        <button type="button" @click="hueStep(i+1)" :aria-pressed="step === i+1"
                class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>">
          <span :data-ds-accent="step > i+1 ? 'success' : (step === i+1 ? 'primary' : 'neutral')" data-ds-accent-role="text" class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold bg-neutral/10" x-text="step > i+1 ? '✓' : (i+1)"></span>
          <span x-text="s"></span>
        </button>
        <i x-show="i < steps.length-1" data-lucide="chevron-right" class="w-4 h-4 text-tertiary mx-0.5"></i>
      </div>
    </template>
  </div>

  <form hx-post="router.php?view=hue_presupuesto_form&action=pre_save" hx-target="#main-content" hx-swap="innerHTML" @submit="syncHidden()">
    <input type="hidden" name="id" :value="d.id">
    <input type="hidden" name="client_id" :value="d.client_id">
    <input type="hidden" name="tipo_obra" :value="d.tipo_obra">
    <input type="hidden" name="origen" :value="d.origen">
    <input type="hidden" name="valido_hasta" :value="d.valido_hasta">
    <input type="hidden" name="plantilla_id" :value="d.plantilla_id">
    <input type="hidden" name="notas" :value="d.notas">
    <input type="hidden" name="gg_pct" :value="d.gg_pct">
    <input type="hidden" name="bi_pct" :value="d.bi_pct">
    <input type="hidden" name="indirectos_pct" :value="d.indirectos_pct">
    <input type="hidden" name="margen_pct" :value="d.margen_pct">
    <input type="hidden" name="estado" :value="finalEstado">
    <input type="hidden" name="estructura" :value="JSON.stringify(d.capitulos)">

    <!-- ══ Paso 1 · Datos generales ══════════════════════════════════════ -->
    <div x-show="step === 1" class="bg-surface rounded-xl border border-secondary/10 p-5">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <?= hue_label('Cliente', true) ?>
          <select x-model.number="d.client_id" class="<?= hue_input_cls([], 'x', 'select') ?>">
            <option value="0">— Selecciona cliente —</option>
            <?php foreach ($clientes as $cid => $name): ?><option value="<?= (int)$cid ?>"><?= s($name) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= hue_label('Tipo de obra', true) ?>
          <select x-model="d.tipo_obra" class="<?= hue_input_cls([], 'x', 'select') ?>">
            <?php foreach (hue_tipos_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= hue_label('Origen') ?>
          <select x-model="d.origen" class="<?= hue_input_cls([], 'x', 'select') ?>">
            <?php foreach (hue_origenes_presupuesto() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= hue_label('Válido hasta') ?>
          <input type="date" x-model="d.valido_hasta" class="<?= hue_input_cls([], 'x') ?>">
        </div>
        <div class="md:col-span-2">
          <?= hue_label('Plantilla de partida (opcional)') ?>
          <div class="flex gap-2">
            <select x-model.number="d.plantilla_id" class="<?= hue_input_cls([], 'x', 'select') ?>">
              <option value="0">— Sin plantilla —</option>
              <?php foreach ($plantillas as $pl): ?><option value="<?= (int)$pl['id'] ?>"><?= s($pl['nombre']) ?> · <?= s(hue_type_label($pl['tipo_obra'])) ?></option><?php endforeach; ?>
            </select>
            <button type="button" @click="cargarPlantilla()" :disabled="!d.plantilla_id" class="shrink-0 <?= s(ui_button_classes('secondary', 'sm')) ?> disabled:opacity-40"><i data-lucide="download" class="w-3.5 h-3.5"></i>Cargar</button>
          </div>
          <p class="text-[11px] text-tertiary mt-1">Al cargar la plantilla se crean sus capítulos y partidas con precios consolidados en vivo.</p>
        </div>
        <div class="md:col-span-2">
          <?= hue_label('Notas internas') ?>
          <textarea x-model="d.notas" rows="2" class="<?= hue_input_cls([], 'x', 'textarea') ?>"></textarea>
        </div>
      </div>
    </div>

    <!-- ══ Paso 2 · Memoria de calidades ═════════════════════════════════ -->
    <div x-show="step === 2" class="bg-surface rounded-xl border border-secondary/10 p-5">
      <div data-ds-tone="special" class="flex items-start gap-2 rounded-lg bg-surface border border-secondary/10 p-3 mb-4">
        <i data-lucide="file-text" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4 shrink-0 mt-0.5"></i>
        <p data-ds-accent="special" data-ds-accent-role="text" class="text-[12px] leading-snug">Pega el texto de la memoria de calidades. El asistente busca palabras clave por capítulo (demolición, fontanería, electricidad, pintura…) y propone partidas. Si no reconoce nada, lo dice — no inventa. Este paso es opcional.</p>
      </div>
      <?= hue_label('Texto de la memoria') ?>
      <textarea x-model="memoria" rows="7" placeholder="Ej.: Se demolerá la tabiquería existente. Renovación completa de fontanería y electricidad. Alicatado de baños con porcelánico. Pintura plástica en todas las estancias…" class="<?= hue_input_cls([], 'x', 'textarea') ?>"></textarea>
      <div class="flex items-center gap-2 mt-3">
        <button type="button" @click="extraerMemoria()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="sparkles" class="w-3.5 h-3.5"></i>Extraer capítulos y partidas</button>
        <span class="text-[11.5px] text-secondary" x-text="memoriaMsg"></span>
      </div>
    </div>

    <!-- ══ Paso 3 · Capítulos y partidas ═════════════════════════════════ -->
    <div x-show="step === 3" class="space-y-3">
      <div class="flex justify-between items-center">
        <p class="text-[12.5px] text-secondary">Edita capítulos y partidas. El unitario e importe se calculan en vivo.</p>
        <button type="button" @click="addCapitulo()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="folder-plus" class="w-3.5 h-3.5"></i>Añadir capítulo</button>
      </div>
      <template x-if="d.capitulos.length === 0"><div class="bg-surface rounded-xl border border-dashed border-secondary/20 p-8 text-center text-secondary text-sm">No hay capítulos. Añade uno o carga una plantilla / memoria.</div></template>
      <template x-for="(cap, ci) in d.capitulos" :key="ci">
        <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
          <div class="flex items-center gap-2 px-3 py-2 bg-neutral/50 border-b border-secondary/10">
            <input x-model="cap.codigo" placeholder="Cód." class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-16">
            <input x-model="cap.nombre" placeholder="Nombre del capítulo" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> flex-1 font-semibold">
            <span class="text-[12px] font-semibold text-secondary whitespace-nowrap">Subtotal <span x-text="fmt(subtotalCap(cap))"></span></span>
            <button type="button" @click="addPartida(ci)" title="Añadir partida" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="plus" class="w-4 h-4"></i></button>
            <button type="button" @click="delCapitulo(ci)" title="Eliminar capítulo" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </div>
          <div class="overflow-x-auto"><table class="w-full text-[12px]">
            <thead class="text-secondary"><tr class="border-b border-secondary/10">
              <th class="px-2 py-1 text-left font-semibold uppercase text-[9.5px]">Descripción</th>
              <th class="px-2 py-1 text-right font-semibold uppercase text-[9.5px]">Cant.</th>
              <th class="px-2 py-1 text-left font-semibold uppercase text-[9.5px]">Ud.</th>
              <th class="px-2 py-1 text-right font-semibold uppercase text-[9.5px]">Material</th>
              <th class="px-2 py-1 text-right font-semibold uppercase text-[9.5px]">M. obra</th>
              <th class="px-2 py-1 text-right font-semibold uppercase text-[9.5px]">Importe</th>
              <th class="px-2 py-1 text-left font-semibold uppercase text-[9.5px]">Fuente</th>
              <th class="px-2 py-1"></th>
            </tr></thead>
            <tbody>
              <template x-for="(p, pi) in cap.partidas" :key="pi">
                <tr class="border-b border-secondary/5">
                  <td class="px-2 py-1"><input x-model="p.descripcion" placeholder="Descripción" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></td>
                  <td class="px-2 py-1"><input type="number" step="any" x-model.number="p.cantidad" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-16 text-right"></td>
                  <td class="px-2 py-1">
                    <select x-model="p.unidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                      <?php foreach (hue_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($k) ?></option><?php endforeach; ?>
                    </select>
                  </td>
                  <td class="px-2 py-1"><input type="number" step="any" x-model.number="p.precio_material" @input="p.fuente_precio='manual'" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-20 text-right"></td>
                  <td class="px-2 py-1"><input type="number" step="any" x-model.number="p.precio_mano_obra" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-20 text-right"></td>
                  <td class="px-2 py-1 text-right font-semibold whitespace-nowrap" x-text="fmt(importePartida(p))"></td>
                  <td class="px-2 py-1">
                    <span data-ds-component="badge" data-ds-accent-role="badge"
                          :data-ds-accent="fuenteTone(p.fuente_precio)" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>" x-text="fuenteLabel(p.fuente_precio)"></span>
                  </td>
                  <td class="px-2 py-1 text-right"><button type="button" @click="delPartida(ci, pi)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i></button></td>
                </tr>
              </template>
              <template x-if="cap.partidas.length === 0"><tr><td colspan="8" class="px-2 py-2 text-center text-tertiary text-[11.5px]">Sin partidas.</td></tr></template>
            </tbody>
          </table></div>
        </div>
      </template>
    </div>

    <!-- ══ Paso 4 · Márgenes ═════════════════════════════════════════════ -->
    <div x-show="step === 4" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-secondary/10 p-5">
        <p class="text-[12.5px] font-semibold text-primary mb-3">Coeficientes sobre el PEM</p>
        <div class="grid grid-cols-2 gap-4">
          <div><?= hue_label('Gastos generales %') ?><input type="number" step="any" x-model.number="d.gg_pct" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Beneficio industrial %') ?><input type="number" step="any" x-model.number="d.bi_pct" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Costes indirectos %') ?><input type="number" step="any" x-model.number="d.indirectos_pct" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Margen adicional %') ?><input type="number" step="any" x-model.number="d.margen_pct" class="<?= hue_input_cls([], 'x') ?>"></div>
        </div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-5">
        <p class="text-[12.5px] font-semibold text-primary mb-3">Totales en vivo</p>
        <div class="space-y-1.5 text-[13px]">
          <div class="flex justify-between"><span class="text-secondary">PEM (ejecución material)</span><span class="font-semibold" x-text="fmt(totales().pem)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Gastos generales</span><span x-text="fmt(totales().gg)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Beneficio industrial</span><span x-text="fmt(totales().bi)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Indirectos</span><span x-text="fmt(totales().ind)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Margen</span><span x-text="fmt(totales().margen)"></span></div>
          <div class="flex justify-between border-t border-secondary/10 pt-2 mt-1"><span data-ds-accent="primary" data-ds-accent-role="text" class="font-bold">PEC (por contrata)</span><span data-ds-accent="primary" data-ds-accent-role="value" class="text-lg font-extrabold" x-text="fmt(totales().pec)"></span></div>
        </div>
      </div>
    </div>

    <!-- ══ Paso 5 · Revisión ═════════════════════════════════════════════ -->
    <div x-show="step === 5" class="bg-surface rounded-xl border border-secondary/10 p-5">
      <p class="text-[13px] font-bold text-primary mb-3">Revisión final</p>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-[12.5px] mb-4">
        <div class="rounded-lg bg-neutral/50 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Cliente</p><p class="font-semibold" x-text="clienteNombre()"></p></div>
        <div class="rounded-lg bg-neutral/50 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Tipo de obra</p><p class="font-semibold" x-text="tipoLabel()"></p></div>
        <div class="rounded-lg bg-neutral/50 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Capítulos / partidas</p><p class="font-semibold" x-text="d.capitulos.length + ' / ' + totalPartidas()"></p></div>
        <div data-ds-tone="info" class="rounded-lg bg-surface border border-secondary/10 p-2.5"><p data-ds-accent="info" data-ds-accent-role="text" class="text-[10.5px]">PEC</p><p data-ds-accent="info" data-ds-accent-role="value" class="font-extrabold" x-text="fmt(totales().pec)"></p></div>
      </div>
      <p class="text-[12px] text-secondary" x-show="!d.client_id" x-cloak><span data-ds-accent="danger" data-ds-accent-role="text" class="font-semibold">Falta seleccionar el cliente</span> (paso 1) antes de generar.</p>
    </div>

    <!-- Navegación -->
    <div class="flex items-center justify-between mt-5">
      <button type="button" @click="prev()" x-show="step > 1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Anterior</button>
      <div x-show="step === 1"></div>
      <div class="flex items-center gap-2 ml-auto">
        <button type="submit" @click="finalEstado='borrador'" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar borrador</button>
        <button type="button" @click="next()" x-show="step < 5" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Siguiente<i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></button>
        <button type="submit" @click="finalEstado='borrador'" x-show="step === 5" :disabled="!d.client_id" class="<?= s(ui_button_classes('primary', 'sm')) ?> disabled:opacity-40"><i data-lucide="check-circle" class="w-3.5 h-3.5"></i>Generar presupuesto</button>
      </div>
    </div>
  </form>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-presupuesto-form">
(function () {
  if (window.__goPreFormInit) return; window.__goPreFormInit = true;
  var FUENTES = <?= json_encode(array_map(fn($v) => $v['label'], hue_fuentes_precio()), JSON_UNESCAPED_UNICODE) ?>;
  var CLIENTES = <?= json_encode(array_map('strval', $clientes), JSON_UNESCAPED_UNICODE) ?>;
  var TIPOS = <?= json_encode(array_map(fn($v) => $v['label'], hue_tipos_obra()), JSON_UNESCAPED_UNICODE) ?>;

  window.huePreForm = function (initial) {
    return {
      d: initial,
      step: 1,
      steps: ['Datos', 'Memoria', 'Partidas', 'Márgenes', 'Revisión'],
      memoria: '', memoriaMsg: '',
      finalEstado: 'borrador',
      hueStep: function (n) { this.step = n; this.$nextTick(function () { if (window.lucide) lucide.createIcons(); }); },
      next: function () { if (this.step < 5) this.hueStep(this.step + 1); },
      prev: function () { if (this.step > 1) this.hueStep(this.step - 1); },
      num: function (v) { v = parseFloat(v); return isNaN(v) ? 0 : v; },
      fmt: function (v) { return this.num(v).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; },
      fuenteLabel: function (f) { return FUENTES[f] || 'Manual'; },
      fuenteTone: function (f) {
        var m = { proveedor: 'info', rrhh: 'special', catalogo: 'info', historial: 'success', banco: 'warning', manual: 'neutral' };
        return m[f] || m.manual;
      },
      importePartida: function (p) { return this.num(p.cantidad) * (this.num(p.precio_material) + this.num(p.precio_mano_obra) + this.num(p.precio_indirecto)); },
      subtotalCap: function (cap) { var s = 0, self = this; (cap.partidas || []).forEach(function (p) { s += self.importePartida(p); }); return s; },
      totalPartidas: function () { var n = 0; this.d.capitulos.forEach(function (c) { n += (c.partidas || []).length; }); return n; },
      totales: function () {
        var pem = 0, self = this;
        this.d.capitulos.forEach(function (c) { pem += self.subtotalCap(c); });
        pem = Math.round(pem * 100) / 100;
        var gg = Math.round(pem * self.num(self.d.gg_pct)) / 100;
        var bi = Math.round(pem * self.num(self.d.bi_pct)) / 100;
        var ind = Math.round(pem * self.num(self.d.indirectos_pct)) / 100;
        var margen = Math.round(pem * self.num(self.d.margen_pct)) / 100;
        return { pem: pem, gg: gg, bi: bi, ind: ind, margen: margen, pec: Math.round((pem + gg + bi + ind + margen) * 100) / 100 };
      },
      clienteNombre: function () { return CLIENTES[this.d.client_id] || '— sin cliente —'; },
      tipoLabel: function () { return TIPOS[this.d.tipo_obra] || this.d.tipo_obra; },
      addCapitulo: function () { this.d.capitulos.push({ codigo: '', nombre: 'Nuevo capítulo', partidas: [] }); this.$nextTick(function () { if (window.lucide) lucide.createIcons(); }); },
      delCapitulo: function (ci) { this.d.capitulos.splice(ci, 1); },
      addPartida: function (ci) { this.d.capitulos[ci].partidas.push({ codigo: '', descripcion: '', unidad: 'ud', cantidad: 1, precio_material: 0, precio_mano_obra: 0, precio_indirecto: 0, horas_mo: 0, categoria_mo: '', fuente_precio: 'manual' }); this.$nextTick(function () { if (window.lucide) lucide.createIcons(); }); },
      delPartida: function (ci, pi) { this.d.capitulos[ci].partidas.splice(pi, 1); },
      cargarPlantilla: function () {
        var self = this;
        if (!this.d.plantilla_id) return;
        huePost('router.php?view=hue_presupuesto_form&action=pre_desde_plantilla', { plantilla_id: this.d.plantilla_id }, function (j) {
          if (j && j.capitulos) {
            self.d.capitulos = j.capitulos;
            if (j.gg_pct != null) self.d.gg_pct = j.gg_pct;
            if (j.bi_pct != null) self.d.bi_pct = j.bi_pct;
            if (j.indirectos_pct != null) self.d.indirectos_pct = j.indirectos_pct;
            self.d.origen = 'plantilla';
            self.hueStep(3);
          }
        });
      },
      extraerMemoria: function () {
        var self = this;
        if (!this.memoria.trim()) { this.memoriaMsg = 'Pega primero el texto de la memoria.'; return; }
        this.memoriaMsg = 'Analizando…';
        huePost('router.php?view=hue_presupuesto_form&action=pre_memoria', { texto: this.memoria, tipo_obra: this.d.tipo_obra }, function (j) {
          if (j && j.capitulos && j.capitulos.length) {
            self.d.capitulos = self.d.capitulos.concat(j.capitulos);
            self.d.origen = 'memoria';
            self.memoriaMsg = j.msg || (j.capitulos.length + ' capítulo(s) detectados.');
            self.hueStep(3);
          } else {
            self.memoriaMsg = (j && j.msg) ? j.msg : 'No se reconocieron capítulos en el texto.';
          }
        });
      },
      syncHidden: function () { /* los hidden se enlazan con :value; nada extra */ }
    };
  };
})();
</script>
