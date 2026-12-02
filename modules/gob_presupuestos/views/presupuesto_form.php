<?php
/**
 * NEX Obras · gob_presupuestos · Presupuesto — ASISTENTE (gobp_presupuesto_form).
 * Wizard de 5 pasos (Alpine, navegación client-side; gobp_pre_create al alta o
 * gobp_pre_save al actualizar, al final o
 * guardado como borrador):
 *   1 · Datos generales (cliente, tipo de obra, origen, validez, plantilla opcional)
 *   2 · Memoria de calidades opcional (POST a gobp_pre_memoria: extrae capítulos/partidas)
 *   3 · Capítulos y partidas (cada partida con su precio y fuente visibles)
 *   4 · Márgenes GG/BI/indirectos/margen → PEM/PEC recalculan EN VIVO (replica
 *       gob_calc_totales en JS: cada concepto = PEM × %/100 y PEC = suma)
 *   5 · Revisión y generar
 * La estructura de capítulos/partidas viaja a gobp_pre_save en un campo JSON (estructura).
 */

require_once __DIR__ . '/../lib.php';
gob_require('crear');
gobp_presupuestos_ensure_columns($pdo);

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$pre   = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;

// ── Estado inicial del wizard (edición precargada o valores por defecto) ─────
$initial = [
    'id'             => $pre ? (int)$pre['id'] : 0,
    'client_id'      => $pre ? (int)$pre['client_id'] : 0,
    'tipo_obra'      => $pre ? (string)$pre['tipo_obra'] : 'reforma_integral',
    'origen'         => $pre ? (string)$pre['origen'] : 'manual',
    'valido_hasta'   => $pre ? (string)($pre['valido_hasta'] ?? '') : date('Y-m-d', strtotime('+30 days')),
    'plantilla_id'   => $pre ? (int)($pre['plantilla_id'] ?? 0) : 0,
    'superficie_m2'  => $pre ? (string)($pre['superficie_m2'] ?? '') : '',
    'notas'          => $pre ? (string)($pre['notas'] ?? '') : '',
    'gg_pct'         => $pre ? (float)$pre['gg_pct'] : 13.0,
    'bi_pct'         => $pre ? (float)$pre['bi_pct'] : 6.0,
    'indirectos_pct' => $pre ? (float)$pre['indirectos_pct'] : 3.0,
    'margen_pct'     => $pre ? (float)$pre['margen_pct'] : 0.0,
    'capitulos'      => [],
];

if ($pre) {
    $stCap = $pdo->prepare('SELECT * FROM gob_presupuesto_capitulos WHERE presupuesto_id = ? ORDER BY orden, id');
    $stCap->execute([$id]);
    foreach ($stCap->fetchAll(PDO::FETCH_ASSOC) as $cap) {
        $stPar = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE capitulo_id = ? ORDER BY orden, id');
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

$clientes  = gob_clients_options();
// Las plantillas marcadas como favoritas/frecuentes salen las primeras del selector.
gobp_plantillas_ensure_schema($pdo);
$plantillasFav = gob_column_exists($pdo, 'gob_plantillas', 'favorita');
$plantillas = $pdo->query('SELECT id, nombre, tipo_obra' . ($plantillasFav ? ', favorita' : '') . ' FROM gob_plantillas ORDER BY ' . ($plantillasFav ? 'favorita DESC, ' : '') . 'nombre')->fetchAll(PDO::FETCH_ASSOC);
$unidadesJson = json_encode(array_keys(gobp_unidades()));
$saveAction = (int)($initial['id'] ?? 0) > 0 ? 'gobp_pre_save' : 'gobp_pre_create';
$titulo = $pre ? ('Editar ' . $pre['numero']) : 'Nuevo presupuesto';
?>
<div data-module-root="gob_presupuestos" x-ignore x-data="goPreForm(<?= s(json_encode($initial, JSON_UNESCAPED_UNICODE)) ?>)">
  <?= gob_flash_toast($flash) ?>
  <?= gob_page_header('calculator', s($titulo), 'Asistente de presupuesto en 5 pasos con precios consolidados en vivo', gobp_guide_button('form'), 'router.php?view=gobp_presupuestos', 'Presupuestos') ?>

  <!-- Barra de pasos -->
  <div id="gobp-guide-pasos" class="flex items-center gap-1 mb-5 overflow-x-auto">
    <template x-for="(s, i) in steps" :key="i">
      <div class="flex items-center shrink-0">
        <button type="button" @click="goStep(i+1)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm'), ENT_QUOTES) ?> flex items-center gap-2 rounded-lg px-3 py-1.5 text-[12.5px] font-semibold transition-colors <?= htmlspecialchars(ui_selectable_classes('chip'), ENT_QUOTES) ?>"
                :aria-current="step === i+1 ? 'step' : null">
          <span class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold"
                :class="step === i+1 ? 'bg-white/20' : (step > i+1 ? 'bg-emerald-200' : 'bg-white')" x-text="step > i+1 ? '✓' : (i+1)"></span>
          <span x-text="s"></span>
        </button>
        <i x-show="i < steps.length-1" data-lucide="chevron-right" class="w-4 h-4 text-slate-300 mx-0.5"></i>
      </div>
    </template>
  </div>

  <form hx-post="router.php?view=gobp_presupuesto_form&action=<?= s($saveAction) ?>" hx-target="#main-content" hx-swap="innerHTML" @submit="syncHidden()">
    <input type="hidden" name="id" :value="d.id">
    <input type="hidden" name="client_id" :value="d.client_id">
    <input type="hidden" name="tipo_obra" :value="d.tipo_obra">
    <input type="hidden" name="origen" :value="d.origen">
    <input type="hidden" name="valido_hasta" :value="d.valido_hasta">
    <input type="hidden" name="plantilla_id" :value="d.plantilla_id">
    <input type="hidden" name="superficie_m2" :value="d.superficie_m2">
    <input type="hidden" name="notas" :value="d.notas">
    <input type="hidden" name="gg_pct" :value="d.gg_pct">
    <input type="hidden" name="bi_pct" :value="d.bi_pct">
    <input type="hidden" name="indirectos_pct" :value="d.indirectos_pct">
    <input type="hidden" name="margen_pct" :value="d.margen_pct">
    <input type="hidden" name="estado" :value="finalEstado">
    <input type="hidden" name="estructura" :value="JSON.stringify(d.capitulos)">

    <!-- ══ Paso 1 · Datos generales ══════════════════════════════════════ -->
    <div x-show="step === 1" class="bg-surface rounded-xl border border-slate-200 p-5">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <?= gob_label('Cliente', true) ?>
          <select id="gobp-client-id" x-model.number="d.client_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar cliente…" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="0">— Selecciona cliente —</option>
            <?php foreach ($clientes as $cid => $name): ?><option value="<?= (int)$cid ?>"><?= s($name) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= gob_label('Tipo de obra', true) ?>
          <select id="gobp-tipo-obra" x-model="d.tipo_obra" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= gob_label('Origen') ?>
          <select id="gobp-origen" x-model="d.origen" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gobp_origenes_presupuesto() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= gob_label('Válido hasta') ?>
          <input type="date" x-model="d.valido_hasta" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div>
          <?= gob_label('Superficie (m²)') ?>
          <input type="text" inputmode="decimal" x-model="d.superficie_m2" placeholder="Ej.: 85,50" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <p class="text-[11px] text-slate-400 mt-1">Opcional. Permite calcular el €/m² orientativo del presupuesto (Banco de precios).</p>
        </div>
        <div class="md:col-span-2">
          <?= gob_label('Plantilla de partida (opcional)') ?>
          <div class="flex gap-2">
            <select id="gobp-plantilla-id" x-model.number="d.plantilla_id" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="0">— Sin plantilla —</option>
              <?php foreach ($plantillas as $pl): ?><option value="<?= (int)$pl['id'] ?>"><?= (int)($pl['favorita'] ?? 0) === 1 ? '★ ' : '' ?><?= s($pl['nombre']) ?> · <?= s(gob_type_label($pl['tipo_obra'])) ?></option><?php endforeach; ?>
            </select>
            <button type="button" @click="cargarPlantilla()" :disabled="!d.plantilla_id" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> shrink-0"><i data-lucide="download" class="w-3.5 h-3.5"></i>Cargar</button>
          </div>
          <p class="text-[11px] text-slate-400 mt-1">Al cargar la plantilla se crean sus capítulos y partidas con precios consolidados en vivo.</p>
        </div>
        <div class="md:col-span-2">
          <?= gob_label('Notas internas') ?>
          <textarea x-model="d.notas" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
      </div>
    </div>

    <!-- ══ Paso 2 · Memoria de calidades ═════════════════════════════════ -->
    <div x-show="step === 2" class="bg-surface rounded-xl border border-slate-200 p-5">
      <div class="flex items-start gap-2 rounded-lg bg-violet-50 border border-violet-100 p-3 mb-4">
        <i data-lucide="file-text" class="w-4 h-4 text-violet-500 shrink-0 mt-0.5"></i>
        <p class="text-[12px] text-violet-800 leading-snug">Pega el texto de la memoria de calidades. El asistente busca palabras clave por capítulo (demolición, fontanería, electricidad, pintura…) y propone partidas. Si no reconoce nada, lo dice — no inventa. Este paso es opcional.</p>
      </div>
      <div class="flex items-center gap-2 mb-3">
        <label class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex cursor-pointer items-center gap-1.5 border-violet-300 bg-white text-violet-700 hover:bg-violet-50">
          <i data-lucide="file-up" class="w-3.5 h-3.5"></i>Subir memoria (PDF o TXT)
          <input type="file" accept=".pdf,.txt,application/pdf,text/plain" class="hidden <?= htmlspecialchars(ui_field_classes('file', 'sm'), ENT_QUOTES) ?>" @change="subirMemoriaPdf($event)">
        </label>
        <span class="text-[11px] text-slate-400">El texto se extrae y se analiza automáticamente. PDF escaneados (solo imagen) no tienen texto: pégalo a mano.</span>
      </div>
      <?= gob_label('Texto de la memoria') ?>
      <textarea x-model="memoria" rows="7" placeholder="Ej.: Se demolerá la tabiquería existente. Renovación completa de fontanería y electricidad. Alicatado de baños con porcelánico. Pintura plástica en todas las estancias…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
      <div class="flex items-center gap-2 mt-3">
        <button type="button" @click="extraerMemoria()" :disabled="!memoria.trim()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="sparkles" class="w-3.5 h-3.5"></i>Extraer capítulos y partidas</button>
        <span class="text-[11.5px] text-slate-500" x-text="memoriaMsg || (memoria.trim() ? '' : 'Pega o sube primero el texto de la memoria para poder extraer capítulos y partidas.')"></span>
      </div>
    </div>

    <!-- ══ Paso 3 · Capítulos y partidas ═════════════════════════════════ -->
    <div x-show="step === 3" class="space-y-3">
      <div class="flex justify-between items-center flex-wrap gap-2">
        <p class="text-[12.5px] text-secondary">Edita capítulos y partidas. El unitario e importe se calculan en vivo.</p>
        <div class="flex items-center gap-2">
          <button type="button" @click="addCapitulo()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="folder-plus" class="w-3.5 h-3.5"></i>Añadir capítulo</button>
          <button type="button" @click="calc.open = true" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="calculator" class="w-3.5 h-3.5"></i>Calculadora</button>
          <button type="button" @click="abrirPrecioIA()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="sparkles" class="w-3.5 h-3.5"></i>Precio de mercado (IA)</button>
        </div>
      </div>
      <template x-if="d.capitulos.length === 0"><div class="bg-surface rounded-xl border border-dashed border-slate-300 p-8 text-center text-secondary text-sm">No hay capítulos. Añade uno o carga una plantilla / memoria.</div></template>
      <template x-for="(cap, ci) in d.capitulos" :key="ci">
        <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
          <div class="flex items-center gap-2 px-3 py-2 bg-slate-50/60 border-b border-slate-100">
            <input x-model="cap.codigo" placeholder="Cód." class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> w-16">
            <input x-model="cap.nombre" placeholder="Nombre del capítulo" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> flex-1 font-semibold">
            <span class="text-[12px] font-semibold text-slate-600 whitespace-nowrap">Subtotal <span x-text="fmt(subtotalCap(cap))"></span></span>
            <button type="button" @click="addPartida(ci)" title="Añadir partida" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="plus" class="w-4 h-4"></i></button>
            <button type="button" @click="delCapitulo(ci)" title="Eliminar capítulo" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </div>
          <div class="overflow-x-auto"><table class="w-full text-[12px]">
            <thead class="text-secondary"><tr class="border-b border-slate-100">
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
                <tr class="border-b border-slate-50">
                  <td class="px-2 py-1"><input x-model="p.descripcion" placeholder="Descripción" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></td>
                  <td class="px-2 py-1"><input type="number" step="any" x-model.number="p.cantidad" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> w-16 text-right"></td>
                  <td class="px-2 py-1">
                    <select x-model="p.unidad" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                      <?php foreach (gobp_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($k) ?></option><?php endforeach; ?>
                    </select>
                  </td>
                  <td class="px-2 py-1"><input type="number" step="any" x-model.number="p.precio_material" @input="p.fuente_precio='manual'" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> w-20 text-right"></td>
                  <td class="px-2 py-1"><input type="number" step="any" x-model.number="p.precio_mano_obra" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> w-20 text-right"></td>
                  <td class="px-2 py-1 text-right font-semibold whitespace-nowrap" x-text="fmt(importePartida(p))"></td>
                  <td class="px-2 py-1">
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full border text-[10px] font-medium"
                          :class="fuenteCls(p.fuente_precio)" x-text="fuenteLabel(p.fuente_precio)"></span>
                  </td>
                  <td class="px-2 py-1 text-right"><button type="button" @click="delPartida(ci, pi)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i></button></td>
                </tr>
              </template>
              <template x-if="cap.partidas.length === 0"><tr><td colspan="8" class="px-2 py-2 text-center text-slate-400 text-[11.5px]">Sin partidas.</td></tr></template>
            </tbody>
          </table></div>
        </div>
      </template>
    </div>

    <!-- ══ Paso 4 · Márgenes ═════════════════════════════════════════════ -->
    <div x-show="step === 4" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-5">
        <p class="text-[12.5px] font-semibold text-primary mb-3">Coeficientes sobre el PEM</p>
        <div class="grid grid-cols-2 gap-4">
          <div><?= gob_label('Gastos generales %') ?><input type="number" step="any" x-model.number="d.gg_pct" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Beneficio industrial %') ?><input type="number" step="any" x-model.number="d.bi_pct" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Costes indirectos %') ?><input type="number" step="any" x-model.number="d.indirectos_pct" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Margen adicional %') ?><input type="number" step="any" x-model.number="d.margen_pct" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
      </div>
      <div class="bg-surface rounded-xl border border-slate-200 p-5">
        <p class="text-[12.5px] font-semibold text-primary mb-3">Totales en vivo</p>
        <div class="space-y-1.5 text-[13px]">
          <div class="flex justify-between"><span class="text-secondary">PEM (ejecución material)</span><span class="font-semibold" x-text="fmt(totales().pem)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Gastos generales</span><span x-text="fmt(totales().gg)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Beneficio industrial</span><span x-text="fmt(totales().bi)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Indirectos</span><span x-text="fmt(totales().ind)"></span></div>
          <div class="flex justify-between"><span class="text-secondary">Margen</span><span x-text="fmt(totales().margen)"></span></div>
          <div class="flex justify-between border-t border-slate-200 pt-2 mt-1"><span class="font-bold text-indigo-700">PEC (por contrata)</span><span class="text-lg font-extrabold text-indigo-700" x-text="fmt(totales().pec)"></span></div>
        </div>
      </div>
    </div>

    <!-- ══ Paso 5 · Revisión ═════════════════════════════════════════════ -->
    <div x-show="step === 5" class="bg-surface rounded-xl border border-slate-200 p-5">
      <p class="text-[13px] font-bold text-primary mb-3">Revisión final</p>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-[12.5px] mb-4">
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Cliente</p><p class="font-semibold" x-text="clienteNombre()"></p></div>
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Tipo de obra</p><p class="font-semibold" x-text="tipoLabel()"></p></div>
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Capítulos / partidas</p><p class="font-semibold" x-text="d.capitulos.length + ' / ' + totalPartidas()"></p></div>
        <div class="rounded-lg bg-indigo-50 border border-indigo-200 p-2.5"><p class="text-[10.5px] text-indigo-600">PEC</p><p class="font-extrabold text-indigo-700" x-text="fmt(totales().pec)"></p></div>
        <div class="rounded-lg bg-violet-50 border border-violet-200 p-2.5" x-show="num(d.superficie_m2) > 0"><p class="text-[10.5px] text-violet-600">€/m²</p><p class="font-extrabold text-violet-700" x-text="fmt(totales().pec / num(d.superficie_m2))"></p></div>
      </div>
      <p class="text-[12px] text-secondary" x-show="!d.client_id" x-cloak><span class="text-red-600 font-semibold">Falta seleccionar el cliente</span> (paso 1) antes de generar.</p>
    </div>

    <!-- Navegación -->
    <div class="flex items-center justify-between mt-5">
      <button type="button" @click="prev()" x-show="step > 1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Anterior</button>
      <div x-show="step === 1"></div>
      <div class="flex items-center gap-2 ml-auto">
        <button type="submit" @click="finalEstado='borrador'" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar borrador</button>
        <button type="button" @click="next()" x-show="step < 5" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Siguiente<i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></button>
        <button type="submit" @click="finalEstado='enviado'" x-show="step === 5" :disabled="!d.client_id" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="check-circle" class="w-3.5 h-3.5"></i>Generar presupuesto</button>
      </div>
    </div>
  </form>

  <!-- Calculadora rápida -->
  <div x-show="calc.open" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="calc.open = false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xs w-full p-4">
      <div class="flex items-center justify-between mb-2">
        <h3 class="text-[13.5px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="calculator" class="w-4 h-4 text-indigo-500"></i>Calculadora</h3>
        <button type="button" @click="calc.open = false" aria-label="Cerrar calculadora" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <input type="text" readonly x-model="calc.expr" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'block', 'mono'), ENT_QUOTES) ?> mb-2 bg-slate-50 text-right text-[16px]">
      <p class="text-right text-[12px] text-slate-400 mb-2 h-4" x-text="calc.result"></p>
      <div class="grid grid-cols-4 gap-1.5">
        <template x-for="k in ['7','8','9','/','4','5','6','*','1','2','3','-','0','.','=','+']" :key="k">
          <button type="button" @click="calcKey(k)"
                  :class="calcButtonClass(k)"
                  x-text="k"></button>
        </template>
      </div>
      <div class="flex gap-1.5 mt-1.5">
        <button type="button" @click="calc.expr=''; calc.result=''" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?> flex-1">C</button>
        <button type="button" @click="calcKey('backspace')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> flex-1">⌫</button>
      </div>
    </div>
  </div>

  <!-- Precio de mercado (IA) -->
  <div x-show="ia.open" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="ia.open = false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full p-5">
      <div class="flex items-center justify-between mb-1">
        <h3 class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="sparkles" class="w-4 h-4 text-violet-500"></i>Precio de mercado (IA)</h3>
        <button type="button" @click="ia.open = false" aria-label="Cerrar consulta de precio" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[11.5px] text-slate-500 mb-3">Estimación orientativa de la IA a partir de tu descripción. <strong>No es una fuente verificada</strong>: revísala antes de usarla; el motor de precios reales (proveedor/catálogo/histórico/banco) sigue siendo la fuente de verdad.</p>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 mb-2">
        <div class="sm:col-span-2">
          <?= gob_label('Descripción de la partida', true) ?>
          <input type="text" x-model="ia.descripcion" placeholder="Ej.: Alicatado porcelánico 60x60 en baño" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div>
          <?= gob_label('Unidad') ?>
          <select x-model="ia.unidad" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gobp_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="flex items-center gap-2 mb-2">
        <button type="button" @click="preguntarPrecioIA()" :disabled="ia.loading || !ia.descripcion.trim()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="sparkles" class="w-3.5 h-3.5"></i><span x-text="ia.loading ? 'Preguntando…' : 'Preguntar a la IA'"></span></button>
      </div>
      <div x-show="ia.msg" x-cloak class="rounded-lg border p-3 text-[12.5px]" :class="ia.ok ? 'border-violet-200 bg-violet-50 text-violet-900' : 'border-amber-200 bg-amber-50 text-amber-900'">
        <p x-text="ia.msg"></p>
        <p class="mt-1 text-[11px] text-slate-500" x-show="ia.nota" x-text="ia.nota"></p>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="gobp-guide-steps-form">
window.gobpGuideSteps = window.gobpGuideSteps || {};
window.gobpGuideSteps.form = [
  { sel: '#gobp-guide-pasos', title: 'Paso 1 · Datos generales', text: 'Cliente, tipo de obra, origen, fecha de validez y, opcionalmente, una plantilla de partida (precarga capítulos y márgenes) y la superficie en m² (alimenta los precios orientativos €/m² del Banco de precios).' },
  { sel: '#gobp-guide-pasos', title: 'Paso 2 · Memoria de calidades (opcional)', text: 'Pega o sube una memoria de calidades y el asistente intenta extraer capítulos y partidas automáticamente a partir del texto, para no capturarlos a mano.' },
  { sel: '#gobp-guide-pasos', title: 'Paso 3 · Capítulos y partidas', text: 'Añade capítulos y, dentro de cada uno, sus partidas. Cada partida siempre muestra de dónde sale su precio (fuente): tarifa de proveedor, catálogo propio, histórico o banco de precios.' },
  { sel: '#gobp-guide-pasos', title: 'Paso 4 · Márgenes', text: 'Gastos generales (GG), beneficio industrial (BI), indirectos y margen adicional. El PEM (ejecución material) y el PEC (por contrata) se recalculan EN VIVO en el navegador según cambias los porcentajes.' },
  { sel: '#gobp-guide-pasos', title: 'Paso 5 · Revisión y generar', text: 'Revisa el resumen completo antes de guardar. Puedes guardar como borrador para seguir editando después, o generar el presupuesto definitivo.' }
];
</script>
<?= gobp_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-presupuesto-form">
(function () {
  if (window.__goPreFormInit) return; window.__goPreFormInit = true;
  var FUENTES = <?= json_encode(array_map(fn($v) => $v['label'], gobp_fuentes_precio()), JSON_UNESCAPED_UNICODE) ?>;
  var CLIENTES = <?= json_encode(array_map('strval', $clientes), JSON_UNESCAPED_UNICODE) ?>;
  var TIPOS = <?= json_encode(array_map(fn($v) => $v['label'], gob_tipos_obra()), JSON_UNESCAPED_UNICODE) ?>;
  var CALC_BUTTON_CLASSES = <?= json_encode([
    'equals' => ui_button_classes('primary', 'md'),
    'operator' => ui_button_classes('secondary', 'md'),
    'digit' => ui_button_classes('ghost', 'md'),
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

  window.goPreForm = function (initial) {
    return {
      d: initial,
      step: 1,
      steps: ['Datos', 'Memoria', 'Partidas', 'Márgenes', 'Revisión'],
      memoria: '', memoriaMsg: '',
      finalEstado: 'borrador',
      calc: { open: false, expr: '', result: '' },
      ia: { open: false, descripcion: '', unidad: 'ud', loading: false, msg: '', nota: '', ok: false },
      goStep: function (n) { this.step = n; this.$nextTick(function () { if (window.lucide) lucide.createIcons(); }); },
      next: function () { if (this.step < 5) this.goStep(this.step + 1); },
      prev: function () { if (this.step > 1) this.goStep(this.step - 1); },
      num: function (v) { v = parseFloat(v); return isNaN(v) ? 0 : v; },
      fmt: function (v) { return this.num(v).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; },
      fuenteLabel: function (f) { return FUENTES[f] || 'Manual'; },
      fuenteCls: function (f) {
        var m = { proveedor: 'bg-indigo-50 text-indigo-700 border-indigo-200', rrhh: 'bg-violet-50 text-violet-700 border-violet-200', catalogo: 'bg-sky-50 text-sky-700 border-sky-200', historial: 'bg-teal-50 text-teal-700 border-teal-200', banco: 'bg-amber-50 text-amber-700 border-amber-200', manual: 'bg-slate-100 text-slate-600 border-slate-200' };
        return m[f] || m.manual;
      },
      calcButtonClass: function (key) {
        if (key === '=') return CALC_BUTTON_CLASSES.equals;
        return ['/','*','-','+'].includes(key) ? CALC_BUTTON_CLASSES.operator : CALC_BUTTON_CLASSES.digit;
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
      delCapitulo: function (ci) {
        var self = this, cap = this.d.capitulos[ci];
        var n = (cap.partidas || []).length;
        var msg = 'Se eliminará el capítulo «' + (cap.nombre || 'sin nombre') + '»' + (n > 0 ? ' y sus ' + n + ' partida(s)' : '') + '.';
        gobConfirm(msg, function () { self.d.capitulos.splice(ci, 1); }, { title: 'Eliminar capítulo', okLabel: 'Eliminar' });
      },
      addPartida: function (ci) { this.d.capitulos[ci].partidas.push({ codigo: '', descripcion: '', unidad: 'ud', cantidad: 1, precio_material: 0, precio_mano_obra: 0, precio_indirecto: 0, horas_mo: 0, categoria_mo: '', fuente_precio: 'manual' }); this.$nextTick(function () { if (window.lucide) lucide.createIcons(); }); },
      delPartida: function (ci, pi) { this.d.capitulos[ci].partidas.splice(pi, 1); },
      cargarPlantilla: function () {
        var self = this;
        if (!this.d.plantilla_id) return;
        gobPost('router.php?view=gobp_presupuesto_form&action=gobp_pre_desde_plantilla', { plantilla_id: this.d.plantilla_id }, function (j) {
          if (j && j.capitulos) {
            self.d.capitulos = j.capitulos;
            if (j.gg_pct != null) self.d.gg_pct = j.gg_pct;
            if (j.bi_pct != null) self.d.bi_pct = j.bi_pct;
            if (j.indirectos_pct != null) self.d.indirectos_pct = j.indirectos_pct;
            self.d.origen = 'plantilla';
            self.goStep(3);
          }
        });
      },
      subirMemoriaPdf: function (ev) {
        var self = this;
        var f = ev.target.files && ev.target.files[0];
        if (!f) return;
        this.memoriaMsg = 'Subiendo y extrayendo texto de «' + f.name + '»…';
        var fd = new FormData();
        fd.append('memoria_pdf', f);
        fetch('router.php?view=gobp_presupuesto_form&action=gobp_pre_memoria_pdf', {
          method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (j) {
          if (j && j.ok && j.texto) {
            self.memoria = j.texto;
            self.memoriaMsg = j.msg || 'Texto extraído. Analizando…';
            self.extraerMemoria(); // análisis automático de capítulos/partidas
          } else {
            self.memoriaMsg = (j && j.msg) ? j.msg : 'No se pudo extraer texto del fichero.';
          }
        }).catch(function () { self.memoriaMsg = 'Error de red al subir el fichero.'; });
        ev.target.value = '';
      },
      extraerMemoria: function () {
        var self = this;
        if (!this.memoria.trim()) { this.memoriaMsg = 'Pega primero el texto de la memoria.'; return; }
        this.memoriaMsg = 'Analizando…';
        gobPost('router.php?view=gobp_presupuesto_form&action=gobp_pre_memoria', { texto: this.memoria, tipo_obra: this.d.tipo_obra }, function (j) {
          if (j && j.capitulos && j.capitulos.length) {
            self.d.capitulos = self.d.capitulos.concat(j.capitulos);
            self.d.origen = 'memoria';
            self.memoriaMsg = j.msg || (j.capitulos.length + ' capítulo(s) detectados.');
            self.goStep(3);
          } else {
            self.memoriaMsg = (j && j.msg) ? j.msg : 'No se reconocieron capítulos en el texto.';
          }
        });
      },
      syncHidden: function () { /* los hidden se enlazan con :value; nada extra */ },
      calcKey: function (k) {
        if (k === 'backspace') { this.calc.expr = this.calc.expr.slice(0, -1); return; }
        if (k === '=') {
          try {
            if (!/^[0-9+\-*/.\s]+$/.test(this.calc.expr)) throw new Error('expresión no válida');
            var v = Function('"use strict"; return (' + this.calc.expr + ')')();
            this.calc.result = this.num(v).toLocaleString('es-ES', { maximumFractionDigits: 4 });
          } catch (e) { this.calc.result = 'Error'; }
          return;
        }
        this.calc.expr += k;
      },
      abrirPrecioIA: function () {
        this.ia = { open: true, descripcion: '', unidad: 'ud', loading: false, msg: '', nota: '', ok: false };
      },
      preguntarPrecioIA: function () {
        var self = this;
        if (!this.ia.descripcion.trim()) return;
        this.ia.loading = true; this.ia.msg = ''; this.ia.nota = '';
        gobPost('router.php?view=gobp_presupuesto_form&action=gobp_pre_precio_mercado',
          { descripcion: this.ia.descripcion, unidad: this.ia.unidad, tipo_obra: this.d.tipo_obra },
          function (j) {
            self.ia.loading = false;
            self.ia.ok = !!(j && j.ok !== false);
            self.ia.msg = (j && j.msg) ? j.msg : 'No se pudo consultar a la IA.';
            self.ia.nota = (j && j.nota) ? j.nota : '';
          }
        );
      }
    };
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('goPreForm');
</script>
