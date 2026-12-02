<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/parametros.php
// «Temporadas y parámetros»: periodos (curso + intensivos) con sus parámetros editables, franjas maestras,
// ratios por categoría (aspecto Gemini g3), catálogo de categorías, profesorado del periodo (días, horas y
// turnos; modal «Añadir profesor» del prototipo Vercel) y copia de configuración a otro periodo.

declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/parametros_helpers.php';
require_once dirname(__DIR__) . '/includes/semana_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$canEdit = swim_can('natacion_parametros.editar', $gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);

$periods = swim_periods($pdo);
$period = swim_selected_period($pdo);
$categories = [];
$catalog = [];
$catalogAll = [];
$teachers = [];
$users = [];
$load = [];
$wkOverrides = [];
$usage = ['slots' => 0, 'students' => 0, 'enrolled' => 0, 'cribado' => 0, 'marks' => 0, 'followups' => 0];
try {
    $catalog = swim_categories($pdo);
    $catalogAll = $pdo->query('SELECT code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order, is_active FROM mod_swim_categories ORDER BY sort_order, label')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $users = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($period) {
        $categories = swim_categories($pdo, (int) $period['id']);
        $teachers = swim_period_teachers($pdo, (int) $period['id']);
        $load = swim_par_teacher_load($pdo, (int) $period['id'], max(swim_today(), (string) $period['starts_on']));
        $usage = swim_par_period_usage($pdo, (int) $period['id']);
        $wkOverrides = swim_wk_period_overrides($pdo, (int) $period['id']);
    }
} catch (Throwable $e) {
    error_log('escuela_natacion parametros view: ' . $e->getMessage());
}

$dayNames = swim_days();
$wkThis = swim_week_start(swim_today());
$wkDefault = $period ? max($wkThis, swim_week_start((string) $period['starts_on'])) : $wkThis;
$palette = swim_teacher_palette();
$pid = $period ? (int) $period['id'] : 0;
$selfUrl = swim_view_url('natacion_parametros', ['period_id' => $pid ?: null]);
$activeCats = count(array_filter($categories, static fn($c) => $c['enabled']));
$statusTone = ['activo' => 'emerald', 'borrador' => 'amber', 'cerrado' => 'dark'];
$statusLabel = ['activo' => 'Activo', 'borrador' => 'Borrador', 'cerrado' => 'Cerrado'];
$fmt = static function (?string $d): string {
    $ts = $d ? strtotime($d) : false;
    if (!$ts) {
        return '—';
    }
    $m = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return (int) date('j', $ts) . ' ' . $m[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
};
$short = static fn(array $p): string => trim(explode('·', (string) $p['name'])[0]);
$dis = $canEdit ? '' : ' disabled';
$fieldSm = swim_field_classes('text', 'sm');
$selectSm = swim_field_classes('select', 'sm');
$labelCls = swim_label_classes('sm');

$payload = [
    'periodId' => $pid,
    'period' => $period ? [
        'id' => $pid, 'name' => $period['name'], 'kind' => $period['kind'], 'weekdays' => $period['weekdays_list'],
        'rules' => $period['slot_rules'], 'center' => $period['center_slots'],
    ] : null,
    'teachers' => array_map(static fn($t) => [
        'user_id' => $t['user_id'], 'name' => $t['name'], 'role' => $t['role'], 'color' => $t['color'], 'specialties' => $t['specialties'],
        'contract_from' => $t['contract_from'], 'contract_until' => $t['contract_until'], 'notes' => $t['notes'],
    ], $teachers),
    'load' => $load,
    'usage' => $usage,
    'canEdit' => $canEdit,
];
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="parametros" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <!-- Cabecera estilo prototipo Vercel -->
  <header class="swim-topbar swim-pa-top">
    <div class="swim-brand">
      <div class="swim-brand__logo"><?php echo swim_icon('waves', 'swim-ico swim-ico--xl'); ?></div>
      <div>
        <div class="swim-brand__name">Escuela del Agua</div>
        <div class="swim-brand__sub">Temporadas y parámetros</div>
      </div>
    </div>
    <div class="swim-pa-stats">
      <div class="swim-stat"><div class="swim-stat__v"><?php echo count($periods); ?></div><div class="swim-stat__l">Periodos</div></div>
      <div class="swim-stat"><div class="swim-stat__v"><?php echo count($teachers); ?></div><div class="swim-stat__l">Profesores<br>del periodo</div></div>
      <div class="swim-stat"><div class="swim-stat__v"><?php echo $activeCats; ?></div><div class="swim-stat__l">Categorías<br>activas</div></div>
      <div class="swim-stat"><div class="swim-stat__v"><?php echo $period ? (int) $period['default_capacity'] : '—'; ?></div><div class="swim-stat__l">Cupo por<br>defecto</div></div>
    </div>
    <div class="swim-row swim-wrap swim-pa-top__actions">
      <?php if ($canEdit && $period && count($periods) > 1): ?>
        <button type="button" class="swim-btn swim-btn--indigo" data-swim-open="swim-pa-copy"><?php echo swim_icon('layers'); ?> Copiar configuración</button>
      <?php endif; ?>
      <?php if ($canEdit): ?>
        <button type="button" class="swim-btn" data-swim-open="swim-pa-newperiod"><?php echo swim_icon('plus'); ?> Nuevo periodo</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$period): ?>
    <div class="swim-empty swim-pa-gap">
      <p class="swim-bold" style="margin:0 0 6px">Todavía no hay ningún periodo.</p>
      <p style="margin:0 0 12px">Crea el curso regular (mediados de septiembre a mediados de junio) y los intensivos de verano. Después añade el profesorado y pasa al Cribado.</p>
      <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--emerald" data-swim-open="swim-pa-newperiod"><?php echo swim_icon('plus'); ?> Crear el primer periodo</button><?php endif; ?>
    </div>
  <?php else: ?>

  <!-- Selector de periodo -->
  <nav class="swim-pa-periodbar swim-pa-gap" aria-label="Periodos">
    <div class="swim-daytabs swim-pa-tabs">
      <?php foreach ($periods as $p): $isA = (int) $p['id'] === $pid; ?>
        <a class="swim-daytab<?php echo $isA ? ' is-active' : ''; ?>" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros', ['period_id' => $p['id']])); ?><?php echo $isA ? ' aria-current="page"' : ''; ?>>
          <span class="swim-pa-sdot swim-pa-sdot--<?php echo s($p['status']); ?>" title="<?php echo s($statusLabel[$p['status']] ?? $p['status']); ?>"></span>
          <?php echo s($short($p)); ?>
          <span class="swim-daytab__n"><?php echo $p['kind'] === 'curso' ? 'Curso' : 'Int.'; ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="swim-row swim-wrap swim-pa-periodmeta">
      <span class="swim-badge swim-badge--<?php echo s($statusTone[$period['status']] ?? 'dark'); ?>">
        <?php if ($period['status'] === 'activo'): ?><span class="swim-dot swim-dot--pulse"></span><?php endif; ?>
        <?php echo s($statusLabel[$period['status']] ?? $period['status']); ?>
      </span>
      <span class="swim-small swim-muted"><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?> <?php echo s($fmt($period['starts_on'])); ?> → <?php echo s($fmt($period['ends_on'])); ?></span>
      <span class="swim-pa-wd">
        <?php foreach ($dayNames as $l => $n): ?><b class="<?php echo in_array($l, $period['weekdays_list'], true) ? 'is-on' : ''; ?>" title="<?php echo s($n); ?>"><?php echo s($l); ?></b><?php endforeach; ?>
      </span>
    </div>
  </nav>

  <div class="swim-pa-grid swim-pa-gap">
    <!-- Tarjeta Periodo -->
    <section class="swim-card swim-pa-period swim-pa-fold is-folded" aria-labelledby="swim-pa-h-period" data-pa-fold="period">
      <div class="swim-between swim-row swim-pa-cardhead swim-pa-fold__head">
        <h2 class="swim-card__title swim-pa-fold__t" id="swim-pa-h-period" role="button" tabindex="0" aria-expanded="false" data-pa-fold-toggle><?php echo swim_icon('calendar'); ?> Periodo<?php echo swim_icon('chevron-down', 'swim-ico swim-pa-fold__ico'); ?></h2>
        <span class="swim-xs swim-muted mono swim-mono"><?php echo s($period['code']); ?></span>
      </div>
      <form hx-boost="false" class="swim-pa-form" data-pa-form="period" autocomplete="off">
        <div class="swim-pa-f swim-pa-f--wide">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-name">Nombre</label>
          <input id="swim-pa-name" name="name" class="<?php echo s($fieldSm); ?>" value="<?php echo s($period['name']); ?>" maxlength="120" required<?php echo $dis; ?>>
        </div>
        <div class="swim-pa-f">
          <span class="<?php echo s($labelCls); ?>">Tipo</span>
          <div class="swim-seg" role="radiogroup" aria-label="Tipo de periodo">
            <?php foreach (['curso' => 'Curso', 'intensivo' => 'Intensivo'] as $k => $lbl): ?>
              <label class="swim-seg__b swim-pa-segopt<?php echo $period['kind'] === $k ? ' is-active' : ''; ?>"><input type="radio" name="kind" value="<?php echo $k; ?>"<?php echo $period['kind'] === $k ? ' checked' : ''; ?><?php echo $dis; ?>><?php echo $lbl; ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-status">Estado</label>
          <select id="swim-pa-status" name="status" class="<?php echo s($selectSm); ?>"<?php echo $dis; ?>>
            <?php foreach ($statusLabel as $k => $lbl): ?><option value="<?php echo $k; ?>"<?php echo $period['status'] === $k ? ' selected' : ''; ?>><?php echo $lbl; ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-start">Inicio</label>
          <input id="swim-pa-start" type="date" name="starts_on" class="<?php echo s($fieldSm); ?>" value="<?php echo s($period['starts_on']); ?>" required<?php echo $dis; ?>>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-end">Fin</label>
          <input id="swim-pa-end" type="date" name="ends_on" class="<?php echo s($fieldSm); ?>" value="<?php echo s($period['ends_on']); ?>" required<?php echo $dis; ?>>
        </div>
        <div class="swim-pa-f swim-pa-f--wide">
          <span class="<?php echo s($labelCls); ?>">Días lectivos</span>
          <div class="swim-pa-daypick">
            <?php foreach ($dayNames as $l => $n): ?>
              <label title="<?php echo s($n); ?>"><input type="checkbox" name="days" value="<?php echo $l; ?>"<?php echo in_array($l, $period['weekdays_list'], true) ? ' checked' : ''; ?><?php echo $dis; ?>><span><?php echo $l; ?></span></label>
            <?php endforeach; ?>
          </div>
          <p class="swim-pa-help">Intensivo: de lunes a jueves por defecto. Quitar un día desactiva ese día a todos los profesores.</p>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-cap">Cupo por defecto</label>
          <div class="swim-pa-unit"><input id="swim-pa-cap" type="number" min="1" max="20" name="default_capacity" class="<?php echo s($fieldSm); ?>" value="<?php echo (int) $period['default_capacity']; ?>"<?php echo $dis; ?>><span>alumnos</span></div>
          <p class="swim-pa-help">Por franja de clase; el de la categoría manda si es menor.</p>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-step">Paso de ajuste</label>
          <div class="swim-pa-unit"><input id="swim-pa-step" type="number" min="1" max="30" name="step_minutes" class="<?php echo s($fieldSm); ?>" value="<?php echo (int) $period['step_minutes']; ?>"<?php echo $dis; ?>><span>min</span></div>
          <p class="swim-pa-help">Cuánto suma o resta cada − / + de una franja.</p>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-dmin">Ajuste mínimo</label>
          <div class="swim-pa-unit"><input id="swim-pa-dmin" type="number" min="-60" max="0" name="delta_min" class="<?php echo s($fieldSm); ?>" value="<?php echo (int) $period['delta_min']; ?>"<?php echo $dis; ?>><span>min</span></div>
        </div>
        <div class="swim-pa-f">
          <label class="<?php echo s($labelCls); ?>" for="swim-pa-dmax">Ajuste máximo</label>
          <div class="swim-pa-unit"><input id="swim-pa-dmax" type="number" min="0" max="60" name="delta_max" class="<?php echo s($fieldSm); ?>" value="<?php echo (int) $period['delta_max']; ?>"<?php echo $dis; ?>><span>min</span></div>
        </div>
        <div class="swim-pa-f swim-pa-f--wide">
          <span class="<?php echo s($labelCls); ?>">Duración de la franja de clase</span>
          <div class="swim-pa-rules" data-pa-rules>
            <?php $prev = -1; $nRules = count($period['slot_rules']); foreach ($period['slot_rules'] as $i => $r): $from = $prev + 1; $isLast = $i === $nRules - 1; ?>
              <div class="swim-pa-rule" data-pa-rule>
                <span class="swim-pa-rule__n" data-pa-from><?php echo $from; ?></span>
                <?php if ($isLast): ?>
                  <span class="swim-pa-rule__t">o más alumnos</span>
                  <input type="hidden" data-pa-max value="99">
                <?php else: ?>
                  <span class="swim-pa-rule__t">–</span>
                  <input type="number" min="0" max="98" data-pa-max class="<?php echo s($fieldSm); ?> swim-pa-num" value="<?php echo (int) $r['max']; ?>" aria-label="Hasta cuántos alumnos"<?php echo $dis; ?>>
                  <span class="swim-pa-rule__t">alumnos</span>
                <?php endif; ?>
                <span class="swim-pa-rule__arrow">→</span>
                <input type="number" min="5" max="240" step="5" data-pa-min class="<?php echo s($fieldSm); ?> swim-pa-num" value="<?php echo (int) $r['min']; ?>" aria-label="Minutos"<?php echo $dis; ?>>
                <span class="swim-pa-rule__t">min</span>
              </div>
            <?php $prev = (int) $r['max']; endforeach; ?>
          </div>
          <p class="swim-pa-help">La franja dura según los alumnos que tiene (más el ajuste manual). Si cambias los tramos o los ajustes se recalcula el horario curso de todo el periodo.</p>
        </div>
        <?php if ($canEdit): ?>
        <div class="swim-pa-f swim-pa-f--wide swim-row swim-between swim-wrap swim-pa-formfoot">
          <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-pa-danger" data-pa-delete-period>
            <?php echo swim_icon('trash', 'swim-ico swim-ico--sm'); ?> Eliminar periodo
          </button>
          <button type="submit" class="swim-btn swim-btn--emerald"><?php echo swim_icon('check'); ?> Guardar periodo</button>
        </div>
        <?php endif; ?>
      </form>
    </section>

    <!-- Tarjeta Franjas maestras -->
    <section class="swim-card swim-pa-center swim-pa-fold is-folded" aria-labelledby="swim-pa-h-center" data-pa-fold="center">
      <div class="swim-pa-cardhead swim-pa-fold__head">
        <h2 class="swim-card__title swim-pa-fold__t" id="swim-pa-h-center" role="button" tabindex="0" aria-expanded="false" data-pa-fold-toggle><?php echo swim_icon('clock'); ?> Franjas maestras del centro<?php echo swim_icon('chevron-down', 'swim-ico swim-pa-fold__ico'); ?></h2>
        <p class="swim-pa-help" style="margin-top:4px">Bloques de 2 h del Cribado. Una franja inactiva no recibe alumnos (se puede reactivar un día concreto desde el Cribado).</p>
      </div>
      <div class="swim-pa-slots" data-pa-slots></div>
      <?php if ($canEdit): ?>
      <div class="swim-row swim-between swim-wrap swim-pa-formfoot">
        <button type="button" class="swim-btn swim-btn--soft swim-btn--sm" data-pa-add-slot><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Añadir franja</button>
        <button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-pa-save-slots><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar franjas</button>
      </div>
      <?php endif; ?>
      <div class="swim-pa-usage">
        <div class="swim-eyebrow">Uso del periodo</div>
        <div class="swim-pa-usage__grid">
          <div><b><?php echo (int) $usage['enrolled']; ?></b><span>alumnos inscritos</span></div>
          <div><b><?php echo (int) $usage['cribado']; ?></b><span>asignaciones de cribado</span></div>
          <div><b><?php echo (int) $usage['students']; ?></b><span>alumnos en horario curso</span></div>
          <div><b><?php echo (int) $usage['slots']; ?></b><span>franjas de clase</span></div>
        </div>
      </div>
    </section>
  </div>

  <!-- Ratios por categoría (aspecto Gemini g3) -->
  <section class="swim-pa-ratios swim-pa-gap swim-pa-fold is-folded" aria-labelledby="swim-pa-h-ratios" data-pa-fold="ratios">
    <div class="swim-row swim-between swim-wrap swim-pa-ratios__head swim-pa-fold__head">
      <h2 id="swim-pa-h-ratios" class="swim-pa-fold__t" role="button" tabindex="0" aria-expanded="false" data-pa-fold-toggle><?php echo swim_icon('layers'); ?> Configuración de ratios por categoría<?php echo swim_icon('chevron-down', 'swim-ico swim-pa-fold__ico'); ?></h2>
      <div class="swim-row swim-wrap">
        <span class="swim-pa-ratios__hint">Límites máximos de alumnos por slot en este periodo</span>
        <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--cyan swim-btn--sm" data-pa-save-ratios><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar ratios</button><?php endif; ?>
      </div>
    </div>
    <div class="swim-pa-pills">
      <?php foreach ($categories as $code => $c): ?>
        <div class="swim-pa-pill<?php echo $c['enabled'] ? '' : ' is-off'; ?>" data-pa-cat="<?php echo s($code); ?>" style="--c:<?php echo s($c['color_dot']); ?>">
          <span class="swim-pa-pill__dot"></span>
          <span class="swim-pa-pill__name" title="<?php echo s($c['label']); ?>"><?php echo s($c['label']); ?></span>
          <label class="swim-pa-pill__max">Max: <input type="number" min="1" max="20" value="<?php echo (int) $c['max']; ?>" data-pa-max aria-label="Máximo de <?php echo s($c['label']); ?>"<?php echo $dis; ?>></label>
          <label class="swim-pa-switch" title="Habilitada en el periodo"><input type="checkbox" data-pa-enabled<?php echo $c['enabled'] ? ' checked' : ''; ?><?php echo $dis; ?> aria-label="Habilitar <?php echo s($c['label']); ?>"><span></span></label>
        </div>
      <?php endforeach; ?>
      <?php if (!$categories): ?><p class="swim-pa-ratios__hint">No hay categorías activas en el catálogo. Crea una abajo.</p><?php endif; ?>
    </div>
  </section>

  <!-- Días no lectivos (festivos y cierres) del periodo -->
  <?php
  $cdReady = $period && array_key_exists('closed_dates_json', $period);
  $cdList = [];
  if ($cdReady) {
      foreach (swim_period_closed_dates($period) as $cdDate => $cdReason) {
          $cdList[] = ['date' => $cdDate, 'reason' => $cdReason];
      }
  }
  ?>
  <?php if ($period): ?>
  <section class="swim-card swim-pa-gap swim-pa-cd swim-pa-fold is-folded" aria-labelledby="swim-pa-h-closed" data-pa-cd data-pa-fold="closed">
    <div class="swim-row swim-between swim-wrap swim-pa-fold__head">
      <div>
        <h2 class="swim-card__title swim-pa-fold__t" id="swim-pa-h-closed" role="button" tabindex="0" aria-expanded="false" data-pa-fold-toggle><?php echo swim_icon('calendar'); ?> Días no lectivos (festivos y cierres) <span class="swim-badge" data-cd-count><?php echo count($cdList); ?></span><?php echo swim_icon('chevron-down', 'swim-ico swim-pa-fold__ico'); ?></h2>
        <p class="swim-pa-help" style="margin-top:4px">Días sin clase en <?php echo s($period['name']); ?>: el horario de uso diario y la asistencia no proyectan clases esos días.</p>
      </div>
      <?php if ($canEdit && $cdReady): ?>
        <button type="button" class="swim-btn swim-btn--soft swim-btn--sm" data-cd-national><?php echo swim_icon('star', 'swim-ico swim-ico--sm'); ?> Añadir festivos nacionales</button>
      <?php endif; ?>
    </div>
    <?php if (!$cdReady): ?>
      <div class="swim-pa-cd__warn"><?php echo swim_icon('alert', 'swim-ico swim-ico--sm'); ?> Falta aplicar la migración de festivos (000009) en la base de datos: los días no lectivos no se pueden guardar todavía.</div>
    <?php else: ?>
      <ul class="swim-pa-cd__list" data-cd-list></ul>
      <p class="swim-pa-help hidden" data-cd-empty>Sin días no lectivos en este periodo.</p>
      <?php if ($canEdit): ?>
        <div class="swim-row swim-wrap swim-pa-cd__add">
          <input type="date" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" min="<?php echo s((string) $period['starts_on']); ?>" max="<?php echo s((string) $period['ends_on']); ?>" data-cd-date aria-label="Fecha no lectiva">
          <input type="text" maxlength="80" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Motivo (p. ej. Puente, cierre por mantenimiento)" data-cd-reason aria-label="Motivo">
          <button type="button" class="swim-btn swim-btn--soft swim-btn--sm" data-cd-add><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Añadir</button>
          <button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-cd-save><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar días no lectivos</button>
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <style>
      [data-swim-view="parametros"] .swim-pa-cd__warn{margin-top:12px;display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:12px;background:var(--sw-y-50);border:1px solid var(--sw-y-100);color:var(--sw-y-700);font-size:12px;font-weight:600}
      [data-swim-view="parametros"] .swim-pa-cd__list{list-style:none;margin:12px 0 0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px}
      [data-swim-view="parametros"] .swim-pa-cd__list li{display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid var(--sw-n-200);border-radius:12px;background:var(--sw-n-50);font-size:12px;min-width:0}
      [data-swim-view="parametros"] .swim-pa-cd__d{flex:none;font-weight:800;color:var(--sw-n-900);font-variant-numeric:tabular-nums}
      [data-swim-view="parametros"] .swim-pa-cd__w{flex:none;font-size:10px;font-weight:700;color:var(--sw-n-500);text-transform:uppercase}
      [data-swim-view="parametros"] .swim-pa-cd__r{flex:1;min-width:0;color:var(--sw-n-600);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
      [data-swim-view="parametros"] .swim-pa-cd__add{margin-top:12px;gap:8px}
      [data-swim-view="parametros"] .swim-pa-cd__add input[type=date]{width:170px}
      [data-swim-view="parametros"] .swim-pa-cd__add input[type=text]{flex:1;min-width:180px;width:auto}
    </style>
    <?php if ($cdReady): ?>
    <script data-fragment-script="swim-parametros-closed">
    (function () {
      var root = document.querySelector('[data-swim-view="parametros"]'); if (!root || !window.SwimUI) return;
      var card = root.querySelector('[data-pa-cd]'); if (!card) return;
      var CD = <?php echo swim_js(['period_id' => (int) $period['id'], 'from' => (string) $period['starts_on'], 'to' => (string) $period['ends_on'], 'list' => $cdList, 'canEdit' => $canEdit]); ?>;
      var list = CD.list.slice(), esc = SwimUI.esc;
      var wd = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
      var ul = card.querySelector('[data-cd-list]'), empty = card.querySelector('[data-cd-empty]'), badge = card.querySelector('[data-cd-count]');
      function fmt(d) { var p = d.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
      function render() {
        list.sort(function (a, b) { return a.date < b.date ? -1 : a.date > b.date ? 1 : 0; });
        ul.innerHTML = list.map(function (it, i) {
          var day = wd[new Date(it.date + 'T12:00:00').getDay()];
          return '<li><span class="swim-pa-cd__d">' + fmt(it.date) + '</span><span class="swim-pa-cd__w">' + day + '</span><span class="swim-pa-cd__r" title="' + esc(it.reason || '') + '">' + esc(it.reason || 'Sin motivo') + '</span>'
            + (CD.canEdit ? '<button type="button" class="swim-x" data-cd-del="' + i + '" aria-label="Quitar ' + fmt(it.date) + '"><?php echo str_replace("'", "\\'", swim_icon('x', 'swim-ico swim-ico--sm')); ?></button>' : '') + '</li>';
        }).join('');
        empty.classList.toggle('hidden', list.length > 0);
        badge.textContent = list.length;
      }
      function add(date, reason) {
        if (!date || date < CD.from || date > CD.to) return false;
        for (var i = 0; i < list.length; i++) { if (list[i].date === date) { if (reason) list[i].reason = reason; return false; } }
        list.push({ date: date, reason: reason || '' }); return true;
      }
      render();
      if (!CD.canEdit) return;
      card.addEventListener('click', function (e) {
        var del = e.target.closest('[data-cd-del]');
        if (del) { list.splice(parseInt(del.getAttribute('data-cd-del'), 10), 1); render(); return; }
        if (e.target.closest('[data-cd-add]')) {
          var d = card.querySelector('[data-cd-date]').value, r = card.querySelector('[data-cd-reason]').value.trim();
          if (!d) { SwimUI.toast('Elige la fecha.', 'error'); return; }
          if (d < CD.from || d > CD.to) { SwimUI.toast('La fecha está fuera del periodo (' + fmt(CD.from) + ' – ' + fmt(CD.to) + ').', 'error'); return; }
          add(d, r); render(); card.querySelector('[data-cd-date]').value = ''; card.querySelector('[data-cd-reason]').value = ''; return;
        }
        if (e.target.closest('[data-cd-national]')) {
          var fixed = [['11-01', 'Todos los Santos'], ['12-06', 'Día de la Constitución'], ['12-08', 'Inmaculada Concepción'], ['12-25', 'Navidad'], ['01-01', 'Año Nuevo'], ['01-06', 'Epifanía del Señor']];
          var y0 = parseInt(CD.from.slice(0, 4), 10), y1 = parseInt(CD.to.slice(0, 4), 10), n = 0;
          for (var y = y0; y <= y1; y++) { fixed.forEach(function (f) { if (add(y + '-' + f[0], f[1])) n++; }); }
          render();
          SwimUI.toast(n ? n + ' festivos nacionales añadidos. Pulsa «Guardar días no lectivos».' : 'No hay festivos nacionales nuevos dentro del periodo.', n ? 'success' : 'info');
          return;
        }
        var save = e.target.closest('[data-cd-save]');
        if (save) {
          save.disabled = true;
          SwimUI.post('natacion_parametros', 'par_closed_dates', { period_id: CD.period_id, dates: JSON.stringify(list) }).then(function (r) { save.disabled = false; SwimUI.handle(r); });
        }
      });
    })();
    </script>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <!-- Catálogo global de categorías -->
  <section class="swim-card swim-card--flush swim-pa-gap swim-pa-fold is-folded" aria-labelledby="swim-pa-h-catalog" data-pa-fold="catalog">
    <div class="swim-card__head swim-pa-fold__head">
      <div>
        <h2 class="swim-card__title swim-pa-fold__t" id="swim-pa-h-catalog" role="button" tabindex="0" aria-expanded="false" data-pa-fold-toggle><?php echo swim_icon('database'); ?> Catálogo de categorías <span class="swim-badge"><?php echo count($catalogAll ?? []); ?></span><?php echo swim_icon('chevron-down', 'swim-ico swim-pa-fold__ico'); ?></h2>
        <p class="swim-pa-help" style="margin:2px 0 0">Común a todos los periodos. La edad (en meses) sirve para proponer la categoría al importar de la DB.</p>
      </div>
      <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--sm" data-swim-open="swim-pa-newcat"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Nueva categoría</button><?php endif; ?>
    </div>
    <div class="swim-pa-catlist">
      <div class="swim-pa-catrow swim-pa-catrow--head" aria-hidden="true">
        <span>Etiqueta</span><span>Colores</span><span>Edad mín. (meses)</span><span>Edad máx. (meses)</span><span>Cupo</span><span>Activa</span><span></span>
      </div>
      <?php foreach ($catalogAll as $c): $code = (string) $c['code']; ?>
        <form hx-boost="false" class="swim-pa-catrow<?php echo (int) $c['is_active'] === 1 ? '' : ' is-off'; ?>" data-pa-catform="<?php echo s($code); ?>" autocomplete="off">
          <span class="swim-pa-catrow__label">
            <span class="swim-cat" style="--c:<?php echo s($c['color_dot']); ?>;--ct:<?php echo s($c['color_text']); ?>"><i></i><span data-pa-catpreview><?php echo s($c['label']); ?></span></span>
            <input name="label" class="<?php echo s($fieldSm); ?>" value="<?php echo s($c['label']); ?>" maxlength="60" aria-label="Etiqueta"<?php echo $dis; ?>>
            <code class="swim-pa-code"><?php echo s($code); ?></code>
          </span>
          <span class="swim-pa-colors"><span class="swim-pa-cf__l">Colores</span>
            <label title="Color del punto"><input type="color" name="color_dot" value="<?php echo s($c['color_dot']); ?>"<?php echo $dis; ?>></label>
            <label title="Color del texto"><input type="color" name="color_text" value="<?php echo s($c['color_text']); ?>"<?php echo $dis; ?>></label>
          </span>
          <label class="swim-pa-cf"><span class="swim-pa-cf__l">Edad mín. (meses)</span><input type="number" min="0" max="1200" name="min_age_months" class="<?php echo s($fieldSm); ?>" value="<?php echo $c['min_age_months'] !== null ? (int) $c['min_age_months'] : ''; ?>" placeholder="—" aria-label="Edad mínima en meses"<?php echo $dis; ?>></label>
          <label class="swim-pa-cf"><span class="swim-pa-cf__l">Edad máx. (meses)</span><input type="number" min="0" max="1200" name="max_age_months" class="<?php echo s($fieldSm); ?>" value="<?php echo $c['max_age_months'] !== null ? (int) $c['max_age_months'] : ''; ?>" placeholder="—" aria-label="Edad máxima en meses"<?php echo $dis; ?>></label>
          <label class="swim-pa-cf"><span class="swim-pa-cf__l">Cupo</span><input type="number" min="1" max="20" name="max_per_slot" class="<?php echo s($fieldSm); ?>" value="<?php echo (int) $c['max_per_slot']; ?>" aria-label="Cupo por defecto"<?php echo $dis; ?>></label>
          <label class="swim-pa-switch swim-pa-switch--light swim-pa-cfsw"><span class="swim-pa-cf__l">Activa</span><input type="checkbox" name="is_active" value="1"<?php echo (int) $c['is_active'] === 1 ? ' checked' : ''; ?><?php echo $dis; ?> aria-label="Categoría activa"><span></span></label>
          <span><?php if ($canEdit): ?><button type="submit" class="swim-btn swim-btn--ghost swim-btn--xs" data-pa-catsave>Guardar</button><?php endif; ?></span>
        </form>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Profesorado del periodo -->
  <section class="swim-card swim-card--flush swim-pa-gap swim-pa-fold is-folded" aria-labelledby="swim-pa-h-teachers" data-pa-fold="teachers">
    <div class="swim-card__head swim-wrap swim-pa-fold__head">
      <div>
        <h2 class="swim-card__title swim-pa-fold__t" id="swim-pa-h-teachers" role="button" tabindex="0" aria-expanded="false" data-pa-fold-toggle><?php echo swim_icon('users'); ?> Profesorado del periodo <span class="swim-badge"><?php echo count($teachers); ?></span><?php echo swim_icon('chevron-down', 'swim-ico swim-pa-fold__ico'); ?></h2>
        <p class="swim-pa-help" style="margin:2px 0 0">Por día: si trabaja, su franja de disponibilidad y turnos ☀ mañana / 🌙 tarde.</p>
      </div>
      <?php if ($canEdit): ?><button type="button" class="swim-btn" data-pa-add-teacher><?php echo swim_icon('plus'); ?> Profesor</button><?php endif; ?>
    </div>
    <div class="swim-pa-notice" role="note"><?php echo swim_icon('alert', 'swim-ico swim-ico--sm'); ?> Cambiar las horas o los días de un profesor recalcula su horario curso de ese día: las franjas se encadenan desde la nueva hora de inicio y se rellenan con franjas vacías hasta la de fin.</div>
    <?php if (!$teachers): ?>
      <div class="swim-empty" style="margin:16px">
        Este periodo aún no tiene profesorado.
        <?php if ($canEdit): ?><br><br><button type="button" class="swim-btn swim-btn--sm" data-pa-add-teacher><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Añadir profesor</button><?php if (count($periods) > 1): ?> o <button type="button" class="swim-btn swim-btn--indigo swim-btn--sm" data-swim-open="swim-pa-copy"><?php echo swim_icon('layers', 'swim-ico swim-ico--sm'); ?> copiarlo de otro periodo</button><?php endif; ?><?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="swim-pa-teachers">
      <?php foreach ($teachers as $t): $uid = $t['user_id']; $l = $load[$uid] ?? ['course' => 0, 'cribado' => 0]; $isTemp = $t['contract_from'] || $t['contract_until']; ?>
        <article class="swim-pa-teacher" data-pa-teacher="<?php echo $uid; ?>" style="--av:<?php echo s($t['color']); ?>">
          <div class="swim-pa-teacher__who">
            <span class="swim-avatar" style="--av:<?php echo s($t['color']); ?>"><?php echo s($t['initials']); ?></span>
            <div class="swim-grow">
              <div class="swim-row swim-wrap" style="gap:6px">
                <b class="swim-pa-teacher__name"><?php echo s($t['name']); ?></b>
                <?php if ($isTemp): ?><span class="swim-badge swim-badge--amber" title="Contrato temporal: <?php echo s($fmt($t['contract_from'])); ?> → <?php echo s($fmt($t['contract_until'])); ?>">Temp</span><?php endif; ?>
              </div>
              <div class="swim-xs swim-muted"><?php echo s($t['role']); ?><?php if ($isTemp): ?> · <?php echo s($fmt($t['contract_from'])); ?> → <?php echo s($fmt($t['contract_until'])); ?><?php endif; ?></div>
              <div class="swim-pa-chips">
                <?php foreach ($t['specialties'] as $code): echo swim_category_chip($catalog, $code); endforeach; ?>
                <?php if (!$t['specialties']): ?><span class="swim-xs swim-muted">Todas las categorías</span><?php endif; ?>
              </div>
              <div class="swim-xs swim-muted swim-pa-teacher__load"><?php echo (int) $l['course']; ?> alumnos en horario curso · <?php echo (int) $l['cribado']; ?> en cribado</div>
            </div>
          </div>
          <div class="swim-pa-days">
            <?php foreach ($dayNames as $d => $dn):
                $lect = in_array($d, $period['weekdays_list'], true);
                $cfg = $t['days'][$d] ?? ['is_active' => false, 'start_time' => $d === 'S' ? '09:00' : '16:00', 'end_time' => $d === 'S' ? '13:00' : '21:00', 'shift_morning' => false, 'shift_afternoon' => false];
                $on = $lect && $cfg['is_active']; ?>
              <div class="swim-pa-day<?php echo $on ? '' : ' is-off'; ?><?php echo $lect ? '' : ' is-nolect'; ?>" data-pa-day="<?php echo $d; ?>">
                <label class="swim-pa-day__head" title="<?php echo s($dn); ?>">
                  <input type="checkbox" data-f="is_active"<?php echo $on ? ' checked' : ''; ?><?php echo ($lect && $canEdit) ? '' : ' disabled'; ?>>
                  <span class="swim-pa-day__l"><?php echo $d; ?></span>
                  <span class="swim-pa-day__st"><?php echo $lect ? ($on ? 'Trabaja' : 'Libre') : 'No lectivo'; ?></span>
                </label>
                <div class="swim-pa-day__times">
                  <input type="time" data-f="start_time" class="<?php echo s($fieldSm); ?> swim-pa-time" value="<?php echo s($cfg['start_time']); ?>" aria-label="<?php echo s($dn); ?>: inicio"<?php echo ($lect && $canEdit) ? '' : ' disabled'; ?>>
                  <input type="time" data-f="end_time" class="<?php echo s($fieldSm); ?> swim-pa-time" value="<?php echo s($cfg['end_time']); ?>" aria-label="<?php echo s($dn); ?>: fin"<?php echo ($lect && $canEdit) ? '' : ' disabled'; ?>>
                </div>
                <div class="swim-pa-day__shifts">
                  <label class="swim-pa-shift" title="Turno de mañana"><input type="checkbox" data-f="shift_morning"<?php echo $cfg['shift_morning'] ? ' checked' : ''; ?><?php echo ($lect && $canEdit) ? '' : ' disabled'; ?>><span>☀</span></label>
                  <label class="swim-pa-shift" title="Turno de tarde"><input type="checkbox" data-f="shift_afternoon"<?php echo $cfg['shift_afternoon'] ? ' checked' : ''; ?><?php echo ($lect && $canEdit) ? '' : ' disabled'; ?>><span>🌙</span></label>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <?php
            $wkAll = $wkOverrides[$uid] ?? [];
            $wkNext = array_filter($wkAll, static fn($w) => $w >= $wkThis, ARRAY_FILTER_USE_KEY);
            $wkPast = count($wkAll) - count($wkNext);
          ?>
          <div class="swim-pa-weeks">
            <div class="swim-pa-weeks__head">
              <span class="swim-pa-weeks__t"><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?> Cambios por semana<?php if ($wkNext): ?> <span class="swim-badge swim-badge--amber"><?php echo count($wkNext); ?></span><?php endif; ?></span>
              <span class="swim-xs swim-muted">Solo cambian esa semana; el horario de arriba es el base del periodo.</span>
              <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--ghost swim-btn--xs swim-pa-weeks__add" data-wk-open data-wk-user="<?php echo $uid; ?>" data-wk-week="<?php echo s($wkDefault); ?>"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Cambio de una semana</button><?php endif; ?>
            </div>
            <?php if ($wkNext): ?>
            <div class="swim-wk-list">
              <?php foreach ($wkNext as $wkStart => $wkDays): ?>
                <div class="swim-wk-item">
                  <span class="swim-wk-item__w">Semana <?php echo s(swim_wk_label($wkStart, true)); ?><?php echo $wkStart === $wkThis ? ' · esta semana' : ''; ?></span>
                  <span class="swim-wk-item__d"><?php echo s(swim_wk_summary($wkDays)); ?><?php $wkNotes = array_filter(array_map(static fn($o) => $o['n'], $wkDays)); echo $wkNotes ? ' · <span class="swim-muted">' . s(implode(' · ', array_unique($wkNotes))) . '</span>' : ''; ?></span>
                  <button type="button" class="swim-btn swim-btn--ghost swim-btn--xs" data-wk-open data-wk-user="<?php echo $uid; ?>" data-wk-week="<?php echo s($wkStart); ?>"><?php echo swim_icon('edit', 'swim-ico swim-ico--sm'); ?> <?php echo $canEdit ? 'Editar' : 'Ver'; ?></button>
                  <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--ghost swim-btn--xs swim-pa-danger" data-wk-remove data-wk-user="<?php echo $uid; ?>" data-wk-week="<?php echo s($wkStart); ?>"><?php echo swim_icon('trash', 'swim-ico swim-ico--sm'); ?> Quitar</button><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
              <p class="swim-xs swim-muted swim-pa-weeks__none">Sin cambios: trabaja con su horario base todas las semanas.</p>
            <?php endif; ?>
            <?php if ($wkPast > 0): ?><p class="swim-xs swim-muted swim-pa-weeks__none"><?php echo $wkPast === 1 ? '1 semana pasada con cambios.' : $wkPast . ' semanas pasadas con cambios.'; ?></p><?php endif; ?>
          </div>
          <?php if ($canEdit): ?>
          <div class="swim-pa-teacher__actions">
            <button type="button" class="swim-btn swim-btn--emerald swim-btn--sm hidden" data-pa-save-days><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar horario</button>
            <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm hidden" data-pa-undo-days>Descartar</button>
            <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-btn--icon" data-pa-edit-teacher title="Editar profesor" aria-label="Editar <?php echo s($t['name']); ?>"><?php echo swim_icon('edit', 'swim-ico swim-ico--sm'); ?></button>
            <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-btn--icon swim-pa-danger" data-pa-remove-teacher title="Quitar del periodo" aria-label="Quitar a <?php echo s($t['name']); ?> del periodo"><?php echo swim_icon('trash', 'swim-ico swim-ico--sm'); ?></button>
          </div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($teachers): ?>
    <div class="swim-pa-next">
      Siguiente paso:
      <a class="swim-btn swim-btn--link" <?php echo swim_nav_attrs(swim_view_url('natacion_cribado', ['period_id' => $pid])); ?>>Cribado <?php echo swim_icon('arrow-right', 'swim-ico swim-ico--sm'); ?></a>
      <a class="swim-btn swim-btn--link" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_curso', ['period_id' => $pid])); ?>>Horario curso <?php echo swim_icon('arrow-right', 'swim-ico swim-ico--sm'); ?></a>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

<?php if ($period && $teachers): echo swim_wk_block($pdo, ['view' => 'parametros', 'viewId' => 'natacion_parametros', 'action' => 'par_week_override', 'period' => $period, 'teachers' => $teachers, 'week' => $wkDefault, 'canEdit' => $canEdit, 'overrides' => $wkOverrides]); endif; ?>

  <?php if ($canEdit): ?>
  <!-- Modal: nuevo periodo -->
  <div class="swim-modal hidden" data-swim-modal="swim-pa-newperiod" role="dialog" aria-modal="true" aria-labelledby="swim-pa-np-t">
    <form hx-boost="false" class="swim-modal__box" data-pa-form="newperiod" autocomplete="off">
      <div class="swim-modal__head swim-pa-mhead"><h3 class="swim-modal__title" id="swim-pa-np-t">Nuevo periodo</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <div class="swim-modal__body swim-form">
        <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-np-name">Nombre *</label><input id="swim-pa-np-name" name="name" class="<?php echo s($fieldSm); ?>" placeholder="ej. Intensivo 1 · 2ª quincena de junio" maxlength="120" required></div>
        <div>
          <span class="<?php echo s($labelCls); ?>">Tipo</span>
          <div class="swim-seg" role="radiogroup" aria-label="Tipo">
            <label class="swim-seg__b swim-pa-segopt"><input type="radio" name="kind" value="curso">Curso</label>
            <label class="swim-seg__b swim-pa-segopt is-active"><input type="radio" name="kind" value="intensivo" checked>Intensivo</label>
          </div>
          <p class="swim-pa-help">Curso: L-S. Intensivo: L-J. Podrás cambiar los días y el resto de parámetros después.</p>
        </div>
        <div class="swim-form swim-form-2">
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-np-s">Inicio *</label><input id="swim-pa-np-s" type="date" name="starts_on" class="<?php echo s($fieldSm); ?>" required></div>
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-np-e">Fin *</label><input id="swim-pa-np-e" type="date" name="ends_on" class="<?php echo s($fieldSm); ?>" required></div>
        </div>
        <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-np-st">Estado</label>
          <select id="swim-pa-np-st" name="status" class="<?php echo s($selectSm); ?>"><option value="borrador" selected>Borrador</option><option value="activo">Activo</option></select></div>
      </div>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button><button type="submit" class="swim-btn swim-btn--emerald">Crear periodo</button></div>
    </form>
  </div>

  <!-- Modal: nueva categoría -->
  <div class="swim-modal hidden" data-swim-modal="swim-pa-newcat" role="dialog" aria-modal="true" aria-labelledby="swim-pa-nc-t">
    <form hx-boost="false" class="swim-modal__box" data-pa-form="newcat" autocomplete="off">
      <div class="swim-modal__head swim-pa-mhead"><h3 class="swim-modal__title" id="swim-pa-nc-t">Nueva categoría</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <div class="swim-modal__body swim-form">
        <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-nc-l">Nombre *</label><input id="swim-pa-nc-l" name="label" class="<?php echo s($fieldSm); ?>" maxlength="60" placeholder="ej. Natación adaptada" required>
          <p class="swim-pa-help">Código interno: <code data-pa-codepreview>—</code> (se genera del nombre).</p></div>
        <div class="swim-form swim-form-2">
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-nc-d">Color del punto</label><input id="swim-pa-nc-d" type="color" name="color_dot" value="#0ea5e9" class="swim-pa-colorin"></div>
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-nc-t2">Color del texto</label><input id="swim-pa-nc-t2" type="color" name="color_text" value="#0369a1" class="swim-pa-colorin"></div>
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-nc-a">Edad mínima (meses)</label><input id="swim-pa-nc-a" type="number" min="0" max="1200" name="min_age_months" class="<?php echo s($fieldSm); ?>"></div>
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-nc-b">Edad máxima (meses)</label><input id="swim-pa-nc-b" type="number" min="0" max="1200" name="max_age_months" class="<?php echo s($fieldSm); ?>"></div>
          <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-nc-m">Cupo por defecto</label><input id="swim-pa-nc-m" type="number" min="1" max="20" name="max_per_slot" value="4" class="<?php echo s($fieldSm); ?>"></div>
        </div>
      </div>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button><button type="submit" class="swim-btn swim-btn--emerald">Crear categoría</button></div>
    </form>
  </div>

  <?php if ($period): ?>
  <!-- Modal: añadir / editar profesor (prototipo Vercel) -->
  <div class="swim-modal hidden" data-swim-modal="swim-pa-teacher" role="dialog" aria-modal="true" aria-labelledby="swim-pa-tm-t">
    <form hx-boost="false" class="swim-modal__box swim-pa-tmodal" data-pa-form="teacher" autocomplete="off">
      <div class="swim-pa-tmodal__head">
        <h3 id="swim-pa-tm-t" data-pa-tm-title>Añadir profesor</h3>
        <button type="button" class="swim-pa-tmodal__x" data-swim-close aria-label="Cerrar">✕</button>
      </div>
      <div class="swim-modal__body swim-pa-tmodal__body">
        <input type="hidden" name="edit_user_id" value="">
        <div>
          <label class="swim-pa-tlabel" for="swim-pa-tm-user">Usuario del CRM *</label>
          <select id="swim-pa-tm-user" name="user_id" class="<?php echo s($selectSm); ?>" required>
            <option value="">Elige el usuario del profesor…</option>
            <?php $inPeriod = array_flip(array_map(static fn($t) => $t['user_id'], $teachers)); foreach ($users as $u): ?>
              <option value="<?php echo (int) $u['id']; ?>" data-in="<?php echo isset($inPeriod[(int) $u['id']]) ? '1' : '0'; ?>"><?php echo s($u['name']); ?><?php echo isset($inPeriod[(int) $u['id']]) ? ' (ya en el periodo)' : ''; ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="swim-pa-tlabel" for="swim-pa-tm-role">Rol / Cargo</label>
          <input id="swim-pa-tm-role" name="role_label" class="<?php echo s($fieldSm); ?>" maxlength="60" placeholder="ej. Coordinador (opcional)">
        </div>
        <div>
          <span class="swim-pa-tlabel">Categorías habilitadas *</span>
          <div class="swim-pick swim-pa-tcats">
            <?php foreach ($catalog as $code => $c): ?>
              <label><input type="checkbox" name="specialties" value="<?php echo s($code); ?>"><span class="swim-cat" style="--c:<?php echo s($c['color_dot']); ?>;--ct:<?php echo s($c['color_text']); ?>"><?php echo s($c['label']); ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div>
          <span class="swim-pa-tlabel">Color</span>
          <div class="swim-pick swim-pa-swatches">
            <?php foreach ($palette as $i => $hex): ?>
              <label title="<?php echo s($hex); ?>"><input type="radio" name="color_hex" value="<?php echo s($hex); ?>"<?php echo $i === 0 ? ' checked' : ''; ?>><span class="swim-swatch" style="--c:<?php echo s($hex); ?>"></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="swim-form swim-form-2">
          <div><label class="swim-pa-tlabel" for="swim-pa-tm-cf">Contrato desde</label><input id="swim-pa-tm-cf" type="date" name="contract_from" class="<?php echo s($fieldSm); ?>"></div>
          <div><label class="swim-pa-tlabel" for="swim-pa-tm-cu">Contrato hasta</label><input id="swim-pa-tm-cu" type="date" name="contract_until" class="<?php echo s($fieldSm); ?>"></div>
        </div>
        <p class="swim-pa-help" style="margin-top:-6px">Solo para contratos temporales (aparece la insignia «Temp»). Déjalo vacío si es fijo.</p>
        <div>
          <label class="swim-pa-tlabel" for="swim-pa-tm-notes">Observaciones</label>
          <textarea id="swim-pa-tm-notes" name="notes" rows="2" class="<?php echo s(swim_field_classes('textarea', 'sm')); ?>" maxlength="1000"></textarea>
        </div>
        <p class="swim-pa-help" data-pa-tm-hint>Se creará trabajando todos los días lectivos del periodo (16:00-21:00; sábado 09:00-13:00). Ajusta después sus días y horas en la tarjeta.</p>
        <button type="submit" class="swim-pa-tsubmit" data-pa-tm-submit>Añadir profesor</button>
      </div>
    </form>
  </div>

  <!-- Modal: copiar configuración -->
  <div class="swim-modal hidden" data-swim-modal="swim-pa-copy" role="dialog" aria-modal="true" aria-labelledby="swim-pa-cp-t">
    <form hx-boost="false" class="swim-modal__box" data-pa-form="copy" autocomplete="off">
      <div class="swim-modal__head swim-pa-mhead"><h3 class="swim-modal__title" id="swim-pa-cp-t">Copiar configuración a otro periodo</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <div class="swim-modal__body swim-form">
        <p class="swim-small swim-muted" style="margin:0">Desde <b><?php echo s($period['name']); ?></b>. Los profesores harán los mismos días y horas en el destino (solo sus días lectivos). No se copian alumnos.</p>
        <div><label class="<?php echo s($labelCls); ?>" for="swim-pa-cp-to">Periodo de destino *</label>
          <select id="swim-pa-cp-to" name="target_period_id" class="<?php echo s($selectSm); ?>" required>
            <?php foreach ($periods as $p): if ((int) $p['id'] === $pid) { continue; } ?>
              <option value="<?php echo (int) $p['id']; ?>"<?php echo $p['status'] === 'cerrado' ? ' disabled' : ''; ?>><?php echo s($p['name']); ?> (<?php echo s($statusLabel[$p['status']] ?? $p['status']); ?>)</option>
            <?php endforeach; ?>
          </select></div>
        <div>
          <span class="<?php echo s($labelCls); ?>">Qué copiar</span>
          <div class="swim-pa-checks">
            <label class="swim-check"><input type="checkbox" name="parts" value="teachers" checked> Profesores y sus días (horas y turnos)</label>
            <label class="swim-check"><input type="checkbox" name="parts" value="categories" checked> Ratios de categorías</label>
            <label class="swim-check"><input type="checkbox" name="parts" value="center_slots" checked> Franjas maestras</label>
          </div>
        </div>
        <div>
          <span class="<?php echo s($labelCls); ?>">Si el destino ya tiene configuración</span>
          <div class="swim-pa-checks">
            <label class="swim-check"><input type="radio" name="mode" value="merge" checked> Solo añadir lo que falte</label>
            <label class="swim-check"><input type="radio" name="mode" value="overwrite"> Sobrescribir con lo de este periodo</label>
          </div>
        </div>
      </div>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button><button type="submit" class="swim-btn swim-btn--indigo"><?php echo swim_icon('layers', 'swim-ico swim-ico--sm'); ?> Copiar</button></div>
    </form>
  </div>
  <?php endif; ?>
  <?php endif; ?>

<style>
[data-swim-view="parametros"] .swim-pa-gap{margin-top:16px}
[data-swim-view="parametros"] .swim-pa-fold__t{cursor:pointer;user-select:none;display:inline-flex;align-items:center;gap:6px}
[data-swim-view="parametros"] .swim-pa-fold__t:hover{color:var(--sw-a-700)}
[data-swim-view="parametros"] .swim-pa-fold__t:focus-visible{outline:2px solid var(--sw-a-500);outline-offset:3px;border-radius:6px}
[data-swim-view="parametros"] .swim-pa-fold__ico{width:16px;height:16px;color:var(--sw-n-500);transition:transform .15s}
[data-swim-view="parametros"] .swim-pa-fold:not(.is-folded) .swim-pa-fold__ico{transform:rotate(180deg)}
[data-swim-view="parametros"] .swim-pa-fold.is-folded>:not(.swim-pa-fold__head){display:none!important}
[data-swim-view="parametros"] .swim-pa-fold.is-folded .swim-pa-fold__head .swim-pa-help{display:none}
[data-swim-view="parametros"] .swim-pa-fold.is-folded .swim-pa-fold__head{margin-bottom:0;border-bottom:0}
[data-swim-view="parametros"] .swim-pa-ratios .swim-pa-fold__ico{color:var(--sw-n-400)}
[data-swim-view="parametros"] .swim-pa-ratios .swim-pa-fold__t:hover{color:var(--sw-n-50)}
[data-swim-view="parametros"] .swim-pa-top{justify-content:space-between}
[data-swim-view="parametros"] .swim-pa-stats{display:flex;gap:18px;flex-wrap:wrap;align-items:center;flex:1 1 auto;justify-content:center}
[data-swim-view="parametros"] .swim-pa-top__actions{justify-content:flex-end}
[data-swim-view="parametros"] .swim-pa-periodbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:var(--sw-card);border:1px solid var(--s200);border-radius:14px;padding:8px 10px}
[data-swim-view="parametros"] .swim-pa-sdot{width:8px;height:8px;border-radius:99px;background:var(--s300);display:inline-block}
[data-swim-view="parametros"] .swim-pa-sdot--activo{background:var(--e500)}[data-swim-view="parametros"] .swim-pa-sdot--borrador{background:var(--a500)}[data-swim-view="parametros"] .swim-pa-sdot--cerrado{background:var(--s500)}
[data-swim-view="parametros"] .swim-pa-periodmeta{gap:10px}
[data-swim-view="parametros"] .swim-pa-wd{display:inline-flex;gap:3px}
[data-swim-view="parametros"] .swim-pa-wd b{width:22px;height:22px;border-radius:7px;display:inline-grid;place-items:center;font-size:11px;font-weight:800;background:var(--s100);color:var(--s400)}
[data-swim-view="parametros"] .swim-pa-wd b.is-on{background:var(--s900);color:var(--sw-on)}
[data-swim-view="parametros"] .swim-pa-grid{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(0,1fr);gap:16px;align-items:start}
[data-swim-view="parametros"] .swim-pa-cardhead{margin-bottom:14px}
[data-swim-view="parametros"] .swim-pa-form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px 16px}
[data-swim-view="parametros"] .swim-pa-f{min-width:0}
[data-swim-view="parametros"] .swim-pa-f--wide{grid-column:1/-1}
[data-swim-view="parametros"] .swim-pa-f:first-child{grid-column:span 2}
[data-swim-view="parametros"] .swim-pa-help{font-size:11px;color:var(--s500);margin:4px 0 0;line-height:1.4}
[data-swim-view="parametros"] .swim-pa-segopt input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="parametros"] .swim-pa-daypick{display:flex;gap:6px;flex-wrap:wrap}
[data-swim-view="parametros"] .swim-pa-daypick label{cursor:pointer}
[data-swim-view="parametros"] .swim-pa-daypick input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="parametros"] .swim-pa-daypick span{width:38px;height:34px;border-radius:10px;display:inline-grid;place-items:center;font-weight:900;font-size:13px;border:1px solid var(--s200);background:var(--sw-card);color:var(--s500);transition:all .15s}
[data-swim-view="parametros"] .swim-pa-daypick input:checked+span{background:var(--s900);border-color:var(--s900);color:var(--sw-on)}
[data-swim-view="parametros"] .swim-pa-daypick input:focus-visible+span{outline:2px solid var(--b500);outline-offset:2px}
[data-swim-view="parametros"] .swim-pa-unit{display:flex;align-items:center;gap:6px}
[data-swim-view="parametros"] .swim-pa-unit span{font-size:11px;color:var(--s500);font-weight:700}
[data-swim-view="parametros"] .swim-pa-rules{display:flex;flex-direction:column;gap:6px}
[data-swim-view="parametros"] .swim-pa-rule{display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:var(--s50);border:1px solid var(--s100);border-radius:12px;padding:6px 10px}
[data-swim-view="parametros"] .swim-pa-rule__n{min-width:26px;height:26px;border-radius:8px;background:var(--b100);color:var(--b700);font-weight:900;font-size:12px;display:inline-grid;place-items:center;padding:0 6px}
[data-swim-view="parametros"] .swim-pa-rule__t{font-size:12px;color:var(--s600);font-weight:600}
[data-swim-view="parametros"] .swim-pa-rule__arrow{color:var(--s400);font-weight:900}
[data-swim-view="parametros"] .swim-pa-num{width:76px!important;text-align:center}
[data-swim-view="parametros"] .swim-pa-formfoot{margin-top:4px;padding-top:14px;border-top:1px solid var(--s100)}
[data-swim-view="parametros"] .swim-pa-danger{color:var(--red600)!important}
[data-swim-view="parametros"] .swim-pa-danger:hover{background:var(--r50)!important}
[data-swim-view="parametros"] .swim-pa-slots{display:flex;flex-direction:column;gap:8px}
[data-swim-view="parametros"] .swim-pa-slot{display:flex;align-items:center;gap:8px;border:1px solid var(--s200);border-radius:12px;padding:8px 10px;background:var(--sw-card)}
[data-swim-view="parametros"] .swim-pa-slot.is-off{background:var(--s50);opacity:.7}
[data-swim-view="parametros"] .swim-pa-slot__dur{font-size:11px;font-weight:800;color:var(--b700);background:var(--b50);border-radius:999px;padding:2px 8px;white-space:nowrap}
[data-swim-view="parametros"] .swim-pa-time{width:108px!important;min-width:0}
[data-swim-view="parametros"] .swim-pa-usage{margin-top:16px;padding-top:14px;border-top:1px solid var(--s100)}
[data-swim-view="parametros"] .swim-pa-usage__grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
[data-swim-view="parametros"] .swim-pa-usage__grid div{background:var(--s50);border-radius:12px;padding:8px 10px}
[data-swim-view="parametros"] .swim-pa-usage__grid b{display:block;font-size:18px;font-weight:900;color:var(--s900)}
[data-swim-view="parametros"] .swim-pa-usage__grid span{font-size:11px;color:var(--s500)}
/* Interruptor */
[data-swim-view="parametros"] .swim-pa-switch{position:relative;display:inline-flex;cursor:pointer;flex:none}
[data-swim-view="parametros"] .swim-pa-switch input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="parametros"] .swim-pa-switch input+span{width:34px;height:20px;border-radius:999px;background:var(--sw-n-700);position:relative;transition:background .15s}
[data-swim-view="parametros"] .swim-pa-switch input+span::after{content:"";position:absolute;top:3px;left:3px;width:14px;height:14px;border-radius:99px;background:var(--sw-card);transition:transform .15s}
[data-swim-view="parametros"] .swim-pa-switch input:checked+span{background:var(--c,var(--sw-g-500))}
[data-swim-view="parametros"] .swim-pa-switch input:checked+span::after{transform:translateX(14px)}
[data-swim-view="parametros"] .swim-pa-switch input:focus-visible+span{outline:2px solid var(--sw-a-400);outline-offset:2px}
[data-swim-view="parametros"] .swim-pa-switch--light input+span{background:var(--s300)}
[data-swim-view="parametros"] .swim-pa-switch--light input:checked+span{background:var(--e500)}
/* Ratios · Gemini g3 */
[data-swim-view="parametros"] .swim-pa-ratios{background:var(--sw-n-900);border:1px solid var(--sw-n-800);border-radius:16px;padding:18px 20px;color:var(--sw-n-200)}
[data-swim-view="parametros"] .swim-pa-ratios__head h2{margin:0;font-size:13px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--sw-n-100);display:flex;align-items:center;gap:8px}
[data-swim-view="parametros"] .swim-pa-ratios__head h2 .swim-ico{color:var(--sw-a-400)}
[data-swim-view="parametros"] .swim-pa-ratios__hint{font-size:12px;color:var(--sw-n-400)}
[data-swim-view="parametros"] .swim-pa-pills{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin-top:16px}
[data-swim-view="parametros"] .swim-pa-pill{display:flex;align-items:center;gap:8px;min-width:0;border:1.5px solid var(--c);border-radius:10px;padding:8px 10px;background:color-mix(in srgb,var(--c) 7%,var(--sw-n-900))}
[data-swim-view="parametros"] .swim-pa-pill.is-off{border-color:var(--sw-n-700);background:var(--sw-n-900);opacity:.6}
[data-swim-view="parametros"] .swim-pa-pill__dot{width:10px;height:10px;border-radius:99px;background:var(--c);flex:none}
[data-swim-view="parametros"] .swim-pa-pill__name{flex:1 1 auto;min-width:0;font-size:12px;font-weight:700;color:var(--sw-n-100);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="parametros"] .swim-pa-pill__max{display:inline-flex;align-items:center;gap:2px;background:var(--sw-card);color:var(--c);border-radius:5px;padding:1px 2px 1px 6px;font-size:11px;font-weight:900;flex:none;filter:saturate(1.2)}
[data-swim-view="parametros"] .swim-pa-pill__max input{width:30px;border:0;background:transparent;color:inherit;font:inherit;padding:0;text-align:center;-moz-appearance:textfield;appearance:textfield}
[data-swim-view="parametros"] .swim-pa-pill__max input::-webkit-outer-spin-button,[data-swim-view="parametros"] .swim-pa-pill__max input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
[data-swim-view="parametros"] .swim-pa-pill__max input:focus{outline:2px solid var(--c);border-radius:3px}
/* Catálogo */
[data-swim-view="parametros"] .swim-pa-catlist{padding:6px 12px 12px}
[data-swim-view="parametros"] .swim-pa-catrow{display:grid;grid-template-columns:minmax(260px,2.2fr) 90px repeat(3,minmax(70px,.7fr)) 60px 80px;gap:10px;align-items:center;padding:8px 8px;border-bottom:1px solid var(--s100)}
[data-swim-view="parametros"] .swim-pa-catrow.is-off{opacity:.6}
[data-swim-view="parametros"] .swim-pa-catrow--head{font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--s500);font-weight:800;border-bottom:1px solid var(--s200)}
[data-swim-view="parametros"] .swim-pa-catrow__label{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:8px;align-items:center;min-width:0}
[data-swim-view="parametros"] .swim-pa-catrow__label .swim-cat{max-width:150px;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="parametros"] .swim-pa-code{font-size:10px;color:var(--s400);font-family:"Geist Mono",ui-monospace,monospace}
[data-swim-view="parametros"] .swim-pa-colors{display:flex;gap:6px}
[data-swim-view="parametros"] .swim-pa-colors input,[data-swim-view="parametros"] .swim-pa-colorin{width:34px;height:30px;border:1px solid var(--s200);border-radius:8px;padding:2px;background:var(--sw-card);cursor:pointer}
[data-swim-view="parametros"] .swim-pa-colorin{width:100%}
[data-swim-view="parametros"] .swim-pa-cf{display:block;min-width:0}
[data-swim-view="parametros"] .swim-pa-cf__l{display:none;font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--s500);margin-bottom:3px}
[data-swim-view="parametros"] .swim-pa-cfsw{align-items:center;gap:8px}

/* Profesorado */
[data-swim-view="parametros"] .swim-pa-notice{margin:12px 16px 0;display:flex;gap:8px;align-items:flex-start;background:var(--a50);border:1px solid var(--a100);color:var(--a700);border-radius:12px;padding:10px 12px;font-size:12px;font-weight:600}
[data-swim-view="parametros"] .swim-pa-teachers{display:flex;flex-direction:column;gap:10px;padding:14px 16px 16px}
[data-swim-view="parametros"] .swim-pa-teacher{display:grid;grid-template-columns:260px minmax(0,1fr) auto;gap:14px;align-items:center;border:1px solid var(--s200);border-left:5px solid var(--av);border-radius:14px;padding:12px 14px;background:var(--sw-card)}
[data-swim-view="parametros"] .swim-pa-teacher.is-dirty{box-shadow:0 0 0 2px color-mix(in srgb,var(--e500) 40%,transparent)}
[data-swim-view="parametros"] .swim-pa-teacher__who{display:flex;gap:10px;align-items:flex-start;min-width:0}
[data-swim-view="parametros"] .swim-pa-teacher__name{font-size:14px;color:var(--s900)}
[data-swim-view="parametros"] .swim-pa-teacher__load{margin-top:4px}
[data-swim-view="parametros"] .swim-pa-chips{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px}
[data-swim-view="parametros"] .swim-pa-chips .swim-cat{font-size:10px;padding:0 6px}
[data-swim-view="parametros"] .swim-pa-days{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:6px}
[data-swim-view="parametros"] .swim-pa-day{border:1px solid color-mix(in srgb,var(--av) 35%,var(--sw-card));background:color-mix(in srgb,var(--av) 6%,var(--sw-card));border-radius:12px;padding:6px;display:flex;flex-direction:column;gap:5px;min-width:0}
[data-swim-view="parametros"] .swim-pa-day.is-off{background:var(--s50);border-color:var(--s200)}
[data-swim-view="parametros"] .swim-pa-day.is-off .swim-pa-day__times,[data-swim-view="parametros"] .swim-pa-day.is-off .swim-pa-day__shifts{opacity:.45}
[data-swim-view="parametros"] .swim-pa-day.is-nolect{opacity:.5}
[data-swim-view="parametros"] .swim-pa-day__head{display:flex;align-items:center;gap:6px;cursor:pointer}
[data-swim-view="parametros"] .swim-pa-day__head input{width:14px;height:14px;accent-color:var(--av);flex:none}
[data-swim-view="parametros"] .swim-pa-day__l{font-weight:900;font-size:13px;color:var(--s900)}
[data-swim-view="parametros"] .swim-pa-day__st{font-size:10px;color:var(--s500);font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="parametros"] .swim-pa-day__times{display:flex;flex-direction:column;gap:4px}
[data-swim-view="parametros"] .swim-pa-day__times .swim-pa-time{width:100%!important;height:28px;font-size:12px;padding:0 6px}
[data-swim-view="parametros"] .swim-pa-day__shifts{display:flex;gap:4px}
[data-swim-view="parametros"] .swim-pa-shift{flex:1;cursor:pointer}
[data-swim-view="parametros"] .swim-pa-shift input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="parametros"] .swim-pa-shift span{display:block;text-align:center;font-size:12px;border-radius:8px;padding:2px 0;background:var(--s100);filter:grayscale(1);opacity:.55;border:1px solid transparent}
[data-swim-view="parametros"] .swim-pa-shift input:checked+span{background:var(--sw-card);filter:none;opacity:1;border-color:var(--s200);box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 8%,transparent)}
[data-swim-view="parametros"] .swim-pa-shift input:focus-visible+span{outline:2px solid var(--b500)}
[data-swim-view="parametros"] .swim-pa-weeks{grid-column:1/-1;order:9;border-top:1px dashed var(--s200);padding-top:10px;display:flex;flex-direction:column;gap:6px}
[data-swim-view="parametros"] .swim-pa-weeks__head{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
[data-swim-view="parametros"] .swim-pa-weeks__t{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:900;color:var(--sw-y-700)}
[data-swim-view="parametros"] .swim-pa-weeks__add{margin-left:auto}
[data-swim-view="parametros"] .swim-pa-weeks__none{margin:0}
[data-swim-view="parametros"] .swim-pa-teacher__actions{display:flex;flex-direction:column;gap:6px;align-items:flex-end}
[data-swim-view="parametros"] .swim-pa-next{padding:0 16px 16px;display:flex;gap:14px;align-items:center;flex-wrap:wrap;font-size:12px;color:var(--s500)}
/* Modales */
[data-swim-view="parametros"] .swim-pa-mhead{background:linear-gradient(90deg,var(--sw-n-900),var(--sw-n-800));border-radius:18px 18px 0 0}
[data-swim-view="parametros"] .swim-pa-mhead .swim-modal__title{color:var(--sw-on)}
[data-swim-view="parametros"] .swim-pa-mhead .swim-x{color:color-mix(in srgb,var(--sw-on) 60%,transparent)}
[data-swim-view="parametros"] .swim-pa-checks{display:flex;flex-direction:column;gap:8px}
[data-swim-view="parametros"] .swim-pa-tmodal{max-width:448px;overflow:hidden;border-radius:24px}
[data-swim-view="parametros"] .swim-pa-tmodal__head{display:flex;align-items:center;justify-content:space-between;padding:22px 24px;background:linear-gradient(90deg,var(--sw-n-800),var(--sw-n-700))}
[data-swim-view="parametros"] .swim-pa-tmodal__head h3{margin:0;color:var(--sw-on);font-weight:900;font-size:18px}
[data-swim-view="parametros"] .swim-pa-tmodal__x{border:0;background:transparent;color:color-mix(in srgb,var(--sw-on) 60%,transparent);font-weight:700;font-size:18px;cursor:pointer}
[data-swim-view="parametros"] .swim-pa-tmodal__x:hover{color:var(--sw-on)}
[data-swim-view="parametros"] .swim-pa-tmodal__body{padding:24px;display:flex;flex-direction:column;gap:16px}
[data-swim-view="parametros"] .swim-pa-tlabel{display:block;font-size:11px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--s500);margin-bottom:6px}
[data-swim-view="parametros"] .swim-pa-tcats .swim-cat{font-size:12px;padding:4px 10px;border-radius:999px;background:var(--sw-card)}
[data-swim-view="parametros"] .swim-pa-tcats .swim-cat i{display:none}
[data-swim-view="parametros"] .swim-pa-tcats input:checked+.swim-cat{background:color-mix(in srgb,var(--c) 14%,var(--sw-card));color:var(--ct);border-color:var(--c);box-shadow:0 0 0 1px var(--c)}
[data-swim-view="parametros"] .swim-pa-tcats input:focus-visible+.swim-cat,[data-swim-view="parametros"] .swim-pa-swatches input:focus-visible+.swim-swatch{outline:2px solid var(--b500);outline-offset:2px}
[data-swim-view="parametros"] .swim-pa-swatches{gap:8px}
[data-swim-view="parametros"] .swim-pa-swatches .swim-swatch{width:28px;height:28px;border:0;box-shadow:none;transition:transform .12s}
[data-swim-view="parametros"] .swim-pa-swatches label:hover .swim-swatch{transform:scale(1.1)}
[data-swim-view="parametros"] .swim-pa-swatches input:checked+.swim-swatch{transform:scale(1.25);box-shadow:0 0 0 2px var(--sw-card),0 0 0 4px var(--s400)}
[data-swim-view="parametros"] .swim-pa-tsubmit{width:100%;height:44px;border:0;border-radius:14px;font-weight:800;font-size:14px;color:var(--sw-on);background:var(--tc,var(--sw-a-500));cursor:pointer;transition:filter .15s}
[data-swim-view="parametros"] .swim-pa-tsubmit:hover{filter:brightness(1.08)}
[data-swim-view="parametros"] .swim-pa-tsubmit[disabled]{opacity:.45;cursor:not-allowed}
@media (max-width:1280px){
  [data-swim-view="parametros"] .swim-pa-grid{grid-template-columns:1fr}
  [data-swim-view="parametros"] .swim-pa-pills{grid-template-columns:repeat(3,minmax(0,1fr))}
  [data-swim-view="parametros"] .swim-pa-teacher{grid-template-columns:1fr;align-items:stretch}
  [data-swim-view="parametros"] .swim-pa-teacher__actions{flex-direction:row;justify-content:flex-end;flex-wrap:wrap}
}
@media (max-width:1100px){
  [data-swim-view="parametros"] .swim-pa-catrow{grid-template-columns:1fr 1fr 1fr;row-gap:8px}
  [data-swim-view="parametros"] .swim-pa-catrow__label{grid-column:1/-1}
  [data-swim-view="parametros"] .swim-pa-catrow--head{display:none}
  [data-swim-view="parametros"] .swim-pa-cf__l{display:block}
  [data-swim-view="parametros"] .swim-pa-colors{flex-wrap:wrap;align-items:center}
  [data-swim-view="parametros"] .swim-pa-colors .swim-pa-cf__l{width:100%}
  [data-swim-view="parametros"] .swim-pa-cfsw .swim-pa-cf__l{margin:0;order:2}
}
@media (max-width:720px){
  [data-swim-view="parametros"] .swim-pa-stats{justify-content:space-between;width:100%;gap:8px}
  [data-swim-view="parametros"] .swim-pa-stats .swim-stat{min-width:0;flex:1}
  [data-swim-view="parametros"] .swim-pa-top__actions{width:100%}
  [data-swim-view="parametros"] .swim-pa-top__actions .swim-btn{flex:1}
  [data-swim-view="parametros"] .swim-pa-tabs{overflow-x:auto;flex-wrap:nowrap;max-width:100%}
  [data-swim-view="parametros"] .swim-pa-tabs .swim-daytab{padding:7px 10px;font-size:13px;white-space:nowrap}
  [data-swim-view="parametros"] .swim-pa-form{grid-template-columns:1fr 1fr}
  [data-swim-view="parametros"] .swim-pa-f:first-child{grid-column:1/-1}
  [data-swim-view="parametros"] .swim-pa-pills{grid-template-columns:1fr}
  [data-swim-view="parametros"] .swim-pa-days{grid-template-columns:repeat(2,minmax(0,1fr))}
  [data-swim-view="parametros"] .swim-pa-slot{flex-wrap:wrap}
  [data-swim-view="parametros"] .swim-pa-time{width:112px!important}
  [data-swim-view="parametros"] .swim-pa-catrow{grid-template-columns:1fr 1fr}
  [data-swim-view="parametros"] .swim-pa-catrow__label{grid-template-columns:minmax(0,1fr) auto}
  [data-swim-view="parametros"] .swim-pa-catrow__label .swim-cat{display:none}
  [data-swim-view="parametros"] .swim-pa-notice{margin:12px 12px 0}
  [data-swim-view="parametros"] .swim-pa-teachers{padding:12px}
}
</style>
<script data-fragment-script="swim-parametros">
(function () {
  var root = document.querySelector('[data-swim-view="parametros"]'); if (!root) return;
  // ── Secciones plegables (Días no lectivos y Catálogo de categorías): se pliegan al pulsar el título ──
  (function () {
    function setFold(sec, folded) {
      sec.classList.toggle('is-folded', folded);
      var t = sec.querySelector('[data-pa-fold-toggle]'); if (t) t.setAttribute('aria-expanded', folded ? 'false' : 'true');
    }
    root.querySelectorAll('[data-pa-fold]').forEach(function (sec) {
      var saved = null; try { saved = localStorage.getItem('swim-pa-fold-' + sec.getAttribute('data-pa-fold')); } catch (e) {}
      setFold(sec, saved !== 'open');
    });
    function toggle(t) {
      var sec = t.closest('[data-pa-fold]'); if (!sec) return;
      var folded = !sec.classList.contains('is-folded'); setFold(sec, folded);
      try { localStorage.setItem('swim-pa-fold-' + sec.getAttribute('data-pa-fold'), folded ? 'closed' : 'open'); } catch (e) {}
    }
    root.addEventListener('click', function (e) {
      var t = e.target.closest('[data-pa-fold-toggle]'); if (t) { toggle(t); return; }
      var n = e.target.closest('[data-cd-national]'), sec = n && n.closest('[data-pa-fold].is-folded'); if (sec) toggle(sec.querySelector('[data-pa-fold-toggle]'));
    });
    root.addEventListener('keydown', function (e) { var t = e.target.closest && e.target.closest('[data-pa-fold-toggle]'); if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); toggle(t); } });
  })();
  var DATA = <?php echo swim_js($payload); ?>;
  var VIEW = 'natacion_parametros';
  var UI = window.SwimUI; if (!UI) return;
  var esc = UI.esc;
  var ICON_TRASH = <?php echo swim_js(swim_icon('trash', 'swim-ico swim-ico--sm')); ?>;
  var FIELD_SM = <?php echo swim_js($fieldSm); ?>;

  function busy(btn, on) { if (!btn) return; btn.disabled = !!on; btn.style.opacity = on ? '.6' : ''; }
  function formVal(form, name) { var el = form.elements[name]; if (!el) return ''; if (el.length !== undefined && !el.tagName) { for (var i = 0; i < el.length; i++) { if (el[i].checked) return el[i].value; } return ''; } return el.value; }
  function checkedList(form, name) { return Array.prototype.slice.call(form.querySelectorAll('input[name="' + name + '"]:checked')).map(function (i) { return i.value; }); }
  function minutes(t) { var m = /^(\d{1,2}):(\d{2})/.exec(t || ''); return m ? (+m[1]) * 60 + (+m[2]) : null; }
  function hhmm(m) { m = Math.max(0, Math.min(23 * 60 + 59, m)); return ('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + (m % 60)).slice(-2); }

  // Segmentados con radio (Tipo)
  root.addEventListener('change', function (e) {
    var r = e.target.closest('.swim-pa-segopt input'); if (!r) return;
    var seg = r.closest('.swim-seg'); seg.querySelectorAll('.swim-pa-segopt').forEach(function (l) { l.classList.toggle('is-active', l.contains(r)); });
    var np = r.closest('[data-pa-form="newperiod"]');
    if (np) { /* ayuda visual: nada más */ }
  });

  // ── Periodo ──
  var rulesBox = root.querySelector('[data-pa-rules]');
  function refreshRuleFrom() {
    if (!rulesBox) return; var prev = -1;
    rulesBox.querySelectorAll('[data-pa-rule]').forEach(function (row) { var f = row.querySelector('[data-pa-from]'); if (f) f.textContent = prev + 1; var mx = parseInt(row.querySelector('[data-pa-max]').value, 10); prev = isNaN(mx) ? prev + 1 : mx; });
  }
  if (rulesBox) rulesBox.addEventListener('input', refreshRuleFrom);
  function readRules() {
    var out = []; if (!rulesBox) return out;
    rulesBox.querySelectorAll('[data-pa-rule]').forEach(function (row) { out.push({ max: parseInt(row.querySelector('[data-pa-max]').value, 10), min: parseInt(row.querySelector('[data-pa-min]').value, 10) }); });
    return out;
  }
  var pForm = root.querySelector('[data-pa-form="period"]');
  if (pForm) pForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var rules = readRules();
    for (var i = 0; i < rules.length; i++) { if (isNaN(rules[i].max) || isNaN(rules[i].min)) { UI.toast('Completa todos los tramos de duración.', 'error'); return; } if (i > 0 && rules[i].max <= rules[i - 1].max) { UI.toast('Los tramos deben ir ordenados de menos a más alumnos.', 'error'); return; } }
    var s = formVal(pForm, 'starts_on'), en = formVal(pForm, 'ends_on');
    if (s && en && en < s) { UI.toast('La fecha de fin no puede ser anterior a la de inicio.', 'error'); return; }
    var days = checkedList(pForm, 'days'); if (!days.length) { UI.toast('Marca al menos un día lectivo.', 'error'); return; }
    var btn = pForm.querySelector('[type="submit"]'); busy(btn, true);
    UI.post(VIEW, 'save_period', {
      period_id: DATA.periodId, name: formVal(pForm, 'name'), kind: formVal(pForm, 'kind'), status: formVal(pForm, 'status'),
      starts_on: s, ends_on: en, days: days, default_capacity: formVal(pForm, 'default_capacity'), step_minutes: formVal(pForm, 'step_minutes'),
      delta_min: formVal(pForm, 'delta_min'), delta_max: formVal(pForm, 'delta_max'), slot_rules: JSON.stringify(rules)
    }).then(function (r) { busy(btn, false); UI.handle(r); });
  });
  var delBtn = root.querySelector('[data-pa-delete-period]');
  if (delBtn) delBtn.addEventListener('click', function () {
    var u = DATA.usage || {};
    var inUse = (u.slots || 0) + (u.enrolled || 0) + (u.cribado || 0) + (u.marks || 0) + (u.followups || 0);
    var msg = inUse > 0 ? 'Este periodo tiene horario o alumnos; el servidor no dejará borrarlo y te dirá por qué. ¿Intentarlo igualmente?' : 'Se borrará «' + (DATA.period ? DATA.period.name : '') + '» con su profesorado, ratios y franjas. No se puede deshacer.';
    UI.confirm(msg, { tone: 'danger', title: 'Eliminar periodo', accept: 'Eliminar' }).then(function (ok) {
      if (!ok) return;
      UI.post(VIEW, 'delete_period', { period_id: DATA.periodId }).then(function (r) {
        if (r && r.ok) { UI.toast(r.message, 'success'); UI.go('router.php?view=' + VIEW); } else { UI.handle(r); }
      });
    });
  });

  // ── Franjas maestras ──
  var slotsBox = root.querySelector('[data-pa-slots]');
  var center = DATA.period ? (DATA.period.center || []).map(function (s) { return { hora: s.hora, fin: s.fin, activa: !!s.activa }; }) : [];
  function renderSlots() {
    if (!slotsBox) return;
    if (!center.length) { slotsBox.innerHTML = '<div class="swim-empty">Sin franjas. Añade al menos una.</div>'; return; }
    var dis = DATA.canEdit ? '' : ' disabled';
    slotsBox.innerHTML = center.map(function (s, i) {
      var a = minutes(s.hora), b = minutes(s.fin), d = (a !== null && b !== null) ? b - a : null;
      var dl = d === null ? '—' : (d <= 0 ? '⚠ fin < inicio' : (d % 60 === 0 ? (d / 60) + ' h' : Math.floor(d / 60) + ' h ' + (d % 60) + ' min'));
      return '<div class="swim-pa-slot' + (s.activa ? '' : ' is-off') + '" data-i="' + i + '">' +
        '<label class="swim-pa-switch swim-pa-switch--light" title="Activa"><input type="checkbox" data-s="activa"' + (s.activa ? ' checked' : '') + dis + ' aria-label="Franja activa"><span></span></label>' +
        '<input type="time" data-s="hora" class="' + esc(FIELD_SM) + ' swim-pa-time" value="' + esc(s.hora) + '" aria-label="Inicio"' + dis + '>' +
        '<span class="swim-muted">–</span>' +
        '<input type="time" data-s="fin" class="' + esc(FIELD_SM) + ' swim-pa-time" value="' + esc(s.fin) + '" aria-label="Fin"' + dis + '>' +
        '<span class="swim-pa-slot__dur">' + esc(dl) + '</span><span class="swim-grow"></span>' +
        (DATA.canEdit ? '<button type="button" class="swim-btn swim-btn--ghost swim-btn--xs swim-btn--icon swim-pa-danger" data-s-del title="Quitar franja" aria-label="Quitar franja ' + esc(s.hora) + '">' + ICON_TRASH + '</button>' : '') +
        '</div>';
    }).join('');
  }
  renderSlots();
  if (slotsBox) {
    slotsBox.addEventListener('change', function (e) {
      var row = e.target.closest('[data-i]'); if (!row) return; var s = center[+row.getAttribute('data-i')]; var k = e.target.getAttribute('data-s');
      if (k === 'activa') s.activa = e.target.checked; else if (k) s[k] = e.target.value;
      renderSlots();
    });
    slotsBox.addEventListener('click', function (e) { var d = e.target.closest('[data-s-del]'); if (!d) return; center.splice(+d.closest('[data-i]').getAttribute('data-i'), 1); renderSlots(); });
  }
  var addSlot = root.querySelector('[data-pa-add-slot]');
  if (addSlot) addSlot.addEventListener('click', function () {
    var last = center.length ? minutes(center[center.length - 1].fin) : 9 * 60; if (last === null) last = 9 * 60;
    if (last + 120 > 23 * 60 + 59) { UI.toast('No caben más franjas de 2 h en el día.', 'error'); return; }
    center.push({ hora: hhmm(last), fin: hhmm(last + 120), activa: true }); renderSlots();
  });
  var saveSlots = root.querySelector('[data-pa-save-slots]');
  if (saveSlots) saveSlots.addEventListener('click', function () {
    var sorted = center.slice().sort(function (a, b) { return (minutes(a.hora) || 0) - (minutes(b.hora) || 0); });
    for (var i = 0; i < sorted.length; i++) {
      if (minutes(sorted[i].fin) === null || minutes(sorted[i].hora) === null) { UI.toast('Completa las horas de todas las franjas.', 'error'); return; }
      if (minutes(sorted[i].fin) <= minutes(sorted[i].hora)) { UI.toast('La franja ' + sorted[i].hora + ' termina antes de empezar.', 'error'); return; }
      if (i > 0 && minutes(sorted[i].hora) < minutes(sorted[i - 1].fin)) { UI.toast('Las franjas ' + sorted[i - 1].hora + ' y ' + sorted[i].hora + ' se solapan.', 'error'); return; }
    }
    busy(saveSlots, true);
    UI.post(VIEW, 'save_period', { period_id: DATA.periodId, section: 'slots', center_slots: JSON.stringify(sorted) }).then(function (r) { busy(saveSlots, false); UI.handle(r); });
  });

  // ── Ratios por categoría ──
  root.querySelectorAll('[data-pa-cat] [data-pa-enabled]').forEach(function (cb) { cb.addEventListener('change', function () { cb.closest('[data-pa-cat]').classList.toggle('is-off', !cb.checked); }); });
  var saveRatios = root.querySelector('[data-pa-save-ratios]');
  if (saveRatios) saveRatios.addEventListener('click', function () {
    var cats = []; var bad = null;
    root.querySelectorAll('[data-pa-cat]').forEach(function (p) {
      var m = parseInt(p.querySelector('[data-pa-max]').value, 10); if (isNaN(m) || m < 1 || m > 20) bad = p.querySelector('.swim-pa-pill__name').textContent;
      cats.push({ code: p.getAttribute('data-pa-cat'), max: m, enabled: p.querySelector('[data-pa-enabled]').checked ? 1 : 0 });
    });
    if (bad) { UI.toast('El máximo de ' + bad + ' debe estar entre 1 y 20.', 'error'); return; }
    busy(saveRatios, true);
    UI.post(VIEW, 'save_period_categories', { period_id: DATA.periodId, categories: JSON.stringify(cats) }).then(function (r) { busy(saveRatios, false); UI.handle(r); });
  });

  // ── Catálogo de categorías ──
  root.querySelectorAll('[data-pa-catform]').forEach(function (f) {
    var chip = f.querySelector('.swim-cat');
    f.addEventListener('input', function (e) {
      if (e.target.name === 'label') f.querySelector('[data-pa-catpreview]').textContent = e.target.value;
      if (e.target.name === 'color_dot') chip.style.setProperty('--c', e.target.value);
      if (e.target.name === 'color_text') chip.style.setProperty('--ct', e.target.value);
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = f.querySelector('[data-pa-catsave]'); busy(btn, true);
      UI.post(VIEW, 'save_category', { code: f.getAttribute('data-pa-catform'), label: f.elements.label.value, color_dot: f.elements.color_dot.value, color_text: f.elements.color_text.value,
        min_age_months: f.elements.min_age_months.value, max_age_months: f.elements.max_age_months.value, max_per_slot: f.elements.max_per_slot.value, is_active: f.elements.is_active.checked ? '1' : '0'
      }).then(function (r) { busy(btn, false); UI.handle(r); });
    });
  });
  function slug(t) {
    var map = { 'á': 'a', 'à': 'a', 'ä': 'a', 'â': 'a', 'é': 'e', 'è': 'e', 'ë': 'e', 'ê': 'e', 'í': 'i', 'ì': 'i', 'ï': 'i', 'î': 'i', 'ó': 'o', 'ò': 'o', 'ö': 'o', 'ô': 'o', 'ú': 'u', 'ù': 'u', 'ü': 'u', 'û': 'u', 'ñ': 'n', 'ç': 'c', 'ª': '', 'º': '' };
    return String(t || '').toLowerCase().replace(/[áàäâéèëêíìïîóòöôúùüûñçªº]/g, function (c) { return map[c]; }).replace(/[^a-z]+/g, '_').replace(/_+/g, '_').replace(/^_|_$/g, '').slice(0, 48);
  }
  var ncForm = root.querySelector('[data-pa-form="newcat"]');
  if (ncForm) {
    ncForm.elements.label.addEventListener('input', function () { ncForm.querySelector('[data-pa-codepreview]').textContent = slug(this.value) || '—'; });
    ncForm.addEventListener('submit', function (e) {
      e.preventDefault(); if (!slug(ncForm.elements.label.value)) { UI.toast('El nombre debe contener letras.', 'error'); return; }
      var btn = ncForm.querySelector('[type="submit"]'); busy(btn, true);
      UI.post(VIEW, 'save_category', { label: ncForm.elements.label.value, color_dot: ncForm.elements.color_dot.value, color_text: ncForm.elements.color_text.value,
        min_age_months: ncForm.elements.min_age_months.value, max_age_months: ncForm.elements.max_age_months.value, max_per_slot: ncForm.elements.max_per_slot.value
      }).then(function (r) { busy(btn, false); if (r && r.ok) UI.closeModal(ncForm); UI.handle(r); });
    });
  }

  // ── Nuevo periodo ──
  var npForm = root.querySelector('[data-pa-form="newperiod"]');
  if (npForm) npForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var s = npForm.elements.starts_on.value, en = npForm.elements.ends_on.value;
    if (s && en && en < s) { UI.toast('La fecha de fin no puede ser anterior a la de inicio.', 'error'); return; }
    var btn = npForm.querySelector('[type="submit"]'); busy(btn, true);
    UI.post(VIEW, 'save_period', { period_id: 0, name: npForm.elements.name.value, kind: formVal(npForm, 'kind'), starts_on: s, ends_on: en, status: npForm.elements.status.value })
      .then(function (r) { busy(btn, false); if (r && r.ok) { UI.closeModal(npForm); UI.toast(r.message, 'success'); UI.go('router.php?view=' + VIEW + '&period_id=' + r.period_id); } else { UI.handle(r); } });
  });

  // ── Copiar configuración ──
  var cpForm = root.querySelector('[data-pa-form="copy"]');
  if (cpForm) cpForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var parts = checkedList(cpForm, 'parts'); if (!parts.length) { UI.toast('Marca qué quieres copiar.', 'error'); return; }
    var mode = formVal(cpForm, 'mode'); var target = cpForm.elements.target_period_id.value; if (!target) { UI.toast('Elige el periodo de destino.', 'error'); return; }
    var tName = cpForm.elements.target_period_id.selectedOptions[0].textContent;
    var go = function () {
      var btn = cpForm.querySelector('[type="submit"]'); busy(btn, true);
      UI.post(VIEW, 'copy_period_setup', { period_id: DATA.periodId, target_period_id: target, mode: mode, parts: parts }).then(function (r) {
        busy(btn, false);
        if (r && r.ok) { UI.closeModal(cpForm); UI.toast(r.message, 'success'); UI.go('router.php?view=' + VIEW + '&period_id=' + target); } else { UI.handle(r); }
      });
    };
    if (mode === 'overwrite') { UI.confirm('Se sustituirá en ' + tName + ' la configuración marcada (profesores, días y horas, ratios y franjas). Los alumnos no se tocan.', { title: 'Sobrescribir', accept: 'Sobrescribir', tone: 'danger' }).then(function (ok) { if (ok) go(); }); }
    else { go(); }
  });

  // ── Profesorado: días, horas y turnos ──
  function readDays(card) {
    var out = {};
    card.querySelectorAll('[data-pa-day]').forEach(function (c) {
      var d = c.getAttribute('data-pa-day'); if (DATA.period && DATA.period.weekdays.indexOf(d) < 0) return;
      out[d] = { is_active: c.querySelector('[data-f="is_active"]').checked ? 1 : 0, start_time: c.querySelector('[data-f="start_time"]').value, end_time: c.querySelector('[data-f="end_time"]').value,
        shift_morning: c.querySelector('[data-f="shift_morning"]').checked ? 1 : 0, shift_afternoon: c.querySelector('[data-f="shift_afternoon"]').checked ? 1 : 0 };
    });
    return out;
  }
  root.querySelectorAll('[data-pa-teacher]').forEach(function (card) {
    var initial = JSON.stringify(readDays(card));
    var save = card.querySelector('[data-pa-save-days]'), undo = card.querySelector('[data-pa-undo-days]');
    function dirty() { var d = JSON.stringify(readDays(card)) !== initial; card.classList.toggle('is-dirty', d); if (save) save.classList.toggle('hidden', !d); if (undo) undo.classList.toggle('hidden', !d); }
    card.addEventListener('change', function (e) {
      var c = e.target.closest('[data-pa-day]');
      if (c && e.target.getAttribute('data-f') === 'is_active') { c.classList.toggle('is-off', !e.target.checked); c.querySelector('.swim-pa-day__st').textContent = e.target.checked ? 'Trabaja' : 'Libre'; }
      if (c && (e.target.getAttribute('data-f') === 'start_time' || e.target.getAttribute('data-f') === 'end_time')) {
        var st = minutes(c.querySelector('[data-f="start_time"]').value); var m = c.querySelector('[data-f="shift_morning"]'), t = c.querySelector('[data-f="shift_afternoon"]');
        var en = minutes(c.querySelector('[data-f="end_time"]').value);
        if (st !== null && en !== null) { m.checked = st < 14 * 60; t.checked = en > 14 * 60; }
      }
      dirty();
    });
    card.addEventListener('input', dirty);
    if (undo) undo.addEventListener('click', function () { UI.reload(); });
    if (save) save.addEventListener('click', function () {
      var days = readDays(card); var names = { L: 'lunes', M: 'martes', X: 'miércoles', J: 'jueves', V: 'viernes', S: 'sábado' };
      for (var d in days) { if (days[d].is_active) { var a = minutes(days[d].start_time), b = minutes(days[d].end_time); if (a === null || b === null) { UI.toast('Completa las horas del ' + names[d] + '.', 'error'); return; } if (b <= a) { UI.toast('El ' + names[d] + ' la hora de fin debe ser posterior a la de inicio.', 'error'); return; } } }
      busy(save, true);
      UI.post(VIEW, 'save_period_teacher', { period_id: DATA.periodId, user_id: card.getAttribute('data-pa-teacher'), days: JSON.stringify(days) }).then(function (r) { busy(save, false); UI.handle(r); });
    });
  });

  // ── Modal profesor (añadir / editar) ──
  var tForm = root.querySelector('[data-pa-form="teacher"]');
  function teacherById(id) { for (var i = 0; i < DATA.teachers.length; i++) { if (String(DATA.teachers[i].user_id) === String(id)) return DATA.teachers[i]; } return null; }
  function paintSubmit() { if (!tForm) return; var c = formVal(tForm, 'color_hex') || '#0ea5e9'; var b = tForm.querySelector('[data-pa-tm-submit]'); b.style.setProperty('--tc', c);
    var ok = tForm.elements.user_id.value && checkedList(tForm, 'specialties').length > 0; b.disabled = !ok; }
  function openTeacher(t) {
    if (!tForm) return; tForm.reset();
    var sel = tForm.elements.user_id; var isEdit = !!t;
    tForm.elements.edit_user_id.value = isEdit ? t.user_id : '';
    Array.prototype.forEach.call(sel.options, function (o) { if (!o.value) return; o.disabled = !isEdit && o.getAttribute('data-in') === '1'; });
    sel.value = isEdit ? String(t.user_id) : ''; sel.disabled = isEdit;
    tForm.querySelector('[data-pa-tm-title]').textContent = isEdit ? 'Editar profesor' : 'Añadir profesor';
    tForm.querySelector('[data-pa-tm-submit]').textContent = isEdit ? 'Guardar cambios' : 'Añadir profesor';
    tForm.querySelector('[data-pa-tm-hint]').classList.toggle('hidden', isEdit);
    if (isEdit) {
      tForm.elements.role_label.value = t.role || '';
      tForm.querySelectorAll('input[name="specialties"]').forEach(function (c) { c.checked = (t.specialties || []).indexOf(c.value) >= 0; });
      var sw = tForm.querySelector('input[name="color_hex"][value="' + (t.color || '').toLowerCase() + '"]'); if (sw) sw.checked = true;
      tForm.elements.contract_from.value = t.contract_from || ''; tForm.elements.contract_until.value = t.contract_until || ''; tForm.elements.notes.value = t.notes || '';
    } else {
      var used = DATA.teachers.map(function (x) { return (x.color || '').toLowerCase(); });
      var free = Array.prototype.slice.call(tForm.querySelectorAll('input[name="color_hex"]')).filter(function (i) { return used.indexOf(i.value) < 0; })[0]; if (free) free.checked = true;
    }
    paintSubmit(); UI.openModal('swim-pa-teacher');
  }
  root.querySelectorAll('[data-pa-add-teacher]').forEach(function (b) { b.addEventListener('click', function () { openTeacher(null); }); });
  root.querySelectorAll('[data-pa-edit-teacher]').forEach(function (b) { b.addEventListener('click', function () { openTeacher(teacherById(b.closest('[data-pa-teacher]').getAttribute('data-pa-teacher'))); }); });
  if (tForm) {
    tForm.addEventListener('change', paintSubmit);
    tForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var uid = tForm.elements.edit_user_id.value || tForm.elements.user_id.value; if (!uid) { UI.toast('Elige el usuario del profesor.', 'error'); return; }
      var specs = checkedList(tForm, 'specialties'); if (!specs.length) { UI.toast('Marca al menos una categoría.', 'error'); return; }
      var cf = tForm.elements.contract_from.value, cu = tForm.elements.contract_until.value; if (cf && cu && cu < cf) { UI.toast('El fin del contrato no puede ser anterior a su inicio.', 'error'); return; }
      var btn = tForm.querySelector('[data-pa-tm-submit]'); busy(btn, true);
      UI.post(VIEW, 'save_period_teacher', { period_id: DATA.periodId, user_id: uid, role_label: tForm.elements.role_label.value, color_hex: formVal(tForm, 'color_hex'), specialties: specs,
        contract_from: cf, contract_until: cu, notes: tForm.elements.notes.value }).then(function (r) { busy(btn, false); if (r && r.ok) UI.closeModal(tForm); UI.handle(r); });
    });
  }

  // ── Quitar profesor ──
  root.querySelectorAll('[data-pa-remove-teacher]').forEach(function (b) {
    b.addEventListener('click', function () {
      var uid = b.closest('[data-pa-teacher]').getAttribute('data-pa-teacher'); var t = teacherById(uid) || { name: 'el profesor' };
      var l = (DATA.load && DATA.load[uid]) || { course: 0, cribado: 0 };
      var msg = 'Se quitará a ' + t.name + ' de este periodo y se borrarán sus franjas vacías.';
      if (l.course > 0 || l.cribado > 0) {
        msg = t.name + ' tiene ' + (l.course > 0 ? l.course + ' alumnos en su horario curso (causarán baja de su clase desde hoy; el historial se conserva)' : '') + (l.course > 0 && l.cribado > 0 ? ' y ' : '') + (l.cribado > 0 ? l.cribado + ' asignaciones de cribado (esos alumnos vuelven a pendientes)' : '') + '. ¿Quitarlo igualmente?';
      }
      UI.confirm(msg, { tone: 'danger', title: 'Quitar del periodo', accept: 'Quitar' }).then(function (ok) {
        if (!ok) return;
        UI.post(VIEW, 'remove_period_teacher', { period_id: DATA.periodId, user_id: uid, confirm: 1 }).then(function (r) { UI.handle(r); });
      });
    });
  });
})();
</script>
</div>
