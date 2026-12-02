<?php
/**
 * FLOTA · Importar vehículos (flota_importar) — wizard de 3 pasos (Alpine):
 *  1) Descargar plantilla CSV (import_template) + subir fichero CSV
 *     (.xls/.xlsx se acepta pero se procesa como CSV; si es binario real el
 *     servidor pide guardarlo como CSV).
 *  2) Previsualización (import_preview vía flPost con FormData multipart):
 *     tabla con badge verde/rojo por fila, avisos de normalización y motivo
 *     del error; el botón Confirmar solo aparece si hay filas válidas (los
 *     datos validados viajan como JSON a import_commit).
 *  3) Resultado: insertados/omitidos + enlace al panel de inventario.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
fl_require('ver');

$flash = $module_action_result ?? null;
echo fl_flash_toast($flash) . fl_saved_toast();

$templateUrl = 'router.php?view=flota_importar&action=import_template';
?>
<div data-module-root="flota">
  <style>[x-cloak]{display:none !important}</style>
  <?= fl_page_header('cloud-upload', 'Importar vehículos',
        'Alta masiva de inventario desde CSV con validación previa fila a fila',
        fl_btn('router.php?view=flota_panel', 'car-front', 'Ir al inventario', 'secondary') . fl_guide_button('importar'),
        'router.php?view=flota_panel', 'Inventario') ?>

  <div x-data="flImportWizard()" class="max-w-5xl">

    <!-- ── Indicador de pasos (estático: un x-for aquí se duplica al
         re-inicializar Alpine tras el swap de htmx) ───────────────────────── -->
    <div class="flex items-center gap-2 mb-5">
      <?php foreach ([1 => 'Plantilla y fichero', 2 => 'Previsualización', 3 => 'Resultado'] as $n => $t): ?>
      <div class="flex items-center gap-2">
        <span class="w-7 h-7 rounded-full flex items-center justify-center text-[12px] font-bold border transition-colors"
              :class="paso >= <?= $n ?> ? 'bg-slate-900 text-white border-slate-900' : 'bg-surface text-secondary border-slate-300'"><?= $n ?></span>
        <span class="text-[12px] font-semibold" :class="paso >= <?= $n ?> ? 'text-primary' : 'text-secondary'"><?= s($t) ?></span>
        <?php if ($n < 3): ?><span class="w-8 h-px bg-slate-300"></span><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- ── Paso 1: plantilla + subida ─────────────────────────────────────── -->
    <div id="fl-guide-import-paso1" x-show="paso === 1" class="grid md:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-5">
        <p class="text-[13px] font-bold text-primary flex items-center gap-2 mb-2">
          <span class="w-7 h-7 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center"><i data-lucide="file-down" class="w-3.5 h-3.5 text-indigo-600"></i></span>
          1 · Descarga la plantilla</p>
        <p class="text-[12px] text-secondary leading-relaxed mb-3">
          CSV separado por punto y coma con las cabeceras esperadas y dos filas de ejemplo.
          Obligatorios: <strong>matrícula</strong> (única), <strong>marca</strong>, <strong>modelo</strong>,
          <strong>año</strong>, <strong>km</strong> y <strong>precio de venta &gt; 0</strong>.
          Combustible, cambio y estado se casan contra los catálogos (valor desconocido → por defecto, con aviso).</p>
        <a href="<?= s($templateUrl) ?>" hx-boost="false" target="_blank"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
          <i data-lucide="download" class="w-3.5 h-3.5"></i>Descargar plantilla CSV</a>
      </div>

      <div class="bg-surface rounded-xl border border-slate-200 p-5">
        <p class="text-[13px] font-bold text-primary flex items-center gap-2 mb-2">
          <span class="w-7 h-7 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center"><i data-lucide="file-up" class="w-3.5 h-3.5 text-indigo-600"></i></span>
          2 · Sube el fichero relleno</p>
        <p class="text-[12px] text-secondary leading-relaxed mb-3">
          Formato CSV (separador ; o ,). Se admite .xls/.xlsx solo si en realidad contiene texto CSV;
          si es un Excel binario te pediremos guardarlo como CSV.</p>
        <label class="block border-2 border-dashed border-slate-300 rounded-xl p-5 text-center cursor-pointer hover:border-indigo-400 hover:bg-indigo-50/30 transition-colors">
          <input type="file" x-ref="fichero" accept=".csv,.txt,.xls,.xlsx" class="hidden"
                 @change="nombreFichero = $refs.fichero.files.length ? $refs.fichero.files[0].name : ''">
          <i data-lucide="file-spreadsheet" class="w-6 h-6 mx-auto mb-1.5 text-slate-400"></i>
          <p class="text-[12.5px] font-semibold text-primary" x-text="nombreFichero || 'Haz clic para elegir el fichero…'"></p>
          <p class="text-[11px] text-secondary mt-0.5">CSV · máx. 10 MB</p>
        </label>
        <button type="button" @click="previsualizar()" :disabled="cargando"
                class="mt-3 w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 disabled:opacity-50">
          <i data-lucide="scan-search" class="w-3.5 h-3.5"></i>
          <span x-text="cargando ? 'Analizando fichero…' : 'Previsualizar importación'"></span>
        </button>
      </div>
    </div>

    <!-- ── Paso 2: previsualización ───────────────────────────────────────── -->
    <div id="fl-guide-import-paso2" x-show="paso === 2" x-cloak>
      <div class="grid grid-cols-3 gap-3 mb-4">
        <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
          <p class="text-[11px] text-secondary">Filas leídas</p>
          <p class="text-xl font-bold text-primary mt-0.5" x-text="total"></p>
        </div>
        <div class="bg-surface rounded-xl border border-emerald-200 p-3.5">
          <p class="text-[11px] text-secondary">Válidas para importar</p>
          <p class="text-xl font-bold text-emerald-600 mt-0.5" x-text="validas.length"></p>
        </div>
        <div class="bg-surface rounded-xl border p-3.5" :class="errores.length ? 'border-red-200' : 'border-slate-200'">
          <p class="text-[11px] text-secondary">Con errores (se omiten)</p>
          <p class="text-xl font-bold mt-0.5" :class="errores.length ? 'text-red-600' : 'text-slate-400'" x-text="errores.length"></p>
        </div>
      </div>

      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
        <div class="overflow-x-auto max-h-[26rem] overflow-y-auto">
          <table class="w-full text-[12.5px]">
            <thead class="bg-slate-900 border-b border-slate-700 sticky top-0">
              <tr>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Fila</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Resultado</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Matrícula</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Vehículo</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Año / Km</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Precio venta</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Estado</th>
                <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-white/80">Avisos / motivo</th>
              </tr>
            </thead>
            <tbody>
              <template x-for="v in validas" :key="'v' + v.fila">
                <tr class="border-b border-slate-100">
                  <td class="px-3 py-1.5 text-secondary" x-text="v.fila"></td>
                  <td class="px-3 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>">✓ Válida</span></td>
                  <td class="px-3 py-1.5 font-mono font-bold text-primary" x-text="v.matricula"></td>
                  <td class="px-3 py-1.5">
                    <span class="font-medium text-primary" x-text="v.marca + ' ' + v.modelo"></span>
                    <span class="text-[11px] text-secondary" x-show="v.version" x-text="' · ' + v.version"></span>
                  </td>
                  <td class="px-3 py-1.5 text-secondary whitespace-nowrap" x-text="v.anio + ' · ' + Number(v.km).toLocaleString('es-ES') + ' km'"></td>
                  <td class="px-3 py-1.5 font-semibold whitespace-nowrap" x-text="Number(v.precio_venta).toLocaleString('es-ES', {minimumFractionDigits: 2}) + ' €'"></td>
                  <td class="px-3 py-1.5" x-text="v.estado_nombre"></td>
                  <td class="px-3 py-1.5 text-[11px] text-amber-600" x-text="(v.avisos || []).join(' · ')"></td>
                </tr>
              </template>
              <template x-for="er in errores" :key="'e' + er.fila">
                <tr class="border-b border-slate-100 bg-red-50/40">
                  <td class="px-3 py-1.5 text-secondary" x-text="er.fila"></td>
                  <td class="px-3 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?>">✕ Error</span></td>
                  <td class="px-3 py-1.5 font-mono text-primary" x-text="er.matricula"></td>
                  <td class="px-3 py-1.5 text-secondary" colspan="4">—</td>
                  <td class="px-3 py-1.5 text-[11px] text-red-600 font-medium" x-text="er.motivo"></td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2">
        <button type="button" @click="volver()"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
          <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Elegir otro fichero</button>
        <div class="flex items-center gap-3">
          <p x-show="!validas.length" class="text-[12px] text-red-600 font-medium">No hay filas válidas: corrige el fichero y vuelve a subirlo.</p>
          <button type="button" x-show="validas.length > 0" @click="confirmar()" :disabled="cargando"
                  class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 disabled:opacity-50">
            <i data-lucide="check-check" class="w-3.5 h-3.5"></i>
            <span x-text="cargando ? 'Importando…' : ('Confirmar e importar ' + validas.length + ' vehículo' + (validas.length === 1 ? '' : 's'))"></span>
          </button>
        </div>
      </div>
    </div>

    <!-- ── Paso 3: resultado ──────────────────────────────────────────────── -->
    <div id="fl-guide-import-paso3" x-show="paso === 3" x-cloak class="bg-surface rounded-xl border border-slate-200 p-8 text-center max-w-xl mx-auto">
      <span class="w-12 h-12 rounded-full mx-auto mb-3 flex items-center justify-center"
            :class="resultado && resultado.insertados > 0 ? 'bg-emerald-50 border border-emerald-200' : 'bg-red-50 border border-red-200'">
        <i data-lucide="circle-check-big" class="w-6 h-6 text-emerald-600" x-show="resultado && resultado.insertados > 0"></i>
        <i data-lucide="circle-alert" class="w-6 h-6 text-red-600" x-show="!resultado || !resultado.insertados"></i>
      </span>
      <p class="text-[15px] font-bold text-primary mb-1">Importación finalizada</p>
      <p class="text-[13px] text-secondary mb-4" x-text="resultado ? resultado.msg : ''"></p>
      <div class="flex items-center justify-center gap-6 mb-5">
        <div><p class="text-2xl font-bold text-emerald-600" x-text="resultado ? resultado.insertados : 0"></p><p class="text-[11px] text-secondary">insertados</p></div>
        <div><p class="text-2xl font-bold text-slate-500" x-text="resultado ? resultado.omitidos : 0"></p><p class="text-[11px] text-secondary">omitidos</p></div>
      </div>
      <div class="flex items-center justify-center gap-2">
        <a href="router.php?view=flota_panel" hx-get="router.php?view=flota_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
          <i data-lucide="car-front" class="w-3.5 h-3.5"></i>Ver el inventario</a>
        <button type="button" @click="reiniciar()"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
          <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>Importar otro fichero</button>
      </div>
    </div>
  </div>
</div>

<script data-fragment-script="fl-guide-steps-importar">
window.flGuideSteps = window.flGuideSteps || {};
window.flGuideSteps.importar = [
  { sel: null, title: 'Importar vehículos', text: 'Asistente de 3 pasos para dar de alta muchos vehículos a la vez desde un fichero CSV, con validación fila a fila antes de confirmar nada.' },
  { sel: '#fl-guide-import-paso1', title: 'Paso 1 · Plantilla y fichero', text: 'Descarga primero la plantilla CSV con las cabeceras esperadas. Son obligatorios matrícula (única), marca, modelo, año, km y precio de venta mayor que 0. Sube después el fichero relleno (CSV, separado por «;» o «,»; si subes un Excel real te pedirá guardarlo como CSV).' },
  { sel: '#fl-guide-import-paso2', title: 'Paso 2 · Previsualización', text: 'Antes de importar nada, se muestra fila a fila qué se va a insertar (✓ Válida) y qué se va a omitir (✕ Error, con el motivo). Los avisos en ámbar son normalizaciones automáticas (p. ej. un valor de combustible desconocido que cae al valor por defecto), no bloquean la fila.' },
  { sel: '#fl-guide-import-paso3', title: 'Paso 3 · Resultado', text: 'Resumen final con el número de vehículos insertados y omitidos. Puedes ir directamente al inventario o importar otro fichero.' }
];
</script>
<?= fl_guide_engine_js() ?>
<?= fl_shared_js() ?>
<script data-fragment-script="fl-importar">
(function () {
  var factory = function () {
    return {
      paso: 1,
      cargando: false,
      nombreFichero: '',
      validas: [],
      errores: [],
      total: 0,
      resultado: null,
      batchToken: '',

      previsualizar: function () {
        if (this.cargando) return; // evita doble envío (doble clic, o handler duplicado tras un swap de vista)
        var input = this.$refs.fichero;
        if (!input || !input.files.length) { flToast('Selecciona primero un fichero CSV.', 'error'); return; }
        var file = input.files[0];
        if (file.size > 10 * 1024 * 1024) { flToast('El fichero supera el máximo de 10 MB.', 'error'); return; }
        var self = this;
        var fd = new FormData();
        fd.append('fichero', file); // multipart directo: import_preview lee $_FILES['fichero']
        self.cargando = true;
        flPost('router.php?view=flota_importar&action=import_preview', fd, function (j) {
          self.cargando = false;
          if (!j || j.ok === false) return; // flPost ya mostró el toast de error
          self.validas = j.validas || [];
          self.errores = j.errores || [];
          self.total   = j.total || (self.validas.length + self.errores.length);
          self.batchToken = ''; // fichero nuevo → token de confirmación nuevo en confirmar()
          self.paso = 2;
          if (window.flIcons) flIcons();
        }).then(function () { self.cargando = false; }); // flPost nunca rechaza: limpia siempre
      },

      confirmar: function () {
        // Guard reentrante: si por un clic doble o un handler duplicado (p.ej.
        // tras reciclarse ids/nodos tras un cambio de vista) confirmar() se
        // invoca dos veces, la segunda debe ser un no-op — no basta con el
        // :disabled del botón, que no bloquea una invocación síncrona previa
        // a que Alpine repinte el DOM.
        if (!this.validas.length || this.cargando) return;
        var self = this;
        self.cargando = true;
        // Token de idempotencia estable por lote: si esta misma llamada llega
        // duplicada al servidor (import_commit), la 2ª devuelve el resultado
        // cacheado de la 1ª en vez de reprocesar el lote y pisar el resumen
        // bueno con "0 insertados" (la matrícula ya existiría en la 2ª pasada).
        if (!self.batchToken) {
          self.batchToken = (window.crypto && crypto.randomUUID) ? crypto.randomUUID()
            : ('fl-' + Date.now() + '-' + Math.random().toString(36).slice(2));
        }
        flPost('router.php?view=flota_importar&action=import_commit',
          { rows: JSON.stringify(self.validas), batch_token: self.batchToken },
          function (j) {
            self.cargando = false;
            if (!j) return;
            self.resultado = j;
            self.paso = 3;
            if (window.flIcons) flIcons();
          }).then(function () { self.cargando = false; });
      },

      volver: function () { this.paso = 1; },

      reiniciar: function () {
        this.paso = 1; this.validas = []; this.errores = []; this.total = 0;
        this.resultado = null; this.nombreFichero = ''; this.batchToken = '';
        if (this.$refs.fichero) this.$refs.fichero.value = '';
      }
    };
  };
  window.flImportWizard = factory;
  window.crmAlpineFactory('flImportWizard', factory);
})();
</script>
