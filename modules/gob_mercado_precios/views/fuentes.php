<?php
/**
 * NEX Obras · gob_mercado_precios · Fuentes y ajustes de búsqueda (gobm_fuentes).
 *
 * Catálogo de dominios con su fiabilidad (que hereda cada precio extraído de
 * ellos), ajustes del buscador y un diagnóstico honesto que dice si ESTE
 * servidor puede realmente salir a internet.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$aj    = gobm_ajustes();
$tab   = (string)($_GET['tab'] ?? 'fuentes');
if (!in_array($tab, ['fuentes', 'ajustes'], true)) $tab = 'fuentes';

$st = $pdo->query('SELECT * FROM gob_mp_fuentes ORDER BY
                   CASE fiabilidad WHEN \'alta\' THEN 1 WHEN \'media\' THEN 2 ELSE 3 END, dominio ASC');
$fuentes = $st->fetchAll(PDO::FETCH_ASSOC);

// Cuántos precios ha aportado cada dominio (para saber cuáles sirven de verdad).
$usos = [];
try {
    $st = $pdo->query("SELECT fuente_url, COUNT(*) AS n FROM gob_mp_precios WHERE fuente_url IS NOT NULL AND fuente_url <> '' GROUP BY fuente_url");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = gobm_dominio((string)$r['fuente_url']);
        $usos[$d] = ($usos[$d] ?? 0) + (int)$r['n'];
    }
} catch (Throwable $e) {}

$claveGuardada = trim((string)$aj['api_key']) !== '';
?>
<div data-module-root="gob_mercado_precios" x-ignore x-data="gobmFteUI()" @gobm-fuente-edit.window="openEdit($event.detail)">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('shield', 'Fuentes y ajustes de búsqueda',
        'Qué sitios se consideran fiables y cómo busca el módulo en internet',
        '<span id="gobm-guide-fnueva"><button type="button" onclick="gobmFte.new()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva fuente</button></span>'
        . '<span id="gobm-guide-diag"><button type="button" onclick="gobmFte.diagnostico()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="stethoscope" class="w-3.5 h-3.5"></i>Diagnóstico</button></span>'
        . gobm_guide_button('fuentes'),
        'router.php?view=gobm_mercado', 'Volver a estudios') ?>

  <?= gob_tabs([
      'fuentes' => ['label' => 'Fuentes de confianza',  'icon' => 'shield',      'count' => count($fuentes), 'url' => gob_qs(['tab' => 'fuentes'])],
      'ajustes' => ['label' => 'Buscador y extracción', 'icon' => 'settings-2', 'url' => gob_qs(['tab' => 'ajustes'])],
  ], $tab) ?>

  <?php if ($tab === 'fuentes'): ?>
  <div id="gobm-guide-ftabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mt-4">
    <div class="px-4 py-2.5 border-b border-slate-200">
      <p class="text-[11.5px] text-slate-500 leading-snug">
        La fiabilidad de un dominio se copia en cada precio que se extraiga de él <strong>a partir de ahora</strong>.
        Los dominios nuevos que aparezcan en una búsqueda se añaden solos con fiabilidad media, para que puedas ajustarlos aquí.
      </p>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Dominio') ?><?= gob_th_plain('Nombre') ?><?= gob_th_plain('Tipo') ?>
        <?= gob_th_plain('Fiabilidad') ?><?= gob_th_plain('Precios aportados') ?><?= gob_th_plain('Activa') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$fuentes) echo gob_empty(7, 'Sin fuentes catalogadas.', 'shield'); ?>
        <?php foreach ($fuentes as $f): ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= (int)$f['activo'] === 0 ? 'opacity-50' : '' ?>">
          <td class="px-3 py-2 font-mono text-[12px] font-semibold"><?= s($f['dominio']) ?></td>
          <td class="px-3 py-2"><?= s($f['nombre']) ?>
            <?php if ($f['notas']): ?><div class="text-[11px] text-slate-400"><?= s($f['notas']) ?></div><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobm_tipos_fuente(), (string)$f['tipo']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobm_fiabilidades(), (string)$f['fiabilidad']) ?></td>
          <td class="px-3 py-2 font-semibold"><?= (int)($usos[(string)$f['dominio']] ?? 0) ?: '<span class="text-slate-300">—</span>' ?></td>
          <td class="px-3 py-2"><?= (int)$f['activo'] === 1 ? '<span class="text-emerald-600 text-[12px] font-semibold">Sí</span>' : '<span class="text-slate-400 text-[12px]">No</span>' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='gobmFte.edit(<?= json_encode($f, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button>
            <button type="button" onclick="gobmFte.del(<?= (int)$f['id'] ?>,'<?= s(addslashes((string)$f['dominio'])) ?>')" title="Eliminar"
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php else: ?>
  <div id="gobm-guide-fajustes" class="bg-surface rounded-xl border border-slate-200 p-5 mt-4 max-w-3xl">
    <form hx-post="router.php?view=gobm_fuentes&action=gobm_ajustes_save" hx-target="#main-content" hx-swap="innerHTML">
      <div class="grid grid-cols-2 gap-4">
        <div class="col-span-2"><?= gob_label('Proveedor de búsqueda') ?>
          <select name="proveedor" x-model="proveedor" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (gobm_proveedores() as $k => $v): ?>
              <option value="<?= s($k) ?>" <?= $aj['proveedor'] === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="text-[11.5px] text-slate-400 mt-1">
            <?php foreach (gobm_proveedores() as $k => $v): ?>
              <span x-show="proveedor === '<?= s($k) ?>'"><?= s($v['ayuda']) ?></span>
            <?php endforeach; ?>
          </p>
        </div>

        <div class="col-span-2" x-show="proveedor !== 'duckduckgo'" x-cloak>
          <?= gob_label('Clave de API') ?>
          <input name="api_key" type="password" autocomplete="off"
                 placeholder="<?= $claveGuardada ? '•••••••• (hay una clave guardada; escribe otra para cambiarla)' : 'Pega aquí la clave del proveedor' ?>"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <?php if ($claveGuardada): ?>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-1.5 mt-1.5">
              <input type="checkbox" name="borrar_key" value="1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">Borrar la clave guardada
            </label>
          <?php endif; ?>
        </div>

        <div><?= gob_label('Resultados por búsqueda') ?>
          <input name="max_resultados" type="number" min="3" max="25" value="<?= (int)$aj['max_resultados'] ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <p class="text-[11.5px] text-slate-400 mt-1">Cuántas páginas trae cada búsqueda (3–25).</p>
        </div>
        <div><?= gob_label('Tiempo máximo de espera (s)') ?>
          <input name="timeout" type="number" min="5" max="60" value="<?= (int)$aj['timeout'] ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          <p class="text-[11.5px] text-slate-400 mt-1">Por página descargada. Súbelo si hay sitios lentos.</p>
        </div>
        <div><?= gob_label('Provincia por defecto') ?>
          <input name="provincia_def" value="<?= s($aj['provincia_def']) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div class="flex items-end">
          <label class="flex items-center gap-2 text-[12.5px] text-slate-700 pb-2">
            <input type="checkbox" name="usar_ia" value="1" <?= (int)$aj['usar_ia'] === 1 ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">
            Usar IA para estructurar el texto descargado
          </label>
        </div>
      </div>

      <div class="mt-4 rounded-lg bg-slate-50 border border-slate-200 px-3.5 py-3 text-[11.5px] text-slate-600 leading-relaxed">
        <strong class="text-slate-800">Qué hace exactamente la IA aquí:</strong> solo LEE el texto que ya se ha descargado de la
        página y lo ordena en partidas con su precio. Tiene prohibido aportar precios de su propio conocimiento; si la página no
        trae cifras, devuelve lista vacía. Sin IA se usa un detector de patrones «importe €/unidad», menos preciso.
        En ninguno de los dos casos se inventa un precio.
      </div>

      <div class="flex justify-end mt-4">
        <?= gob_submit('Guardar ajustes') ?>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <!-- Resultado del diagnóstico -->
  <div x-show="diagOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="diagOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-3 flex items-center gap-1.5">
        <i data-lucide="stethoscope" class="w-4 h-4 text-indigo-500"></i>Diagnóstico del módulo
      </h3>
      <template x-if="diagLoading"><p class="text-[12.5px] text-slate-400 py-6 text-center">Comprobando salida a internet, buscador e IA…</p></template>
      <div x-show="!diagLoading" x-html="diagHtml" class="rounded-lg bg-slate-50 border border-slate-200 p-3.5 max-h-96 overflow-y-auto"></div>
      <div class="flex justify-end mt-4">
        <button type="button" @click="diagOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button>
      </div>
    </div>
  </div>

  <!-- Modal alta/edición de fuente -->
  <div x-show="formOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="formOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-3" x-text="form.id ? 'Editar fuente' : 'Nueva fuente de confianza'"></h3>
      <form hx-post="router.php?view=gobm_fuentes&action=gobm_fuente_save" hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="id" :value="form.id">
        <div class="grid grid-cols-2 gap-3">
          <div class="col-span-2"><?= gob_label('Dominio', true) ?>
            <input name="dominio" x-model="form.dominio" required placeholder="preoc.es" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            <p class="text-[11px] text-slate-400 mt-1">Puedes pegar la URL entera: se queda con el dominio.</p>
          </div>
          <div class="col-span-2"><?= gob_label('Nombre') ?>
            <input name="nombre" x-model="form.nombre" placeholder="PREOC" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div><?= gob_label('Tipo') ?>
            <select name="tipo" x-model="form.tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (gobm_tipos_fuente() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= gob_label('Fiabilidad') ?>
            <select name="fiabilidad" x-model="form.fiabilidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (gobm_fiabilidades() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2"><?= gob_label('Notas') ?>
            <textarea name="notas" x-model="form.notas" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
          </div>
          <div class="col-span-2">
            <label class="flex items-center gap-2 text-[12.5px] text-slate-700">
              <input type="checkbox" name="activo" value="1" :checked="form.activo == 1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">Fuente activa
            </label>
          </div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" @click="formOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobm-guide-steps-fuentes">
window.gobmGuideSteps = window.gobmGuideSteps || {};
window.gobmGuideSteps.fuentes = [
  { sel: null, title: 'Fuentes y ajustes', text: 'Decide en qué sitios web se confía y cómo busca el módulo. La fiabilidad que pongas a un dominio se hereda en los precios que se extraigan de él.' },
  { sel: '#gobm-guide-ftabla', title: 'Fuentes de confianza', text: 'Los bancos de precios oficiales (CYPE, ITeC, PREOC, Junta) vienen marcados como fiabilidad alta; los portales de reformas, media. La columna «Precios aportados» te dice qué sitios están sirviendo de verdad.' },
  { sel: '#gobm-guide-fajustes', title: 'Buscador y extracción', text: 'Por defecto se usa DuckDuckGo, que no necesita contratar nada. Si te limita el ritmo, puedes poner una clave de Brave o Serper. Aquí también se activa o desactiva la extracción con IA.' },
  { sel: '#gobm-guide-diag', title: 'Diagnóstico', text: 'Comprueba de verdad, ahora mismo, si el servidor puede salir a internet, si el buscador responde, si la IA está disponible y si el Banco de precios está conectado. Úsalo cuando algo falle: te dirá cuál de las piezas es.' }
];
</script>
<?= gobm_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobm-fte">
(function () {
  if (window.__gobmFteInit) return; window.__gobmFteInit = true;

  var VACIO = { id: '', dominio: '', nombre: '', tipo: 'web', fiabilidad: 'media', notas: '', activo: 1 };

  window.gobmFteUI = function () {
    return {
      formOpen: false, diagOpen: false, diagLoading: true, diagHtml: '',
      proveedor: <?= json_encode($aj['proveedor']) ?>,
      form: Object.assign({}, VACIO),
      openNew: function () { this.form = Object.assign({}, VACIO); this.formOpen = true; },
      openEdit: function (f) {
        this.form = { id: f.id, dominio: f.dominio, nombre: f.nombre, tipo: f.tipo,
                      fiabilidad: f.fiabilidad, notas: f.notas || '', activo: f.activo };
        this.formOpen = true;
      },
      runDiag: function () {
        var self = this;
        this.diagLoading = true; this.diagHtml = ''; this.diagOpen = true;
        fetch('router.php?view=gobm_fuentes&action=gobm_diagnostico', {
          method: 'POST', headers: { 'Accept': 'application/json' }
        })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            self.diagLoading = false;
            self.diagHtml = (j && j.html) || '<p class="text-[12.5px] text-slate-500">Sin respuesta del diagnóstico.</p>';
          })
          .catch(function () {
            self.diagLoading = false;
            self.diagHtml = '<p class="text-[12.5px] text-red-600">No se pudo ejecutar el diagnóstico.</p>';
          });
      }
    };
  };

  function alpineData() {
    var el = document.querySelector('[data-module-root="gob_mercado_precios"][x-data]');
    return (el && window.Alpine) ? Alpine.$data(el) : null;
  }

  window.gobmFte = {
    new: function () { var d = alpineData(); if (d) d.openNew(); },
    edit: function (f) { window.dispatchEvent(new CustomEvent('gobm-fuente-edit', { detail: f })); },
    diagnostico: function () { var d = alpineData(); if (d) d.runDiag(); },
    del: function (id, dominio) {
      gobConfirm('Eliminar la fuente <strong>' + dominio + '</strong> del catálogo. Los precios ya extraídos de ella se conservan.', function () {
        gobPost('router.php?view=gobm_fuentes&action=gobm_fuente_delete', { id: id }, function (j) {
          if (j && j.ok !== false && window.gobReload) gobReload('#main-content');
        });
      }, { title: 'Eliminar fuente', okLabel: 'Eliminar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('gobmFteUI');
</script>
