<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/curso_playoff.php
// «Matrículas» (natacion_curso): fusión de la antigua «Gestión del Curso / DB» y de «Inscripciones».
// Pestaña «Alumnos del curso»: plazas libres, ocupación general (swim_pg_occupancy), tabla de alumnos del
// periodo con buscador, filtro de grupo, estado y alertas (swim_al_alerts). Pestaña «Ficha de inscripción»:
// configuración de la ficha (obligatoriedad, especialidades, consentimientos) y últimas inscripciones.
// «Matricular Alumno» abre la ficha completa (swim_ins_submit + cribado automático) e «Invitar por correo»
// envía a la familia un enlace personal de un solo uso a la ficha pública (public/inscripcion.php).

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/panel_helpers.php';
require_once dirname(__DIR__) . '/includes/alertas_helpers.php';
require_once dirname(__DIR__) . '/includes/matriculas_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canEdit = swim_can('natacion_curso.editar', $gestor_modulos ?? null, $groupId);
$canCreate = swim_can('natacion_curso.crear', $gestor_modulos ?? null, $groupId);
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, $groupId);
$tab = (string) ($_GET['tab'] ?? '') === 'ficha' ? 'ficha' : 'alumnos';
$today = swim_today();

$periods = [];
$period = null;
$categories = [];
$occ = ['capacity' => 0, 'occupied' => 0, 'free' => 0, 'classes' => 0, 'pct_occupied' => 0, 'pct_free' => 0];
$rows = [];
$alerts = [];
$teacherNames = [];
$lastSync = null;
$counts = ['matriculado' => 0, 'reserva' => 0, 'baja' => 0];
try {
    $periods = array_values(array_filter(swim_periods($pdo), static fn($p) => (string) $p['status'] !== 'cerrado'));
    $period = swim_selected_period($pdo);
    $lastSync = swim_pg_last_sync($pdo);
    if ($period) {
        $categories = swim_categories($pdo, $period['id']);
        $occ = swim_pg_occupancy($pdo, $period);
        $alerts = swim_al_alerts($pdo, (int) $period['id'], $today);
        foreach (swim_period_teachers($pdo, $period['id']) as $t) {
            $teacherNames[$t['user_id']] = $t['name'];
        }
        $ps = $pdo->prepare('SELECT student_id, status, requested_days, requested_time_start FROM mod_swim_period_students WHERE period_id = :p ORDER BY id');
        $ps->execute([':p' => $period['id']]);
        $enr = $ps->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ids = array_map(static fn($r) => (int) $r['student_id'], $enr);
        $brief = swim_students_brief($pdo, $ids);
        // Franjas vigentes del horario curso (desde hoy o desde el inicio del periodo).
        $refDate = max($today, (string) $period['starts_on']);
        $slotsOf = [];
        $sl = $pdo->prepare('SELECT ss.student_id, cs.day, cs.start_time, cs.end_time, cs.teacher_user_id FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND ss.valid_from <= :d1 AND (ss.valid_until IS NULL OR ss.valid_until >= :d2)');
        $sl->execute([':p' => $period['id'], ':d1' => $refDate, ':d2' => $refDate]);
        $dayOrder = array_flip(array_keys(swim_days()));
        foreach ($sl->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $slotsOf[(int) $r['student_id']][] = $r;
        }
        foreach ($slotsOf as &$list) {
            usort($list, static fn($a, $b) => [$dayOrder[$a['day']] ?? 9, $a['start_time']] <=> [$dayOrder[$b['day']] ?? 9, $b['start_time']]);
        }
        unset($list);
        foreach ($enr as $e) {
            $sid = (int) $e['student_id'];
            $b = $brief[$sid] ?? null;
            if (!$b) {
                continue;
            }
            $slots = $slotsOf[$sid] ?? [];
            $st = (string) $e['status'];
            $state = $st === 'baja' ? 'baja' : ($slots !== [] ? 'matriculado' : 'reserva');
            $counts[$state]++;
            $teachers = [];
            foreach ($slots as $s) {
                $teachers[(int) $s['teacher_user_id']] = $teacherNames[(int) $s['teacher_user_id']] ?? ('Profesor #' . $s['teacher_user_id']);
            }
            $rows[] = [
                'id' => $sid, 'name' => $b['name'], 'code' => (string) $b['code'], 'ref' => (string) ($b['playoff_ref'] ?? ''),
                'category' => (string) $b['category'], 'state' => $state, 'status' => $st,
                'slots' => array_map(static fn($s) => ['label' => $s['day'] . ' ' . substr((string) $s['start_time'], 0, 5) . '-' . substr((string) $s['end_time'], 0, 5), 'teacher' => $teacherNames[(int) $s['teacher_user_id']] ?? ''], $slots),
                'teachers' => array_keys($teachers), 'teacher_names' => array_values($teachers),
                'requested' => trim(implode('', swim_parse_days((string) $e['requested_days'])) . ' ' . substr((string) ($e['requested_time_start'] ?? ''), 0, 5)),
                'alert' => $alerts[$sid] ?? null,
            ];
        }
        usort($rows, static fn($a, $b) => [$a['state'] === 'baja' ? 1 : 0, mb_strtolower($a['name'])] <=> [$b['state'] === 'baja' ? 1 : 0, mb_strtolower($b['name'])]);
    }
} catch (Throwable $e) {
    error_log('escuela_natacion curso: ' . $e->getMessage());
}

// Ficha de inscripción (configuración, formulario y últimas altas) e invitaciones por correo.
$fd = ['catalog' => [], 'settings' => ['obligatorio' => true, 'salud' => false, 'specialties' => [], 'consents' => []], 'periods' => [], 'periodPayload' => [], 'selectedId' => 0, 'selPeriod' => null];
$recent = [];
$invites = [];
try {
    $fd = swim_mt_form_data($pdo);
    $recent = swim_ins_recent($pdo, 10, $canSensitive);
    $invites = $canCreate ? swim_mt_invites_recent($pdo, 15) : [];
} catch (Throwable $e) {
    error_log('escuela_natacion curso ficha: ' . $e->getMessage());
}
$catalog = $fd['catalog'];
$settings = $fd['settings'];
$consents = $settings['consents'];
$specs = $settings['specialties'];
$disEdit = $canEdit ? '' : ' disabled';
$field = swim_field_classes('text');
$monthsEs = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$fmtDate = static function (string $dt) use ($monthsEs): string {
    $ts = strtotime($dt);
    if (!$ts) {
        return '—';
    }
    return (int) date('j', $ts) . ' ' . $monthsEs[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts) . (strlen($dt) > 10 ? ' · ' . date('H:i', $ts) : '');
};
$statusMap = ['pendiente' => ['Pendiente de cribado', 'amber'], 'encuadrado' => ['Encuadrado', 'emerald'], 'excedente' => ['Excedente', 'rose'], 'baja' => ['Baja', 'dark']];
$consentLabel = static fn(string $code): string => $consents[$code]['label'] ?? ucfirst(str_replace('_', ' ', $code));
$invitePeriods = array_values(array_filter($fd['periods'], static fn($p) => (string) $p['status'] !== 'borrador'));
$inviteState = ['enviada' => ['Pendiente', 'blue'], 'usada' => ['Inscrito', 'emerald'], 'caducada' => ['Caducada', 'dark'], 'anulada' => ['Anulada', 'dark'], 'fallida' => ['No enviada', 'rose']];

$bellItems = swim_pg_bell_items($pdo, $period, $today, $alerts);
$selfUrl = swim_view_url('natacion_curso', ['period_id' => $period['id'] ?? null, 'tab' => $tab === 'ficha' ? 'ficha' : null]);
$syncUrl = swim_view_url('natacion_coordinacion', ['sync' => 1]);
$usedTeachers = [];
foreach ($rows as $r) {
    foreach ($r['teachers'] as $i => $tid) {
        $usedTeachers[$tid] = $r['teacher_names'][$i];
    }
}
asort($usedTeachers);
$usedCats = array_values(array_unique(array_column($rows, 'category')));
$activeTotal = $counts['matriculado'] + $counts['reserva'];
$payload = [
    'periodId' => $period['id'] ?? null,
    'free' => $occ['free'],
];
$stateLabel = ['matriculado' => 'Matriculado', 'reserva' => 'Reserva Plaza', 'baja' => 'Baja'];
$S = '[data-swim-view="curso"]';
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="curso" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_pg_strip('Matrículas', $lastSync, false, false, swim_pg_bell($bellItems, count($alerts))); ?>
<div class="swim-gc-main">
<?php echo swim_flash($flash); ?>

  <!-- Cabecera -->
  <section class="swim-gc-card swim-gc-head">
    <div class="swim-grow">
      <div class="swim-gc-title">
        <h2>Matrículas</h2>
        <span class="swim-gc-pill">Plazas: <?php echo (int) $occ['free']; ?> Libres</span>
      </div>
      <p>Alumnos inscritos en el curso, altas con la ficha de inscripción e invitaciones por correo a las familias.</p>
    </div>
    <div class="swim-gc-actions">
      <?php if (count($periods) > 1): ?>
        <select class="<?php echo s(swim_field_classes('select', 'sm')); ?> swim-gc-period" data-gc-period aria-label="Periodo">
          <?php foreach ($periods as $p): ?>
            <option value="<?php echo (int) $p['id']; ?>"<?php echo $period && $p['id'] === $period['id'] ? ' selected' : ''; ?>><?php echo s($p['name']); ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <a class="swim-gc-btn swim-gc-btn--soft" <?php echo swim_nav_attrs($syncUrl); ?>><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm swim-gc-blue'); ?> Sync DB</a>
      <?php if ($canCreate && $fd['periods'] !== []): ?>
        <button type="button" class="swim-gc-btn swim-gc-btn--soft" data-swim-open="gc-invite"><?php echo swim_icon('mail', 'swim-ico swim-ico--sm swim-gc-blue'); ?> Invitar por correo</button>
        <button type="button" class="swim-gc-btn swim-gc-btn--blue" data-swim-open="gc-enroll"><?php echo swim_icon('user-plus', 'swim-ico swim-ico--sm'); ?> Matricular Alumno</button>
      <?php endif; ?>
    </div>
  </section>

  <div class="swim-gc-tabs" role="tablist" aria-label="Secciones de Matrículas">
    <button type="button" role="tab" class="swim-gc-tab<?php echo $tab === 'alumnos' ? ' is-active' : ''; ?>" data-gc-tab="alumnos" aria-selected="<?php echo $tab === 'alumnos' ? 'true' : 'false'; ?>" aria-controls="gc-panel-alumnos"><?php echo swim_icon('users', 'swim-ico swim-ico--sm'); ?> Alumnos del curso</button>
    <button type="button" role="tab" class="swim-gc-tab<?php echo $tab === 'ficha' ? ' is-active' : ''; ?>" data-gc-tab="ficha" aria-selected="<?php echo $tab === 'ficha' ? 'true' : 'false'; ?>" aria-controls="gc-panel-ficha"><?php echo swim_icon('clipboard', 'swim-ico swim-ico--sm'); ?> Ficha de inscripción</button>
  </div>

  <div class="swim-gc-panel<?php echo $tab === 'alumnos' ? '' : ' hidden'; ?>" id="gc-panel-alumnos" role="tabpanel" data-gc-panel="alumnos">
  <?php if (!$period): ?>
    <div class="swim-empty">No hay ningún periodo vigente. Créalo primero en <a <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Temporadas y parámetros</a>.</div>
  <?php else: ?>

  <!-- Ocupación general -->
  <section class="swim-gc-card swim-gc-occ">
    <div class="swim-gc-occ__top">
      <span class="swim-gc-occ__t">Ocupación General del Curso (Capacidad: <?php echo (int) $occ['capacity']; ?> Alumnos)</span>
      <span class="swim-gc-occ__n"><?php echo (int) $occ['occupied']; ?> Ocupadas / <?php echo (int) $occ['free']; ?> Disponibles</span>
    </div>
    <div class="swim-gc-bar" role="img" aria-label="<?php echo (int) $occ['pct_occupied']; ?>% ocupado, <?php echo (int) $occ['pct_free']; ?>% libre">
      <span class="swim-gc-bar__occ" style="width:<?php echo (int) $occ['pct_occupied']; ?>%"></span>
      <span class="swim-gc-bar__free" style="width:<?php echo (int) $occ['pct_free']; ?>%"></span>
    </div>
    <div class="swim-gc-occ__legend">
      <span><i class="swim-gc-dot swim-gc-dot--blue"></i><?php echo (int) $occ['pct_occupied']; ?>% Matriculados activos</span>
      <span><i class="swim-gc-dot swim-gc-dot--green"></i><?php echo (int) $occ['pct_free']; ?>% Plazas libres (<?php echo (int) $occ['free']; ?> vacantes para apoyo/traslados)</span>
    </div>
    <p class="swim-gc-occ__note">Capacidad de las <?php echo (int) $occ['classes']; ?> clases con alumnos del horario curso de la semana (el mismo cálculo que «Plazas disponibles» del Panel General).</p>
  </section>

  <!-- Tabla -->
  <section class="swim-gc-card swim-gc-roster">
    <div class="swim-gc-tools">
      <input type="search" class="swim-gc-q" placeholder="Buscar alumno por nombre, STU o ref. DB..." data-gc-q aria-label="Buscar alumno" autocomplete="off">
      <label class="swim-gc-filter">
        <span>Filtro Grupo:</span>
        <select data-gc-group aria-label="Filtro de grupo">
          <option value="">Todos (<?php echo (int) $activeTotal; ?> Alumnos)</option>
          <optgroup label="Categoría">
            <?php foreach ($categories as $code => $c): if (!in_array($code, $usedCats, true)) continue; ?>
              <option value="cat:<?php echo s($code); ?>"><?php echo s($c['label']); ?></option>
            <?php endforeach; ?>
          </optgroup>
          <optgroup label="Profesor">
            <?php foreach ($usedTeachers as $tid => $tname): ?>
              <option value="t:<?php echo (int) $tid; ?>"><?php echo s($tname); ?></option>
            <?php endforeach; ?>
          </optgroup>
          <optgroup label="Estado">
            <option value="st:matriculado">Matriculado (<?php echo (int) $counts['matriculado']; ?>)</option>
            <option value="st:reserva">Reserva Plaza (<?php echo (int) $counts['reserva']; ?>)</option>
            <option value="st:baja">Baja (<?php echo (int) $counts['baja']; ?>)</option>
            <option value="alert">Con alertas (<?php echo count(array_filter($rows, static fn($r) => $r['alert'] !== null)); ?>)</option>
          </optgroup>
        </select>
      </label>
    </div>
    <?php if ($rows === []): ?>
      <div class="swim-empty swim-gc-emptyall">No hay alumnos inscritos en <?php echo s($period['name']); ?>. Importa el listado con <a <?php echo swim_nav_attrs($syncUrl); ?>>Sync DB</a><?php echo $canEdit ? ' o pulsa «Matricular Alumno»' : ''; ?>.</div>
    <?php else: ?>
    <div class="swim-gc-tablewrap">
      <table class="swim-gc-table">
        <thead><tr><th>Alumno / STU</th><th>Grupo</th><th>Estado en DB</th><th>Asistencia &amp; Alertas</th><th class="swim-gc-r">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $search = mb_strtolower($r['name'] . ' ' . $r['code'] . ' ' . $r['ref'], 'UTF-8');
        ?>
          <tr data-gc-row data-q="<?php echo s($search); ?>" data-cat="<?php echo s($r['category']); ?>" data-t="<?php echo s(',' . implode(',', $r['teachers']) . ','); ?>" data-st="<?php echo s($r['state']); ?>" data-alert="<?php echo $r['alert'] !== null ? '1' : '0'; ?>"<?php echo $r['state'] === 'baja' ? ' class="is-baja"' : ''; ?>>
            <td>
              <div class="swim-gc-who">
                <span class="swim-gc-av"><?php echo s(swim_initials($r['name'])); ?></span>
                <div>
                  <p class="swim-gc-name"><?php echo s($r['name']); ?></p>
                  <p class="swim-gc-code"><?php echo s($r['code']); ?><?php echo $r['ref'] !== '' ? ' · DB ' . s($r['ref']) : ''; ?></p>
                </div>
              </div>
            </td>
            <td>
              <div class="swim-gc-group">
                <?php echo swim_category_chip($categories, $r['category']); ?>
                <?php if ($r['slots'] !== []): ?>
                  <?php foreach (array_slice($r['slots'], 0, 2) as $sl): ?>
                    <span class="swim-gc-slot"><?php echo s($sl['label']); ?><?php echo $sl['teacher'] !== '' ? ' · ' . s($sl['teacher']) : ''; ?></span>
                  <?php endforeach; ?>
                  <?php if (count($r['slots']) > 2): ?><span class="swim-gc-more">+<?php echo count($r['slots']) - 2; ?> más</span><?php endif; ?>
                <?php else: ?>
                  <span class="swim-gc-slot swim-gc-slot--none"><?php echo $r['requested'] !== '' ? 'Pide ' . s($r['requested']) . ' · sin franja' : 'Sin franja asignada'; ?></span>
                <?php endif; ?>
              </div>
            </td>
            <td>
              <span class="swim-gc-state swim-gc-state--<?php echo s($r['state']); ?>"><?php echo $r['state'] === 'matriculado' ? swim_icon('check', 'swim-ico swim-gc-i9') : ($r['state'] === 'baja' ? swim_icon('x', 'swim-ico swim-gc-i9') : swim_icon('clock', 'swim-ico swim-gc-i9')); ?> <?php echo s($stateLabel[$r['state']]); ?></span>
              <?php if ($r['state'] === 'reserva'): ?><span class="swim-gc-sub"><?php echo $r['status'] === 'excedente' ? 'Excedente del cribado' : ($r['status'] === 'encuadrado' ? 'Cribado sin consolidar' : 'Pendiente de cribado'); ?></span><?php endif; ?>
            </td>
            <td>
              <?php if ($r['alert'] !== null): ?>
                <span class="swim-gc-alert">⚠ <?php echo s($r['alert']); ?></span>
              <?php else: ?>
                <span class="swim-gc-noalert">Sin alertas</span>
              <?php endif; ?>
            </td>
            <td class="swim-gc-r">
              <a class="swim-gc-ico" title="Editar ficha" aria-label="Editar ficha de <?php echo s($r['name']); ?>" <?php echo swim_nav_attrs(swim_view_url('natacion_alumnos', ['student_id' => $r['id']])); ?>><?php echo swim_icon('edit'); ?></a>
              <a class="swim-gc-ico swim-gc-ico--sync" title="Resincronizar con DB" aria-label="Resincronizar con DB" <?php echo swim_nav_attrs($syncUrl); ?>><?php echo swim_icon('refresh'); ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="swim-empty hidden" data-gc-none>Ningún alumno coincide con la búsqueda o el filtro.</div>
    <p class="swim-gc-foot" data-gc-count></p>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  </div>

  <div class="swim-gc-panel<?php echo $tab === 'ficha' ? '' : ' hidden'; ?>" id="gc-panel-ficha" role="tabpanel" data-gc-panel="ficha">
  <div class="swim-in-grid">
    <aside class="swim-in-aside">
      <div class="swim-in-card swim-in-card--lg" data-swim-in-config>
        <h1 class="swim-in-h1">Configuración de Ficha</h1>
        <p class="swim-in-lead">Ajusta especialidades, obligatoriedad y consentimientos legales.</p>
        <div class="swim-in-toggles">
          <label class="swim-in-toggle">
            <span class="swim-in-toggle__txt">
              <span class="swim-in-toggle__t">Campo obligatorio</span>
              <span class="swim-in-toggle__d">Exige teléfono, email y tutor además del nombre.</span>
            </span>
            <span class="swim-in-switch">
              <input type="checkbox" class="swim-in-sr" name="obligatorio" value="1" data-swim-in-set="obligatorio"<?php echo $settings['obligatorio'] ? ' checked' : ''; ?><?php echo $disEdit; ?>>
              <span class="swim-in-switch__track"></span><span class="swim-in-switch__knob"></span>
            </span>
          </label>
          <label class="swim-in-toggle">
            <span class="swim-in-toggle__txt">
              <span class="swim-in-toggle__t">Campo obligatorio (salud)</span>
              <span class="swim-in-toggle__d">Aplicable a preguntas médicas o restricciones. Obliga a responder necesidades o salud, aunque sea «Ninguna».</span>
            </span>
            <span class="swim-in-switch">
              <input type="checkbox" class="swim-in-sr" name="salud" value="1" data-swim-in-set="salud"<?php echo $settings['salud'] ? ' checked' : ''; ?><?php echo $disEdit; ?>>
              <span class="swim-in-switch__track"></span><span class="swim-in-switch__knob"></span>
            </span>
          </label>
        </div>
        <div class="swim-in-savebar">
          <?php if ($canEdit): ?>
            <span class="swim-in-savestate" data-swim-in-savestate><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Se guarda al cambiar</span>
            <button type="button" class="swim-btn swim-btn--sm swim-in-btn-blue" data-swim-in-save><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar</button>
          <?php else: ?>
            <span class="swim-in-savestate"><?php echo swim_icon('eye', 'swim-ico swim-ico--sm'); ?> Solo lectura: necesitas el permiso «editar» de Matrículas.</span>
          <?php endif; ?>
        </div>
      </div>
    </aside>

    <div class="swim-in-main">
      <details class="swim-in-card swim-in-fold" data-swim-in-specfold>
        <summary class="swim-in-fold__sum">
          <span>
            <span class="swim-in-h2">Especialidades <span class="swim-in-fold__n" data-swim-in-speccount><?php echo count(array_intersect(array_keys($catalog), $specs)); ?> de <?php echo count($catalog); ?> marcadas</span></span>
            <span class="swim-in-sub">Categorías que se ofrecen en la ficha. Pulsa para desplegar.</span>
          </span>
          <?php echo swim_icon('chevron-down', 'swim-ico swim-in-fold__ico'); ?>
        </summary>
        <?php if ($catalog === []): ?>
          <div class="swim-empty" style="margin-top:16px">No hay categorías activas. Créalas en <a <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Parámetros</a>.</div>
        <?php else: ?>
        <div class="swim-in-specs">
          <?php foreach ($catalog as $code => $cat): ?>
            <label class="swim-in-opt">
              <input type="checkbox" class="swim-in-check" name="specialties[]" value="<?php echo s($code); ?>" data-swim-in-spec<?php echo in_array($code, $specs, true) ? ' checked' : ''; ?><?php echo $disEdit; ?>>
              <span class="swim-in-opt__t"><?php echo s($cat['label']); ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </details>

      <section class="swim-in-card">
        <h2 class="swim-in-h2">Firmas y consentimientos</h2>
        <p class="swim-in-sub">Configura qué consentimientos deben firmarse en el alta.</p>
        <div class="swim-in-consents">
          <?php foreach ($consents as $code => $c): ?>
            <label class="swim-in-opt swim-in-opt--row">
              <span class="swim-in-opt__t"><?php echo s($c['label']); ?><?php if ($c['custom']): ?> <span class="swim-in-code"><?php echo s($code); ?></span><?php endif; ?></span>
              <span class="swim-row" style="gap:10px">
                <?php if ($c['custom'] && $canEdit): ?>
                  <button type="button" class="swim-x" title="Quitar consentimiento" aria-label="Quitar consentimiento <?php echo s($c['label']); ?>" data-swim-in-remove="<?php echo s($code); ?>" data-label="<?php echo s($c['label']); ?>"><?php echo swim_icon('trash', 'swim-ico swim-ico--sm'); ?></button>
                <?php endif; ?>
                <input type="checkbox" class="swim-in-check" name="consents[]" value="<?php echo s($code); ?>" data-swim-in-consent<?php echo $c['active'] ? ' checked' : ''; ?><?php echo $disEdit; ?>>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
        <?php if ($canEdit): ?>
          <form hx-boost="false" class="swim-in-addc" data-swim-in-addc autocomplete="off">
            <input type="text" name="consent_label" class="<?php echo s($field); ?>" maxlength="80" placeholder="Nuevo consentimiento (p. ej. Salida al exterior)" aria-label="Etiqueta del consentimiento" data-swim-in-clabel>
            <input type="text" name="consent_code" class="<?php echo s(swim_field_classes('text', 'md', 'block', 'mono')); ?>" maxlength="40" pattern="[a-z_]{2,40}" placeholder="codigo_interno" aria-label="Código (minúsculas y guion bajo)" data-swim-in-ccode>
            <button type="submit" class="swim-btn swim-btn--ghost"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Añadir</button>
          </form>
        <?php endif; ?>
      </section>
      <section class="swim-in-card">
        <div class="swim-between swim-row swim-wrap">
          <div>
            <h2 class="swim-in-h2">Últimas inscripciones</h2>
            <p class="swim-in-sub">Las 10 altas más recientes en curso e intensivos, con sus consentimientos firmados.</p>
          </div>
          <a class="swim-btn swim-btn--sm swim-btn--ghost" <?php echo swim_nav_attrs(swim_view_url('natacion_lista_espera')); ?>><?php echo swim_icon('clock', 'swim-ico swim-ico--sm'); ?> Lista de espera</a>
        </div>
        <div class="swim-in-tablewrap">
          <table class="swim-table swim-in-table">
            <thead><tr><th>Fecha</th><th>Alumno</th><th>Periodo</th><th>Categoría</th><th>Días</th><th>Consentimientos</th><th>Estado</th></tr></thead>
            <tbody data-swim-in-recent>
              <?php if ($recent === []): ?>
                <tr data-swim-in-empty><td colspan="7"><div class="swim-empty">Todavía no hay inscripciones. Registra la primera con «Matricular Alumno» o envía una invitación por correo.</div></td></tr>
              <?php endif; ?>
              <?php foreach ($recent as $r): $st = $statusMap[$r['status']] ?? [$r['status'], 'dark']; ?>
                <tr>
                  <td class="swim-in-nowrap swim-muted"><?php echo s($fmtDate($r['date'])); ?></td>
                  <td>
                    <div class="swim-bold" style="color:var(--s900)"><?php echo s($r['name']); ?></div>
                    <div class="swim-row" style="gap:6px;margin-top:2px">
                      <span class="swim-mono swim-xs swim-muted"><?php echo s($r['code']); ?></span>
                      <?php if ($r['has_need']): ?>
                        <?php if ($canSensitive): ?>
                          <span class="swim-badge swim-badge--amber swim-in-need" title="<?php echo s($r['need']); ?>">⚠ <?php echo s(mb_strimwidth($r['need'], 0, 42, '…', 'UTF-8')); ?></span>
                        <?php else: ?>
                          <span class="swim-badge swim-badge--amber" title="Necesidad especial (dato sensible)">⚠ NE</span>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="swim-small"><?php echo s($r['period'] !== '' ? $r['period'] : '—'); ?></td>
                  <td><?php echo swim_category_chip($catalog, $r['category']); ?></td>
                  <td class="swim-mono swim-small"><?php echo s($r['days'] !== '' ? implode(' ', str_split($r['days'])) : '—'); ?></td>
                  <td>
                    <?php if ($r['consents'] === []): ?>
                      <span class="swim-xs swim-muted">Sin firmas</span>
                    <?php else: ?>
                      <div class="swim-row swim-wrap" style="gap:4px">
                        <?php foreach ($r['consents'] as $c): ?>
                          <span class="swim-badge swim-badge--emerald" title="Firmado<?php echo $c['by'] !== '' ? ' por ' . s($c['by']) : ''; ?> el <?php echo s($fmtDate(substr($c['at'], 0, 16))); ?>"><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?><?php echo s($consentLabel($c['code'])); ?></span>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td><span class="swim-badge swim-badge--<?php echo s($st[1]); ?>"><?php echo s($st[0]); ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>
  </div>
</div>

<?php if ($canCreate && $fd['periods'] !== []): ?>
<!-- MODAL: Matricular alumno (ficha completa de inscripción) -->
<div class="swim-modal hidden" data-swim-modal="gc-enroll" role="dialog" aria-modal="true" aria-labelledby="gc-enroll-title">
  <div class="swim-gc-mbox swim-gc-mbox--xl">
    <div class="swim-gc-mhead">
      <h3 id="gc-enroll-title">Matricular alumno · ficha de inscripción<?php echo $period ? ' (Plazas: ' . (int) $occ['free'] . ' libres)' : ''; ?></h3>
      <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
    </div>
    <p class="swim-gc-help">Al registrarlo queda inscrito y el cribado automático le busca clase con esos días y hora; si no hay hueco, pasa a la lista de espera.</p>
    <?php echo swim_mt_form_html($fd, ['can_create' => $canCreate, 'submit_label' => 'Confirmar matrícula']); ?>
  </div>
</div>

<!-- MODAL: Invitar por correo -->
<div class="swim-modal hidden" data-swim-modal="gc-invite" role="dialog" aria-modal="true" aria-labelledby="gc-invite-title">
  <div class="swim-gc-mbox swim-gc-mbox--lg">
    <div class="swim-gc-mhead">
      <h3 id="gc-invite-title">Invitar por correo a inscribirse</h3>
      <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
    </div>
    <?php if ($invitePeriods === []): ?>
      <div class="swim-empty">No hay ningún periodo abierto (fuera de borrador) al que invitar.</div>
    <?php else: ?>
    <form hx-boost="false" class="swim-gc-mbody" data-gc-invite autocomplete="off" novalidate>
      <p class="swim-gc-help" style="margin:0">La familia recibe un correo con un enlace personal a la ficha de inscripción. El enlace solo sirve una vez y caduca.</p>
      <div class="swim-form swim-form-2">
        <div>
          <label class="<?php echo s(swim_label_classes()); ?>" for="gc-inv-email">Email *</label>
          <input id="gc-inv-email" type="email" name="email" maxlength="190" required class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="familia@correo.com">
        </div>
        <div>
          <label class="<?php echo s(swim_label_classes()); ?>" for="gc-inv-name">Nombre (opcional)</label>
          <input id="gc-inv-name" name="name" maxlength="160" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Ej: familia García / Lucía">
        </div>
      </div>
      <div class="swim-form swim-form-2">
        <div>
          <label class="<?php echo s(swim_label_classes()); ?>" for="gc-inv-period">Periodo</label>
          <select id="gc-inv-period" name="period_id" class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
            <?php foreach ($invitePeriods as $p): ?>
              <option value="<?php echo (int) $p['id']; ?>"<?php echo $period && (int) $p['id'] === (int) $period['id'] ? ' selected' : ''; ?>><?php echo s($p['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="<?php echo s(swim_label_classes()); ?>" for="gc-inv-days">El enlace vale</label>
          <select id="gc-inv-days" name="days" class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
            <option value="3">3 días</option>
            <option value="7" selected>7 días</option>
            <option value="14">14 días</option>
            <option value="30">30 días</option>
          </select>
        </div>
      </div>
      <div class="swim-gc-mfoot">
        <button type="button" class="swim-gc-btn swim-gc-btn--soft" data-swim-close>Cancelar</button>
        <button type="submit" class="swim-gc-btn swim-gc-btn--blue"><?php echo swim_icon('mail', 'swim-ico swim-ico--sm'); ?> Enviar invitación</button>
      </div>
    </form>
    <?php endif; ?>
    <div class="swim-gc-invlist">
      <p class="swim-gc-invlist__t">Últimas invitaciones</p>
      <?php if ($invites === []): ?>
        <p class="swim-gc-help">Todavía no se ha enviado ninguna.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($invites as $iv): $stt = $inviteState[$iv['state']] ?? [$iv['state'], 'dark']; ?>
            <li>
              <div class="swim-grow">
                <p class="swim-gc-name"><?php echo s($iv['email']); ?><?php echo !empty($iv['invitee_name']) ? ' · ' . s($iv['invitee_name']) : ''; ?></p>
                <p class="swim-gc-code"><?php echo s((string) ($iv['period_name'] ?? '')); ?> · enviada <?php echo s($fmtDate(substr((string) $iv['created_at'], 0, 16))); ?><?php echo $iv['state'] === 'enviada' ? ' · caduca ' . s($fmtDate(substr((string) $iv['expires_at'], 0, 10))) : ''; ?></p>
              </div>
              <span class="swim-badge swim-badge--<?php echo s($stt[1]); ?>"><?php echo s($stt[0]); ?></span>
              <?php if ($iv['state'] === 'enviada'): ?>
                <button type="button" class="swim-gc-btn swim-gc-btn--soft swim-gc-btn--xs" data-gc-inv-revoke="<?php echo (int) $iv['id']; ?>" data-email="<?php echo s($iv['email']); ?>">Anular</button>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<style>
<?php echo swim_pg_strip_css($S); ?>
<?php echo swim_mt_css($S); ?>
<?php echo $S; ?> .swim-in-fold__sum{list-style:none;display:flex;align-items:center;justify-content:space-between;gap:12px;cursor:pointer}
<?php echo $S; ?> .swim-in-fold__sum::-webkit-details-marker{display:none}
<?php echo $S; ?> .swim-in-fold__sum>span{display:flex;flex-direction:column}
<?php echo $S; ?> .swim-in-fold__n{margin-left:6px;font-size:11px;font-weight:700;color:var(--sw-a-700);background:var(--sw-a-50);border-radius:999px;padding:1px 8px}
<?php echo $S; ?> .swim-in-fold__ico{color:var(--sw-n-500);transition:transform .15s;flex:none}
<?php echo $S; ?> .swim-in-fold[open] .swim-in-fold__ico{transform:rotate(180deg)}
<?php echo $S; ?> .swim-in-fold__sum:focus-visible{outline:2px solid var(--sw-a-500);outline-offset:4px;border-radius:8px}
<?php echo $S; ?> .swim-gc-tabs{display:flex;gap:4px;border-bottom:1px solid var(--sw-n-200);flex-wrap:wrap;margin-bottom:-8px}
<?php echo $S; ?> .swim-gc-tab{display:inline-flex;align-items:center;gap:6px;padding:10px 14px;border:0;border-bottom:2px solid transparent;margin-bottom:-1px;background:none;font:inherit;font-size:13px;font-weight:700;color:var(--sw-n-500);cursor:pointer}
<?php echo $S; ?> .swim-gc-tab:hover{color:var(--sw-n-800)}
<?php echo $S; ?> .swim-gc-tab.is-active{color:var(--sw-a-700);border-bottom-color:var(--sw-a-600)}
<?php echo $S; ?> .swim-gc-tab:focus-visible{outline:2px solid var(--sw-a-500);outline-offset:2px;border-radius:6px}
<?php echo $S; ?> .swim-gc-panel{display:flex;flex-direction:column;gap:24px;min-width:0}
<?php echo $S; ?> .swim-gc-mbox.swim-gc-mbox--lg{max-width:640px}
<?php echo $S; ?> .swim-gc-mbox.swim-gc-mbox--xl{max-width:920px}
<?php echo $S; ?> .swim-gc-mbox .swim-in-form{margin-top:0}
<?php echo $S; ?> .swim-gc-btn--xs{padding:4px 10px;font-size:11px}
<?php echo $S; ?> .swim-gc-invlist{border-top:1px solid var(--sw-n-200);padding-top:12px}
<?php echo $S; ?> .swim-gc-invlist__t{margin:0 0 8px;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-invlist ul{list-style:none;margin:0;padding:0;display:grid;gap:8px}
<?php echo $S; ?> .swim-gc-invlist li{display:flex;align-items:center;gap:10px;border:1px solid var(--sw-n-200);border-radius:12px;padding:8px 12px;min-width:0}
<?php echo $S; ?> .swim-gc-invlist li .swim-gc-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
<?php echo $S; ?> .swim-gc-main{max-width:80rem;margin:0 auto;padding:24px 8px 8px;display:flex;flex-direction:column;gap:24px}
<?php echo $S; ?> .swim-gc-card{background:var(--sw-card);border:1px solid var(--sw-n-200);border-radius:16px;box-shadow:0 1px 2px rgba(0,0,0,.05);min-width:0}
<?php echo $S; ?> .swim-gc-head{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:24px}
<?php echo $S; ?> .swim-gc-title{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
<?php echo $S; ?> .swim-gc-title h2{margin:0;font-size:20px;line-height:28px;font-weight:700;color:var(--sw-n-900)}
<?php echo $S; ?> .swim-gc-head p{margin:4px 0 0;font-size:12px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-pill{background:var(--sw-a-100);color:var(--sw-a-700);font-size:12px;font-weight:700;padding:2px 10px;border-radius:999px;white-space:nowrap}
<?php echo $S; ?> .swim-gc-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
<?php echo $S; ?> select.swim-gc-period{width:210px!important;max-width:100%}
<?php echo $S; ?> .swim-gc-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:12px;font-size:12px;font-weight:700;border:1px solid transparent;cursor:pointer;text-decoration:none;white-space:nowrap;font-family:inherit;line-height:16px}
<?php echo $S; ?> .swim-gc-btn--soft{background:var(--sw-n-100);color:var(--sw-n-800);border-color:var(--sw-n-300)}
<?php echo $S; ?> .swim-gc-btn--soft:hover{background:var(--sw-n-200)}
<?php echo $S; ?> .swim-gc-btn--blue{background:var(--sw-a-600);color:var(--sw-on);box-shadow:0 1px 3px rgba(0,0,0,.15)}
<?php echo $S; ?> .swim-gc-btn--blue:hover{background:var(--sw-a-700)}
<?php echo $S; ?> .swim-gc-btn[disabled]{opacity:.55;cursor:not-allowed}
<?php echo $S; ?> .swim-gc-blue{color:var(--sw-a-600)}
<?php echo $S; ?> .swim-gc-occ{padding:20px}
<?php echo $S; ?> .swim-gc-occ__top{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:8px;font-size:12px;font-weight:700}
<?php echo $S; ?> .swim-gc-occ__t{color:var(--sw-n-700)}
<?php echo $S; ?> .swim-gc-occ__n{color:var(--sw-a-600)}
<?php echo $S; ?> .swim-gc-bar{display:flex;width:100%;height:14px;background:var(--sw-n-100);border-radius:999px;overflow:hidden}
<?php echo $S; ?> .swim-gc-bar__occ{background:var(--sw-a-600);height:100%}
<?php echo $S; ?> .swim-gc-bar__free{background:var(--sw-g-400);height:100%;animation:swimGcPulse 2s cubic-bezier(.4,0,.6,1) infinite}
<?php echo $S; ?> .swim-gc-occ__legend{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:8px;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-occ__legend span{display:inline-flex;align-items:center;gap:4px}
<?php echo $S; ?> .swim-gc-dot{width:9px;height:9px;border-radius:999px;display:inline-block}
<?php echo $S; ?> .swim-gc-dot--blue{background:var(--sw-a-600)}
<?php echo $S; ?> .swim-gc-dot--green{background:var(--sw-g-400)}
<?php echo $S; ?> .swim-gc-occ__note{margin:8px 0 0;font-size:10px;color:var(--sw-n-400)}
<?php echo $S; ?> .swim-gc-roster{overflow:hidden}
<?php echo $S; ?> .swim-gc-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:16px;border-bottom:1px solid var(--sw-n-200);background:var(--sw-n-50)}
<?php echo $S; ?> input.swim-gc-q{width:100%;max-width:320px;padding:6px 12px;font-size:12px;background:var(--sw-card);border:1px solid var(--sw-n-200);border-radius:12px;outline:none;font-family:inherit;color:var(--sw-n-800)}
<?php echo $S; ?> input.swim-gc-q:focus{box-shadow:0 0 0 2px color-mix(in srgb,var(--sw-a-500) 50%,transparent)}
<?php echo $S; ?> .swim-gc-filter{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-filter span{font-weight:700}
<?php echo $S; ?> .swim-gc-filter select{background:var(--sw-card);border:1px solid var(--sw-n-200);border-radius:8px;padding:4px 8px;font-size:12px;font-family:inherit;color:var(--sw-n-800);max-width:220px}
<?php echo $S; ?> .swim-gc-tablewrap{overflow-x:auto}
<?php echo $S; ?> .swim-gc-table{width:100%;border-collapse:collapse;text-align:left;font-size:12px;color:var(--sw-n-600)}
<?php echo $S; ?> .swim-gc-table thead{background:var(--sw-n-100);color:var(--sw-n-700)}
<?php echo $S; ?> .swim-gc-table th{padding:14px;font-size:11px;font-weight:700;text-transform:uppercase;border-bottom:1px solid var(--sw-n-200);white-space:nowrap}
<?php echo $S; ?> .swim-gc-table td{padding:14px;border-bottom:1px solid var(--sw-n-200);vertical-align:middle}
<?php echo $S; ?> .swim-gc-table tbody tr:hover{background:var(--sw-n-50)}
<?php echo $S; ?> .swim-gc-table tr.is-baja{opacity:.65}
<?php echo $S; ?> .swim-gc-r{text-align:right;white-space:nowrap}
<?php echo $S; ?> .swim-gc-who{display:flex;align-items:center;gap:12px;min-width:180px}
<?php echo $S; ?> .swim-gc-av{width:32px;height:32px;border-radius:999px;background:var(--sw-a-100);color:var(--sw-a-700);font-weight:700;font-size:12px;display:grid;place-items:center;flex:none}
<?php echo $S; ?> .swim-gc-name{margin:0;font-weight:700;color:var(--sw-n-800)}
<?php echo $S; ?> .swim-gc-code{margin:0;font-size:10px;color:var(--sw-n-400)}
<?php echo $S; ?> .swim-gc-group{display:flex;flex-direction:column;align-items:flex-start;gap:3px}
<?php echo $S; ?> .swim-gc-slot{font-weight:600;color:var(--sw-n-700);font-size:11px;white-space:nowrap}
<?php echo $S; ?> .swim-gc-slot--none{color:var(--sw-n-400);font-weight:500}
<?php echo $S; ?> .swim-gc-more{font-size:10px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-state{display:inline-flex;align-items:center;gap:4px;padding:2px 10px;border-radius:999px;font-size:10px;font-weight:700;white-space:nowrap}
<?php echo $S; ?> .swim-gc-i9{width:10px;height:10px}
<?php echo $S; ?> .swim-gc-state--matriculado{background:var(--sw-g-100);color:var(--sw-g-800)}
<?php echo $S; ?> .swim-gc-state--reserva{background:var(--sw-y-50);color:var(--sw-y-700)}
<?php echo $S; ?> .swim-gc-state--baja{background:var(--sw-r-100);color:var(--sw-r-800)}
<?php echo $S; ?> .swim-gc-sub{display:block;margin-top:3px;font-size:10px;color:var(--sw-n-400)}
<?php echo $S; ?> .swim-gc-alert{display:inline-block;padding:2px 8px;background:var(--sw-y-50);color:var(--sw-y-700);border-radius:4px;font-weight:700;font-size:10px}
<?php echo $S; ?> .swim-gc-noalert{color:var(--sw-n-400);font-size:11px}
<?php echo $S; ?> .swim-gc-ico{display:inline-grid;place-items:center;width:28px;height:28px;border-radius:8px;color:var(--sw-n-400);text-decoration:none}
<?php echo $S; ?> .swim-gc-ico .swim-ico{width:15px;height:15px}
<?php echo $S; ?> .swim-gc-ico:hover{color:var(--sw-a-600);background:var(--sw-a-50)}
<?php echo $S; ?> .swim-gc-ico--sync:hover{color:var(--sw-g-600);background:var(--sw-g-50)}
<?php echo $S; ?> .swim-gc-foot{margin:0;padding:10px 16px;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-emptyall{margin:16px}
<?php echo $S; ?> .swim-gc-mbox{background:var(--sw-card);color:var(--sw-n-800);border-radius:16px;width:100%;max-width:448px;max-height:92vh;overflow:auto;padding:24px;box-shadow:0 25px 50px -12px rgba(0,0,0,.25);display:flex;flex-direction:column;gap:16px}
<?php echo $S; ?> .swim-gc-mhead{display:flex;justify-content:space-between;align-items:center;gap:12px;padding-bottom:12px;border-bottom:1px solid var(--sw-n-200)}
<?php echo $S; ?> .swim-gc-mhead h3{margin:0;font-size:14px;font-weight:700;color:var(--sw-n-900)}
<?php echo $S; ?> .swim-gc-mbody{display:flex;flex-direction:column;gap:12px;font-size:12px}
<?php echo $S; ?> .swim-gc-mfoot{display:flex;justify-content:flex-end;gap:8px;padding-top:12px}
<?php echo $S; ?> .swim-gc-help{margin:4px 0 0;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-gc-days{display:flex;gap:6px;flex-wrap:wrap}
<?php echo $S; ?> .swim-gc-day{position:relative;cursor:pointer}
<?php echo $S; ?> .swim-gc-day input{position:absolute;opacity:0;pointer-events:none}
<?php echo $S; ?> .swim-gc-day span{display:inline-grid;place-items:center;width:36px;height:32px;border-radius:10px;border:1px solid var(--sw-n-300);background:var(--sw-n-50);font-weight:800;color:var(--sw-n-700)}
<?php echo $S; ?> .swim-gc-day input:checked+span{background:var(--sw-a-600);border-color:var(--sw-a-600);color:var(--sw-on)}
<?php echo $S; ?> .swim-gc-day input:focus-visible+span{box-shadow:0 0 0 2px color-mix(in srgb,var(--sw-a-500) 50%,transparent)}
@keyframes swimGcPulse{0%,100%{opacity:1}50%{opacity:.55}}
@media (max-width:720px){<?php echo $S; ?> .swim-gc-main{padding:16px 0 0;gap:16px}<?php echo $S; ?> .swim-gc-head{padding:18px}<?php echo $S; ?> .swim-gc-filter{width:100%}<?php echo $S; ?> .swim-gc-filter select{flex:1;max-width:none}<?php echo $S; ?> input.swim-gc-q{max-width:none}<?php echo $S; ?> .swim-gc-mbox{padding:18px}}
</style>
<script data-fragment-script="swim-curso">
(function () {
  var root = document.querySelector('[data-swim-view="curso"]'); if (!root || !window.SwimUI) return;
  var DATA = <?php echo swim_js($payload); ?>;
  <?php echo swim_pg_strip_js(); ?>

  var per = root.querySelector('[data-gc-period]');
  if (per) per.addEventListener('change', function () { SwimUI.go('router.php?view=natacion_curso&period_id=' + encodeURIComponent(per.value)); });

  /* Buscador y filtro de grupo */
  var q = root.querySelector('[data-gc-q]'), grp = root.querySelector('[data-gc-group]');
  var rows = Array.prototype.slice.call(root.querySelectorAll('[data-gc-row]'));
  var none = root.querySelector('[data-gc-none]'), count = root.querySelector('[data-gc-count]');
  var fold = function (v) { return String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  function apply() {
    var term = fold(q ? q.value.trim() : ''), g = grp ? grp.value : '', shown = 0;
    rows.forEach(function (tr) {
      var ok = !term || fold(tr.getAttribute('data-q')).indexOf(term) >= 0;
      if (ok && g) {
        if (g.indexOf('cat:') === 0) ok = tr.getAttribute('data-cat') === g.slice(4);
        else if (g.indexOf('t:') === 0) ok = tr.getAttribute('data-t').indexOf(',' + g.slice(2) + ',') >= 0;
        else if (g.indexOf('st:') === 0) ok = tr.getAttribute('data-st') === g.slice(3);
        else if (g === 'alert') ok = tr.getAttribute('data-alert') === '1';
      }
      tr.classList.toggle('hidden', !ok); if (ok) shown++;
    });
    if (none) none.classList.toggle('hidden', shown > 0 || !rows.length);
    if (count) count.textContent = shown + ' de ' + rows.length + ' alumnos';
  }
  if (q) q.addEventListener('input', SwimUI.debounce(apply, 120));
  if (grp) grp.addEventListener('change', apply);
  apply();

  /* Pestañas: Alumnos del curso | Ficha de inscripción */
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-gc-tab]'); if (!t) return;
    var tab = t.getAttribute('data-gc-tab');
    root.querySelectorAll('[data-gc-tab]').forEach(function (b) { var on = b === t; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    root.querySelectorAll('[data-gc-panel]').forEach(function (p) { p.classList.toggle('hidden', p.getAttribute('data-gc-panel') !== tab); });
    try { var u = new URL(document.URL); if (tab === 'ficha') u.searchParams.set('tab', 'ficha'); else u.searchParams.delete('tab'); history.replaceState(history.state, '', u.toString()); } catch (err) {}
    var su = root.getAttribute('data-swim-url') || ''; su = su.replace(/&tab=ficha/, ''); root.setAttribute('data-swim-url', tab === 'ficha' ? su + '&tab=ficha' : su);
  });

  /* Ficha de inscripción: formulario compartido y configuración */
  var FORM = <?php echo swim_js(swim_mt_form_js_data($fd, $canCreate)); ?>;
  FORM.canEdit = <?php echo $canEdit ? 'true' : 'false'; ?>;
  <?php echo swim_mt_form_js(); ?>
  var ctrl = null;
  var enrollForm = root.querySelector('[data-swim-modal="gc-enroll"] [data-swim-in-form]');
  if (enrollForm) {
    ctrl = window.SwimInsForm(enrollForm, FORM, {
      onSubmit: function (fd, done) {
        fd.append('autoassign', '1');
        SwimUI.post('natacion_curso', 'curso_inscription_submit', fd).then(function (r) {
          done(r);
          if (r && r.ok) { SwimUI.closeModal('gc-enroll'); ctrl.reset(); }
          SwimUI.handle(r);
        });
      }
    });
  }
  (function () {
    var DATA = FORM, S = FORM.settings, VIEW = 'natacion_curso', form = enrollForm;
    var $ = function (sel) { return root.querySelector(sel); };
    var $$ = function (sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };
  /* ── Configuración de la ficha ── */
  function readSettings() {
    var t = {}; $$('[data-swim-in-set]').forEach(function (i) { t[i.getAttribute('data-swim-in-set')] = i.checked; });
    S.obligatorio = !!t.obligatorio; S.salud = !!t.salud;
    S.specialties = $$('[data-swim-in-spec]').filter(function (i) { return i.checked; }).map(function (i) { return i.value; });
    $$('[data-swim-in-consent]').forEach(function (i) { if (S.consents[i.value]) S.consents[i.value].active = i.checked; });
  }
  var stateEl = $('[data-swim-in-savestate]');
  function setState(txt, cls) { if (!stateEl || !DATA.canEdit) return; stateEl.className = 'swim-in-savestate' + (cls ? ' ' + cls : ''); stateEl.textContent = txt; }
  function save(manual) {
    if (!DATA.canEdit) return;
    readSettings();
    if (!S.specialties.length) { SwimUI.toast('Marca al menos una especialidad.', 'error'); return; }
    setState('Guardando…', 'is-busy');
    SwimUI.post(VIEW, 'curso_form_settings_save', {
      op: 'save', obligatorio: S.obligatorio ? 1 : 0, salud: S.salud ? 1 : 0,
      specialties_sent: 1, specialties: S.specialties,
      consents_sent: 1, consents: Object.keys(S.consents).filter(function (k) { return S.consents[k].active; })
    }).then(function (r) {
      if (r && r.ok) { setState('✓ Guardado', ''); if (manual) SwimUI.toast(r.message || 'Guardado.', 'success'); }
      else { setState('No se guardó', 'is-err'); SwimUI.handle(r, { reload: false }); }
    });
  }
  var saveSoon = SwimUI.debounce(function () { save(false); }, 450);
  root.addEventListener('change', function (e) {
    var t = e.target;
    if (t.matches('[data-swim-in-set],[data-swim-in-spec],[data-swim-in-consent]')) {
      if (t.matches('[data-swim-in-spec]') && !t.checked && $$('[data-swim-in-spec]').filter(function (i) { return i.checked; }).length === 0) {
        t.checked = true; SwimUI.toast('Debe quedar al menos una especialidad en la ficha.', 'error'); return;
      }
      readSettings(); if (ctrl) ctrl.apply(); var sc = root.querySelector('[data-swim-in-speccount]'); if (sc) sc.textContent = S.specialties.length + ' de ' + $$('[data-swim-in-spec]').length + ' marcadas'; setState('Cambios sin guardar…', 'is-busy'); saveSoon();
      return;
    }
  });
  root.addEventListener('input', function (e) {
    var t = e.target;
    if (t.matches('[data-swim-in-clabel]')) {
      var code = $('[data-swim-in-ccode]');
      if (code && !code.dataset.touched) code.value = slug(t.value);
    }
    if (t.matches('[data-swim-in-ccode]')) t.dataset.touched = t.value ? '1' : '';
  });
  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-swim-in-save]'); if (b) { e.preventDefault(); save(true); return; }
    var rm = e.target.closest('[data-swim-in-remove]');
    if (rm) {
      e.preventDefault(); e.stopPropagation();
      var code = rm.getAttribute('data-swim-in-remove');
      SwimUI.confirm('¿Quitar el consentimiento «' + rm.getAttribute('data-label') + '» de la ficha? Las firmas ya registradas se conservan.', { tone: 'danger', accept: 'Quitar' }).then(function (ok) {
        if (!ok) return;
        SwimUI.post(VIEW, 'curso_form_settings_save', { op: 'remove_consent', consent_code: code }).then(function (r) { SwimUI.handle(r); });
      });
      return;
    }
  });
  function slug(v) {
    return String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40);
  }
  var addc = $('[data-swim-in-addc]');
  if (addc) addc.addEventListener('submit', function (e) {
    e.preventDefault();
    var label = addc.querySelector('[name="consent_label"]').value.trim();
    var code = addc.querySelector('[name="consent_code"]').value.trim() || slug(label);
    if (!label) { SwimUI.toast('Escribe la etiqueta del consentimiento.', 'error'); return; }
    if (!/^[a-z_]{2,40}$/.test(code)) { SwimUI.toast('El código solo admite minúsculas y guion bajo (sin números).', 'error'); return; }
    SwimUI.post(VIEW, 'curso_form_settings_save', { op: 'add_consent', consent_code: code, consent_label: label }).then(function (r) { SwimUI.handle(r); });
  });
  })();

  /* Invitar por correo */
  var inv = root.querySelector('[data-gc-invite]');
  if (inv) {
    inv.addEventListener('submit', function (e) {
      e.preventDefault();
      var email = inv.querySelector('[name="email"]');
      if (!email.value.trim() || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.value.trim())) { SwimUI.toast('Escribe un email válido.', 'error'); email.focus(); return; }
      var btn = inv.querySelector('[type=submit]'); btn.disabled = true;
      var ifd = new FormData(inv), cs = getComputedStyle(root), theme = {};
      ['color-primary', 'color-secondary', 'color-tertiary', 'color-neutral', 'color-surface', 'color-on_primary', 'ds-semantic-status-success', 'ds-semantic-status-warning', 'ds-semantic-status-danger', 'ds-semantic-status-info'].forEach(function (k) { var v = cs.getPropertyValue('--' + k).trim(); if (v) theme[k] = v; });
      ifd.append('theme', JSON.stringify(theme));
      SwimUI.post('natacion_curso', 'curso_invite_send', ifd).then(function (r) {
        btn.disabled = false;
        if (r && r.ok) { inv.reset(); SwimUI.closeModal('gc-invite'); }
        SwimUI.handle(r);
      });
    });
  }
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-gc-inv-revoke]'); if (!t) return;
    SwimUI.confirm('El enlace enviado a ' + t.getAttribute('data-email') + ' dejará de funcionar.', { title: '¿Anular la invitación?', tone: 'danger', accept: 'Anular' }).then(function (ok) {
      if (!ok) return;
      SwimUI.post('natacion_curso', 'curso_invite_revoke', { id: t.getAttribute('data-gc-inv-revoke') }).then(function (r) { SwimUI.handle(r); });
    });
  });
})();
</script>
</div>
