<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/horario_diario.php
// HORARIO DE USO DIARIO: proyección del horario curso en una fecha concreta, con la asistencia,
// los huecos que liberan las ausencias avisadas y las reasignaciones (apoyo, cambio puntual, recuperación).
// Vista alternativa «Horario del Curso (General)»: la plantilla semanal del periodo, sin marcas.

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/diario_helpers.php';
require_once dirname(__DIR__) . '/includes/semana_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);
$canEdit = swim_can('natacion_horario_diario.editar', $gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);

$today = swim_today();
$date = swim_valid_date((string) ($_GET['date'] ?? '')) ?? $today;
$mode = ($_GET['tab'] ?? '') === 'curso' ? 'curso' : 'diario';
$days = swim_days();
$monthNames = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$dowNames = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
$dateTs = (int) strtotime($date);
$dateLong = $dowNames[(int) date('N', $dateTs)] . ' ' . (int) date('j', $dateTs) . ' de ' . $monthNames[(int) date('n', $dateTs)] . ' de ' . date('Y', $dateTs);
$shiftDate = static function (string $d, int $dir): string {
    $next = date('Y-m-d', (int) strtotime($d . ($dir > 0 ? ' +1 day' : ' -1 day')));
    if ((int) date('N', (int) strtotime($next)) === 7) {
        $next = date('Y-m-d', (int) strtotime($next . ($dir > 0 ? ' +1 day' : ' -1 day')));
    }
    return $next;
};
$prevDate = $shiftDate($date, -1);
$nextDate = $shiftDate($date, 1);
$isFuture = $date > $today;
$isPast = $date < $today;

$projection = ['date' => $date, 'day' => null, 'period' => null, 'teachers' => [], 'totals' => []];
$reason = null;
$categories = [];
$period = null;
$boardStudents = [];
$allStudents = [];
$pendingSupport = [];
$absences = [];
$periodTeachers = [];
$course = [];
$courseDay = null;
$dayCounts = [];
$loadError = false;
try {
    $projection = swim_day_projection($pdo, $date);
    $reason = swimd_non_lective_reason($projection);
    $period = $projection['period'] ?: swim_selected_period($pdo);
    $categories = swim_categories($pdo, $period ? (int) $period['id'] : null);
    if ($period) {
        $periodTeachers = swim_period_teachers($pdo, (int) $period['id']);
    }
    $ids = [];
    foreach ($projection['teachers'] as $col) {
        foreach ($col['slots'] as $slot) {
            foreach ($slot['regular'] as $r) {
                $ids[] = (int) $r['student_id'];
            }
            foreach ($slot['extras'] as $x) {
                $ids[] = (int) $x['student_id'];
            }
        }
    }
    if ($mode === 'curso' && $period) {
        $courseDay = isset($days[(string) ($_GET['day'] ?? '')]) && in_array((string) $_GET['day'], $period['weekdays_list'], true)
            ? (string) $_GET['day']
            : (($projection['day'] && in_array($projection['day'], $period['weekdays_list'], true)) ? $projection['day'] : ($period['weekdays_list'][0] ?? 'L'));
        $refDate = ($date >= $period['starts_on'] && $date <= $period['ends_on']) ? $date : swim_reference_date($period);
        $course = swim_course_day($pdo, $period, $courseDay, $refDate);
        foreach ($course as $col) {
            foreach ($col['slots'] as $slot) {
                foreach ($slot['student_ids'] as $sid) {
                    $ids[] = (int) $sid;
                }
            }
        }
        $dc = $pdo->prepare('SELECT cs.day, COUNT(DISTINCT ss.student_id) AS n FROM mod_swim_course_slots cs INNER JOIN mod_swim_slot_students ss ON ss.slot_id = cs.id WHERE cs.period_id = :p AND ss.valid_from <= :d1 AND (ss.valid_until IS NULL OR ss.valid_until >= :d2) GROUP BY cs.day');
        $dc->execute([':p' => (int) $period['id'], ':d1' => $refDate, ':d2' => $refDate]);
        foreach ($dc->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $dayCounts[(string) $row['day']] = (int) $row['n'];
        }
    }
    $boardStudents = swim_students_brief($pdo, $ids, $canSensitive);
    if ($mode === 'diario' && $reason === null) {
        foreach ($pdo->query('SELECT id, first_name, last_name, category, student_code FROM mod_swim_students WHERE is_active = 1 ORDER BY first_name, last_name')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $allStudents[(int) $row['id']] = [
                'n' => trim((string) $row['first_name'] . ' ' . (string) $row['last_name']),
                'c' => (string) ($row['student_code'] ?: ('STU-' . (1000 + (int) $row['id']))),
                'cat' => (string) $row['category'],
            ];
        }
        $ps = $pdo->query("SELECT ss.proposal_id, ss.student_id, p.code, p.title, p.category_code FROM mod_swim_support_students ss INNER JOIN mod_swim_support_proposals p ON p.id = ss.proposal_id WHERE ss.status = 'pendiente' AND p.status IN ('aprobada', 'asignada') ORDER BY p.code, ss.id");
        foreach ($ps->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $pendingSupport[] = ['pid' => (int) $row['proposal_id'], 'sid' => (int) $row['student_id'], 'code' => (string) $row['code'], 'title' => (string) $row['title'], 'cat' => (string) ($row['category_code'] ?? '')];
        }
    }
    $ab = $pdo->prepare('SELECT a.id, a.user_id, a.date_from, a.date_to, a.reason, u.name FROM mod_swim_teacher_absences a LEFT JOIN users u ON u.id = a.user_id WHERE a.date_to >= :d ORDER BY a.date_from, a.id');
    $ab->execute([':d' => min($date, $today)]);
    foreach ($ab->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $absences[] = ['id' => (int) $row['id'], 'user_id' => (int) $row['user_id'], 'name' => (string) ($row['name'] ?? ''), 'from' => (string) $row['date_from'], 'to' => (string) $row['date_to'], 'reason' => (string) ($row['reason'] ?? '')];
    }
} catch (Throwable $e) {
    $loadError = true;
    error_log('escuela_natacion horario_diario: ' . $e->getMessage());
}

// Índices de la proyección.
$slotsJs = [];
$regularByStudent = [];
$cambioDest = [];
$spots = [];
$k = ['clases' => 0, 'esperados' => 0, 'avisadas' => 0, 'libres' => 0, 'extras' => 0, 'presentes' => 0, 'ausentes' => 0, 'justificados' => 0, 'pendientes' => 0, 'marcados' => 0];
foreach ($projection['teachers'] as $col) {
    $t = $col['teacher'];
    foreach ($col['slots'] as $slot) {
        $sid = (int) $slot['id'];
        $slotsJs[$sid] = [
            'id' => $sid, 'tid' => $t['user_id'], 'teacher' => $t['name'], 'color' => $t['color'], 'start' => $slot['start_time'], 'end' => $slot['end_time'],
            'cat' => $slot['category_code'], 'free' => (int) $slot['free'], 'cap' => (int) $slot['capacity'], 'absent' => (bool) $col['absent'],
            'specs' => $t['specialties'],
            'in' => array_merge(array_map(static fn($r) => (int) $r['student_id'], $slot['regular']), array_map(static fn($x) => (int) $x['student_id'], $slot['extras'])),
        ];
        $hasClass = $slot['regular'] !== [] || $slot['extras'] !== [];
        if ($hasClass) {
            $k['clases']++;
        }
        foreach ($slot['regular'] as $r) {
            $regularByStudent[(int) $r['student_id']] = ['slot' => $sid, 'teacher' => $t['name'], 'start' => $slot['start_time'], 'end' => $slot['end_time'], 'status' => $r['status']];
            if ($r['status'] === 'avisada' || $r['status'] === 'cambio') {
                $k['avisadas'] += $r['status'] === 'avisada' && empty($slot['outside_week_hours']) ? 1 : 0;
            } else {
                $k['esperados']++;
            }
        }
        foreach ($slot['extras'] as $x) {
            $k['extras']++;
            $k['esperados']++;
            if ($x['kind'] === 'cambio_puntual' && $x['origin_slot_id']) {
                $cambioDest[(int) $x['origin_slot_id'] . ':' . (int) $x['student_id']] = ['slot' => $sid, 'teacher' => $t['name'], 'start' => $slot['start_time']];
            }
        }
        foreach (array_merge($slot['regular'], $slot['extras']) as $r) {
            switch ($r['status']) {
                case 'presente':
                case 'retraso':
                    $k['presentes']++;
                    $k['marcados']++;
                    break;
                case 'ausente':
                    $k['ausentes']++;
                    $k['marcados']++;
                    break;
                case 'justificado':
                    $k['justificados']++;
                    $k['marcados']++;
                    break;
                case 'pendiente':
                case 'reservado':
                    $k['pendientes']++;
                    break;
            }
        }
        $k['libres'] += (int) $slot['free'];
        if (!$col['absent'] && (int) $slot['free'] > 0) {
            $freedNames = [];
            foreach ($slot['regular'] as $r) {
                if (in_array($r['status'], swim_freeing_statuses(), true)) {
                    $freedNames[] = ['name' => $boardStudents[(int) $r['student_id']]['name'] ?? ('#' . $r['student_id']), 'status' => $r['status']];
                }
            }
            $spots[] = ['slot_id' => $sid, 'teacher' => $t['name'], 'color' => $t['color'], 'start' => $slot['start_time'], 'end' => $slot['end_time'], 'cat' => $slot['category_code'], 'free' => (int) $slot['free'], 'freed' => $freedNames];
        }
    }
}
usort($spots, static fn($a, $b) => [($a['freed'] === [] ? 1 : 0), $a['start'], $a['teacher']] <=> [($b['freed'] === [] ? 1 : 0), $b['start'], $b['teacher']]);
$attendancePct = $k['marcados'] > 0 ? (int) round(100 * $k['presentes'] / $k['marcados']) : null;

$statusLabels = swim_mark_statuses() + ['pendiente' => 'Pendiente'];
$kindLabels = swimd_extra_kinds();
$selfParams = ['date' => $date !== $today ? $date : null, 'tab' => $mode === 'curso' ? 'curso' : null, 'day' => $mode === 'curso' ? $courseDay : null];
$selfUrl = swim_view_url('natacion_horario_diario', $selfParams);
$urlFor = static fn(array $p): string => swim_view_url('natacion_horario_diario', $p);
$hasBoard = $reason === null && $projection['teachers'] !== [];
$emptyBoard = $reason === null && $projection['teachers'] === [];

$stuLabel = static function (int $id) use ($boardStudents): string {
    return $boardStudents[$id]['name'] ?? ('Alumno #' . $id);
};
$neBadge = static function (int $id) use ($boardStudents, $canSensitive): string {
    $s = $boardStudents[$id] ?? null;
    if (!$s || !$s['has_special_need']) {
        return '';
    }
    $title = $canSensitive && $s['special_need'] !== '' ? $s['special_need'] : 'Necesidad especial';
    return '<span class="swim-hd-ne" title="' . s($title) . '">⚠ NE</span>';
};
$teacherHead = static function (array $t, bool $absent, int $count, string $range, bool $canEdit, bool $realAbs = true, string $wkWeek = '') use ($categories): string {
    $weekOff = !empty($t['week_off']);
    $weekHours = empty($t['week_override']) || $weekOff ? null : ($t['week_hours'] ?? null);
    $chips = '';
    foreach (array_slice($t['specialties'], 0, 3) as $code) {
        $chips .= '<span class="swim-hd-th__chip">' . s(mb_substr(swim_category_label($categories, $code), 0, 7)) . '</span>';
    }
    if (count($t['specialties']) > 3) {
        $chips .= '<span class="swim-hd-th__chip">+' . (count($t['specialties']) - 3) . '</span>';
    }
    $html = '<div class="swim-hd-th' . ($absent ? ' is-absent' : '') . '" style="--tc:' . s($absent ? 'var(--sw-y-500)' : $t['color']) . '">';
    $html .= '<div class="swim-row"><span class="swim-hd-th__av">' . s($t['initials']) . '</span><div class="swim-grow"><div class="swim-hd-th__name">' . s($t['name']) . '</div><div class="swim-hd-th__role">' . s($t['role']) . '</div></div>';
    if ($canEdit) {
        $html .= '<button type="button" class="swim-hd-th__btn" data-hd-absence="' . (int) $t['user_id'] . '" title="Ausencia temporal de ' . s($t['name']) . '">' . swim_icon('calendar', 'swim-ico swim-ico--sm') . '</button>';
    }
    $html .= '</div>';
    if ($weekOff || $weekHours) {
        $html .= '<div class="swim-hd-th__wk">' . swim_wk_chip($weekOff, $weekHours[0] ?? null, $weekHours[1] ?? null, (string) ($t['week_notes'] ?? '')) . '</div>';
    }
    if ($absent && ($realAbs || !$weekOff)) {
        $html .= '<div class="swim-hd-th__absent">' . swim_icon('alert', 'swim-ico swim-ico--sm') . ' Profesor ausente' . ($canEdit ? ' · <button type="button" class="swim-hd-th__link" data-hd-absence="' . (int) $t['user_id'] . '">Gestionar ausencia</button>' : '') . '</div>';
    } else {
        $html .= '<div class="swim-hd-th__time swim-mono">' . s($range) . '</div>';
    }
    if ($canEdit && $wkWeek !== '') {
        $html .= '<button type="button" class="swim-hd-th__wklink" data-wk-open data-wk-user="' . (int) $t['user_id'] . '" data-wk-week="' . s($wkWeek) . '">' . swim_icon('calendar', 'swim-ico swim-ico--sm') . ' Cambiar disponibilidad de la semana</button>';
    }
    $html .= '<div class="swim-hd-th__foot"><span class="swim-row" style="gap:4px;flex-wrap:wrap">' . $chips . '</span><span class="swim-hd-th__n"><b>' . $count . '</b> alumnos</span></div></div>';
    return $html;
};
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="horario_diario" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <div class="swim-card swim-hd-head">
    <div class="swim-grow">
      <h2 class="swim-hd-h2"><?php echo swim_icon('calendar', 'swim-ico swim-ico--lg swim-hd-brand'); ?> Horario de Uso Diario</h2>
      <p class="swim-hd-sub">Proyecta horarios diarios de todo el curso: conecta el Horario General del Curso con las ausencias avisadas y libera huecos para apoyo o cambios puntuales.</p>
    </div>
    <div class="swim-hd-datenav swim-noprint" role="group" aria-label="Fecha del horario">
      <a class="swim-btn swim-btn--ghost swim-btn--sm swim-btn--icon" <?php echo swim_nav_attrs($urlFor(['date' => $prevDate, 'tab' => $selfParams['tab']])); ?> title="Día anterior" aria-label="Día anterior"><?php echo swim_icon('chevron-left'); ?></a>
      <input type="date" class="<?php echo s(swim_field_classes('text', 'sm')); ?> swim-hd-dateinput" value="<?php echo s($date); ?>" data-hd-date aria-label="Fecha">
      <a class="swim-btn swim-btn--ghost swim-btn--sm swim-btn--icon" <?php echo swim_nav_attrs($urlFor(['date' => $nextDate, 'tab' => $selfParams['tab']])); ?> title="Día siguiente" aria-label="Día siguiente"><?php echo swim_icon('chevron-right'); ?></a>
      <a class="swim-btn swim-btn--sm <?php echo $date === $today ? 'swim-btn--soft' : 'swim-btn--blue'; ?>" <?php echo swim_nav_attrs($urlFor(['tab' => $selfParams['tab']])); ?>>Hoy</a>
    </div>
    <?php if ($period): ?>
    <div class="swim-hd-headbtns swim-noprint">
      <a class="swim-hd-hbtn swim-hd-hbtn--cribado" <?php echo swim_nav_attrs(swim_view_url('natacion_cribado', ['period_id' => (int) $period['id'], 'audit' => 1])); ?> data-hd-cribado="<?php echo (int) $period['id']; ?>" title="Abre el Cribado con la auditoría del pre-horario"><?php echo swim_icon('filter', 'swim-ico swim-ico--sm'); ?> Aplicar Cribado</a>
      <?php if ($canEdit && $periodTeachers !== []): ?>
      <button type="button" class="swim-hd-hbtn swim-hd-hbtn--add" data-swim-open="hd-block"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Añadir Bloque</button>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="swim-hd-toggle swim-noprint">
    <div class="swim-hd-toggle__btns">
      <a class="swim-hd-tab<?php echo $mode === 'curso' ? ' is-curso' : ''; ?>" <?php echo swim_nav_attrs($urlFor(['date' => $date !== $today ? $date : null, 'tab' => 'curso'])); ?>><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?> Horario del Curso (General)</a>
      <a class="swim-hd-tab<?php echo $mode === 'diario' ? ' is-diario' : ''; ?>" <?php echo swim_nav_attrs($urlFor(['date' => $date !== $today ? $date : null])); ?>><?php echo swim_icon('clock', 'swim-ico swim-ico--sm'); ?> Horario de Uso Diario (Proyección &amp; Ausencias)</a>
    </div>
    <span class="swim-hd-toggle__info">
      <?php if ($period): ?>Periodo: <strong><?php echo s($period['name']); ?></strong> · <?php endif; ?><?php echo s($dateLong); ?>
      <?php if ($date === $today): ?><span class="swim-badge swim-badge--emerald"><span class="swim-dot swim-dot--pulse"></span> Hoy</span><?php elseif ($isFuture): ?><span class="swim-badge swim-badge--blue">Futuro</span><?php else: ?><span class="swim-badge">Pasado</span><?php endif; ?>
    </span>
  </div>

<?php if ($loadError): ?>
  <div class="swim-empty">No se pudo cargar el horario de ese día. Inténtalo de nuevo en unos segundos.</div>
<?php elseif ($mode === 'curso'): ?>
  <?php if (!$period): ?>
  <div class="swim-empty"><b>No hay ningún periodo configurado.</b><br>Crea el curso o los intensivos en <a <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Parámetros</a>.</div>
  <?php else: ?>
  <div class="swim-card swim-card--flush">
    <div class="swim-hd-banner"><span><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm swim-hd-brand'); ?> Vista: <strong>Horario General del Curso (Cribado)</strong> · plantilla semanal de «<?php echo s($period['name']); ?>», sin marcas de asistencia</span><span class="swim-muted">Sincronizado con DB</span></div>
    <div class="swim-hd-daytabs swim-daytabs">
      <?php foreach ($period['weekdays_list'] as $d): ?>
      <a class="swim-daytab<?php echo $d === $courseDay ? ' is-active' : ''; ?>" <?php echo swim_nav_attrs($urlFor(['date' => $date !== $today ? $date : null, 'tab' => 'curso', 'day' => $d])); ?>><?php echo s($days[$d]); ?> <span class="swim-daytab__n"><?php echo (int) ($dayCounts[$d] ?? 0); ?></span></a>
      <?php endforeach; ?>
      <?php if ($reason === null && $projection['day'] === $courseDay): ?>
      <a class="swim-btn swim-btn--amber swim-btn--sm swim-hd-cmp" <?php echo swim_nav_attrs($urlFor(['date' => $date !== $today ? $date : null])); ?>><?php echo swim_icon('clock', 'swim-ico swim-ico--sm'); ?> Comparar con el uso del <?php echo s(swimd_fmt_date($date)); ?></a>
      <?php endif; ?>
    </div>
    <?php if ($course === []): ?>
    <div class="swim-empty" style="margin:16px">Ningún profesor tiene activo el <?php echo s($days[$courseDay] ?? $courseDay); ?> en este periodo. Configura los profesores en <a <?php echo swim_nav_attrs(swim_view_url('natacion_parametros', ['period_id' => $period['id']])); ?>>Parámetros</a> y encuadra alumnos en el <a <?php echo swim_nav_attrs(swim_view_url('natacion_cribado', ['period_id' => $period['id']])); ?>>Cribado</a>.</div>
    <?php else: ?>
    <div class="swim-hscroll swim-hd-scroll">
      <div class="swim-hd-cols">
      <?php foreach ($course as $col):
          $t = $col['teacher'];
          $n = 0;
          foreach ($col['slots'] as $sl) { $n += count($sl['student_ids']); }
          ?>
        <div class="swim-hd-col">
          <?php echo $teacherHead($t, false, $n, $t['day']['start_time'] . ' → ' . $t['day']['end_time'], false); ?>
          <?php foreach ($col['slots'] as $sl): $empty = $sl['student_ids'] === []; ?>
          <div class="swim-hd-slot<?php echo $empty ? ' is-empty' : ''; ?>">
            <div class="swim-hd-slot__top"><span class="swim-mono swim-bold"><?php echo s($sl['start_time']); ?> → <?php echo s($sl['end_time']); ?></span><span class="swim-hd-dur"><?php echo (int) $sl['duration_min']; ?>m</span>
              <?php if (!$empty): ?><span class="swim-hd-occ"><?php echo count($sl['student_ids']); ?>/<?php echo (int) $sl['capacity']; ?></span><?php endif; ?></div>
            <?php if ($empty): ?>
            <div class="swim-hd-slot__void">Vacía</div>
            <?php else: ?>
            <div class="swim-hd-slot__cat"><?php echo swim_category_chip($categories, $sl['category_code']); ?></div>
            <div class="swim-hd-list">
              <?php foreach ($sl['student_ids'] as $sidx): ?>
              <div class="swim-hd-stu is-plain"><span class="swim-hd-stu__dot"></span><span class="swim-hd-stu__n"><?php echo s($stuLabel((int) $sidx)); ?></span><?php echo $neBadge((int) $sidx); ?></div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
<?php elseif (isset($projection['closed'])): ?>
  <div class="swim-empty swim-hd-nolect" data-hd-closed>
    <div class="swim-hd-nolect__ico"><?php echo swim_icon('calendar', 'swim-ico swim-ico--xl'); ?></div>
    <b>Día no lectivo: <?php echo s((string) $projection['closed']); ?></b><br>
    <?php echo s($dateLong); ?> · el centro está cerrado: no hay clases que proyectar ni huecos que reasignar.<br>
    <span class="swim-row" style="justify-content:center;margin-top:12px;flex-wrap:wrap">
      <a class="swim-btn swim-btn--ghost swim-btn--sm" <?php echo swim_nav_attrs($urlFor(['date' => $nextDate])); ?>>Día siguiente <?php echo swim_icon('chevron-right', 'swim-ico swim-ico--sm'); ?></a>
      <a class="swim-btn swim-btn--ghost swim-btn--sm" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros', ['period_id' => (int) ($projection['period']['id'] ?? 0) ?: null])); ?>><?php echo swim_icon('settings', 'swim-ico swim-ico--sm'); ?> Festivos del periodo</a>
    </span>
  </div>
<?php elseif ($reason !== null): ?>
  <div class="swim-empty swim-hd-nolect">
    <div class="swim-hd-nolect__ico"><?php echo swim_icon('calendar', 'swim-ico swim-ico--xl'); ?></div>
    <b>Sin horario de uso para el <?php echo s($dateLong); ?></b><br>
    Esta fecha <?php echo s($reason); ?> No hay clases que proyectar ni huecos que reasignar.<br>
    <span class="swim-row" style="justify-content:center;margin-top:12px;flex-wrap:wrap">
      <a class="swim-btn swim-btn--ghost swim-btn--sm" <?php echo swim_nav_attrs($urlFor(['date' => $nextDate])); ?>>Día siguiente <?php echo swim_icon('chevron-right', 'swim-ico swim-ico--sm'); ?></a>
      <a class="swim-btn swim-btn--ghost swim-btn--sm" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>><?php echo swim_icon('settings', 'swim-ico swim-ico--sm'); ?> Periodos y calendario</a>
    </span>
  </div>
<?php elseif ($emptyBoard): ?>
  <div class="swim-empty"><b>Aún no hay horario curso para este día.</b><br>Sigue el flujo: <a <?php echo swim_nav_attrs(swim_view_url('natacion_parametros', ['period_id' => $period['id'] ?? null])); ?>>1 · Parámetros</a> → <a <?php echo swim_nav_attrs(swim_view_url('natacion_cribado', ['period_id' => $period['id'] ?? null])); ?>>2 · Cribado</a> → <a <?php echo swim_nav_attrs(swim_view_url('natacion_horario_curso', ['period_id' => $period['id'] ?? null])); ?>>3 · Horario curso</a>. Después, aquí verás el uso de cada día.</div>
<?php else: ?>
  <div class="swim-hd-kpis">
    <div class="swim-hd-kpi"><span class="swim-hd-kpi__ico" style="--k:var(--sw-a-600)"><?php echo swim_icon('layers'); ?></span><div><div class="swim-hd-kpi__l">Clases del día</div><div class="swim-hd-kpi__v"><?php echo $k['clases']; ?></div><div class="swim-hd-kpi__h"><?php echo count($projection['teachers']); ?> profesores</div></div></div>
    <div class="swim-hd-kpi"><span class="swim-hd-kpi__ico" style="--k:var(--sw-a-700)"><?php echo swim_icon('users'); ?></span><div><div class="swim-hd-kpi__l">Alumnos esperados</div><div class="swim-hd-kpi__v"><?php echo $k['esperados']; ?></div><div class="swim-hd-kpi__h">habituales + extras</div></div></div>
    <div class="swim-hd-kpi is-amber"><span class="swim-hd-kpi__ico" style="--k:var(--sw-y-500)"><?php echo swim_icon('alert'); ?></span><div><div class="swim-hd-kpi__l">Huecos por ausencia avisada</div><div class="swim-hd-kpi__v"><?php echo $k['avisadas']; ?></div><div class="swim-hd-kpi__h">plazas liberadas</div></div></div>
    <div class="swim-hd-kpi"><span class="swim-hd-kpi__ico" style="--k:var(--sw-g-600)"><?php echo swim_icon('plus'); ?></span><div><div class="swim-hd-kpi__l">Plazas libres</div><div class="swim-hd-kpi__v"><?php echo $k['libres']; ?></div><div class="swim-hd-kpi__h">para apoyo o cambios</div></div></div>
    <div class="swim-hd-kpi"><span class="swim-hd-kpi__ico" style="--k:var(--sw-g-600)"><?php echo swim_icon('refresh'); ?></span><div><div class="swim-hd-kpi__l">Extras (apoyo o cambio)</div><div class="swim-hd-kpi__v"><?php echo $k['extras']; ?></div><div class="swim-hd-kpi__h">reasignaciones del día</div></div></div>
    <?php if ($isFuture): ?>
    <div class="swim-hd-kpi"><span class="swim-hd-kpi__ico" style="--k:var(--sw-n-500)"><?php echo swim_icon('clipboard'); ?></span><div><div class="swim-hd-kpi__l">Asistencia</div><div class="swim-hd-kpi__v"><?php echo $k['pendientes']; ?></div><div class="swim-hd-kpi__h">pendiente · fecha futura</div></div></div>
    <?php else: ?>
    <div class="swim-hd-kpi"><span class="swim-hd-kpi__ico" style="--k:var(--sw-g-600)"><?php echo swim_icon('clipboard'); ?></span><div><div class="swim-hd-kpi__l">Asistencia <?php echo $isPast ? 'registrada' : 'de hoy'; ?></div><div class="swim-hd-kpi__v"><?php echo $attendancePct !== null ? $attendancePct . '%' : '—'; ?></div><div class="swim-hd-kpi__h"><?php echo $k['presentes']; ?> presentes · <?php echo $k['ausentes'] + $k['justificados']; ?> faltas · <?php echo $k['pendientes']; ?> pendientes</div></div></div>
    <?php endif; ?>
  </div>

  <div class="swim-hd-layout">
    <section class="swim-card swim-card--flush swim-hd-board">
      <div class="swim-hd-banner">
        <span><?php echo swim_icon('clock', 'swim-ico swim-ico--sm swim-hd-amber'); ?> Vista: <strong>Horario de Uso Diario (Proyección con Ausencias Avisadas)</strong></span>
        <label class="swim-check swim-noprint"><input type="checkbox" data-hd-toggle-empty> Mostrar franjas vacías y profesores sin clase</label>
      </div>
      <div class="swim-hd-legend">
        <?php foreach (['presente' => 'Presente', 'ausente' => 'Ausente', 'justificado' => 'Justificado', 'retraso' => 'Retraso', 'avisada' => 'Ausencia avisada (hueco)', 'cambio' => 'Cambio puntual (sale)', 'reservado' => 'Extra reservado', 'pendiente' => 'Pendiente'] as $st => $lab): ?>
        <span class="swim-hd-lg" data-st="<?php echo s($st); ?>"><i></i><?php echo s($lab); ?></span>
        <?php endforeach; ?>
        <?php if ($canEdit): ?><span class="swim-muted swim-xs">· Pulsa un alumno para marcar su asistencia<?php echo $isFuture ? ' (fecha futura: solo aviso de no asistencia)' : ''; ?>.</span><?php endif; ?>
      </div>
      <div class="swim-hscroll swim-hd-scroll">
        <div class="swim-hd-cols">
        <?php foreach ($projection['teachers'] as $col):
            $t = $col['teacher'];
            $absent = (bool) $col['absent'];
            $n = 0;
            foreach ($col['slots'] as $sl) { $n += count($sl['regular']) + count($sl['extras']); }
            ?>
          <div class="swim-hd-col<?php echo $absent ? ' is-absent' : ''; ?><?php echo $n === 0 ? ' is-idle' : ''; ?>">
            <?php
            $realAbs = $absent;
            if ($absent && !empty($t['week_off'])) {
                try { $realAbs = swim_teacher_absent_on($pdo, (int) $t['user_id'], $date); } catch (Throwable) { $realAbs = false; }
            }
            echo $teacherHead($t, $absent, $n, $t['day']['start_time'] . ' → ' . $t['day']['end_time'], $canEdit, $realAbs, $projection['period'] ? swim_week_start($date) : ''); ?>
            <?php foreach ($col['slots'] as $sl):
                $empty = $sl['regular'] === [] && $sl['extras'] === [];
                $occ = 0;
                foreach ($sl['regular'] as $r) { if (!in_array($r['status'], swim_freeing_statuses(), true)) { $occ++; } }
                $occ += count($sl['extras']);
                ?>
            <?php $outWk = !empty($sl['outside_week_hours']); ?>
            <div class="swim-hd-slot<?php echo $empty ? ' is-empty' : ''; ?><?php echo (int) $sl['freed_by_notice'] > 0 && !$outWk ? ' has-hueco' : ''; ?><?php echo $outWk ? ' swim-wk-out is-outwk' : ''; ?>" data-slot="<?php echo (int) $sl['id']; ?>"<?php echo $outWk ? ' title="Fuera de su disponibilidad esta semana"' : ''; ?>>
              <div class="swim-hd-slot__top">
                <span class="swim-mono swim-bold"><?php echo s($sl['start_time']); ?> → <?php echo s($sl['end_time']); ?></span>
                <span class="swim-hd-dur"><?php echo (int) $sl['duration_min']; ?>m</span>
                <?php if (!$empty): ?><span class="swim-hd-occ<?php echo (int) $sl['free'] > 0 ? ' has-free' : ''; ?>" title="Ocupadas / cupo"><?php echo $occ; ?>/<?php echo (int) $sl['capacity']; ?></span><?php endif; ?>
                <?php if (!$empty && (int) $sl['free'] > 0 && !$absent && $canEdit): ?><button type="button" class="swim-hd-plus" data-hd-reassign="<?php echo (int) $sl['id']; ?>" title="Reasignar: <?php echo (int) $sl['free']; ?> plaza(s) libre(s)" aria-label="Reasignar una plaza libre de <?php echo s($t['name'] . ' ' . $sl['start_time']); ?>"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?></button><?php endif; ?>
              </div>
              <?php if ($empty): ?>
              <div class="swim-hd-slot__void">Sin clase</div>
              <?php else: ?>
              <div class="swim-hd-slot__cat"><?php echo swim_category_chip($categories, $sl['category_code']); ?></div>
              <div class="swim-hd-list">
                <?php foreach ($sl['regular'] as $r):
                    $sidx = (int) $r['student_id'];
                    $st = (string) $r['status'];
                    $attrs = 'data-hd-stu data-slot="' . (int) $sl['id'] . '" data-student="' . $sidx . '" data-status="' . s($st) . '" data-extra="0"';
                    if ($st === 'avisada'): ?>
                <div class="swim-hd-hueco">
                  <p class="swim-hd-hueco__t"><?php echo $outWk ? '⚠ Ausencia avisada (fuera de horario esta semana)' : '⚠ Hueco por Ausencia Avisada'; ?></p>
                  <p class="swim-hd-hueco__s"><?php if ($canEdit): ?><button type="button" class="swim-hd-linkbtn" <?php echo $attrs; ?>><?php echo s($stuLabel($sidx)); ?></button><?php else: echo s($stuLabel($sidx)); endif; ?><?php echo $neBadge($sidx); ?>
                    <?php if ($canEdit && !$absent && !$outWk): ?> · <button type="button" class="swim-hd-linkbtn swim-bold" data-hd-reassign="<?php echo (int) $sl['id']; ?>">Reasignar a Apoyo</button><?php endif; ?></p>
                  <?php if ((string) $r['notes'] !== '' && $canSensitive): ?><p class="swim-hd-hueco__n"><?php echo s($r['notes']); ?></p><?php endif; ?>
                </div>
                    <?php elseif ($st === 'cambio'):
                        $dest = $cambioDest[(int) $sl['id'] . ':' . $sidx] ?? null; ?>
                <button type="button" class="swim-hd-stu" data-st="cambio" <?php echo $attrs; ?><?php echo $dest ? ' data-dest="' . (int) $dest['slot'] . '"' : ''; ?> <?php echo $canEdit ? '' : 'disabled'; ?>>
                  <span class="swim-hd-stu__dot"></span><span class="swim-hd-stu__n"><?php echo s($stuLabel($sidx)); ?></span>
                  <span class="swim-hd-stu__s">↪ <?php echo $dest ? s($dest['teacher'] . ' ' . $dest['start']) : 'Cambio'; ?></span>
                </button>
                    <?php else: ?>
                <button type="button" class="swim-hd-stu" data-st="<?php echo s($st); ?>" <?php echo $attrs; ?> <?php echo $canEdit ? '' : 'disabled'; ?>>
                  <span class="swim-hd-stu__dot"></span><span class="swim-hd-stu__n"><?php echo s($stuLabel($sidx)); ?></span><?php echo $neBadge($sidx); ?>
                  <span class="swim-hd-stu__s"><?php echo $st === 'pendiente' ? '' : s($statusLabels[$st] ?? $st); ?></span>
                </button>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php foreach ($sl['extras'] as $x):
                    $sidx = (int) $x['student_id'];
                    $st = (string) $x['status'];
                    $kindTag = $x['kind'] === 'cambio_puntual' ? '+ Cambio puntual' : ($x['kind'] === 'recuperacion' ? '+ Recuperación' : '+ Apoyo');
                    ?>
                <button type="button" class="swim-hd-stu is-extra" data-st="<?php echo s($st); ?>" data-hd-stu data-slot="<?php echo (int) $sl['id']; ?>" data-student="<?php echo $sidx; ?>" data-status="<?php echo s($st); ?>" data-extra="1" data-kind="<?php echo s($x['kind']); ?>" <?php echo $canEdit ? '' : 'disabled'; ?>>
                  <span class="swim-hd-tag"><?php echo s($kindTag); ?></span><span class="swim-hd-stu__n"><?php echo s($stuLabel($sidx)); ?></span><?php echo $neBadge($sidx); ?>
                  <span class="swim-hd-stu__s"><?php echo $st === 'reservado' ? 'Reservado' : s($statusLabels[$st] ?? $st); ?></span>
                </button>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
        </div>
      </div>
    </section>

    <aside class="swim-hd-side">
      <div class="swim-card swim-hd-panel">
        <div style="margin-bottom:14px">
          <div class="swim-between swim-row swim-wrap"><h4 class="swim-hd-panel__t"><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm swim-hd-amber'); ?> Reasignaciones disponibles</h4><span class="swim-hd-pill">Huecos libres: <?php echo $k['libres']; ?></span></div>
          <p class="swim-hd-panel__s">Asigna apoyos o cambios puntuales a los huecos del día</p>
        </div>
        <div class="swim-hd-spots">
          <?php if ($spots === []): ?>
          <div class="swim-empty" style="padding:18px">No quedan huecos libres este día.<br><span class="swim-xs">Las no asistencias avisadas liberan plaza automáticamente.</span></div>
          <?php endif; ?>
          <?php foreach ($spots as $sp): $hueco = $sp['freed'] !== []; ?>
          <div class="swim-hd-spot<?php echo $hueco ? ' is-hueco' : ''; ?>">
            <div class="swim-grow">
              <p class="swim-hd-spot__t"><span class="swim-hd-spot__dot" style="background:<?php echo s($sp['color']); ?>"></span><?php echo s($sp['teacher']); ?> · <?php echo s($sp['start']); ?>-<?php echo s($sp['end']); ?></p>
              <?php if ($hueco): ?>
              <p class="swim-hd-spot__s">Ausente: <?php echo s(implode(', ', array_map(static fn($f) => $f['name'] . ($f['status'] === 'cambio' ? ' (Cambio)' : ' (Avisado)'), $sp['freed']))); ?> ➔ <b>Hueco disponible</b></p>
              <?php else: ?>
              <p class="swim-hd-spot__s is-plain"><?php echo swim_category_chip($categories, $sp['cat']); ?> <?php echo (int) $sp['free']; ?> plaza<?php echo $sp['free'] === 1 ? '' : 's'; ?> libre<?php echo $sp['free'] === 1 ? '' : 's'; ?></p>
              <?php endif; ?>
            </div>
            <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-hd-reassign="<?php echo (int) $sp['slot_id']; ?>"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Reasignar</button><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <a class="swim-hd-panel__cta" <?php echo swim_nav_attrs(swim_view_url('natacion_asistencia', ['date' => $date])); ?>><?php echo swim_icon('clipboard', 'swim-ico swim-ico--sm'); ?> Gestionar Ausencias y Registro Diario</a>
        <a class="swim-hd-panel__cta is-green" <?php echo swim_nav_attrs(swim_view_url('natacion_apoyo')); ?>><?php echo swim_icon('hand', 'swim-ico swim-ico--sm'); ?> Propuestas de apoyo<?php echo $pendingSupport !== [] ? ' · ' . count($pendingSupport) . ' alumnos pendientes' : ''; ?></a>
      </div>
    </aside>
  </div>
<?php endif; ?>

  <!-- Menú rápido de asistencia -->
  <div class="swim-hd-pop hidden" data-hd-pop role="menu" aria-label="Marcar asistencia"></div>

  <!-- Modal: reasignar hueco -->
  <div class="swim-modal hidden" data-swim-modal="hd-reassign" role="dialog" aria-modal="true" aria-labelledby="hd-reassign-title">
    <div class="swim-modal__box swim-modal__box--lg">
      <div class="swim-modal__head">
        <div><h3 class="swim-modal__title" id="hd-reassign-title">Reasignar hueco</h3><p class="swim-subtitle" data-hd-target></p></div>
        <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body">
        <div class="swim-form">
          <div>
            <span class="<?php echo s(swim_label_classes()); ?>">Tipo de reasignación</span>
            <div class="swim-seg" role="radiogroup" data-hd-kinds>
              <button type="button" class="swim-seg__b is-active" data-kind="apoyo" role="radio" aria-checked="true">+ Apoyo</button>
              <button type="button" class="swim-seg__b" data-kind="cambio_puntual" role="radio" aria-checked="false">+ Cambio puntual</button>
              <button type="button" class="swim-seg__b" data-kind="recuperacion" role="radio" aria-checked="false">+ Recuperación</button>
            </div>
            <p class="swim-xs swim-muted" data-hd-kind-help style="margin:6px 0 0"></p>
          </div>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="hd-q">Alumno</label>
            <input type="search" id="hd-q" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Buscar por nombre o código STU…" data-hd-q autocomplete="off">
          </div>
          <div class="swim-hd-cands" data-hd-cands role="listbox" aria-label="Alumnos candidatos"></div>
        </div>
      </div>
      <div class="swim-modal__foot">
        <button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button>
        <button type="button" class="swim-btn swim-btn--emerald" data-hd-reassign-save disabled><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Reasignar</button>
      </div>
    </div>
  </div>

<?php if ($projection['period'] && $periodTeachers !== [] && $mode === 'diario'): echo swim_wk_block($pdo, ['view' => 'horario_diario', 'viewId' => 'natacion_horario_diario', 'action' => 'daily_week_override', 'period' => $projection['period'], 'teachers' => $periodTeachers, 'week' => $date, 'canEdit' => $canEdit]); endif; ?>

<?php if ($period && $canEdit && $periodTeachers !== []):
    $blockDay = ($projection['day'] && in_array($projection['day'], $period['weekdays_list'], true)) ? $projection['day'] : ($period['weekdays_list'][0] ?? 'L'); ?>
  <!-- Modal: añadir bloque al horario del curso -->
  <div class="swim-modal hidden" data-swim-modal="hd-block" role="dialog" aria-modal="true" aria-labelledby="hd-block-title">
    <div class="swim-modal__box">
      <div class="swim-modal__head">
        <div><h3 class="swim-modal__title" id="hd-block-title">Añadir Bloque al Horario del Curso</h3><p class="swim-subtitle">Crea una franja de clase vacía en «<?php echo s($period['name']); ?>». Si la hora queda fuera de la jornada del profesor, se amplía.</p></div>
        <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body">
        <form hx-boost="false" class="swim-form" data-hd-block-form>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="hd-bl-user">Profesor</label>
            <select id="hd-bl-user" name="user_id" required class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
              <?php foreach ($periodTeachers as $pt): ?><option value="<?php echo (int) $pt['user_id']; ?>" data-specs="<?php echo s(implode(',', $pt['specialties'])); ?>"><?php echo s($pt['name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="swim-form swim-form-2">
            <div>
              <label class="<?php echo s(swim_label_classes()); ?>" for="hd-bl-day">Día de la semana</label>
              <select id="hd-bl-day" name="day" required class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
                <?php foreach ($period['weekdays_list'] as $d): ?><option value="<?php echo s($d); ?>" <?php echo $d === $blockDay ? 'selected' : ''; ?>><?php echo s($days[$d] ?? $d); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="<?php echo s(swim_label_classes()); ?>" for="hd-bl-time">Hora inicio</label>
              <input type="time" id="hd-bl-time" name="start_time" required step="300" value="<?php echo ($period['weekdays_list'] ?? []) === ['S'] ? '09:00' : '16:00'; ?>" class="<?php echo s(swim_field_classes('text', 'sm')); ?>">
            </div>
          </div>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="hd-bl-cat">Categoría (opcional)</label>
            <select id="hd-bl-cat" name="category_code" class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
              <option value="">— Sin categoría (la fija el primer alumno) —</option>
              <?php foreach ($categories as $code => $c): if (!$c['enabled']) { continue; } ?><option value="<?php echo s($code); ?>"><?php echo s($c['label']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <p class="swim-muted swim-xs" style="margin:0">La duración es la de una franja vacía del periodo (<?php echo (int) swim_rule_duration($period, 0); ?> min) y se ajusta sola al añadir alumnos.</p>
        </form>
      </div>
      <div class="swim-modal__foot">
        <button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button>
        <button type="button" class="swim-btn swim-btn--blue" data-hd-block-save><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Guardar Bloque</button>
      </div>
    </div>
  </div>
<?php endif; ?>

  <!-- Modal: ausencia temporal del profesor -->
  <div class="swim-modal hidden" data-swim-modal="hd-absence" role="dialog" aria-modal="true" aria-labelledby="hd-absence-title">
    <div class="swim-modal__box">
      <div class="swim-modal__head">
        <div><h3 class="swim-modal__title" id="hd-absence-title">Ausencia temporal del profesor</h3><p class="swim-subtitle">Sus clases quedan marcadas como «Profesor ausente» y sus franjas no admiten reasignaciones.</p></div>
        <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body">
        <form hx-boost="false" class="swim-form" data-hd-absence-form>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="hd-ab-user">Profesor</label>
            <select id="hd-ab-user" name="user_id" class="<?php echo s(swim_field_classes('select', 'sm')); ?>" data-hd-ab-user>
              <?php foreach ($periodTeachers as $pt): ?><option value="<?php echo (int) $pt['user_id']; ?>"><?php echo s($pt['name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="swim-hd-ablist" data-hd-ab-list></div>
          <div class="swim-form swim-form-2">
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="hd-ab-from">Desde</label><input type="date" id="hd-ab-from" name="date_from" required class="<?php echo s(swim_field_classes('text', 'sm')); ?>" value="<?php echo s($date); ?>"></div>
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="hd-ab-to">Hasta</label><input type="date" id="hd-ab-to" name="date_to" required class="<?php echo s(swim_field_classes('text', 'sm')); ?>" value="<?php echo s($date); ?>"></div>
          </div>
          <div><label class="<?php echo s(swim_label_classes()); ?>" for="hd-ab-reason">Motivo</label><input type="text" id="hd-ab-reason" name="reason" maxlength="255" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Ej: Baja médica, formación, vacaciones…"></div>
        </form>
      </div>
      <div class="swim-modal__foot">
        <button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cerrar</button>
        <button type="button" class="swim-btn swim-btn--amber" data-hd-absence-save><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar ausencia</button>
      </div>
    </div>
  </div>

<style>
[data-swim-view="horario_diario"] .swim-hd-head{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:22px 24px;margin-bottom:16px}
[data-swim-view="horario_diario"] .swim-hd-headbtns{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
[data-swim-view="horario_diario"] .swim-hd-hbtn{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:12px;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;border:1px solid transparent;transition:background .15s}
[data-swim-view="horario_diario"] .swim-hd-hbtn--cribado{background:var(--sw-a-50);border-color:var(--sw-a-200);color:var(--sw-a-800)}
[data-swim-view="horario_diario"] .swim-hd-hbtn--cribado:hover{background:var(--sw-a-100)}
[data-swim-view="horario_diario"] .swim-hd-hbtn--add{background:var(--b600);color:var(--sw-on);box-shadow:0 1px 3px color-mix(in srgb,var(--sw-n-900) 15%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-hbtn--add:hover{background:var(--b700)}
[data-swim-view="horario_diario"] .swim-hd-h2{font-size:20px;font-weight:800;color:var(--s900);margin:0;display:flex;align-items:center;gap:10px}
[data-swim-view="horario_diario"] .swim-hd-brand{color:var(--b600)}
[data-swim-view="horario_diario"] .swim-hd-amber{color:var(--a500)}
[data-swim-view="horario_diario"] .swim-hd-sub{font-size:12px;color:var(--s500);margin:4px 0 0}
[data-swim-view="horario_diario"] .swim-hd-datenav{display:flex;align-items:center;gap:6px}
[data-swim-view="horario_diario"] .swim-hd-dateinput{width:auto;min-width:150px}
[data-swim-view="horario_diario"] .swim-hd-toggle{background:var(--sw-card);border:1px solid var(--s200);border-radius:16px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent);padding:8px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:16px}
[data-swim-view="horario_diario"] .swim-hd-toggle__btns{display:flex;gap:8px;flex-wrap:wrap}
[data-swim-view="horario_diario"] .swim-hd-tab{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:12px;font-size:12px;font-weight:700;background:var(--s100);color:var(--s600);text-decoration:none}
[data-swim-view="horario_diario"] .swim-hd-tab:hover{background:var(--s200)}
[data-swim-view="horario_diario"] .swim-hd-tab.is-curso{background:var(--b600);color:var(--sw-on);box-shadow:0 1px 3px color-mix(in srgb,var(--sw-a-600) 35%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-tab.is-diario{background:var(--a500);color:var(--s900);box-shadow:0 1px 3px color-mix(in srgb,var(--sw-y-400) 40%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-toggle__info{font-size:12px;color:var(--s500);padding:0 8px;display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap}
[data-swim-view="horario_diario"] .swim-hd-toggle__info strong{color:var(--s800)}
[data-swim-view="horario_diario"] .swim-hd-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin-bottom:16px}
[data-swim-view="horario_diario"] .swim-hd-kpi{background:var(--sw-card);border:2px solid var(--s200);border-radius:16px;padding:14px;display:flex;gap:12px;align-items:flex-start;min-width:0}
[data-swim-view="horario_diario"] .swim-hd-kpi.is-amber{border-color:var(--sw-y-200);background:var(--a50)}
[data-swim-view="horario_diario"] .swim-hd-kpi__ico{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;flex:none;color:var(--k);background:color-mix(in srgb,var(--k) 12%,var(--sw-card))}
[data-swim-view="horario_diario"] .swim-hd-kpi__l{font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--s500);line-height:1.25}
[data-swim-view="horario_diario"] .swim-hd-kpi__v{font-size:28px;font-weight:900;color:var(--s900);line-height:1.1;margin-top:2px;font-variant-numeric:tabular-nums}
[data-swim-view="horario_diario"] .swim-hd-kpi__h{font-size:11px;color:var(--s500);margin-top:2px}
[data-swim-view="horario_diario"] .swim-hd-layout{display:grid;grid-template-columns:minmax(0,1fr) 372px;gap:16px;align-items:start}
[data-swim-view="horario_diario"] .swim-hd-banner{padding:14px 16px;background:var(--s50);border-bottom:1px solid var(--s200);font-size:12px;font-weight:700;color:var(--s700);display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
[data-swim-view="horario_diario"] .swim-hd-banner .swim-muted{font-weight:400;color:var(--s400)}
[data-swim-view="horario_diario"] .swim-hd-legend{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;padding:10px 16px;border-bottom:1px solid var(--s100)}
[data-swim-view="horario_diario"] .swim-hd-lg{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;color:var(--s600)}
[data-swim-view="horario_diario"] .swim-hd-lg i{width:10px;height:10px;border-radius:3px;background:var(--bg);border:1px solid var(--bd)}
[data-swim-view="horario_diario"] .swim-hd-daytabs{padding:12px 16px;border-bottom:1px solid var(--s100)}
[data-swim-view="horario_diario"] .swim-hd-cmp{margin-left:auto}
[data-swim-view="horario_diario"] .swim-hd-scroll{padding:14px 16px 16px}
[data-swim-view="horario_diario"] .swim-hd-cols{display:flex;gap:12px;align-items:flex-start;min-width:min-content}
[data-swim-view="horario_diario"] .swim-hd-col{width:236px;flex:none;display:flex;flex-direction:column;gap:8px}
[data-swim-view="horario_diario"] .swim-hd-th{border-radius:16px;padding:12px;color:var(--sw-on);background:linear-gradient(135deg,var(--tc),color-mix(in srgb,var(--tc) 72%,var(--sw-card)));box-shadow:0 4px 12px color-mix(in srgb,var(--tc) 30%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-th.is-absent{background:linear-gradient(135deg,var(--sw-y-500),var(--sw-y-400))}
[data-swim-view="horario_diario"] .swim-hd-th__av{width:30px;height:30px;border-radius:999px;display:grid;place-items:center;background:color-mix(in srgb,var(--sw-card) 25%,transparent);font-size:11px;font-weight:900;flex:none}
[data-swim-view="horario_diario"] .swim-hd-th__name{font-size:15px;font-weight:900;line-height:1.1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="horario_diario"] .swim-hd-th__role{font-size:10px;opacity:.85}
[data-swim-view="horario_diario"] .swim-hd-th__btn{border:0;background:color-mix(in srgb,var(--sw-card) 22%,transparent);color:var(--sw-on);border-radius:999px;width:26px;height:26px;display:grid;place-items:center;cursor:pointer;flex:none}
[data-swim-view="horario_diario"] .swim-hd-th__btn:hover{background:color-mix(in srgb,var(--sw-card) 35%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-th__time{margin-top:8px;background:color-mix(in srgb,var(--sw-card) 22%,transparent);border-radius:10px;padding:4px 10px;font-size:11px;font-weight:700;letter-spacing:.04em}
[data-swim-view="horario_diario"] .swim-hd-th__absent{margin-top:8px;background:color-mix(in srgb,var(--sw-card) 95%,transparent);color:var(--sw-y-600);border-radius:10px;padding:5px 10px;font-size:11px;font-weight:800;display:flex;align-items:center;gap:5px;flex-wrap:wrap}
[data-swim-view="horario_diario"] .swim-hd-th__wk{margin-top:8px;display:flex}
[data-swim-view="horario_diario"] .swim-hd-th__wklink{display:inline-flex;align-items:center;gap:4px;margin-top:6px;border:0;background:transparent;color:var(--sw-on);opacity:.85;text-decoration:underline;font-weight:700;font-size:10.5px;cursor:pointer;padding:0;text-align:left}
[data-swim-view="horario_diario"] .swim-hd-th__wklink:hover{opacity:1}
[data-swim-view="horario_diario"] .swim-hd-th__link{border:0;background:transparent;color:var(--sw-r-800);text-decoration:underline;font-weight:800;font-size:11px;cursor:pointer;padding:0}
[data-swim-view="horario_diario"] .swim-hd-th__foot{display:flex;justify-content:space-between;align-items:flex-end;gap:6px;margin-top:8px}
[data-swim-view="horario_diario"] .swim-hd-th__chip{font-size:9px;font-weight:800;background:color-mix(in srgb,var(--sw-card) 25%,transparent);border-radius:999px;padding:1px 7px}
[data-swim-view="horario_diario"] .swim-hd-th__n{font-size:10px;white-space:nowrap;text-align:right;line-height:1.1}
[data-swim-view="horario_diario"] .swim-hd-th__n b{font-size:14px;font-weight:900;display:block}
[data-swim-view="horario_diario"] .swim-hd-slot{background:var(--sw-card);border:1px solid var(--s200);border-radius:14px;padding:9px 10px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 4%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-col.is-absent .swim-hd-slot{background:var(--sw-y-50);border-color:var(--sw-y-200)}
[data-swim-view="horario_diario"] .swim-hd-slot.is-empty{display:none;padding:6px 10px;background:var(--s50);border-style:dashed}
[data-swim-view="horario_diario"] .swim-hd-board.show-empty .swim-hd-slot.is-empty,[data-swim-view="horario_diario"] .swim-hd-cols.show-empty .swim-hd-slot.is-empty{display:block}
[data-swim-view="horario_diario"] .swim-hd-slot.has-hueco{border-color:var(--sw-y-200)}
[data-swim-view="horario_diario"] .swim-hd-slot__top{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--s800)}
[data-swim-view="horario_diario"] .swim-hd-dur{font-size:10px;font-weight:800;color:var(--s500);background:var(--s100);border-radius:6px;padding:0 5px}
[data-swim-view="horario_diario"] .swim-hd-occ{margin-left:auto;font-size:10px;font-weight:900;border-radius:6px;padding:1px 6px;background:var(--s100);color:var(--s600)}
[data-swim-view="horario_diario"] .swim-hd-occ.has-free{background:var(--e100);color:var(--e700)}
[data-swim-view="horario_diario"] .swim-hd-slot__cat{margin:6px 0 4px}
[data-swim-view="horario_diario"] .swim-hd-slot__void{font-size:11px;color:var(--s400);font-style:italic;margin-top:2px}
[data-swim-view="horario_diario"] .swim-hd-list{display:flex;flex-direction:column;gap:4px}
[data-swim-view="horario_diario"] .swim-hd-stu{--bg:var(--s50);--bd:var(--s200);--fg:var(--s700);--dt:var(--s300);display:flex;align-items:center;gap:6px;width:100%;text-align:left;background:var(--bg);border:1px solid var(--bd);color:var(--fg);border-radius:9px;padding:4px 7px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;line-height:1.25;min-height:28px}
[data-swim-view="horario_diario"] .swim-hd-stu:hover:not([disabled]){filter:brightness(.97);box-shadow:0 0 0 2px color-mix(in srgb,var(--dt) 35%,transparent)}
[data-swim-view="horario_diario"] .swim-hd-stu[disabled]{cursor:default}
[data-swim-view="horario_diario"] .swim-hd-stu.is-plain{cursor:default}
[data-swim-view="horario_diario"] .swim-hd-stu__dot{width:8px;height:8px;border-radius:99px;background:var(--dt);flex:none}
[data-swim-view="horario_diario"] .swim-hd-stu__n{flex:1 1 auto;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="horario_diario"] .swim-hd-stu__s{font-size:10px;font-weight:800;opacity:.9;white-space:nowrap}
[data-swim-view="horario_diario"] [data-st="presente"]{--bg:var(--e50);--bd:var(--sw-g-200);--fg:var(--sw-g-800);--dt:var(--e500)}
[data-swim-view="horario_diario"] [data-st="ausente"]{--bg:var(--r50);--bd:var(--sw-r-200);--fg:var(--sw-r-800);--dt:var(--r500)}
[data-swim-view="horario_diario"] [data-st="justificado"]{--bg:var(--a50);--bd:var(--sw-y-100);--fg:var(--sw-y-700);--dt:var(--a500)}
[data-swim-view="horario_diario"] [data-st="retraso"]{--bg:var(--b50);--bd:var(--sw-a-200);--fg:var(--sw-a-800);--dt:var(--b500)}
[data-swim-view="horario_diario"] [data-st="avisada"]{--bg:var(--a100);--bd:var(--a400);--fg:var(--sw-y-950);--dt:var(--a500)}
[data-swim-view="horario_diario"] [data-st="cambio"]{--bg:var(--i50);--bd:var(--sw-a-200);--fg:var(--sw-a-900);--dt:var(--i500)}
[data-swim-view="horario_diario"] [data-st="reservado"]{--bg:var(--sw-g-50);--bd:var(--sw-g-200);--fg:var(--sw-g-800);--dt:var(--sw-g-400)}
[data-swim-view="horario_diario"] [data-st="pendiente"]{--bg:var(--s50);--bd:var(--s200);--fg:var(--s700);--dt:var(--s300)}
[data-swim-view="horario_diario"] .swim-hd-lg[data-st="avisada"] i{border:2px solid var(--a400)}
[data-swim-view="horario_diario"] .swim-hd-stu[data-st="cambio"] .swim-hd-stu__n{text-decoration:line-through;text-decoration-thickness:1px}
[data-swim-view="horario_diario"] .swim-hd-stu.is-extra{border-width:1px 1px 1px 4px;flex-wrap:wrap;row-gap:2px}
[data-swim-view="horario_diario"] .swim-hd-stu.is-extra .swim-hd-stu__n{order:3;flex-basis:100%}
[data-swim-view="horario_diario"] .swim-hd-stu.is-extra .swim-hd-stu__s{margin-left:auto}
[data-swim-view="horario_diario"] .swim-hd-board:not(.show-empty) .swim-hd-col.is-idle{display:none}
[data-swim-view="horario_diario"] .swim-hd-tag{font-size:9px;font-weight:900;text-transform:uppercase;letter-spacing:.03em;background:var(--sw-g-400);color:var(--sw-on);border-radius:5px;padding:1px 5px;white-space:nowrap}
[data-swim-view="horario_diario"] .swim-hd-stu.is-extra[data-kind="cambio_puntual"] .swim-hd-tag{background:var(--i500)}
[data-swim-view="horario_diario"] .swim-hd-stu.is-extra[data-kind="recuperacion"] .swim-hd-tag{background:var(--b500)}
[data-swim-view="horario_diario"] .swim-hd-ne{font-size:9px;font-weight:900;color:var(--a700);background:var(--a100);border-radius:5px;padding:0 4px;white-space:nowrap}
[data-swim-view="horario_diario"] .swim-hd-hueco{background:var(--a100);border:2px solid var(--a400);border-radius:12px;padding:7px 9px}
[data-swim-view="horario_diario"] .swim-hd-hueco__t{margin:0;font-size:12px;font-weight:800;color:var(--sw-y-950)}
[data-swim-view="horario_diario"] .swim-hd-hueco__s{margin:2px 0 0;font-size:10.5px;color:var(--sw-y-700)}
[data-swim-view="horario_diario"] .swim-hd-hueco__n{margin:3px 0 0;font-size:10px;color:var(--sw-y-700);font-style:italic}
[data-swim-view="horario_diario"] .swim-hd-linkbtn{border:0;background:transparent;padding:0;color:inherit;font:inherit;text-decoration:underline;cursor:pointer}
[data-swim-view="horario_diario"] .swim-hd-plus{width:22px;height:22px;border-radius:999px;border:0;background:var(--s900);color:var(--sw-on);display:grid;place-items:center;cursor:pointer;flex:none;padding:0}
[data-swim-view="horario_diario"] .swim-hd-plus:hover{background:var(--e600)}
[data-swim-view="horario_diario"] .swim-hd-slot__free{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-top:6px;padding-top:6px;border-top:1px dashed var(--s200);font-size:10.5px;font-weight:700;color:var(--e700)}
[data-swim-view="horario_diario"] .swim-hd-side{position:sticky;top:12px}
[data-swim-view="horario_diario"] .swim-hd-panel{padding:18px}
[data-swim-view="horario_diario"] .swim-hd-panel__t{margin:0;font-size:13.5px;white-space:nowrap;font-weight:800;color:var(--s800);display:flex;align-items:center;gap:6px}
[data-swim-view="horario_diario"] .swim-hd-panel__s{margin:2px 0 0;font-size:11px;color:var(--s500)}
[data-swim-view="horario_diario"] .swim-hd-pill{font-size:11px;font-weight:800;padding:2px 8px;background:var(--a100);color:var(--sw-y-700);border-radius:6px;white-space:nowrap}
[data-swim-view="horario_diario"] .swim-hd-spots{display:flex;flex-direction:column;gap:10px;max-height:560px;overflow:auto;padding-right:2px}
[data-swim-view="horario_diario"] .swim-hd-spot{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:12px;background:var(--s50);border:1px solid var(--s200)}
[data-swim-view="horario_diario"] .swim-hd-spot.is-hueco{background:var(--a50);border-color:var(--sw-y-100)}
[data-swim-view="horario_diario"] .swim-hd-spot__t{margin:0;font-size:12px;font-weight:800;color:var(--s800);display:flex;align-items:center;gap:6px}
[data-swim-view="horario_diario"] .swim-hd-spot__dot{width:8px;height:8px;border-radius:99px;flex:none}
[data-swim-view="horario_diario"] .swim-hd-spot__s{margin:3px 0 0;font-size:11px;color:var(--sw-y-700)}
[data-swim-view="horario_diario"] .swim-hd-spot__s.is-plain{color:var(--s500);display:flex;align-items:center;gap:6px;flex-wrap:wrap}
[data-swim-view="horario_diario"] .swim-hd-panel__cta{margin-top:14px;display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:9px;border-radius:12px;background:var(--a50);border:1px solid var(--sw-y-100);color:var(--sw-y-700);font-size:12px;font-weight:800;text-decoration:none}
[data-swim-view="horario_diario"] .swim-hd-panel__cta:hover{background:var(--a100)}
[data-swim-view="horario_diario"] .swim-hd-panel__cta.is-green{margin-top:8px;background:var(--e50);border-color:var(--sw-g-200);color:var(--e700)}
[data-swim-view="horario_diario"] .swim-hd-nolect{padding:42px 20px;background:var(--sw-card)}
[data-swim-view="horario_diario"] .swim-hd-nolect__ico{width:48px;height:48px;border-radius:14px;background:var(--a100);color:var(--a600);display:grid;place-items:center;margin:0 auto 10px}
[data-swim-view="horario_diario"] .swim-hd-pop{position:absolute;z-index:70;min-width:230px;max-width:280px;background:var(--sw-card);border:1px solid var(--s200);border-radius:14px;box-shadow:0 18px 36px color-mix(in srgb,var(--sw-n-900) 18%,transparent);padding:6px}
[data-swim-view="horario_diario"] .swim-hd-pop__h{padding:8px 10px 6px;border-bottom:1px solid var(--s100);margin-bottom:4px}
[data-swim-view="horario_diario"] .swim-hd-pop__n{font-size:13px;font-weight:800;color:var(--s900)}
[data-swim-view="horario_diario"] .swim-hd-pop__m{font-size:11px;color:var(--s500)}
[data-swim-view="horario_diario"] .swim-hd-pop__sn{font-size:11px;color:var(--a700);background:var(--a50);border-radius:8px;padding:4px 7px;margin-top:5px}
[data-swim-view="horario_diario"] .swim-hd-pop__i{display:flex;width:100%;align-items:center;gap:8px;padding:7px 10px;border-radius:9px;border:0;background:transparent;color:var(--s700);font-size:12.5px;font-weight:600;cursor:pointer;text-align:left;font-family:inherit}
[data-swim-view="horario_diario"] .swim-hd-pop__i:hover{background:var(--s100)}
[data-swim-view="horario_diario"] .swim-hd-pop__i.is-cur{background:var(--s100);font-weight:800}
[data-swim-view="horario_diario"] .swim-hd-pop__i i{width:10px;height:10px;border-radius:3px;background:var(--bg);border:1px solid var(--dt)}
[data-swim-view="horario_diario"] .swim-hd-pop__i.is-danger{color:var(--r700)}
[data-swim-view="horario_diario"] .swim-hd-pop__sep{height:1px;background:var(--s100);margin:4px 0}
[data-swim-view="horario_diario"] .swim-hd-pop__note{font-size:10.5px;color:var(--s500);padding:4px 10px 6px}
[data-swim-view="horario_diario"] .swim-hd-cands{display:flex;flex-direction:column;gap:4px;max-height:340px;overflow:auto;border:1px solid var(--s200);border-radius:12px;padding:6px}
[data-swim-view="horario_diario"] .swim-hd-cands__h{font-size:10px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--s500);padding:8px 6px 4px}
[data-swim-view="horario_diario"] .swim-hd-cand{display:flex;align-items:center;gap:10px;padding:7px 9px;border-radius:10px;border:1px solid transparent;cursor:pointer;background:var(--sw-card);width:100%;text-align:left;font-family:inherit;color:var(--s800)}
[data-swim-view="horario_diario"] .swim-hd-cand:hover{background:var(--s50)}
[data-swim-view="horario_diario"] .swim-hd-cand.is-sel{background:var(--e50);border-color:var(--sw-g-300)}
[data-swim-view="horario_diario"] .swim-hd-cand__n{font-size:13px;font-weight:700}
[data-swim-view="horario_diario"] .swim-hd-cand__m{font-size:11px;color:var(--s500)}
[data-swim-view="horario_diario"] .swim-hd-prop{font-size:10px;font-weight:900;background:var(--e100);color:var(--e700);border-radius:6px;padding:1px 6px;white-space:nowrap}
[data-swim-view="horario_diario"] .swim-hd-ablist{display:flex;flex-direction:column;gap:6px}
[data-swim-view="horario_diario"] .swim-hd-ab{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:10px;background:var(--sw-y-50);border:1px solid var(--sw-y-200);font-size:12px;color:var(--sw-r-800)}
@media (max-width:1400px){[data-swim-view="horario_diario"] .swim-hd-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:1180px){[data-swim-view="horario_diario"] .swim-hd-layout{grid-template-columns:minmax(0,1fr)}[data-swim-view="horario_diario"] .swim-hd-side{position:static}}
@media (max-width:720px){[data-swim-view="horario_diario"] .swim-hd-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}[data-swim-view="horario_diario"] .swim-hd-kpi{padding:10px;gap:8px}[data-swim-view="horario_diario"] .swim-hd-kpi__ico{display:none}[data-swim-view="horario_diario"] .swim-hd-kpi__v{font-size:22px}[data-swim-view="horario_diario"] .swim-hd-head{padding:16px}[data-swim-view="horario_diario"] .swim-hd-datenav{width:100%}[data-swim-view="horario_diario"] .swim-hd-dateinput{flex:1 1 auto;min-width:0}[data-swim-view="horario_diario"] .swim-hd-tab{flex:1 1 100%;justify-content:center}[data-swim-view="horario_diario"] .swim-hd-toggle__btns{width:100%}[data-swim-view="horario_diario"] .swim-hd-col{width:212px}[data-swim-view="horario_diario"] .swim-hd-cmp{margin-left:0}}
</style>
<script data-fragment-script="swim-horario-diario">
(function () {
  var root = document.querySelector('[data-swim-view="horario_diario"]'); if (!root) return;
  var DATA = <?php echo swim_js([
      'date' => $date,
      'today' => $today,
      'future' => $isFuture,
      'canEdit' => $canEdit,
      'base' => swim_view_url('natacion_horario_diario'),
      'tab' => $mode === 'curso' ? 'curso' : '',
      'slots' => (object) $slotsJs,
      'students' => (object) $allStudents,
      'board' => (object) array_map(static fn($s) => ['n' => $s['name'], 'c' => $s['code'], 'cat' => $s['category'], 'age' => $s['age_label'], 'ne' => $s['has_special_need'], 'sn' => $s['special_need']], $boardStudents),
      'regular' => (object) $regularByStudent,
      'support' => $pendingSupport,
      'cats' => (object) array_map(static fn($c) => ['l' => $c['label'], 'c' => $c['color_dot']], $categories),
      'status' => $statusLabels,
      'kinds' => $kindLabels,
      'teachers' => array_map(static fn($t) => ['id' => $t['user_id'], 'name' => $t['name']], $periodTeachers),
      'absences' => $absences,
  ]); ?>;
  var esc = SwimUI.esc;
  var VIEW = 'natacion_horario_diario';
  function urlWith(p) {
    var q = [];
    Object.keys(p).forEach(function (k) { if (p[k]) q.push(encodeURIComponent(k) + '=' + encodeURIComponent(p[k])); });
    return DATA.base + (q.length ? '&' + q.join('&') : '');
  }
  function fmtDate(d) { var p = String(d || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d; }
  function catLabel(c) { return (DATA.cats[c] && DATA.cats[c].l) || c || 'Sin categoría'; }
  function stuName(id) { var s = DATA.board[id] || DATA.students[id]; return s ? s.n : ('Alumno #' + id); }

  // Aplicar Cribado Playoff: el Cribado abre su auditoría al llegar (?audit=1 y marca de sesión).
  root.addEventListener('click', function (e) {
    var c = e.target.closest('[data-hd-cribado]');
    if (c) { try { sessionStorage.setItem('swimCbAudit', c.getAttribute('data-hd-cribado')); } catch (x) {} }
  }, true);
  // Añadir Bloque
  var blockForm = root.querySelector('[data-hd-block-form]');
  var blockSave = root.querySelector('[data-hd-block-save]');
  if (blockForm && blockSave) {
    var syncBlockCats = function () {
      var opt = blockForm.user_id.options[blockForm.user_id.selectedIndex];
      var specs = opt ? (opt.getAttribute('data-specs') || '').split(',').filter(Boolean) : [];
      Array.prototype.forEach.call(blockForm.category_code.options, function (o) { o.disabled = !!o.value && specs.length > 0 && specs.indexOf(o.value) < 0; });
      if (blockForm.category_code.selectedOptions[0] && blockForm.category_code.selectedOptions[0].disabled) blockForm.category_code.value = '';
    };
    blockForm.user_id.addEventListener('change', syncBlockCats); syncBlockCats();
    blockSave.addEventListener('click', function () {
      if (!blockForm.reportValidity()) return;
      blockSave.disabled = true;
      SwimUI.post(VIEW, 'daily_add_block', { period_id: <?php echo (int) ($period['id'] ?? 0); ?>, user_id: blockForm.user_id.value, day: blockForm.day.value, start_time: blockForm.start_time.value, category_code: blockForm.category_code.value }).then(function (r) {
        blockSave.disabled = false;
        if (r && r.ok) { SwimUI.closeModal('hd-block'); }
        SwimUI.handle(r);
      });
    });
  }

  // Fecha
  var dateInput = root.querySelector('[data-hd-date]');
  if (dateInput) dateInput.addEventListener('change', function () { if (dateInput.value) SwimUI.go(urlWith({ date: dateInput.value === DATA.today ? '' : dateInput.value, tab: DATA.tab })); });

  // Franjas vacías (preferencia del navegador)
  var emptyToggle = root.querySelector('[data-hd-toggle-empty]');
  var board = root.querySelector('.swim-hd-board');
  function applyEmpty(on) { if (board) board.classList.toggle('show-empty', on); }
  if (emptyToggle) {
    try { emptyToggle.checked = localStorage.getItem('swim_hd_empty') === '1'; } catch (e) {}
    applyEmpty(emptyToggle.checked);
    emptyToggle.addEventListener('change', function () { applyEmpty(emptyToggle.checked); try { localStorage.setItem('swim_hd_empty', emptyToggle.checked ? '1' : '0'); } catch (e) {} });
  }

  // ── Menú rápido de asistencia ──
  var pop = root.querySelector('[data-hd-pop]');
  var popCtx = null;
  function closePop() { if (pop) { pop.classList.add('hidden'); pop.innerHTML = ''; } popCtx = null; }
  function openPop(btn) {
    var ctx = { slot: +btn.getAttribute('data-slot'), student: +btn.getAttribute('data-student'), status: btn.getAttribute('data-status'), extra: btn.getAttribute('data-extra') === '1', dest: +(btn.getAttribute('data-dest') || 0), kind: btn.getAttribute('data-kind') || '' };
    popCtx = ctx;
    var s = DATA.board[ctx.student] || {};
    var slot = DATA.slots[ctx.slot] || {};
    var h = '<div class="swim-hd-pop__h"><div class="swim-hd-pop__n">' + esc(s.n || stuName(ctx.student)) + '</div><div class="swim-hd-pop__m">' + esc((s.c || '') + ' · ' + catLabel(s.cat) + (s.age ? ' · ' + s.age : '')) + '</div><div class="swim-hd-pop__m">' + esc((slot.teacher || '') + ' · ' + (slot.start || '') + '-' + (slot.end || '')) + (ctx.extra ? ' · ' + esc(DATA.kinds[ctx.kind] || 'Extra') : '') + '</div>' + (s.ne ? '<div class="swim-hd-pop__sn">⚠ ' + esc(s.sn || 'Necesidad especial') + '</div>' : '') + '</div>';
    var items = [];
    if (ctx.status === 'cambio') {
      h += '<div class="swim-hd-pop__note">Hoy asiste a otra franja (cambio puntual).</div>';
      if (ctx.dest) items.push({ act: 'remove', slot: ctx.dest, label: 'Deshacer cambio puntual', danger: true });
    } else if (ctx.extra) {
      if (!DATA.future) ['presente', 'ausente', 'justificado', 'retraso'].forEach(function (st) { items.push({ act: 'mark', st: st, label: DATA.status[st] }); });
      if (!DATA.future) items.push({ act: 'mark', st: 'pendiente', label: 'Reservado (sin pasar lista)', cls: 'reservado' });
      items.push({ sep: true });
      items.push({ act: 'remove', slot: ctx.slot, label: ctx.kind === 'cambio_puntual' ? 'Deshacer cambio puntual' : 'Quitar reasignación', danger: true });
    } else {
      var list = DATA.future ? ['avisada'] : ['presente', 'ausente', 'justificado', 'retraso', 'avisada'];
      list.forEach(function (st) { items.push({ act: 'mark', st: st, label: DATA.status[st] }); });
      items.push({ sep: true });
      items.push({ act: 'mark', st: 'pendiente', label: 'Quitar marca', danger: true });
      if (DATA.future) h += '<div class="swim-hd-pop__note">Fecha futura: solo aviso de no asistencia.</div>';
    }
    items.forEach(function (it, i) {
      if (it.sep) { h += '<div class="swim-hd-pop__sep"></div>'; return; }
      var cur = it.act === 'mark' && (it.st === ctx.status || (it.st === 'pendiente' && ctx.status === 'reservado' && ctx.extra));
      h += '<button type="button" role="menuitem" class="swim-hd-pop__i' + (cur ? ' is-cur' : '') + (it.danger ? ' is-danger' : '') + '" data-hd-pi="' + i + '"' + (it.act === 'mark' ? ' data-st="' + esc(it.cls || it.st) + '"' : '') + '>' + (it.act === 'mark' && !it.danger ? '<i></i>' : '') + esc(it.label) + (cur ? ' ✓' : '') + '</button>';
    });
    ctx.items = items;
    pop.innerHTML = h;
    pop.classList.remove('hidden');
    var rr = root.getBoundingClientRect(), br = btn.getBoundingClientRect();
    var left = br.left - rr.left, top = br.bottom - rr.top + 4;
    var w = pop.offsetWidth || 240;
    if (left + w > rr.width - 8) left = Math.max(8, rr.width - w - 8);
    pop.style.left = left + 'px'; pop.style.top = top + 'px';
    var first = pop.querySelector('[data-hd-pi]'); if (first) first.focus();
  }
  function runItem(it) {
    var ctx = popCtx; closePop(); if (!ctx) return;
    if (it.act === 'mark') {
      SwimUI.post(VIEW, 'daily_mark', { date: DATA.date, slot_id: ctx.slot, student_id: ctx.student, status: it.st }).then(function (r) { SwimUI.handle(r); });
    } else if (it.act === 'remove') {
      SwimUI.confirm((it.label) + ' de ' + stuName(ctx.student) + ' el ' + fmtDate(DATA.date) + '?', { title: '¿' + it.label + '?', tone: 'danger', accept: it.label }).then(function (ok) {
        if (!ok) return;
        SwimUI.post(VIEW, 'daily_remove_extra', { date: DATA.date, slot_id: it.slot, student_id: ctx.student }).then(function (r) { SwimUI.handle(r); });
      });
    }
  }

  // ── Modal reasignar ──
  var modal = root.querySelector('[data-swim-modal="hd-reassign"]');
  var rs = { slot: null, kind: 'apoyo', sel: null };
  var candBox = modal.querySelector('[data-hd-cands]');
  var qInput = modal.querySelector('[data-hd-q]');
  var saveBtn = modal.querySelector('[data-hd-reassign-save]');
  var helps = { apoyo: 'Alumnos de propuestas de apoyo pendientes primero; después, el resto de la misma categoría.', cambio_puntual: 'El alumno deja libre su franja habitual de este día (queda marcada «Cambio») y ocupa este hueco.', recuperacion: 'Recupera una clase perdida en este hueco. No toca su franja habitual.' };
  function compatible(stuCat, slot) {
    if (slot.cat && slot.cat !== stuCat) return false;
    if (slot.specs && slot.specs.length && slot.specs.indexOf(stuCat) < 0) return false;
    return true;
  }
  function overlaps(a, b) { return a.start < b.end && b.start < a.end; }
  function renderCands() {
    var slot = rs.slot; if (!slot) return;
    var q = (qInput.value || '').toLowerCase().trim();
    var inSlot = {}; (slot.in || []).forEach(function (id) { inSlot[id] = 1; });
    var groups = [];
    function match(id) { var s = DATA.students[id]; if (!s) return false; return !q || s.n.toLowerCase().indexOf(q) >= 0 || s.c.toLowerCase().indexOf(q) >= 0; }
    function row(id, meta, extra) {
      var s = DATA.students[id];
      var key = id + ':' + (extra && extra.pid ? extra.pid : 0);
      var sel = rs.sel && rs.sel.key === key;
      return '<button type="button" role="option" aria-selected="' + (sel ? 'true' : 'false') + '" class="swim-hd-cand' + (sel ? ' is-sel' : '') + '" data-cand="' + id + '" data-pid="' + (extra && extra.pid ? extra.pid : '') + '" data-key="' + key + '"><span class="swim-avatar swim-avatar--sm swim-avatar--soft">' + esc(s.n.split(' ').map(function (p) { return p.charAt(0); }).join('').slice(0, 2).toUpperCase()) + '</span><span class="swim-grow"><span class="swim-hd-cand__n">' + esc(s.n) + '</span><br><span class="swim-hd-cand__m">' + esc(s.c + ' · ' + catLabel(s.cat)) + (meta ? ' · ' + meta : '') + '</span></span>' + (extra && extra.code ? '<span class="swim-hd-prop" title="' + esc(extra.title) + '">' + esc(extra.code) + '</span>' : '') + '</button>';
    }
    var seen = {};
    if (rs.kind === 'apoyo') {
      var a = [];
      DATA.support.forEach(function (p) {
        var s = DATA.students[p.sid]; if (!s || inSlot[p.sid] || !compatible(s.cat, slot) || !match(p.sid)) return;
        a.push(row(p.sid, esc(p.title), { pid: p.pid, code: p.code, title: p.title })); seen[p.sid] = 1;
      });
      if (a.length) groups.push(['Propuestas de apoyo pendientes', a]);
    }
    var b = [];
    Object.keys(DATA.students).forEach(function (k) {
      var id = +k, s = DATA.students[k];
      if (inSlot[id] || seen[id] || !compatible(s.cat, slot) || !match(id)) return;
      var reg = DATA.regular[id];
      if (rs.kind === 'cambio_puntual') {
        if (!reg || reg.slot === slot.id || reg.status === 'cambio' || reg.status === 'presente' || reg.status === 'retraso') return;
        b.push({ id: id, sort: Math.abs(toMin(reg.start) - toMin(slot.start)), html: row(id, 'Habitual: ' + esc(reg.teacher + ' ' + reg.start + '-' + reg.end) + (reg.status === 'avisada' ? ' (avisada)' : '')) });
      } else {
        var busy = reg && reg.status !== 'avisada' && reg.status !== 'cambio' && overlaps({ start: reg.start, end: reg.end }, { start: slot.start, end: slot.end });
        if (busy) return;
        b.push({ id: id, sort: reg ? 1 : 0, html: row(id, reg ? 'Hoy tiene clase ' + esc(reg.start) : '') });
      }
    });
    b.sort(function (x, y) { return x.sort - y.sort; });
    if (b.length) groups.push([rs.kind === 'cambio_puntual' ? 'Con clase habitual este día (más cercanos primero)' : 'Misma categoría', b.slice(0, 80).map(function (x) { return x.html; })]);
    candBox.innerHTML = groups.length ? groups.map(function (g) { return '<div class="swim-hd-cands__h">' + esc(g[0]) + '</div>' + g[1].join(''); }).join('') : '<div class="swim-empty" style="padding:16px">No hay alumnos compatibles' + (q ? ' con «' + esc(q) + '»' : '') + ' para este hueco.</div>';
    saveBtn.disabled = !rs.sel;
  }
  function toMin(t) { var p = String(t || '0:0').split(':'); return (+p[0]) * 60 + (+p[1]); }
  function openReassign(slotId) {
    var slot = DATA.slots[slotId]; if (!slot) return;
    rs = { slot: slot, kind: 'apoyo', sel: null };
    modal.querySelector('[data-hd-target]').textContent = slot.teacher + ' · ' + slot.start + '-' + slot.end + ' · ' + (slot.cat ? catLabel(slot.cat) : 'sin categoría') + ' · ' + slot.free + ' plaza' + (slot.free === 1 ? '' : 's') + ' libre' + (slot.free === 1 ? '' : 's') + ' · ' + fmtDate(DATA.date);
    qInput.value = '';
    setKind('apoyo');
    SwimUI.openModal('hd-reassign');
  }
  function setKind(kind) {
    rs.kind = kind; rs.sel = null;
    modal.querySelectorAll('[data-hd-kinds] [data-kind]').forEach(function (b) { var on = b.getAttribute('data-kind') === kind; b.classList.toggle('is-active', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
    modal.querySelector('[data-hd-kind-help]').textContent = helps[kind] || '';
    renderCands();
  }
  modal.querySelector('[data-hd-kinds]').addEventListener('click', function (e) { var b = e.target.closest('[data-kind]'); if (b) setKind(b.getAttribute('data-kind')); });
  qInput.addEventListener('input', SwimUI.debounce(renderCands, 150));
  candBox.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cand]'); if (!b) return;
    rs.sel = { key: b.getAttribute('data-key'), id: +b.getAttribute('data-cand'), pid: +(b.getAttribute('data-pid') || 0) };
    renderCands();
  });
  saveBtn.addEventListener('click', function () {
    if (!rs.sel || !rs.slot) return;
    var data = { date: DATA.date, slot_id: rs.slot.id, student_id: rs.sel.id, kind: rs.kind };
    if (rs.kind === 'apoyo' && rs.sel.pid) data.proposal_id = rs.sel.pid;
    if (rs.kind === 'cambio_puntual' && DATA.regular[rs.sel.id]) data.origin_slot_id = DATA.regular[rs.sel.id].slot;
    saveBtn.disabled = true;
    SwimUI.post(VIEW, 'daily_reassign', data).then(function (r) { saveBtn.disabled = false; if (r && r.ok) SwimUI.closeModal('hd-reassign'); SwimUI.handle(r); });
  });

  // ── Modal ausencia del profesor (acción daily_teacher_absence) ──
  var abModal = root.querySelector('[data-swim-modal="hd-absence"]');
  var abUser = abModal.querySelector('[data-hd-ab-user]');
  function renderAbs() {
    var uid = +abUser.value;
    var list = DATA.absences.filter(function (a) { return a.user_id === uid; });
    abModal.querySelector('[data-hd-ab-list]').innerHTML = list.length ? list.map(function (a) {
      return '<div class="swim-hd-ab"><span class="swim-grow"><b>' + esc(fmtDate(a.from)) + (a.to !== a.from ? ' → ' + esc(fmtDate(a.to)) : '') + '</b>' + (a.reason ? ' · ' + esc(a.reason) : '') + '</span><button type="button" class="swim-btn swim-btn--ghost swim-btn--xs" data-ab-del="' + a.id + '">Quitar</button></div>';
    }).join('') : '<p class="swim-xs swim-muted" style="margin:0">Sin ausencias registradas desde esta fecha.</p>';
  }
  abUser.addEventListener('change', renderAbs);
  abModal.addEventListener('click', function (e) {
    var d = e.target.closest('[data-ab-del]'); if (!d) return;
    SwimUI.confirm('¿Quitar esta ausencia? Sus clases vuelven a quedar disponibles.', { tone: 'danger', accept: 'Quitar' }).then(function (ok) {
      if (!ok) return;
      SwimUI.post(VIEW, 'daily_teacher_absence', { op: 'delete', id: d.getAttribute('data-ab-del'), user_id: abUser.value }).then(function (r) { if (r && r.ok) SwimUI.closeModal('hd-absence'); SwimUI.handle(r); });
    });
  });
  abModal.querySelector('[data-hd-absence-save]').addEventListener('click', function () {
    var f = abModal.querySelector('[data-hd-absence-form]');
    var from = f.date_from.value, to = f.date_to.value || from;
    if (!from) { SwimUI.toast('Indica la fecha de inicio.', 'error'); return; }
    if (to < from) { SwimUI.toast('La fecha final no puede ser anterior a la inicial.', 'error'); return; }
    SwimUI.post(VIEW, 'daily_teacher_absence', { op: 'save', user_id: abUser.value, date_from: from, date_to: to, reason: f.reason.value }).then(function (r) { if (r && r.ok) SwimUI.closeModal('hd-absence'); SwimUI.handle(r); });
  });
  function openAbsence(uid) { if (uid) abUser.value = String(uid); renderAbs(); SwimUI.openModal('hd-absence'); }

  // ── Delegación ──
  root.addEventListener('click', function (e) {
    var pi = e.target.closest('[data-hd-pi]');
    if (pi && popCtx) { e.preventDefault(); runItem(popCtx.items[+pi.getAttribute('data-hd-pi')]); return; }
    var stu = e.target.closest('[data-hd-stu]');
    if (stu && DATA.canEdit && !stu.disabled) { e.preventDefault(); e.stopPropagation(); if (popCtx && popCtx.student === +stu.getAttribute('data-student') && popCtx.slot === +stu.getAttribute('data-slot')) { closePop(); } else { openPop(stu); } return; }
    var re = e.target.closest('[data-hd-reassign]');
    if (re) { e.preventDefault(); closePop(); openReassign(+re.getAttribute('data-hd-reassign')); return; }
    var ab = e.target.closest('[data-hd-absence]');
    if (ab) { e.preventDefault(); closePop(); openAbsence(+ab.getAttribute('data-hd-absence')); return; }
    if (pop && !e.target.closest('[data-hd-pop]')) closePop();
  });
  root.addEventListener('keydown', function (e) { if (e.key === 'Escape' && popCtx) { closePop(); } });
})();
</script>
</div>
