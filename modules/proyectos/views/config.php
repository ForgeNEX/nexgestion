<?php
/**
 * PROYECTOS · views/config.php — vista proyectos_config.
 *
 * Ajustes del módulo (pj_settings): umbrales de carga del equipo, capacidad
 * semanal, días de aviso de hito, horas/día efectivas del estimador IA,
 * temperatura del motor IA y datos de marca para los PDFs. Panel «Estado de
 * integraciones» (pj_integration_status) con badges disponible/no disponible
 * para tareas, calendario, tickets y medios del core, y estado del motor IA
 * (pj_ai_available). Form → config_save (HTMX; re-render con toast).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/ai.php';
pj_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : [];

/** Valor actual: primero lo reenviado (old tras error), luego el ajuste guardado. */
$val = function (string $key, $def = '') use ($old) {
    if (array_key_exists($key, $old)) return (string)$old[$key];
    $v = pj_setting_get($key, $def);
    return $v === null ? '' : (string)$v;
};

$integ = pj_integration_status();
$aiOn  = pj_ai_available();

// Etiquetas de los sistemas del core que el módulo intenta consumir.
$sistemas = [
    ['clave' => 'tareas',     'label' => 'Módulo de Tareas',     'icon' => 'list-checks',  'desc' => 'Espejo de tareas asignadas en el gestor de tareas del CRM.'],
    ['clave' => 'calendario', 'label' => 'Calendario',           'icon' => 'calendar',     'desc' => 'Proyección de hitos, revisiones y fechas límite en el calendario.'],
    ['clave' => 'tickets',    'label' => 'Tickets / Soporte',    'icon' => 'life-buoy',    'desc' => 'Vinculación de tickets del cliente con sus proyectos.'],
    ['clave' => 'medios',     'label' => 'Biblioteca de medios', 'icon' => 'paperclip',    'desc' => 'Documentos adjuntos a entregas desde la mediateca del core.'],
];

$fieldNum = function (string $key, string $label, string $help, string $unidad, $def, string $step = '1', $min = '0', $max = '') use ($val, $errors) {
    $h  = '<div>';
    $h .= pj_label($label);
    $h .= '<div class="relative">';
    $h .= '<input type="number" name="' . s($key) . '" value="' . s($val($key, (string)$def)) . '" step="' . s($step) . '"'
        . ' min="' . s((string)$min) . '"' . ($max !== '' ? ' max="' . s((string)$max) . '"' : '')
        . ' class="' . pj_input_cls($errors, $key) . '" style="padding-right:44px">';
    $h .= '<span class="absolute text-[11px] text-slate-400 font-medium" style="right:10px;top:50%;transform:translateY(-50%)">' . s($unidad) . '</span>';
    $h .= '</div>';
    $h .= pj_field_error($errors, $key);
    $h .= '<p class="text-[11px] text-secondary mt-1 leading-snug">' . s($help) . '</p>';
    return $h . '</div>';
};
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('settings-2', 'Configuración de Proyectos',
        'Umbrales del equipo, estimador IA, marca de los informes y estado de las integraciones con el CRM',
        pj_guide_button('config')) ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- ── Ajustes (form) ─────────────────────────────────────────────── -->
    <form class="lg:col-span-2 space-y-5"
          hx-post="router.php?view=proyectos_config&action=config_save"
          hx-target="#main-content" hx-swap="innerHTML">

      <div id="pj-guide-carga" class="bg-surface rounded-xl border border-slate-200 p-5">
        <h2 class="text-[13.5px] font-bold text-primary flex items-center gap-2 mb-1">
          <i data-lucide="users" class="w-4 h-4 text-indigo-600"></i>Carga del equipo</h2>
        <p class="text-[12px] text-secondary mb-4">Cómo se colorea la barra de carga de cada persona respecto a la media del equipo (vista Equipo).</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <?= $fieldNum('umbral_carga_alto_pct', 'Umbral de carga alta (ámbar)', 'Porcentaje sobre la media del equipo a partir del cual la carga se marca en ámbar.', '%', 110, '5', '100', '400') ?>
          <?= $fieldNum('umbral_carga_pct', 'Umbral de sobrecarga (rojo)', 'Porcentaje sobre la media a partir del cual se marca sobrecarga (rojo). Debe ser ≥ al ámbar.', '%', 130, '5', '100', '400') ?>
          <?= $fieldNum('capacidad_semanal_horas', 'Capacidad semanal por persona', 'Horas disponibles por persona y semana para calcular la ocupación.', 'h', 35, '0.5', '1', '80') ?>
          <?= $fieldNum('dias_aviso_hito', 'Aviso previo de hitos', 'Días de antelación con los que se avisa de un hito próximo.', 'días', 7, '1', '0', '90') ?>
        </div>
      </div>

      <div id="pj-guide-ia" class="bg-surface rounded-xl border border-slate-200 p-5">
        <h2 class="text-[13.5px] font-bold text-primary flex items-center gap-2 mb-1">
          <i data-lucide="sparkles" class="w-4 h-4 text-indigo-600"></i>Estimador y motor IA</h2>
        <p class="text-[12px] text-secondary mb-4">Parámetros que usa el generador de proyectos para estimar plazos y para el modelo generativo.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <?= $fieldNum('horas_dia_efectivas', 'Horas efectivas por día', 'Horas productivas al día que asume el estimador (descontando reuniones, contexto, etc.).', 'h', 6, '0.5', '1', '24') ?>
          <?= $fieldNum('ia_temperatura', 'Temperatura del modelo IA', 'Creatividad del modelo generativo (0 = conservador y repetible, 2 = muy creativo).', 'ᵗ', '0.4', '0.1', '0', '2') ?>
        </div>
      </div>

      <div id="pj-guide-marca" class="bg-surface rounded-xl border border-slate-200 p-5">
        <h2 class="text-[13.5px] font-bold text-primary flex items-center gap-2 mb-1">
          <i data-lucide="badge-check" class="w-4 h-4 text-indigo-600"></i>Marca de los informes</h2>
        <p class="text-[12px] text-secondary mb-4">Aparecen en la cabecera de los PDF exportados (roadmap, cronograma, horas, equipo).</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <?= pj_label('Nombre de marca') ?>
            <input type="text" name="pj_brand_name" value="<?= s($val('pj_brand_name')) ?>" maxlength="150"
                   placeholder="Tu agencia, S.L." class="<?= pj_input_cls($errors, 'pj_brand_name') ?>">
            <?= pj_field_error($errors, 'pj_brand_name') ?>
          </div>
          <div>
            <?= pj_label('URL del logo') ?>
            <input type="text" name="pj_brand_logo" value="<?= s($val('pj_brand_logo')) ?>" maxlength="500"
                   placeholder="https://…/logo.png" class="<?= pj_input_cls($errors, 'pj_brand_logo') ?>">
            <?= pj_field_error($errors, 'pj_brand_logo') ?>
          </div>
        </div>
      </div>

      <div class="flex items-center gap-2">
        <button type="submit"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
          <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar configuración</button>
      </div>
    </form>

    <!-- ── Estado de integraciones + IA ───────────────────────────────── -->
    <div class="space-y-5">
      <div id="pj-guide-integraciones" class="bg-surface rounded-xl border border-slate-200 p-5">
        <h2 class="text-[13.5px] font-bold text-primary flex items-center gap-2 mb-1">
          <i data-lucide="plug" class="w-4 h-4 text-indigo-600"></i>Estado de integraciones</h2>
        <p class="text-[12px] text-secondary mb-4">Sistemas del CRM que el módulo detecta y usa cuando están disponibles. Todo funciona sin ellos, con degradación honesta.</p>
        <ul class="space-y-2.5">
          <?php foreach ($sistemas as $sis):
              $tabla = $integ[$sis['clave']] ?? null;
              $ok = !empty($tabla);
          ?>
          <li class="flex items-start gap-2.5">
            <span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 <?= $ok ? 'bg-emerald-50 border border-emerald-100' : 'bg-slate-100 border border-slate-200' ?>">
              <i data-lucide="<?= s($sis['icon']) ?>" class="w-3.5 h-3.5 <?= $ok ? 'text-emerald-600' : 'text-slate-400' ?>"></i></span>
            <div class="flex-1 min-w-0">
              <div class="flex items-center justify-between gap-2">
                <span class="text-[12.5px] font-semibold text-primary"><?= s($sis['label']) ?></span>
                <?php if ($ok): ?>
                  <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="check" class="w-3 h-3"></i>Disponible</span>
                <?php else: ?>
                  <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="minus" class="w-3 h-3"></i>No disponible</span>
                <?php endif; ?>
              </div>
              <p class="text-[11px] text-secondary mt-0.5 leading-snug"><?= s($sis['desc']) ?></p>
              <?php if ($ok && is_string($tabla)): ?>
                <p class="text-[10.5px] text-slate-400 mt-0.5">Tabla detectada: <code class="text-slate-500"><?= s($tabla) ?></code></p>
              <?php endif; ?>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div id="pj-guide-motor-ia" class="bg-surface rounded-xl border <?= $aiOn ? 'border-indigo-200' : 'border-slate-200' ?> p-5">
        <h2 class="text-[13.5px] font-bold text-primary flex items-center gap-2 mb-2">
          <i data-lucide="brain-circuit" class="w-4 h-4 text-indigo-600"></i>Motor de IA</h2>
        <?php if ($aiOn): ?>
          <div class="flex items-start gap-2.5">
            <span class="w-7 h-7 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
              <i data-lucide="sparkles" class="w-3.5 h-3.5 text-indigo-600"></i></span>
            <div>
              <p class="text-[12.5px] font-semibold text-indigo-700">IA generativa disponible</p>
              <p class="text-[11.5px] text-secondary mt-0.5 leading-snug">Los planes se generan con el modelo generativo (DeepSeek) y se pueden iterar en lenguaje natural. Si el modelo falla en algún momento, se usa automáticamente el planificador heurístico.</p>
            </div>
          </div>
        <?php else: ?>
          <div class="flex items-start gap-2.5">
            <span class="w-7 h-7 rounded-lg bg-amber-50 border border-amber-100 flex items-center justify-center shrink-0">
              <i data-lucide="cpu" class="w-3.5 h-3.5 text-amber-600"></i></span>
            <div>
              <p class="text-[12.5px] font-semibold text-amber-700">Modo heurístico</p>
              <p class="text-[11.5px] text-secondary mt-0.5 leading-snug">Sin clave de API (o sin saldo) el generador usa el planificador heurístico interno: rápido, offline y siempre disponible. Genera planes realistas por tipo de proyecto, plazo y equipo.</p>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="pj-guide-steps-config">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.config = [
  { sel: null, title: 'Configuración de Proyectos', text: 'Ajustes del módulo: umbrales de carga del equipo, parámetros del estimador y motor IA, marca de los informes en PDF, y el estado de las integraciones con el resto del CRM.' },
  { sel: '#pj-guide-carga', title: 'Carga del equipo', text: 'Define a partir de qué % sobre la media del equipo una persona pasa a «carga alta» (ámbar) o «sobrecarga» (rojo) en la vista Equipo, y cuántas horas semanales se consideran su capacidad normal.' },
  { sel: '#pj-guide-ia', title: 'Estimador y motor IA', text: 'Las horas efectivas por día ajustan cuánto trabajo real cabe en una jornada al estimar plazos. La temperatura controla la creatividad del modelo generativo del Generador IA (0 = conservador y repetible, 2 = muy creativo).' },
  { sel: '#pj-guide-marca', title: 'Marca de los informes', text: 'El nombre y el logo que aparecen en la cabecera de todos los PDF exportados del módulo (roadmap, cronograma, horas, equipo).' },
  { sel: '#pj-guide-integraciones', title: 'Estado de integraciones', text: 'Qué sistemas del CRM (tareas, calendario, tickets, medios) detecta este módulo y usa cuando están disponibles. Todo el módulo funciona igual sin ellos, con menos funciones — nunca con errores.' },
  { sel: '#pj-guide-motor-ia', title: 'Motor de IA', text: 'Indica si el generador de proyectos está usando el modelo generativo (DeepSeek) o ha caído al planificador heurístico interno (offline, sin clave de API o sin saldo) — este último genera igualmente planes realistas por tipo de proyecto, plazo y equipo.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
