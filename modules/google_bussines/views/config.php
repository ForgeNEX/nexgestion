<?php
/**
 * GOOGLE BUSINESS · Configuración (gb_config).
 * Tres tarjetas:
 *  · IA (Sección 8): selector de proveedor (gb_ai_proveedores() + modo 'off'),
 *    clave API por proveedor (password; solo se sobreescribe si se rellena,
 *    con chip «guardada ✓» si ya existe), modelo por tarea (gb_ai_tareas() ×
 *    modelos del proveedor) y botón [Probar conexión] (acción ia_test con la
 *    configuración guardada). Nota: tono/idioma/modo IA se afinan POR FICHA.
 *    → acción ia_config_save (claves gb_ia_proveedor, gb_ia_key_<prov>,
 *      gb_ia_model_<tarea>).
 *  · Radar por defecto: frecuencia/radio/máx. competidores para fichas nuevas
 *    (claves gb_radar_default_*) → acción config_save (bloque=radar).
 *  · Empresa / marca: gb_empresa_nombre y gb_empresa_logo_url para los
 *    informes PDF → acción config_save (bloque=empresa).
 * Todos los guardados van por gbPost (ajax=1 + Accept JSON) con toast.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/ai.php';
gb_require('ver');

$flash = $module_action_result ?? null;
echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();

$provs      = gb_ai_proveedores();
$tareas     = gb_ai_tareas();
$provActual = gb_ai_proveedor_actual();

$keysGuardadas = [];   // prov => bool (¿hay clave guardada?)
foreach ($provs as $pk => $pd) {
    if (!empty($pd['necesita_key'])) {
        $keysGuardadas[$pk] = trim((string)gb_setting_get('gb_ia_key_' . $pk, '')) !== '';
    }
}
$modelosGuardados = [];  // tarea => modelo guardado (crudo)
foreach (array_keys($tareas) as $t) {
    $modelosGuardados[$t] = (string)gb_setting_get('gb_ia_model_' . $t, '');
}
$modelosMap = [];        // prov => [modelos] para el JS/Alpine
foreach ($provs as $pk => $pd) $modelosMap[$pk] = $pd['modelos'] ?? [];

$radarFrec  = (string)gb_setting_get('gb_radar_default_frecuencia', 'semanal');
$radarRadio = (string)gb_setting_get('gb_radar_default_radio', '5');
$radarMax   = (string)gb_setting_get('gb_radar_default_max_competidores', '8');
$empNombre  = (string)gb_setting_get('gb_empresa_nombre', '');
$empLogo    = (string)gb_setting_get('gb_empresa_logo_url', '');
?>
<div data-module-root="google_bussines">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('settings-2', 'Configuración',
      'Proveedor de IA, valores por defecto del radar de competencia y datos de empresa para los informes');
  ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">

    <!-- ── Tarjeta IA ────────────────────────────────────────────────────── -->
    <div class="xl:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden"
         x-data='{ prov: <?= json_encode($provActual) ?>, modelos: <?= json_encode($modelosMap, JSON_UNESCAPED_UNICODE) ?> }'>
      <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60 flex items-center gap-2">
        <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center">
          <i data-lucide="sparkles" class="w-4 h-4 text-indigo-600"></i></span>
        <div>
          <p class="text-[13px] font-bold text-primary">Inteligencia artificial</p>
          <p class="text-[11px] text-secondary">Motor que redacta publicaciones, respuestas a reseñas y sugerencias SEO</p>
        </div>
      </div>

      <form id="gb-ia-form" class="p-4 space-y-4" autocomplete="off">
        <fieldset>
          <legend id="gb-ai-provider-label" class="<?= s(ui_field_label_classes('sm')) ?>">Proveedor de IA <span class="text-red-500" aria-hidden="true">*</span></legend>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <?php
            $opciones = $provs + ['off' => ['label' => 'Sin IA (desactivar funciones de IA)', 'necesita_key' => false]];
            foreach ($opciones as $pk => $pd):
                $icono = $pk === 'off' ? 'circle-off' : ($pk === 'plantillas' ? 'file-text' : ($pk === 'plataforma' ? 'server' : 'bot')); ?>
            <label class="flex items-start gap-2.5 rounded-lg border p-2.5 cursor-pointer transition-colors"
                   :class="prov === '<?= s($pk) ?>' ? 'border-indigo-400 bg-indigo-50/60 ring-1 ring-indigo-200' : 'border-slate-200 hover:border-slate-300'">
              <input type="radio" name="proveedor" value="<?= s($pk) ?>" aria-labelledby="gb-ai-provider-label" x-model="prov"
                     <?= $provActual === $pk ? 'checked' : '' ?> class="mt-0.5 <?= s(ui_field_classes('choice')) ?>">
              <span class="min-w-0">
                <span class="flex items-center gap-1.5 text-[12.5px] font-semibold text-primary">
                  <i data-lucide="<?= s($icono) ?>" class="w-3.5 h-3.5 text-indigo-500"></i><?= s($pd['label']) ?></span>
                <span class="block text-[10.5px] text-secondary mt-0.5">
                  <?php if ($pk === 'off'): ?>Los botones ✨ IA desaparecen de todas las vistas.
                  <?php elseif (!empty($pd['necesita_key'])): ?>API externa con tu propia clave<?= !empty($keysGuardadas[$pk]) ? ' · <span class="text-emerald-600 font-semibold">clave guardada ✓</span>' : ' · sin clave todavía' ?>.
                  <?php elseif ($pk === 'plantillas'): ?>Sin coste y sin red: textos correctos generados localmente.
                  <?php else: ?>Usa el motor IA central de NEXGESTION (sin clave propia).
                  <?php endif; ?></span>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <!-- Clave API del proveedor elegido (solo pisa la guardada si se rellena) -->
        <?php foreach ($provs as $pk => $pd): if (empty($pd['necesita_key'])) continue; ?>
        <div x-show="prov === '<?= s($pk) ?>'" x-cloak>
          <label for="gb-ia-key-<?= s($pk) ?>" class="<?= s(ui_field_label_classes('sm')) ?>">Clave API de <?= s($pd['label']) ?></label>
          <div class="flex items-center gap-2">
            <input id="gb-ia-key-<?= s($pk) ?>" type="password" name="key_<?= s($pk) ?>" autocomplete="new-password"
                   placeholder="<?= !empty($keysGuardadas[$pk]) ? '•••••••• (guardada — deja en blanco para mantenerla)' : 'Pega aquí tu clave API…' ?>"
                   class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <?php if (!empty($keysGuardadas[$pk])): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>">
              <i data-lucide="check" class="w-3 h-3"></i>guardada ✓</span>
            <?php endif; ?>
          </div>
          <p class="text-[10.5px] text-slate-400 mt-1">La clave se guarda en los ajustes del CRM y solo se sobreescribe si escribes una nueva.</p>
        </div>
        <?php endforeach; ?>

        <!-- Modelo por tarea (según proveedor) -->
        <div x-show="prov !== 'off'" x-cloak>
          <?= gb_label('Modelo por tarea') ?>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <?php foreach ($tareas as $tk => $td): ?>
            <div>
              <label for="gb-ia-model-<?= s($tk) ?>" class="<?= s(ui_field_label_classes('sm')) ?>"><?= s($td['label']) ?></label>
              <select id="gb-ia-model-<?= s($tk) ?>" name="model_<?= s($tk) ?>" data-core-select data-core-select-engine="native" data-core-select-search="false" class="<?= s(ui_field_classes('select', 'sm')) ?>" data-gb-model-saved="<?= s($modelosGuardados[$tk]) ?>">
                <template x-for="m in (modelos[prov] || [])" :key="m">
                  <option :value="m" x-text="m" :selected="m === ($el.closest('select')?.getAttribute('data-gb-model-saved') || '')"></option>
                </template>
              </select>
            </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div x-show="prov === 'off'" x-cloak class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-[11.5px] text-slate-600 flex items-start gap-2">
          <i data-lucide="circle-off" class="w-3.5 h-3.5 mt-0.5 shrink-0 text-slate-400"></i>
          <span>Modo sin IA: las vistas ocultarán todos los botones ✨ IA y mostrarán el aviso «IA desactivada en Configuración».</span>
        </div>

        <div class="rounded-lg bg-sky-50 border border-sky-200 px-3 py-2 text-[11.5px] text-sky-800 flex items-start gap-2">
          <i data-lucide="info" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i>
          <span>El <strong>tono de marca</strong>, el <strong>idioma de respuesta</strong> y el <strong>modo IA</strong> (sugerir y aprobar / automático en reseñas 4-5★) se configuran <strong>en cada ficha</strong> (Fichas → Datos).</span>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
          <button type="button" id="gb-ia-test-btn"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
            <i data-lucide="plug-zap" class="w-3.5 h-3.5 text-indigo-500"></i>Probar conexión</button>
          <button type="submit"
                  class="<?= s(ui_button_classes('primary', 'sm')) ?>">
            <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar configuración IA</button>
        </div>
        <p class="text-[10.5px] text-slate-400 -mt-1">La prueba usa la configuración <strong>guardada</strong>: guarda antes si has cambiado algo.</p>

        <div id="gb-ia-test-result" class="hidden rounded-lg border px-3 py-2.5 text-[12px]"></div>
      </form>
    </div>

    <div class="space-y-4">
      <!-- ── Tarjeta Radar por defecto ───────────────────────────────────── -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60 flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-violet-50 border border-violet-100 flex items-center justify-center">
            <i data-lucide="radar" class="w-4 h-4 text-violet-600"></i></span>
          <div>
            <p class="text-[13px] font-bold text-primary">Radar por defecto</p>
            <p class="text-[11px] text-secondary">Valores iniciales del radar para las fichas nuevas</p>
          </div>
        </div>
        <form class="gb-config-form p-4 space-y-3" data-gb-bloque="radar" autocomplete="off">
          <input type="hidden" name="bloque" value="radar">
          <div>
            <label for="gb-radar-frequency" class="<?= s(ui_field_label_classes('sm')) ?>">Frecuencia de análisis <span class="text-red-500" aria-hidden="true">*</span></label>
            <select id="gb-radar-frequency" name="frecuencia" data-core-select data-core-select-engine="native" data-core-select-search="false" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (['diaria' => 'Diaria', 'semanal' => 'Semanal', 'manual' => 'Solo manual'] as $fk => $fl): ?>
              <option value="<?= s($fk) ?>" <?= $radarFrec === $fk ? 'selected' : '' ?>><?= s($fl) ?></option>
              <?php endforeach; ?>
            </select>
            <p data-err-for="frecuencia" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="gb-radar-radius" class="<?= s(ui_field_label_classes('sm')) ?>">Radio (km) <span class="text-red-500" aria-hidden="true">*</span></label>
              <input id="gb-radar-radius" type="number" name="radio_km" step="0.5" min="0.5" max="100" value="<?= s($radarRadio) ?>"
                     class="<?= s(ui_field_classes('text', 'sm')) ?>">
              <p data-err-for="radio_km" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
              <label for="gb-radar-competitors" class="<?= s(ui_field_label_classes('sm')) ?>">Máx. competidores <span class="text-red-500" aria-hidden="true">*</span></label>
              <input id="gb-radar-competitors" type="number" name="max_competidores" min="1" max="25" value="<?= s($radarMax) ?>"
                     class="<?= s(ui_field_classes('text', 'sm')) ?>">
              <p data-err-for="max_competidores" class="text-[11px] text-red-600 mt-1"></p>
            </div>
          </div>
          <p class="text-[10.5px] text-slate-400">Cada ficha puede afinar después su propio radar desde Radar SEO → Configurar radar.</p>
          <div class="flex justify-end">
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
              <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar radar</button>
          </div>
        </form>
      </div>

      <!-- ── Tarjeta Empresa / marca ─────────────────────────────────────── -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60 flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-emerald-50 border border-emerald-100 flex items-center justify-center">
            <i data-lucide="building-2" class="w-4 h-4 text-emerald-600"></i></span>
          <div>
            <p class="text-[13px] font-bold text-primary">Empresa / marca</p>
            <p class="text-[11px] text-secondary">Identidad usada en los informes y exportaciones PDF</p>
          </div>
        </div>
        <form class="gb-config-form p-4 space-y-3" data-gb-bloque="empresa" autocomplete="off">
          <input type="hidden" name="bloque" value="empresa">
          <div>
            <label for="gb-company-name" class="<?= s(ui_field_label_classes('sm')) ?>">Nombre de la empresa</label>
            <input id="gb-company-name" type="text" name="empresa_nombre" maxlength="120" value="<?= s($empNombre) ?>"
                   placeholder="p. ej. Inteligencia Sevilla · Marketing local" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="empresa_nombre" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <label for="gb-company-logo" class="<?= s(ui_field_label_classes('sm')) ?>">URL del logotipo</label>
            <input id="gb-company-logo" type="text" name="empresa_logo_url" value="<?= s($empLogo) ?>"
                   placeholder="https://…/logo.png" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="empresa_logo_url" class="text-[11px] text-red-600 mt-1"></p>
            <p class="text-[10.5px] text-slate-400 mt-1">Se muestra en la cabecera de los informes PDF del módulo.</p>
          </div>
          <div class="flex justify-end">
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
              <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar empresa</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script data-fragment-script="gb-config">
(function () {
  if (window.__gbConfigInit) return;
  window.__gbConfigInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_config&action=' + a; };

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.matches) return;

    // Tarjeta IA → ia_config_save
    if (f.id === 'gb-ia-form') {
      e.preventDefault();
      gbPost(ACTION('ia_config_save'), new FormData(f), function (j) {
        if (j && j.ok !== false) {
          // Recargar la vista para refrescar chips «guardada ✓» y estado del proveedor
          if (window.htmx) htmx.ajax('GET', 'router.php?view=gb_config', { target: '#main-content', swap: 'innerHTML' });
        }
      });
      return;
    }

    // Tarjetas Radar / Empresa → config_save (errores inline por campo)
    if (f.classList.contains('gb-config-form')) {
      e.preventDefault();
      f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
      gbPost(ACTION('config_save'), new FormData(f), function (j) {
        if (j && j.errors) {
          Object.keys(j.errors).forEach(function (k) {
            var el = f.querySelector('[data-err-for="' + k + '"]');
            if (el) el.textContent = j.errors[k];
          });
        }
      });
    }
  });

  // Probar conexión IA (configuración guardada)
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('#gb-ia-test-btn') : null;
    if (!btn) return;
    var box = document.getElementById('gb-ia-test-result');
    if (box) {
      box.classList.remove('hidden');
      box.className = 'rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-[12px] text-slate-500';
      box.textContent = 'Probando conexión con la IA configurada…';
    }
    gbPost(ACTION('ia_test'), {}, function (j) {
      if (!box) return;
      if (j && j.ok) {
        box.className = 'rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-[12px] text-emerald-800';
        box.innerHTML = '<strong>✓ Conexión correcta</strong> · proveedor: <strong></strong><br>';
        box.querySelectorAll('strong')[1].textContent = j.proveedor || '';
        var p = document.createElement('span');
        p.textContent = j.texto || '';
        box.appendChild(p);
        if (j.aviso) {
          var av = document.createElement('div');
          av.className = 'mt-1 text-amber-700';
          av.textContent = 'Aviso: ' + j.aviso;
          box.appendChild(av);
        }
      } else {
        box.className = 'rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-[12px] text-red-700';
        box.textContent = (j && j.msg) ? j.msg : 'La prueba de conexión falló.';
      }
    });
  });
})();
</script>
