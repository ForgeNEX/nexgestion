<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/cribado_playoff.php — «Pre-horario · Cribado» (natacion_cribado)
// Réplica del prototipo Gemini «Cribado | Horario & Cribado» (tema oscuro) sobre el modelo por periodos:
// bandeja de Pendientes (period_students), franjas maestras de 2 h y columnas de profesor del día.
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/cribado_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$gm = $gestor_modulos ?? null;
$gid = isset($current_group_id) ? (int) $current_group_id : null;
$canSensitive = swim_can_sensitive($gm, $gid);
$canEdit = swim_can('natacion_cribado.ejecutar', $gm, $gid);
$canConsolidate = swim_can('natacion_cribado.consolidar', $gm, $gid);

$dayNames = swim_days();
$dayShort = ['L' => 'Lun', 'M' => 'Mar', 'X' => 'Mié', 'J' => 'Jue', 'V' => 'Vie', 'S' => 'Sáb'];
$periods = [];
$period = null;
try {
    $periods = swim_periods($pdo);
    $period = swim_selected_period($pdo);
} catch (Throwable $e) {
    error_log('escuela_natacion cribado periodos: ' . $e->getMessage());
}

$pid = $period ? (int) $period['id'] : 0;
$weekdays = $period ? $period['weekdays_list'] : [];
$date = swim_valid_date((string) ($_GET['date'] ?? '')) ?? ($period ? swim_reference_date($period) : swim_today());
$day = strtoupper(trim((string) ($_GET['day'] ?? '')));
if (!in_array($day, $weekdays, true)) {
    $fromDate = swim_day_letter_for_date($date);
    $day = in_array($fromDate, $weekdays, true) ? (string) $fromDate : ($weekdays[0] ?? 'L');
}

$categories = [];
$catStyles = [];
$teachersAll = [];
$center = [];
$assignRows = [];
$periodStudents = [];
$absentIds = [];
$users = [];
$brief = [];
$extraById = [];
try {
    if ($period) {
        $categories = swim_categories($pdo, $pid);
        $catStyles = swim_cb_cat_styles($categories);
        $teachersAll = swim_period_teachers($pdo, $pid);
        $center = swim_center_slots($pdo, $period, $day);

        try {
            $st = $pdo->prepare('SELECT student_id, teacher_user_id, day, franja, forced, force_reason FROM mod_swim_cribado_assignments WHERE period_id = :p ORDER BY id');
            $st->execute([':p' => $pid]);
        } catch (Throwable) { // sin la migración 000008 no hay columna forced: sin marca «Forzado»
            $st = $pdo->prepare('SELECT student_id, teacher_user_id, day, franja, 0 AS forced, NULL AS force_reason FROM mod_swim_cribado_assignments WHERE period_id = :p ORDER BY id');
            $st->execute([':p' => $pid]);
        }
        $assignRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $st = $pdo->prepare('SELECT ps.student_id, ps.requested_days, ps.requested_time_start, ps.requested_time_end, ps.status, ps.reject_reason, ps.source FROM mod_swim_period_students ps WHERE ps.period_id = :p ORDER BY ps.id DESC');
        $st->execute([':p' => $pid]);
        $periodStudents = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $st = $pdo->prepare('SELECT DISTINCT user_id FROM mod_swim_teacher_absences WHERE date_from <= :d1 AND date_to >= :d2');
        $st->execute([':d1' => $date, ':d2' => $date]);
        $absentIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);

        $ids = array_merge(array_map(static fn($r) => (int) $r['student_id'], $periodStudents), array_map(static fn($r) => (int) $r['student_id'], $assignRows));
        $brief = swim_students_brief($pdo, $ids, $canSensitive);
        $missingLinks = [];
        foreach ($brief as $b) {
            foreach ($b['links'] as $l) {
                if (!isset($brief[$l['id']])) {
                    $missingLinks[] = $l['id'];
                }
            }
        }
        if ($missingLinks !== []) {
            $brief += swim_students_brief($pdo, $missingLinks, false);
        }
        // «Datos extraídos» (extra_data) no son sensibles: solo lo son la necesidad especial y los contactos.
        if (!$canSensitive && $brief !== []) {
            $in = implode(',', array_map('intval', array_keys($brief)));
            foreach ($pdo->query('SELECT id, extra_data_json FROM mod_swim_students WHERE id IN (' . $in . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $x = swim_json_decode((string) ($r['extra_data_json'] ?? ''), []);
                $extraById[(int) $r['id']] = is_array($x) ? $x : [];
            }
        }
    }
    try {
        $users = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) {
        $users = $pdo->query('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    error_log('escuela_natacion cribado datos: ' . $e->getMessage());
}

// ── Asignaciones: por alumno (todas) y por bloque del día activo ──
$assignByStudent = [];
$blocks = [];
$forcedToday = [];
foreach ($assignRows as $a) {
    $sid = (int) $a['student_id'];
    $isForced = (int) ($a['forced'] ?? 0) === 1;
    $assignByStudent[$sid][(string) $a['day']] = ['t' => (int) $a['teacher_user_id'], 'd' => (string) $a['day'], 'f' => (string) $a['franja'], 'x' => $isForced];
    if ($isForced && (string) $a['day'] === $day) {
        $forcedToday[$sid] = (string) ($a['force_reason'] ?? '');
    }
    if ((string) $a['day'] === $day) {
        $blocks[(int) $a['teacher_user_id']][(string) $a['franja']][] = $sid;
    }
}

// ── Pendientes: alumnos del periodo con algún día pedido sin asignar (como el prototipo:
//    assignedDays.size < requestedDays.length), los importados más recientes primero ──
$pending = [];
$psById = [];
$pendingExcedentes = 0;
foreach ($periodStudents as $ps) {
    $sid = (int) $ps['student_id'];
    $psById[$sid] = $ps;
    if ((string) $ps['status'] === 'baja' || !isset($brief[$sid]) || !$brief[$sid]['is_active']) {
        continue;
    }
    $reqDays = array_values(array_intersect(swim_parse_days((string) $ps['requested_days']), $weekdays));
    $has = $assignByStudent[$sid] ?? [];
    $missing = array_diff($reqDays, array_keys($has));
    if (($reqDays !== [] && $missing !== []) || ($reqDays === [] && $has === [])) {
        $pending[] = $sid;
        if ((string) $ps['status'] === 'excedente') {
            $pendingExcedentes++;
        }
    }
}

// ── Profesores visibles del día (activos ese día y con contrato vigente en la fecha) ──
$teacherIndex = [];
foreach ($teachersAll as $t) {
    $teacherIndex[$t['user_id']] = $t;
}
$visible = [];
foreach ($teachersAll as $t) {
    $cfg = $t['days'][$day] ?? null;
    if (!$cfg || !$cfg['is_active']) {
        continue;
    }
    if (($t['contract_from'] && $date < $t['contract_from']) || ($t['contract_until'] && $date > $t['contract_until'])) {
        continue;
    }
    $visible[] = $t;
}
usort($visible, static fn($a, $b) => (int) $b['is_frozen'] <=> (int) $a['is_frozen']);
$periodUserIds = array_map(static fn($t) => $t['user_id'], $teachersAll);
$freeUsers = array_values(array_filter($users, static fn($u) => !in_array((int) $u['id'], $periodUserIds, true)));

$franjaMinutes = [];
foreach ($center as $c) {
    $franjaMinutes[] = swim_minutes($c['fin']) - swim_minutes($c['hora']);
}
$franjaLabel = $franjaMinutes !== [] && count(array_unique($franjaMinutes)) === 1
    ? (($franjaMinutes[0] % 60 === 0) ? '(' . intdiv($franjaMinutes[0], 60) . ' Horas)' : '(' . $franjaMinutes[0] . ' min)')
    : '(Franjas)';
$finByHora = [];
if ($period) {
    foreach ($period['center_slots'] as $c) {
        $h = swim_valid_time((string) ($c['hora'] ?? ''));
        if ($h) {
            $finByHora[$h] = swim_valid_time((string) ($c['fin'] ?? '')) ?? swim_time_add($h, 120);
        }
    }
}

$catStyle = static function (?string $code) use ($catStyles): array {
    return $catStyles[(string) $code] ?? ['bg' => '#f3f4f6', 'text' => '#1f2937', 'border' => '#94a3b8', 'dot' => '#64748b', 'dark' => '#1f2937', 'label' => ((string) $code ?: 'Sin categoría')];
};
$catSort = static function (string $code) use ($categories): int {
    return (int) ($categories[$code]['sort'] ?? 99);
};

// ── Auditoría del cribado (prototipo Gemini «Engine de Cribado & Ratios») ──
$audit = [];
$overview = ['franjas' => [], 'days' => $weekdays, 'cells' => []];
$ratioChips = [];
$centerByDay = [];
if ($period) {
    $audit = swim_cb_audit_safe($pdo, $period);
    try {
        $overview = swim_cribado_blocks_overview($pdo, $period);
    } catch (Throwable $e) {
        error_log('escuela_natacion cribado vista de bloques: ' . $e->getMessage());
    }
    foreach ($categories as $code => $c) {
        if ($c['enabled'] ?? true) {
            $ratioChips[$code] = swim_slot_capacity($period, $categories, (string) $code);
        }
    }
    foreach ($weekdays as $d) {
        try {
            $centerByDay[$d] = array_map(static fn($c) => ['h' => $c['hora'], 'f' => $c['fin'], 'a' => (bool) $c['activa']], swim_center_slots($pdo, $period, $d));
        } catch (Throwable) {
            $centerByDay[$d] = [];
        }
    }
}
// ── Turnos de cada día para las pestañas («Lunes (Tarde)», «Sábado (Mañana)»), como el pre-horario de Vercel:
//    un turno cuenta si algún profesor activo ese día lo tiene encendido y alguna franja activa del turno cae en su jornada ──
$dayShift = [];
foreach ($weekdays as $d) {
    $hasM = false;
    $hasA = false;
    foreach ($teachersAll as $t) {
        $cfg = $t['days'][$d] ?? null;
        if (!$cfg || !$cfg['is_active']) {
            continue;
        }
        foreach ($centerByDay[$d] ?? [] as $c) {
            if (!$c['a'] || !swim_cb_franja_visible(['hora' => $c['h'], 'fin' => $c['f']], $cfg)) {
                continue;
            }
            if (swim_cb_is_morning($c['h'])) {
                $hasM = $hasM || (bool) $cfg['shift_morning'];
            } else {
                $hasA = $hasA || (bool) $cfg['shift_afternoon'];
            }
        }
    }
    $dayShift[$d] = $hasM && $hasA ? 'Mañana y Tarde' : ($hasM ? 'Mañana' : ($hasA ? 'Tarde' : ''));
}
$auditOpen = count(array_filter($audit, static fn($i) => $i['severity'] !== 'info'));
// Bloques con RATIO_BREACH en la auditoría (el exceso combinado de categorías no se ve en n/cap por categoría).
$breachBlocks = [];
foreach ($audit as $i) {
    if ($i['code'] === 'RATIO_BREACH' && isset($teacherIndex[$i['teacher_user_id']])) {
        $breachBlocks[$i['franja']][$i['day']][$teacherIndex[$i['teacher_user_id']]['name']] = true;
    }
}
foreach ($overview['cells'] as $fr => $byDay) {
    foreach ($byDay as $d => $list) {
        foreach ($list as $k => $cell) {
            $overview['cells'][$fr][$d][$k]['block_breach'] = !$cell['breach'] && isset($breachBlocks[$fr][$d][$cell['teacher']]);
        }
    }
}
$auditFixable = count(array_filter($audit, static fn($i) => $i['fixable']));

// ── Carga para JS ──
$studentsJs = [];
foreach ($brief as $sid => $b) {
    $ps = $psById[$sid] ?? null;
    $studentsJs[$sid] = [
        'id' => $sid,
        'n' => $b['first_name'],
        's' => $b['last_name'],
        'c' => $b['category'],
        'code' => $b['code'],
        'age' => $b['age_label'],
        'exp' => swim_cb_experience_label((string) $b['experience']),
        'days' => $ps ? swim_parse_days((string) $ps['requested_days']) : [],
        'ts' => $ps ? (swim_valid_time((string) $ps['requested_time_start']) ?? '') : '',
        'te' => $ps ? (swim_valid_time((string) $ps['requested_time_end']) ?? '') : '',
        'st' => $ps ? (string) $ps['status'] : '',
        'why' => $ps ? (string) ($ps['reject_reason'] ?? '') : '',
        'ne' => (bool) $b['has_special_need'],
        'net' => $canSensitive ? (string) $b['special_need'] : '',
        'x' => (($x = $canSensitive ? $b['extra'] : ($extraById[$sid] ?? [])) && is_array($x)) ? $x : new stdClass(),
        'ct' => $canSensitive ? $b['contacts'] : [],
        'ln' => $b['links'],
        'in' => $ps !== null,
    ];
}
$teachersJs = [];
foreach ($teachersAll as $t) {
    $daysOn = [];
    foreach ($t['days'] as $d => $cfg) {
        if ($cfg['is_active']) {
            $daysOn[] = (string) $d;
        }
    }
    $teachersJs[$t['user_id']] = ['name' => $t['name'], 'color' => $t['color'], 'spec' => $t['specialties'], 'on' => $daysOn];
}
$catsJs = [];
foreach ($catStyles as $code => $cs) {
    $catsJs[$code] = ['l' => $cs['label'], 'bg' => $cs['bg'], 'dk' => $cs['dark'], 'b' => $cs['border']];
}
$payload = [
    'period' => $period ? ['id' => $pid, 'name' => (string) $period['name'], 'starts_on' => (string) $period['starts_on'], 'ends_on' => (string) $period['ends_on']] : null,
    'day' => $day,
    'date' => $date,
    'today' => swim_today(),
    'dayNames' => $dayNames,
    'weekdays' => $weekdays,
    'students' => $studentsJs ?: new stdClass(),
    'assign' => $assignByStudent ?: new stdClass(),
    'teachers' => $teachersJs ?: new stdClass(),
    'cats' => $catsJs ?: new stdClass(),
    'fin' => $finByHora ?: new stdClass(),
    'sensitive' => $canSensitive,
    'canEdit' => $canEdit,
    'canConsolidate' => $canConsolidate,
    'center' => $centerByDay ?: new stdClass(),
    'teacherOrder' => array_map(static fn($t) => $t['user_id'], $teachersAll),
];

$selfUrl = swim_view_url('natacion_cribado', ['period_id' => $pid ?: null, 'day' => $day, 'date' => $date]);
$courseUrl = swim_view_url('natacion_horario_curso', ['period_id' => $pid ?: null, 'day' => $day]);
$paramsUrl = swim_view_url('natacion_parametros', ['period_id' => $pid ?: null]);
$palette = swim_teacher_palette();
$slotsCache = [];
$ico = static fn(string $name, int $size = 16): string => str_replace('class="swim-ico"', 'class="swim-ico" style="width:' . $size . 'px;height:' . $size . 'px"', swim_icon($name));
?>
<div class="swim-root swim-dark" data-module-root="escuela_natacion" data-swim-view="cribado" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>
<header class="swim-cb-top">
  <div class="swim-cb-brand">
    <div class="swim-cb-logo">CR</div>
    <div class="swim-cb-brandtext">
      <h1 class="swim-cb-h1">Cribado <span>| Horario &amp; Cribado</span></h1>
      <label class="swim-cb-period" title="Periodo: cada curso o intensivo tiene su propio cribado">
        <span class="swim-cb-period__v"><?php echo s($period ? $period['name'] : 'Sin periodos'); ?></span>
        <select data-cb-period aria-label="Periodo">
          <?php if ($periods === []): ?><option value="">Sin periodos</option><?php endif; ?>
          <?php foreach ($periods as $p): ?>
            <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) $p['id'] === $pid ? 'selected' : ''; ?>><?php echo s($p['name']); ?><?php echo $p['status'] === 'borrador' ? ' · borrador' : ($p['status'] === 'cerrado' ? ' · cerrado' : ''); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo $ico('chevron-down', 12); ?>
      </label>
    </div>
  </div>

  <div class="swim-cb-mid">
    <label class="swim-cb-date" title="Fecha de visualización del cuadrante">
      <?php echo $ico('calendar', 14); ?>
      <input type="date" data-cb-date value="<?php echo s($date); ?>" <?php echo $period ? 'min="' . s($period['starts_on']) . '" max="' . s($period['ends_on']) . '"' : ''; ?> aria-label="Fecha del cuadrante">
    </label>
    <nav class="swim-cb-days" aria-label="Día">
      <?php foreach ($weekdays as $d): ?>
        <?php $shiftTxt = $dayShift[$d] ?? ''; $tabLabel = $dayNames[$d] . ($shiftTxt !== '' ? ' (' . $shiftTxt . ')' : ''); ?>
        <a class="swim-cb-day<?php echo $d === $day ? ' is-active' : ''; ?>" title="<?php echo s($tabLabel); ?>" <?php echo swim_nav_attrs(swim_view_url('natacion_cribado', ['period_id' => $pid, 'day' => $d, 'date' => $date])); ?> <?php echo $d === $day ? 'aria-current="page"' : ''; ?>><span class="swim-cb-day__l"><?php echo s($dayNames[$d]); ?></span><span class="swim-cb-day__s"><?php echo s($dayShort[$d]); ?></span><?php if ($shiftTxt !== ''): ?><em class="swim-cb-day__t swim-cb-day__l">(<?php echo s($shiftTxt); ?>)</em><em class="swim-cb-day__t swim-cb-day__s"><?php echo s(['Mañana' => 'Mañ.', 'Tarde' => 'Tarde', 'Mañana y Tarde' => 'M/T'][$shiftTxt]); ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="swim-cb-actions">
    <?php if ($period): ?>
      <button type="button" class="swim-btn swim-btn--cyan swim-cb-btn swim-cb-btn--audit" data-cb-audit-open title="Ejecutar Auditoría Cribado: ratios por categoría, turnos y especialidades<?php echo $auditOpen > 0 ? ' · ' . $auditOpen . ' incidencia' . ($auditOpen === 1 ? '' : 's') : ''; ?>"><?php echo $ico('filter', 15); ?><span class="swim-cb-btn__l">Ejecutar Auditoría Cribado</span><span class="swim-cb-btn__s">Auditoría</span><?php if ($auditOpen > 0): ?><b class="swim-cb-badge" data-cb-audit-count><?php echo $auditOpen; ?></b><?php endif; ?></button>
    <?php endif; ?>
    <?php if ($canEdit && $period): ?>
      <button type="button" class="swim-btn swim-btn--emerald swim-cb-btn swim-cb-btn--add" data-cb-open-teacher><?php echo $ico('plus', 16); ?><span>Añadir Profesor</span></button>
    <?php endif; ?>
    <?php if ($canConsolidate && $period): ?>
      <div class="swim-menu">
        <button type="button" class="swim-btn swim-btn--rose swim-cb-btn swim-cb-btn--bd" data-swim-menu-toggle title="Borrar Base de Datos"><?php echo $ico('trash', 14); ?>BD<?php echo $ico('chevron-down', 10); ?></button>
        <div class="swim-menu__list hidden swim-cb-menu">
          <button type="button" class="swim-menu__item" data-cb-reset="alumnos"><span>👥</span> Borrar Alumnos</button>
          <button type="button" class="swim-menu__item" data-cb-reset="profesores"><span>🧑‍🏫</span> Borrar Profesores</button>
          <button type="button" class="swim-menu__item swim-cb-menu__danger" data-cb-reset="todo"><span>⚠</span> Borrar Todo</button>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($canEdit && $period): ?>
      <div class="swim-menu">
        <button type="button" class="swim-btn swim-btn--blue swim-cb-btn swim-cb-btn--auto" data-swim-menu-toggle><?php echo $ico('zap', 16); ?>Autoasignar<?php echo $ico('chevron-down', 12); ?></button>
        <div class="swim-menu__list hidden swim-cb-menu">
          <button type="button" class="swim-menu__item" data-cb-auto="10">✨ Asignar 10 alumnos</button>
          <button type="button" class="swim-menu__item" data-cb-auto="50">🚀 Asignar 50 alumnos</button>
          <button type="button" class="swim-menu__item swim-cb-menu__blue" data-cb-auto="all">🔥 Asignar todas</button>
        </div>
      </div>
    <?php endif; ?>
    <button type="button" class="swim-btn swim-cb-btn swim-cb-btn--icon" data-cb-export title="Exportar cuadrante (CSV)" aria-label="Exportar cuadrante"><?php echo $ico('download', 18); ?></button>
    <?php if ($canConsolidate && $period): ?>
      <button type="button" class="swim-btn swim-btn--indigo swim-cb-btn swim-cb-btn--confirm" data-cb-consolidate title="Coloca a los alumnos del pre-horario en el Horario curso"><?php echo $ico('check', 15); ?><span>Confirmar pre-horario<small>→ Horario curso</small></span></button>
    <?php endif; ?>
    <a class="swim-btn swim-cb-btn swim-cb-btn--icon" <?php echo swim_nav_attrs($courseUrl); ?> title="Ir al Horario curso" aria-label="Ir al Horario curso"><?php echo $ico('arrow-right', 18); ?></a>
  </div>
</header>

<?php if (!$period): ?>
  <div class="swim-cb-emptyall">
    <p><strong>No hay ningún periodo configurado.</strong></p>
    <p>Crea el curso o un intensivo en <a <?php echo swim_nav_attrs($paramsUrl); ?>>Parámetros</a> y vuelve al Cribado.</p>
  </div>
<?php else: ?>
<div class="swim-cb-body">
  <aside class="swim-cb-side" data-cb-side aria-label="Alumnos pendientes">
    <div class="swim-cb-fileover" data-cb-fileover hidden>
      <?php echo $ico('upload', 32); ?>
      <span class="swim-cb-fileover__t">Suelta el archivo aquí</span>
      <span class="swim-cb-fileover__s">Soporta Excel, CSV, XML y JSON</span>
    </div>
    <div class="swim-cb-sidehead">
      <div class="swim-cb-sidebar-title">
        <?php if ($pendingExcedentes > 0): ?>
          <h2 class="swim-cb-h2">⚠️ Pendientes / Excedente <span class="swim-cb-count">(<span data-cb-count><?php echo count($pending); ?></span>)</span></h2>
        <?php else: ?>
          <h2 class="swim-cb-h2">Pendientes <span class="swim-cb-count" data-cb-count><?php echo count($pending); ?></span></h2>
        <?php endif; ?>
        <?php if ($canConsolidate && $pending !== []): ?><button type="button" class="swim-cb-clear" data-cb-clear title="Vaciar la lista de pendientes del periodo">Limpiar</button><?php endif; ?>
        <button type="button" class="swim-cb-collapse" data-cb-collapse title="Plegar / desplegar" aria-label="Plegar la barra de pendientes"><span class="swim-cb-collapse__l"><?php echo $ico('chevron-left', 16); ?></span><span class="swim-cb-collapse__r"><?php echo $ico('chevron-right', 16); ?></span></button>
      </div>
      <div class="swim-cb-sidefull">
        <div class="swim-cb-search">
          <?php echo $ico('search', 16); ?>
          <input type="text" data-cb-q placeholder="Buscar alumno..." aria-label="Buscar alumno" class="<?php echo s(swim_field_classes('text', 'sm')); ?> swim-cb-in swim-cb-in--search" autocomplete="off">
        </div>
        <select data-cb-cat aria-label="Categoría" class="<?php echo s(swim_field_classes('select', 'sm')); ?> swim-cb-in">
          <option value="">Todas las categorías</option>
          <?php foreach ($categories as $code => $c): ?>
            <option value="<?php echo s($code); ?>"><?php echo s($c['label']); ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($canEdit): ?>
          <button type="button" class="swim-cb-drop" data-cb-pick title="Excel (.xlsx), CSV, JSON o XML. El .xls antiguo y el PDF no se importan: guárdalos antes como .xlsx.">
            <?php echo $ico('upload', 20); ?>
            <span>Arrastra un JSON, PDF, XML o Excel aquí</span>
          </button>
          <input type="file" data-cb-file accept=".xlsx,.xls,.csv,.txt,.json,.xml,.pdf" hidden>
        <?php endif; ?>
      </div>
    </div>
    <div class="swim-cb-list" data-cb-list>
      <?php foreach ($pending as $sid):
          $b = $brief[$sid];
          $ps = $psById[$sid];
          $cs = $catStyle($b['category']);
          $reqDays = swim_parse_days((string) $ps['requested_days']);
          $ts = swim_valid_time((string) $ps['requested_time_start']) ?? '';
          $needTitle = $canSensitive ? (string) $b['special_need'] : 'Necesidad especial (detalle solo con permiso de datos sensibles)';
          $isExc = (string) $ps['status'] === 'excedente';
          $why = trim((string) ($ps['reject_reason'] ?? ''));
          if ($isExc && $why === '') {
              $why = 'Sin hueco compatible';
          }
          ?>
        <div class="swim-cb-card<?php echo $isExc ? ' is-exc' : ''; ?>" tabindex="0" data-cb-student="<?php echo $sid; ?>" data-cb-name="<?php echo s(mb_strtolower($b['name'], 'UTF-8')); ?>" data-cb-catcode="<?php echo s($b['category']); ?>" <?php echo $canEdit ? 'draggable="true"' : ''; ?> title="<?php echo s($b['name'] . "\n" . $cs['label'] . ($ts !== '' ? "\n" . $ts : '')); ?>">
          <div class="swim-cb-card__ini"><?php echo s(mb_strtoupper(mb_substr($b['first_name'], 0, 1, 'UTF-8') . mb_substr($b['last_name'], 0, 1, 'UTF-8'), 'UTF-8')); ?></div>
          <div class="swim-cb-card__full">
            <div class="swim-cb-card__top">
              <div class="swim-cb-card__name"><?php echo s($b['first_name']); ?><br><span><?php echo s($b['last_name']); ?></span></div>
              <span class="swim-cb-pill" style="background:<?php echo s($cs['bg']); ?>;color:<?php echo s($cs['dark']); ?>"><?php echo s($cs['label']); ?></span>
            </div>
            <div class="swim-cb-card__row">
              <?php if ($ts !== ''): ?><span class="swim-cb-time"><?php echo s($ts); ?></span><?php endif; ?>
              <?php foreach ($reqDays as $d): ?><span class="swim-cb-dchip<?php echo $d === $day ? ' is-on' : ''; ?>"><?php echo s($d); ?></span><?php endforeach; ?>
              <?php if ($b['has_special_need']): ?><span class="swim-cb-warn" title="<?php echo s($needTitle); ?>">⚠</span><?php endif; ?>
              <?php if ($b['links'] !== []): ?><span class="swim-cb-link<?php echo $b['has_special_need'] ? '' : ' is-push'; ?>" title="Tiene hermanos"><?php echo $ico('link', 12); ?></span><?php endif; ?>
            </div>
            <div class="swim-cb-pref"><span>Preferencia: <?php echo s(($reqDays !== [] ? implode(',', $reqDays) : 'Cualquiera') . ($ts !== '' ? ' a las ' . $ts : '')); ?></span><?php if ((string) $b['age_label'] !== ''): ?><b><?php echo s((string) $b['age_label']); ?></b><?php endif; ?></div>
            <?php if ($why !== ''): ?>
              <div class="swim-cb-why" title="<?php echo $isExc ? 'Motivo del excedente' : 'Motivo'; ?>"><?php echo $ico('alert', 12); ?><span><?php echo s(($isExc ? 'Excedente · ' : '') . $why); ?></span></div>
            <?php endif; ?>
            <div class="swim-cb-card__foot">
              <span title="Origen de la inscripción"><?php echo s(swim_cb_source_label((string) ($ps['source'] ?? ''))); ?></span>
              <?php if ($canEdit): ?><button type="button" class="swim-cb-force" data-cb-force title="Asignar ignorando cupo y especialidad">Forzar <?php echo $ico('chevron-right', 11); ?></button><?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <div class="swim-cb-none" data-cb-none hidden>No hay alumnos pendientes para esta selección.</div>
      <?php if ($pending === []): ?>
        <div class="swim-cb-none swim-cb-none--all">
          <?php echo $ico('check', 28); ?>
          <div>Todo asignado sin incidencias.</div>
          <?php if ($periodStudents === []): ?><span>Arrastra aquí el Excel o CSV de la DB para cargar las inscripciones del periodo.</span><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </aside>

  <main class="swim-cb-main" data-cb-main>
    <div class="swim-cb-board">
      <div class="swim-cb-master">
        <div class="swim-cb-master__head"><span>Franjas<br><em><?php echo s($franjaLabel); ?></em></span></div>
        <div class="swim-cb-master__body">
          <?php foreach ($center as $c): ?>
            <div class="swim-cb-mslot<?php echo $c['activa'] ? '' : ' is-off'; ?>">
              <span class="swim-cb-mslot__h"><?php echo s($c['hora']); ?></span>
              <button type="button" class="swim-cb-switch<?php echo $c['activa'] ? ' is-on' : ''; ?>" role="switch" aria-checked="<?php echo $c['activa'] ? 'true' : 'false'; ?>" data-cb-franja="<?php echo s($c['hora']); ?>" data-cb-active="<?php echo $c['activa'] ? '1' : '0'; ?>" title="<?php echo $c['activa'] ? 'Deshabilitar franja en todo el centro' : 'Habilitar franja'; ?>" <?php echo $canEdit ? '' : 'disabled'; ?>><span></span></button>
              <span class="swim-cb-mslot__s"><?php echo $c['activa'] ? 'Activa' : 'Inactiva'; ?></span>
            </div>
          <?php endforeach; ?>
          <?php if ($center === []): ?><div class="swim-cb-mslot is-off"><span class="swim-cb-mslot__s">Sin franjas</span></div><?php endif; ?>
        </div>
      </div>

      <?php if ($visible === []): ?>
        <div class="swim-cb-noteachers">
          <strong>No hay profesores activos el <?php echo s($dayNames[$day]); ?>.</strong>
          <span><?php echo $teachersAll === [] ? 'Añade profesores al periodo con «Añadir Profesor» o en ' : 'Actívalos para este día en '; ?><a <?php echo swim_nav_attrs($paramsUrl); ?>>Parámetros</a>.</span>
        </div>
      <?php endif; ?>

      <?php foreach ($visible as $idx => $t):
          $cfg = $t['days'][$day];
          $frozen = $t['is_frozen'];
          $temp = $t['contract_from'] || $t['contract_until'];
          $specLabels = array_map(static fn($c) => swim_category_label($categories, $c), $t['specialties']);
          $absent = in_array($t['user_id'], $absentIds, true);
          ?>
        <section class="swim-cb-col<?php echo $frozen ? ' is-frozen' : ''; ?>" data-cb-teacher="<?php echo $t['user_id']; ?>" <?php echo $frozen ? 'style="left:' . (126 + $idx * 296) . 'px"' : ''; ?>>
          <div class="swim-cb-col__head">
            <div class="swim-cb-col__who">
              <div class="swim-cb-av" style="background:<?php echo s($t['color']); ?>"><?php echo s(mb_strtoupper(mb_substr($t['name'], 0, 1, 'UTF-8'), 'UTF-8')); ?></div>
              <div class="swim-cb-col__meta">
                <div class="swim-cb-col__name">
                  <span class="swim-cb-col__n"><?php echo s($t['name']); ?></span>
                  <?php if ($temp): ?><span class="swim-cb-temp" title="Contrato desde <?php echo s($t['contract_from'] ?: 'Inicio'); ?> hasta <?php echo s($t['contract_until'] ?: 'Fin'); ?>">Temp</span><?php endif; ?>
                  <?php if ($absent): ?><span class="swim-cb-abs" title="Ausencia registrada el <?php echo s(date('d/m/Y', (int) strtotime($date))); ?>">Ausente</span><?php endif; ?>
                  <button type="button" class="swim-cb-shift<?php echo $cfg['shift_morning'] ? '' : ' is-off'; ?>" data-cb-shift="morning" title="<?php echo $cfg['shift_morning'] ? 'Desactivar Mañana' : 'Activar Mañana'; ?>" aria-label="Turno de mañana" <?php echo $canEdit ? '' : 'disabled'; ?>>☀</button>
                  <button type="button" class="swim-cb-shift<?php echo $cfg['shift_afternoon'] ? '' : ' is-off'; ?>" data-cb-shift="afternoon" title="<?php echo $cfg['shift_afternoon'] ? 'Desactivar Tarde' : 'Activar Tarde'; ?>" aria-label="Turno de tarde" <?php echo $canEdit ? '' : 'disabled'; ?>><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
                </div>
                <div class="swim-cb-col__sub" title="<?php echo s((implode(', ', $specLabels) ?: 'Todas las categorías') . ' · Disponible ' . $cfg['start_time'] . '-' . $cfg['end_time']); ?>"><?php echo $t['specialties'] === [] ? 'Todas las categorías' : count($t['specialties']) . ' categorías'; ?></div>
              </div>
            </div>
            <?php if ($canEdit): ?>
              <div class="swim-cb-col__tools">
                <button type="button" class="swim-cb-tool<?php echo $frozen ? ' is-on' : ''; ?>" data-cb-freeze title="<?php echo $frozen ? 'Descongelar columna' : 'Congelar columna'; ?>" aria-label="<?php echo $frozen ? 'Descongelar columna' : 'Congelar columna'; ?>"><?php echo $ico('zap', 14); ?></button>
                <button type="button" class="swim-cb-tool swim-cb-tool--del" data-cb-remove data-cb-tname="<?php echo s($t['name']); ?>" title="Eliminar profesor de este día" aria-label="Eliminar profesor de este día"><?php echo $ico('trash', 14); ?></button>
              </div>
            <?php endif; ?>
          </div>
          <div class="swim-cb-col__body">
            <?php foreach ($center as $c):
                $hora = $c['hora'];
                $sids = $blocks[$t['user_id']][$hora] ?? [];
                $morning = swim_cb_is_morning($hora);
                $shiftOn = $morning ? $cfg['shift_morning'] : $cfg['shift_afternoon'];
                // Fuera de la jornada o con el turno apagado el bloque desaparece (hueco vacío, como el prototipo),
                // salvo que tenga alumnos: entonces sale «Deshabilitada» con ellos para no perderlos de vista.
                if ($sids === [] && (!$shiftOn || !swim_cb_franja_visible($c, $cfg))) {
                    echo '<div class="swim-cb-gap"></div>';
                    continue;
                }
                $firstCat = $sids !== [] ? (string) ($brief[$sids[0]]['category'] ?? '') : null;
                $usable = $c['activa'] && $shiftOn;
                $slotsN = $slotsCache[$hora] ??= swim_slots_per_franja($period, $hora, $c['fin']);
                $counts = [];
                foreach ($sids as $sid) {
                    $code = (string) ($brief[$sid]['category'] ?? '');
                    $counts[$code] = ($counts[$code] ?? 0) + 1;
                }
                $capInfo = swim_cb_block_capacity($period, $categories, $counts, $slotsN, $t['specialties'], $firstCat);
                usort($sids, static function ($a, $b) use ($brief, $catSort) {
                    $ca = (string) ($brief[$a]['category'] ?? '');
                    $cb = (string) ($brief[$b]['category'] ?? '');
                    return [$catSort($ca), $ca, $brief[$a]['name'] ?? ''] <=> [$catSort($cb), $cb, $brief[$b]['name'] ?? ''];
                });
                $multi = count($counts) > 1;
                $offReason = !$c['activa'] ? 'Franja deshabilitada el ' . $dayNames[$day] : 'Turno de ' . ($morning ? 'mañana' : 'tarde') . ' apagado';
                ?>
              <div class="swim-cb-slot<?php echo $usable ? '' : ' is-off'; ?>" data-cb-slot="<?php echo s($hora); ?>" <?php echo $usable ? '' : 'title="' . s($offReason) . '"'; ?>>
                <div class="swim-cb-slot__head">
                  <span class="swim-cb-slot__t"><?php echo s($hora . ' - ' . $c['fin']); ?></span>
                  <?php if ($usable): ?>
                    <div class="swim-cb-dots" title="<?php echo s(count($sids) . ' / ' . $capInfo['capacity'] . ' plazas' . ($capInfo['primary'] !== null ? ' · ' . swim_category_label($categories, $capInfo['primary']) . ' (Máx ' . $capInfo['capacity'] . ')' : '')); ?>">
                      <?php $shown = min($capInfo['capacity'], 16);
                      for ($i = 0; $i < $shown; $i++): ?><i class="<?php echo $i < count($sids) ? ($capInfo['full'] ? 'is-full' : 'is-on') : ''; ?>"></i><?php endfor; ?>
                      <?php if ($capInfo['capacity'] > 16): ?><b>+<?php echo $capInfo['capacity'] - 16; ?></b><?php endif; ?>
                    </div>
                  <?php else: ?>
                    <span class="swim-cb-disabled">Deshabilitada</span>
                  <?php endif; ?>
                </div>
                <div class="swim-cb-slot__list">
                  <?php if ($sids === [] && $usable): ?><div class="swim-cb-slot__empty">Arrastra alumnos aquí</div><?php endif; ?>
                  <?php $lastCat = null;
                  foreach ($sids as $sid):
                      $b = $brief[$sid] ?? null;
                      if (!$b) {
                          continue;
                      }
                      $cs = $catStyle($b['category']);
                      if ($multi && $lastCat !== $b['category']):
                          $lastCat = $b['category']; ?>
                    <div class="swim-cb-grp" style="color:<?php echo s($cs['border']); ?>"><i style="background:<?php echo s($cs['border']); ?>"></i><?php echo s($cs['label']); ?> · <?php echo (int) $counts[$b['category']]; ?></div>
                  <?php endif; ?>
                    <div class="swim-cb-mini" tabindex="0" data-cb-student="<?php echo $sid; ?>" data-cb-from="<?php echo s($day); ?>" <?php echo $canEdit ? 'draggable="true"' : ''; ?>>
                      <div class="swim-cb-mini__txt">
                        <div class="swim-cb-mini__n"><?php echo s($b['name']); ?><?php echo $b['has_special_need'] ? ' <span class="swim-cb-mini__ne" title="' . s($canSensitive ? (string) $b['special_need'] : 'Necesidad especial') . '">⚠</span>' : ''; ?></div>
                        <div class="swim-cb-mini__c" style="color:<?php echo s($cs['border']); ?>"><?php echo s($cs['label']); ?><?php if (isset($forcedToday[$sid])): ?> <span class="swim-cb-forced" title="<?php echo s('Asignación forzada (ignora cupo y especialidad)' . ($forcedToday[$sid] !== '' ? ': ' . $forcedToday[$sid] : '')); ?>">⚡ Forzado</span><?php endif; ?></div>
                      </div>
                      <?php if ($canEdit && $usable): ?><button type="button" class="swim-cb-mini__x" data-cb-unassign title="Eliminar de la clase" aria-label="Retirar a <?php echo s($b['name']); ?> de la clase"><?php echo $ico('x', 14); ?></button><?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  </main>
</div>
<?php endif; ?>

<?php if ($period && $canEdit): ?>
<div class="swim-modal hidden" data-swim-modal="cb-teacher" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="swim-cb-teacher-title">
  <div class="swim-modal__box swim-cb-mbox">
    <div class="swim-cb-mhead">
      <h2 id="swim-cb-teacher-title"><?php echo $ico('user-plus', 20); ?>Añadir Profesor</h2>
      <button type="button" class="swim-cb-mclose" data-swim-close aria-label="Cerrar"><?php echo $ico('x', 24); ?></button>
    </div>
    <form hx-boost="false" class="swim-cb-mform" data-cb-teacher-form autocomplete="off">
      <input type="hidden" name="period_id" value="<?php echo $pid; ?>">
      <input type="hidden" name="role_label" value="Profesor">
      <div>
        <label class="swim-cb-lbl" for="swim-cb-user">Profesor (usuario del CRM) <b>*</b></label>
        <select id="swim-cb-user" name="user_id" required class="<?php echo s(swim_field_classes('select')); ?> swim-cb-in">
          <option value="">Selecciona un usuario…</option>
          <?php foreach ($freeUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>"><?php echo s($u['name']); ?></option><?php endforeach; ?>
        </select>
        <?php if ($freeUsers === []): ?><p class="swim-cb-hint">Todos los usuarios activos del CRM ya están en este periodo.</p><?php endif; ?>
      </div>
      <div>
        <span class="swim-cb-lbl">Color</span>
        <div class="swim-cb-colorrow">
          <div class="swim-pick swim-cb-swatches">
            <?php foreach ($palette as $i => $hex): ?>
              <label title="<?php echo s($hex); ?>"><input type="radio" name="color_hex" value="<?php echo s($hex); ?>" <?php echo $i === 8 ? 'checked' : ''; ?>><span class="swim-swatch" style="--c:<?php echo s($hex); ?>"></span></label>
            <?php endforeach; ?>
          </div>
          <label class="swim-cb-freecolor" title="Color libre">
            <input type="radio" name="color_hex" value="<?php echo s($palette[8] ?? '#0ea5e9'); ?>" data-cb-color-radio class="swim-cb-sr">
            <input type="color" value="<?php echo s($palette[8] ?? '#0ea5e9'); ?>" data-cb-color aria-label="Color libre del profesor">
          </label>
        </div>
      </div>
      <div class="swim-cb-2">
        <div>
          <label class="swim-cb-lbl" for="swim-cb-from">Fecha Inicio (Opcional)</label>
          <input id="swim-cb-from" type="date" name="contract_from" min="<?php echo s($period['starts_on']); ?>" max="<?php echo s($period['ends_on']); ?>" class="<?php echo s(swim_field_classes('text')); ?> swim-cb-in">
        </div>
        <div>
          <label class="swim-cb-lbl" for="swim-cb-until">Fecha Fin (Opcional)</label>
          <input id="swim-cb-until" type="date" name="contract_until" min="<?php echo s($period['starts_on']); ?>" max="<?php echo s($period['ends_on']); ?>" class="<?php echo s(swim_field_classes('text')); ?> swim-cb-in">
        </div>
      </div>
      <div>
        <span class="swim-cb-lbl">Categorías Permitidas <b>*</b></span>
        <div class="swim-cb-catpick">
          <?php foreach ($categories as $code => $c): $cs = $catStyle($code); ?>
            <label style="--cbg:<?php echo s($cs['bg']); ?>;--cdk:<?php echo s($cs['dark']); ?>;--cbd:<?php echo s($cs['border']); ?>"><input type="checkbox" name="specialties[]" value="<?php echo s($code); ?>"><span><i>✓</i><?php echo s($c['label']); ?></span></label>
          <?php endforeach; ?>
        </div>
        <p class="swim-cb-err" data-cb-cat-err>Selecciona al menos una categoría.</p>
      </div>
      <div>
        <label class="swim-cb-lbl" for="swim-cb-notes">Observaciones</label>
        <textarea id="swim-cb-notes" name="notes" rows="2" maxlength="500" placeholder="Contrato temporal, necesidades específicas..." class="<?php echo s(swim_field_classes('textarea')); ?> swim-cb-in swim-cb-in--ta"></textarea>
      </div>
      <p class="swim-cb-hint">Se crea con disponibilidad de 16:00 a 21:00 (sábado 09:00-13:00) en los días lectivos del periodo; ajústala en Parámetros.</p>
    </form>
    <div class="swim-cb-mfoot">
      <button type="button" class="swim-cb-mbtn" data-swim-close>Cancelar</button>
      <button type="button" class="swim-cb-mbtn swim-cb-mbtn--primary" data-cb-teacher-save disabled>Añadir Profesor</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($period):
    $issueIcon = ['RATIO_BREACH' => '⚠️', 'COURSE_RATIO_BREACH' => '⚠️', 'TEACHER_SHIFT_MISMATCH' => '🚨', 'SPECIALTY_MISMATCH' => '🚨', 'FORCED' => '⚡'];
    $issueTone = ['RATIO_BREACH' => 'red', 'TEACHER_SHIFT_MISMATCH' => 'red', 'SPECIALTY_MISMATCH' => 'red', 'COURSE_RATIO_BREACH' => 'amber', 'FORCED' => 'indigo'];
    $dayCol = static fn(string $d): string => ($dayNames[$d] ?? $d) . ' (' . $d . ')';
    ?>
<div class="swim-modal hidden" data-swim-modal="cb-audit" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="swim-cb-audit-title">
  <div class="swim-modal__box swim-cb-abox">
    <div class="swim-cb-ahead">
      <div class="swim-cb-ahead__t">
        <h2 id="swim-cb-audit-title"><?php echo $ico('calendar', 20); ?>Pre-horario &amp; Engine de Cribado</h2>
        <p>Motor de auditoría del pre-horario de «<?php echo s($period['name']); ?>»: valida ratios por categoría, duración de las clases, turnos (Mañana/Tarde) y especialidades del profesor, y el cupo de las clases del Horario curso.</p>
      </div>
      <div class="swim-cb-ahead__a">
        <?php if ($canEdit && $auditFixable > 0): ?>
          <button type="button" class="swim-cb-abtn" data-cb-fix-all title="Corrige todas las incidencias corregibles y recoloca a los alumnos con el motor"><?php echo $ico('sparkles', 15); ?>Auto-Corregir todo <span>(<?php echo $auditFixable; ?>)</span></button>
        <?php endif; ?>
        <button type="button" class="swim-cb-mclose" data-swim-close aria-label="Cerrar"><?php echo $ico('x', 22); ?></button>
      </div>
    </div>
    <div class="swim-cb-abody">
      <section class="swim-cb-asec">
        <div class="swim-cb-asec__h"><h3><?php echo $ico('layers', 15); ?>Configuración de ratios por categoría (Cribado Engine)</h3><span>Límites máximos de alumnos por clase</span></div>
        <div class="swim-cb-ratios">
          <?php foreach ($ratioChips as $code => $max): $cs = $catStyle((string) $code); ?>
            <div class="swim-cb-ratio" style="border-color:<?php echo s($cs['border']); ?>"><span class="swim-cb-ratio__n"><i style="background:<?php echo s($cs['dot']); ?>"></i><?php echo s($cs['label']); ?></span><b style="background:<?php echo s($cs['bg']); ?>;color:<?php echo s($cs['text']); ?>">Max: <?php echo (int) $max; ?></b></div>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="swim-cb-asec">
        <?php if ($auditOpen > 0): ?>
          <div class="swim-cb-asum swim-cb-asum--warn"><?php echo $ico('alert', 16); ?><span><strong>Engine de Cribado:</strong> se detectaron <?php echo $auditOpen; ?> incongruencia<?php echo $auditOpen === 1 ? '' : 's'; ?> o falta<?php echo $auditOpen === 1 ? '' : 's'; ?> de ratio en el pre-horario<?php echo count($audit) > $auditOpen ? ' · ' . (count($audit) - $auditOpen) . ' asignación(es) forzada(s)' : ''; ?>.</span></div>
        <?php else: ?>
          <div class="swim-cb-asum swim-cb-asum--ok"><span>✓ Sin incidencias: el pre-horario cumple ratios, turnos y especialidades<?php echo $audit !== [] ? ' · ' . count($audit) . ' asignación(es) forzada(s) a revisar' : ''; ?>.</span></div>
        <?php endif; ?>
        <div class="swim-cb-asec__h swim-cb-asec__h--rep"><h3><?php echo $ico('clipboard', 15); ?>Reporte detallado de auditoría del cribado</h3></div>
        <div class="swim-cb-issues">
          <?php foreach ($audit as $iss):
              $tone = $issueTone[$iss['code']] ?? 'amber'; ?>
            <div class="swim-cb-iss swim-cb-iss--<?php echo s($tone); ?>" data-cb-issue data-code="<?php echo s($iss['code']); ?>" data-day="<?php echo s($iss['day']); ?>" data-franja="<?php echo s($iss['franja']); ?>" data-teacher="<?php echo (int) $iss['teacher_user_id']; ?>" data-slot="<?php echo (int) ($iss['slot_id'] ?? 0); ?>">
              <div class="swim-cb-iss__txt">
                <span class="swim-cb-iss__code"><?php echo s($iss['code']); ?></span>
                <p><?php echo s(($issueIcon[$iss['code']] ?? '⚠️') . ' ' . $iss['message']); ?></p>
              </div>
              <?php if ($canEdit && $iss['fixable']): ?>
                <button type="button" class="swim-cb-iss__fix" data-cb-fix>Auto-Corregir</button>
              <?php elseif ($iss['code'] === 'FORCED'): ?>
                <span class="swim-cb-iss__tag">Informativa</span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($audit === []): ?><p class="swim-cb-iss__none">No hay alertas de cribado activas.</p><?php endif; ?>
        </div>
      </section>

      <section class="swim-cb-asec swim-cb-asec--grid">
        <div class="swim-cb-asec__h swim-cb-asec__h--grid"><h3 class="swim-cb-asec__plain"><span class="swim-cb-info">i</span>Vista General de Bloques y Ratios del Horario</h3><span>Cribado Engine Activo</span></div>
        <?php if ($overview['franjas'] === []): ?>
          <div class="swim-cb-iss__none swim-cb-agempty">El pre-horario está vacío: importa o autoasigna alumnos para ver los bloques.</div>
        <?php else: ?>
          <div class="swim-cb-agwrap">
            <table class="swim-cb-agrid">
              <thead><tr><th>Bloque /<br>Duración</th><?php foreach ($overview['days'] as $d): ?><th><?php echo s($dayCol((string) $d)); ?></th><?php endforeach; ?></tr></thead>
              <tbody>
                <?php foreach ($overview['franjas'] as $fr):
                    $fin = $finByHora[$fr] ?? swim_time_add($fr, 120); ?>
                  <tr>
                    <th scope="row"><?php echo s($fr . ' - ' . $fin); ?></th>
                    <?php foreach ($overview['days'] as $d):
                        $list = $overview['cells'][$fr][$d] ?? [];
                        usort($list, static fn($a, $b) => [(int) !($a['breach'] || $a['block_breach']), $a['teacher'], $a['category']] <=> [(int) !($b['breach'] || $b['block_breach']), $b['teacher'], $b['category']]);
                        ?>
                      <td>
                        <?php if ($list === []): ?><span class="swim-cb-blk__none">-</span><?php endif; ?>
                        <?php foreach ($list as $k => $cell):
                            $cs = $catStyle($cell['category']);
                            if ($k === 4): ?><details class="swim-cb-blk__more"><summary>+<?php echo count($list) - 4; ?> bloques más</summary><?php endif; ?>
                          <div class="swim-cb-blk<?php echo $cell['breach'] || $cell['block_breach'] ? ' is-breach' : ''; ?>">
                            <div class="swim-cb-blk__top"><span class="swim-cb-blk__c" style="color:<?php echo s($cs['dot']); ?>"><?php echo s($cs['label']); ?></span><b><?php echo (int) $cell['count']; ?>/<?php echo (int) $cell['cap']; ?></b></div>
                            <div class="swim-cb-blk__p"><i style="background:<?php echo s($cell['color']); ?>"></i>Prof: <?php echo s($cell['teacher']); ?></div>
                            <?php if ($cell['breach']): ?><div class="swim-cb-blk__w">⚠️ Supera ratio</div><?php elseif ($cell['block_breach']): ?><div class="swim-cb-blk__w" title="El bloque de este profesor no tiene clases suficientes para todas sus categorías">⚠️ Supera ratio</div><?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                        <?php if (count($list) > 4): ?></details><?php endif; ?>
                      </td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($period && $canEdit): ?>
<div class="swim-modal hidden" data-swim-modal="cb-force" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="swim-cb-force-title">
  <div class="swim-modal__box swim-cb-mbox">
    <div class="swim-cb-mhead">
      <h2 id="swim-cb-force-title"><?php echo $ico('zap', 20); ?>Forzar asignación</h2>
      <button type="button" class="swim-cb-mclose" data-swim-close aria-label="Cerrar"><?php echo $ico('x', 24); ?></button>
    </div>
    <form hx-boost="false" class="swim-cb-mform" data-cb-force-form autocomplete="off">
      <input type="hidden" name="student_id" value="">
      <div class="swim-cb-fwho" data-cb-force-who></div>
      <div class="swim-cb-fwarn"><?php echo $ico('alert', 16); ?><span>Se ignora el cupo y la especialidad; quedará marcado como forzado en la auditoría.</span></div>
      <div class="swim-cb-2">
        <div>
          <label class="swim-cb-lbl" for="swim-cb-fday">Día <b>*</b></label>
          <select id="swim-cb-fday" name="day" required class="<?php echo s(swim_field_classes('select')); ?> swim-cb-in"></select>
        </div>
        <div>
          <label class="swim-cb-lbl" for="swim-cb-ffranja">Franja maestra <b>*</b></label>
          <select id="swim-cb-ffranja" name="franja" required class="<?php echo s(swim_field_classes('select')); ?> swim-cb-in"></select>
        </div>
      </div>
      <div>
        <label class="swim-cb-lbl" for="swim-cb-fteacher">Profesor <b>*</b></label>
        <select id="swim-cb-fteacher" name="teacher_user_id" required class="<?php echo s(swim_field_classes('select')); ?> swim-cb-in"></select>
        <p class="swim-cb-hint" data-cb-force-spec></p>
      </div>
      <div>
        <label class="swim-cb-lbl" for="swim-cb-freason">Motivo (opcional)</label>
        <textarea id="swim-cb-freason" name="reason" rows="2" maxlength="255" placeholder="Hermanos juntos, petición de la familia, excepción autorizada..." class="<?php echo s(swim_field_classes('textarea')); ?> swim-cb-in swim-cb-in--ta"></textarea>
      </div>
    </form>
    <div class="swim-cb-mfoot">
      <button type="button" class="swim-cb-mbtn" data-swim-close>Cancelar</button>
      <button type="button" class="swim-cb-mbtn swim-cb-mbtn--force" data-cb-force-save><?php echo $ico('zap', 14); ?>Forzar asignación</button>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="swim-cb-drawer hidden" data-swim-modal="cb-info" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Ficha del alumno">
  <div class="swim-cb-drawer__panel" data-cb-info></div>
</div>

<style>
[data-swim-view="cribado"].swim-root{padding:0;overflow:hidden;background:var(--sw-n-100);color:var(--sw-n-900);border-radius:16px;container-type:inline-size;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
[data-swim-view="cribado"] .swim-flash{margin:10px 16px}
[data-swim-view="cribado"] .swim-cb-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
/* ── Barra superior ── */
[data-swim-view="cribado"] .swim-cb-top{height:64px;background:var(--sw-n-200);border-bottom:1px solid var(--sw-n-300);display:flex;align-items:center;justify-content:space-between;gap:12px;padding:0 20px;box-shadow:0 4px 6px -1px rgba(0,0,0,.25);position:relative;z-index:40}
[data-swim-view="cribado"] .swim-cb-brand{display:flex;align-items:center;gap:14px;min-width:0;flex:0 1 auto}
[data-swim-view="cribado"] .swim-cb-logo{width:32px;height:32px;border-radius:8px;background:var(--sw-a-500);color:var(--sw-on);font-weight:700;font-size:16px;display:grid;place-items:center;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-a-500) 20%,transparent);flex:none}
[data-swim-view="cribado"] .swim-cb-brandtext{min-width:0;display:flex;flex-direction:column;gap:1px}
[data-swim-view="cribado"] .swim-cb-h1{margin:0;font-size:18px;line-height:22px;font-weight:700;color:var(--sw-n-900);letter-spacing:.025em;white-space:nowrap}
[data-swim-view="cribado"] .swim-cb-h1 span{font-size:14px;font-weight:500;color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-period{position:relative;align-self:flex-start;display:inline-flex;align-items:center;gap:4px;color:var(--sw-n-600);max-width:190px}
[data-swim-view="cribado"] .swim-cb-period__v{font-size:12px;font-weight:600;color:var(--sw-a-700);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding-right:14px;line-height:18px}
[data-swim-view="cribado"] .swim-cb-period select{position:absolute;inset:0;width:100%;opacity:0;cursor:pointer;border:0;font-size:12px}
[data-swim-view="cribado"] .swim-cb-period:focus-within{outline:1px solid var(--sw-a-500);border-radius:4px}
[data-swim-view="cribado"] .swim-cb-period select option{background:var(--sw-n-200);color:var(--sw-n-800)}
[data-swim-view="cribado"] .swim-cb-period .swim-ico{position:absolute;right:0;pointer-events:none;color:var(--sw-a-700)}
[data-swim-view="cribado"] .swim-cb-mid{display:flex;align-items:center;gap:14px;flex:0 1 auto;min-width:0}
[data-swim-view="cribado"] .swim-cb-date{display:flex;align-items:center;gap:8px;background:var(--sw-n-100);border:1px solid var(--sw-n-300);border-radius:8px;padding:6px 12px;color:var(--sw-n-600);cursor:pointer}
[data-swim-view="cribado"] .swim-cb-date input{background:transparent;border:0;color:var(--sw-n-700);font-size:14px;font-family:inherit;color-scheme:normal;padding:0;width:128px;cursor:pointer}
[data-swim-view="cribado"] .swim-cb-date input:focus{outline:none}
[data-swim-view="cribado"] .swim-cb-days{display:flex;background:var(--sw-n-100);border:1px solid var(--sw-n-300);border-radius:12px;padding:4px;box-shadow:inset 0 2px 4px rgba(0,0,0,.25)}
[data-swim-view="cribado"] .swim-cb-day{padding:6px 24px;border-radius:8px;font-size:14px;font-weight:600;color:var(--sw-n-600);text-decoration:none;transition:all .2s;white-space:nowrap;line-height:20px}
[data-swim-view="cribado"] .swim-cb-day:hover{color:var(--sw-n-900);background:var(--sw-n-200)}
[data-swim-view="cribado"] .swim-cb-day.is-active{background:var(--sw-a-500);color:var(--sw-on);box-shadow:0 4px 6px -1px rgba(0,0,0,.2)}
[data-swim-view="cribado"] .swim-cb-day__s{display:none}
[data-swim-view="cribado"] .swim-cb-actions{display:flex;align-items:center;gap:10px;flex:none}
[data-swim-view="cribado"] .swim-cb-btn{height:auto;min-height:38px;padding:8px 16px;border-radius:8px;font-size:14px;font-weight:500;gap:8px;box-shadow:0 1px 2px rgba(0,0,0,.2);line-height:20px}
[data-swim-view="cribado"] .swim-cb-btn:hover{filter:brightness(1.12)}
[data-swim-view="cribado"] .swim-cb-btn--add{border-color:var(--sw-g-500);white-space:normal;text-align:center;max-width:150px;line-height:18px}
[data-swim-view="cribado"] .swim-cb-btn--bd{padding:8px 12px;gap:6px;border-color:var(--sw-r-500);background:var(--sw-r-600)}
[data-swim-view="cribado"] .swim-cb-btn--auto{border-color:var(--sw-a-500)}
[data-swim-view="cribado"] .swim-cb-btn--icon{width:38px;padding:0;background:var(--sw-n-300);border-color:var(--sw-n-400);color:var(--sw-n-700)}
[data-swim-view="cribado"] .swim-cb-btn--icon:hover{background:var(--sw-n-400);filter:none}
[data-swim-view="cribado"] .swim-cb-btn--confirm{border-color:var(--sw-a-600);white-space:normal;text-align:left;line-height:15px;padding:6px 14px;font-size:13px}
[data-swim-view="cribado"] .swim-cb-btn--confirm small{display:block;font-size:11px;font-weight:500;color:color-mix(in srgb,var(--sw-on) 80%,transparent)}
[data-swim-view="cribado"] .swim-cb-menu{min-width:208px;border-radius:12px;padding:8px 0;box-shadow:0 25px 50px -12px rgba(0,0,0,.5);animation:swimSlideIn .25s cubic-bezier(.16,1,.3,1)}
[data-swim-view="cribado"] .swim-cb-menu .swim-menu__item{border-radius:0;padding:8px 16px;font-size:14px;font-weight:400;color:var(--sw-n-800)}
[data-swim-view="cribado"].swim-root .swim-cb-menu.swim-menu__list{background:var(--sw-card);border:1px solid var(--sw-n-200);box-shadow:0 20px 40px -12px color-mix(in srgb,var(--sw-n-900) 25%,transparent)}
[data-swim-view="cribado"].swim-root .swim-cb-menu .swim-menu__item{color:var(--sw-n-800)}
[data-swim-view="cribado"].swim-root .swim-cb-menu .swim-menu__item:hover{background:var(--sw-n-100)}
[data-swim-view="cribado"].swim-root .swim-cb-menu .swim-cb-menu__blue{color:var(--sw-a-600)}
[data-swim-view="cribado"].swim-root .swim-cb-menu .swim-cb-menu__danger{color:var(--sw-r-600)}
[data-swim-view="cribado"] .swim-cb-menu .swim-cb-menu__danger{font-weight:600;color:var(--sw-r-600);border-top:1px solid var(--sw-n-300);margin-top:4px;padding-top:12px}
[data-swim-view="cribado"] .swim-cb-menu .swim-cb-menu__blue{font-weight:600;color:var(--sw-a-600);border-top:1px solid var(--sw-n-300);margin-top:4px;padding-top:12px}
@container (max-width:1560px){
  [data-swim-view="cribado"] .swim-cb-day{padding:6px 14px}
}
@container (max-width:1480px){
  [data-swim-view="cribado"] .swim-cb-top{padding:0 14px;gap:10px}
  [data-swim-view="cribado"] .swim-cb-mid{gap:10px}
  [data-swim-view="cribado"] .swim-cb-actions{gap:8px}
  [data-swim-view="cribado"] .swim-cb-date{padding:6px 10px}
  [data-swim-view="cribado"] .swim-cb-date input{width:118px}
  [data-swim-view="cribado"] .swim-cb-btn{padding:8px 12px}
  [data-swim-view="cribado"] .swim-cb-btn--add{max-width:122px}
  [data-swim-view="cribado"] .swim-cb-btn--icon{padding:0}
  [data-swim-view="cribado"] .swim-cb-btn--confirm{padding:6px 10px;font-size:12px}
  [data-swim-view="cribado"] .swim-cb-day{padding:6px 12px}
  [data-swim-view="cribado"] .swim-cb-day__l{display:none}
  [data-swim-view="cribado"] .swim-cb-day__s{display:inline}
  [data-swim-view="cribado"] .swim-cb-h1 span{display:none}
}
@container (max-width:1180px){
  [data-swim-view="cribado"] .swim-cb-top{height:auto;flex-wrap:wrap;padding:10px 14px;row-gap:10px}
  [data-swim-view="cribado"] .swim-cb-actions,[data-swim-view="cribado"] .swim-cb-mid{flex-wrap:wrap;row-gap:8px;min-width:0;max-width:100%}
  [data-swim-view="cribado"] .swim-cb-h1 span{display:inline}
}
/* ── Cuerpo ── */
[data-swim-view="cribado"] .swim-cb-body{display:flex;height:max(520px,calc(100vh - 170px));overflow:hidden;position:relative}
[data-swim-view="cribado"] .swim-cb-emptyall{padding:48px 24px;text-align:center;color:var(--sw-n-600);font-size:14px}
[data-swim-view="cribado"] .swim-cb-emptyall a,[data-swim-view="cribado"] .swim-cb-noteachers a{color:var(--sw-a-600);font-weight:600}
/* Barra lateral */
[data-swim-view="cribado"] .swim-cb-side{width:320px;flex:none;background:color-mix(in srgb,var(--sw-n-200) 50%,transparent);border-right:1px solid var(--sw-n-300);display:flex;flex-direction:column;position:relative;z-index:30;transition:width .2s}
[data-swim-view="cribado"] .swim-cb-sidehead{padding:16px;border-bottom:1px solid color-mix(in srgb,var(--sw-n-300) 50%,transparent)}
[data-swim-view="cribado"] .swim-cb-sidebar-title{display:flex;align-items:center;justify-content:space-between}
[data-swim-view="cribado"] .swim-cb-h2{margin:0;font-size:14px;font-weight:700;color:var(--sw-n-700);text-transform:uppercase;letter-spacing:.05em;display:flex;align-items:center;gap:8px}
[data-swim-view="cribado"] .swim-cb-count{background:color-mix(in srgb,var(--sw-a-500) 20%,transparent);color:var(--sw-a-600);padding:0 8px;border-radius:999px}
[data-swim-view="cribado"] .swim-cb-collapse{border:0;background:transparent;color:var(--sw-n-600);padding:4px;border-radius:4px;cursor:pointer;display:inline-flex}
[data-swim-view="cribado"] .swim-cb-collapse:hover{background:var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-collapse__r{display:none}
[data-swim-view="cribado"] .swim-cb-sidefull{display:flex;flex-direction:column;gap:16px;margin-top:16px}
[data-swim-view="cribado"] .swim-cb-search{position:relative}
[data-swim-view="cribado"] .swim-cb-search .swim-ico{position:absolute;left:12px;top:10px;color:var(--sw-n-500);pointer-events:none}
[data-swim-view="cribado"] .swim-cb-in{background:var(--sw-n-100)!important;border:1px solid var(--sw-n-300)!important;border-radius:8px!important;color:var(--sw-n-900)!important;font-size:14px!important;padding:8px 12px!important;height:auto!important;min-height:38px;box-shadow:none!important;color-scheme:normal;width:100%;font-family:inherit!important}
[data-swim-view="cribado"] .swim-cb-in:focus{outline:none;border-color:var(--sw-a-500)!important;box-shadow:0 0 0 1px var(--sw-a-500)!important}
[data-swim-view="cribado"] .swim-cb-in::placeholder{color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-in--search{padding-left:36px!important}
[data-swim-view="cribado"] select.swim-cb-in{appearance:none;-webkit-appearance:none;cursor:pointer}
[data-swim-view="cribado"] .swim-cb-in--ta{resize:none;min-height:64px;color:var(--sw-n-700)!important}
[data-swim-view="cribado"] .swim-cb-drop{margin-top:-8px;border:2px dashed var(--sw-n-300);background:transparent;color:var(--sw-n-500);border-radius:8px;padding:12px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;cursor:pointer;transition:color .15s,border-color .15s;font-family:inherit}
[data-swim-view="cribado"] .swim-cb-drop:hover{border-color:var(--sw-n-500);color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-drop span{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em}
[data-swim-view="cribado"] .swim-cb-fileover{position:absolute;inset:0;margin:8px;border:2px dashed var(--sw-a-500);border-radius:12px;background:color-mix(in srgb,var(--sw-a-600) 20%,transparent);backdrop-filter:blur(2px);display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:16px;z-index:50;pointer-events:none;color:var(--sw-a-600);animation:swimFadeIn .2s ease-out}
[data-swim-view="cribado"] .swim-cb-fileover[hidden]{display:none}
[data-swim-view="cribado"] .swim-cb-fileover .swim-ico{margin-bottom:8px;animation:swimCbBounce 1s infinite}
@keyframes swimCbBounce{0%,100%{transform:translateY(-25%);animation-timing-function:cubic-bezier(.8,0,1,1)}50%{transform:none;animation-timing-function:cubic-bezier(0,0,.2,1)}}
[data-swim-view="cribado"] .swim-cb-fileover__t{font-size:12px;font-weight:700;color:var(--sw-n-900);text-transform:uppercase;letter-spacing:.05em}
[data-swim-view="cribado"] .swim-cb-fileover__s{font-size:10px;color:var(--sw-n-700);margin-top:4px}
[data-swim-view="cribado"] .swim-cb-list{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px;position:relative}
[data-swim-view="cribado"] .swim-cb-list.is-drop{background:color-mix(in srgb,var(--sw-a-500) 8%,transparent);outline:2px dashed var(--sw-a-500);outline-offset:-6px}
[data-swim-view="cribado"] .swim-cb-card{padding:12px;border-radius:12px;border:1px solid var(--sw-n-300);background:var(--sw-n-200);cursor:grab;transition:all .15s;flex:none}
[data-swim-view="cribado"] .swim-cb-card:hover{border-color:var(--sw-n-500);box-shadow:0 10px 15px -3px rgba(0,0,0,.3)}
[data-swim-view="cribado"] .swim-cb-card:focus-visible,[data-swim-view="cribado"] .swim-cb-mini:focus-visible{outline:2px solid var(--sw-a-500);outline-offset:1px}
[data-swim-view="cribado"] .swim-cb-card.is-dragging,[data-swim-view="cribado"] .swim-cb-mini.is-dragging{opacity:.4;border-style:dashed}
[data-swim-view="cribado"] .swim-cb-card[hidden]{display:none}
[data-swim-view="cribado"] .swim-cb-card__ini{display:none;text-align:center;font-weight:700;color:var(--sw-n-900);font-size:12px}
[data-swim-view="cribado"] .swim-cb-card__top{display:flex;justify-content:space-between;align-items:flex-start;gap:6px;margin-bottom:8px}
[data-swim-view="cribado"] .swim-cb-card__name{font-weight:600;font-size:14px;line-height:1.25;color:var(--sw-n-900);max-width:70%}
[data-swim-view="cribado"] .swim-cb-card__name span{color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-pill{font-size:10px;font-weight:700;padding:2px 8px;border-radius:999px;white-space:nowrap;box-shadow:0 1px 2px rgba(0,0,0,.1);max-width:150px;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="cribado"] .swim-cb-card__row{display:flex;align-items:center;gap:8px;margin-top:12px}
[data-swim-view="cribado"] .swim-cb-time{font-size:12px;color:var(--sw-n-600);font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:var(--sw-n-100);padding:2px 6px;border-radius:4px}
[data-swim-view="cribado"] .swim-cb-dchip{font-size:10px;font-weight:700;width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;border-radius:2px;background:var(--sw-n-300);color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-dchip.is-on{background:var(--sw-a-500);color:var(--sw-on)}
[data-swim-view="cribado"] .swim-cb-warn{margin-left:auto;font-size:12px;color:var(--sw-y-700)}
[data-swim-view="cribado"] .swim-cb-link{margin-left:4px;color:var(--sw-a-500);display:inline-flex}
[data-swim-view="cribado"] .swim-cb-link.is-push{margin-left:auto}
[data-swim-view="cribado"] .swim-cb-why{margin-top:8px;font-size:10px;font-weight:600;color:var(--sw-y-700);background:var(--sw-n-100);border:1px solid var(--sw-n-300);border-radius:6px;padding:3px 6px;line-height:1.3}
[data-swim-view="cribado"] .swim-cb-none{text-align:center;color:var(--sw-n-500);margin-top:40px;font-size:14px;line-height:1.5}
[data-swim-view="cribado"] .swim-cb-none span{font-size:12px}
[data-swim-view="cribado"] .swim-cb-none[hidden]{display:none}
/* Plegada */
[data-swim-view="cribado"] .swim-cb-side.is-collapsed{width:64px}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-sidebar-title{justify-content:center}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-h2,[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-sidefull,[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-card__full,[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-none{display:none}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-card__ini{display:block}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-card{padding:12px 4px}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-collapse__l{display:none}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-collapse__r{display:inline-flex}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-sidehead{padding:16px 8px}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-list{padding:12px 8px}
/* Rejilla */
[data-swim-view="cribado"] .swim-cb-main{flex:1;min-width:0;overflow:auto;background:color-mix(in srgb,var(--sw-n-100) 80%,transparent);padding:24px;position:relative;z-index:10}
[data-swim-view="cribado"] .swim-cb-main::-webkit-scrollbar,[data-swim-view="cribado"] .swim-cb-list::-webkit-scrollbar,[data-swim-view="cribado"] .swim-cb-slot__list::-webkit-scrollbar,[data-swim-view="cribado"] .swim-cb-drawer__panel::-webkit-scrollbar{width:6px;height:6px}
[data-swim-view="cribado"] .swim-cb-main::-webkit-scrollbar-track,[data-swim-view="cribado"] .swim-cb-list::-webkit-scrollbar-track{background:var(--sw-n-100)}
[data-swim-view="cribado"] .swim-cb-main::-webkit-scrollbar-thumb,[data-swim-view="cribado"] .swim-cb-list::-webkit-scrollbar-thumb,[data-swim-view="cribado"] .swim-cb-slot__list::-webkit-scrollbar-thumb,[data-swim-view="cribado"] .swim-cb-drawer__panel::-webkit-scrollbar-thumb{background:var(--sw-n-300);border-radius:4px}
[data-swim-view="cribado"] .swim-cb-board{display:inline-flex;gap:16px;padding-bottom:40px;align-items:stretch}
[data-swim-view="cribado"] .swim-cb-master{width:110px;flex:none;display:flex;flex-direction:column;background:color-mix(in srgb,var(--sw-n-200) 90%,transparent);border-radius:16px;border:1px solid color-mix(in srgb,var(--sw-n-300) 50%,transparent);box-shadow:0 20px 25px -5px rgba(0,0,0,.3);position:sticky;left:0;z-index:30}
[data-swim-view="cribado"] .swim-cb-master__head{height:74px;padding:12px;border-bottom:1px solid var(--sw-n-300);background:var(--sw-n-200);border-radius:16px 16px 0 0;display:flex;align-items:center;justify-content:center;flex:none}
[data-swim-view="cribado"] .swim-cb-master__head span{font-weight:700;color:var(--sw-n-700);font-size:12px;text-align:center;text-transform:uppercase;letter-spacing:.05em;line-height:1.25}
[data-swim-view="cribado"] .swim-cb-master__head em{font-style:normal;color:var(--sw-a-600);font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:10px}
[data-swim-view="cribado"] .swim-cb-master__body{padding:8px;display:flex;flex-direction:column;gap:8px;flex:1}
[data-swim-view="cribado"] .swim-cb-mslot{height:120px;flex:none;border-radius:8px;border:1px solid var(--sw-n-400);background:color-mix(in srgb,var(--sw-n-300) 50%,transparent);box-shadow:inset 0 2px 4px rgba(0,0,0,.15);display:flex;flex-direction:column;align-items:center;justify-content:center;padding:8px;transition:all .15s}
[data-swim-view="cribado"] .swim-cb-mslot.is-off{background:color-mix(in srgb,var(--sw-n-100) 80%,transparent);border-color:var(--sw-n-200);opacity:.7}
[data-swim-view="cribado"] .swim-cb-mslot__h{font-size:14px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:700;margin-bottom:12px;color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-mslot.is-off .swim-cb-mslot__h{color:var(--sw-n-500);text-decoration:line-through}
[data-swim-view="cribado"] .swim-cb-mslot__s{font-size:10px;margin-top:8px;font-weight:500;text-transform:uppercase;letter-spacing:.05em;color:var(--sw-a-700)}
[data-swim-view="cribado"] .swim-cb-mslot.is-off .swim-cb-mslot__s{color:var(--sw-n-500)}
[data-swim-view="cribado"] .swim-cb-switch{width:48px;height:24px;border-radius:999px;position:relative;border:0;background:var(--sw-n-400);cursor:pointer;transition:background .15s;box-shadow:0 1px 2px rgba(0,0,0,.2);padding:0;flex:none}
[data-swim-view="cribado"] .swim-cb-switch:hover{background:var(--sw-n-500)}
[data-swim-view="cribado"] .swim-cb-switch span{position:absolute;top:4px;left:4px;width:16px;height:16px;border-radius:999px;background:var(--sw-card);transition:left .15s}
[data-swim-view="cribado"] .swim-cb-switch.is-on{background:var(--sw-a-500)}
[data-swim-view="cribado"] .swim-cb-switch.is-on:hover{background:var(--sw-a-400)}
[data-swim-view="cribado"] .swim-cb-switch.is-on span{left:28px;box-shadow:0 4px 6px -1px rgba(0,0,0,.2)}
[data-swim-view="cribado"] .swim-cb-switch[disabled]{cursor:default}
[data-swim-view="cribado"] .swim-cb-noteachers{width:320px;flex:none;border:2px dashed var(--sw-n-300);border-radius:16px;padding:24px;color:var(--sw-n-600);font-size:13px;display:flex;flex-direction:column;gap:8px;align-self:flex-start}
[data-swim-view="cribado"] .swim-cb-noteachers strong{color:var(--sw-n-800);font-size:14px}
[data-swim-view="cribado"] .swim-cb-col{width:280px;flex:none;display:flex;flex-direction:column;background:color-mix(in srgb,var(--sw-n-200) 40%,transparent);border-radius:16px;border:1px solid color-mix(in srgb,var(--sw-n-300) 50%,transparent);box-shadow:0 1px 2px rgba(0,0,0,.1);position:relative;z-index:10;transition:border-color .15s,box-shadow .15s}
[data-swim-view="cribado"] .swim-cb-col.is-frozen{position:sticky;z-index:20;border-color:color-mix(in srgb,var(--sw-a-600) 50%,transparent);box-shadow:0 0 20px color-mix(in srgb,var(--sw-a-600) 20%,transparent);background:var(--sw-n-200)}
[data-swim-view="cribado"] .swim-cb-col__head{height:74px;padding:16px;border-bottom:1px solid var(--sw-n-300);background:var(--sw-n-200);display:flex;align-items:center;justify-content:space-between;border-radius:16px 16px 0 0;position:relative;flex:none}
[data-swim-view="cribado"] .swim-cb-col__who{display:flex;align-items:center;gap:12px;min-width:0}
[data-swim-view="cribado"] .swim-cb-av{width:40px;height:40px;border-radius:999px;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:700;color:var(--sw-n-900);box-shadow:0 1px 2px rgba(0,0,0,.2);flex:none}
[data-swim-view="cribado"] .swim-cb-col__meta{overflow:hidden;min-width:0}
[data-swim-view="cribado"] .swim-cb-col__name{font-weight:700;color:var(--sw-n-900);display:flex;align-items:center;gap:8px;font-size:16px;line-height:24px}
[data-swim-view="cribado"] .swim-cb-col__n{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}
[data-swim-view="cribado"] .swim-cb-temp{font-size:9px;background:color-mix(in srgb,var(--sw-y-400) 20%,transparent);color:var(--sw-y-700);padding:2px 6px;border-radius:4px;border:1px solid color-mix(in srgb,var(--sw-y-600) 30%,transparent);text-transform:uppercase;letter-spacing:.05em;line-height:1.2;flex:none}
[data-swim-view="cribado"] .swim-cb-abs{font-size:9px;background:color-mix(in srgb,var(--sw-r-500) 15%,transparent);color:var(--sw-r-600);padding:2px 6px;border-radius:4px;border:1px solid color-mix(in srgb,var(--sw-r-500) 30%,transparent);text-transform:uppercase;letter-spacing:.05em;line-height:1.2;flex:none}
[data-swim-view="cribado"] .swim-cb-shift{font-size:10px;width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;border-radius:4px;border:0;background:transparent;cursor:pointer;padding:0;transition:all .15s;flex:none;color:var(--sw-y-700)}
[data-swim-view="cribado"] .swim-cb-shift:hover{background:var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-shift.is-off{opacity:.3;filter:grayscale(1)}
[data-swim-view="cribado"] .swim-cb-shift[disabled]{cursor:default}
[data-swim-view="cribado"] .swim-cb-col__sub{font-size:12px;color:var(--sw-n-600);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="cribado"] .swim-cb-col__tools{position:absolute;right:8px;top:8px;display:flex;flex-direction:column;gap:4px;background:var(--sw-n-200);border:1px solid var(--sw-n-300);border-radius:4px;box-shadow:0 4px 6px -1px rgba(0,0,0,.3);padding:2px;opacity:0;transition:opacity .15s}
[data-swim-view="cribado"] .swim-cb-col__tools{pointer-events:none}
[data-swim-view="cribado"] .swim-cb-col__head:hover .swim-cb-col__tools,[data-swim-view="cribado"] .swim-cb-col__tools:focus-within{opacity:1;pointer-events:auto}
[data-swim-view="cribado"] .swim-cb-tool{padding:6px;border-radius:4px;border:0;background:transparent;color:var(--sw-n-600);cursor:pointer;display:inline-flex;transition:all .15s}
[data-swim-view="cribado"] .swim-cb-tool:hover{background:var(--sw-n-300);color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-tool.is-on{background:var(--sw-a-600);color:var(--sw-on)}
[data-swim-view="cribado"] .swim-cb-tool--del{color:var(--sw-r-600)}
[data-swim-view="cribado"] .swim-cb-tool--del:hover{background:var(--sw-r-500);color:var(--sw-on)}
[data-swim-view="cribado"] .swim-cb-col__body{padding:8px;display:flex;flex-direction:column;gap:8px;flex:1;background:color-mix(in srgb,var(--sw-n-100) 20%,transparent);border-radius:0 0 16px 16px}
[data-swim-view="cribado"] .swim-cb-gap{height:120px;flex:none;border:1px solid transparent;border-radius:8px}
[data-swim-view="cribado"] .swim-cb-slot{height:120px;flex:none;border-radius:12px;padding:12px;position:relative;display:flex;flex-direction:column;border:1px solid var(--sw-n-400);background:var(--sw-n-200);box-shadow:0 1px 2px rgba(0,0,0,.1);transition:all .15s}
[data-swim-view="cribado"] .swim-cb-slot:hover{border-color:var(--sw-n-500)}
[data-swim-view="cribado"] .swim-cb-slot.is-off{background:color-mix(in srgb,var(--sw-n-100) 40%,transparent);border-color:color-mix(in srgb,var(--sw-n-200) 50%,transparent);opacity:.4}
[data-swim-view="cribado"] .swim-cb-slot.is-drag{border:2px dashed var(--sw-a-500);background:color-mix(in srgb,var(--sw-a-500) 10%,transparent);padding:11px}
[data-swim-view="cribado"] .swim-cb-slot__head{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:6px}
[data-swim-view="cribado"] .swim-cb-slot__t{font-size:11px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:700;padding:2px 6px;border-radius:4px;color:var(--sw-n-700);background:color-mix(in srgb,var(--sw-n-300) 50%,transparent);box-shadow:inset 0 2px 4px rgba(0,0,0,.15);white-space:nowrap}
[data-swim-view="cribado"] .swim-cb-slot.is-off .swim-cb-slot__t{color:var(--sw-n-500);text-decoration:line-through;background:transparent;box-shadow:none}
[data-swim-view="cribado"] .swim-cb-dots{display:flex;gap:3px;flex-wrap:wrap;justify-content:flex-end;align-items:center;max-width:140px}
[data-swim-view="cribado"] .swim-cb-dots i{width:8px;height:8px;border-radius:999px;background:var(--sw-n-300);box-shadow:inset 0 2px 4px rgba(0,0,0,.15)}
[data-swim-view="cribado"] .swim-cb-dots i.is-on{background:var(--sw-g-500)}
[data-swim-view="cribado"] .swim-cb-dots i.is-full{background:var(--sw-r-500)}
[data-swim-view="cribado"] .swim-cb-dots b{font-size:9px;color:var(--sw-n-600);font-weight:700}
[data-swim-view="cribado"] .swim-cb-disabled{font-size:9px;color:var(--sw-r-600);font-weight:700;text-transform:uppercase;letter-spacing:.05em;border:1px solid color-mix(in srgb,var(--sw-r-500) 30%,transparent);padding:0 4px;border-radius:4px;background:color-mix(in srgb,var(--sw-r-500) 10%,transparent)}
[data-swim-view="cribado"] .swim-cb-slot__list{flex:1;overflow-y:auto;padding-right:4px;position:relative;display:flex;flex-direction:column;gap:8px;min-height:0}
[data-swim-view="cribado"] .swim-cb-slot__empty{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:10px;color:var(--sw-n-500);font-weight:500;border:2px dashed color-mix(in srgb,var(--sw-n-300) 50%,transparent);border-radius:8px;pointer-events:none}
[data-swim-view="cribado"] .swim-cb-grp{display:flex;align-items:center;gap:5px;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;flex:none;margin-bottom:-4px}
[data-swim-view="cribado"] .swim-cb-grp i{width:6px;height:6px;border-radius:99px;display:inline-block}
[data-swim-view="cribado"] .swim-cb-mini{position:relative;background:var(--sw-n-200);border:1px solid var(--sw-n-400);border-radius:8px;padding:8px;display:flex;justify-content:space-between;align-items:center;cursor:pointer;transition:border-color .15s;box-shadow:0 1px 2px rgba(0,0,0,.1);flex:none}
[data-swim-view="cribado"] .swim-cb-mini:hover{border-color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-slot.is-off .swim-cb-mini{border-color:var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-mini__txt{overflow:hidden;padding-right:24px;line-height:1.25;min-width:0}
[data-swim-view="cribado"] .swim-cb-mini__n{font-weight:600;font-size:12px;color:var(--sw-n-800);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="cribado"] .swim-cb-slot.is-off .swim-cb-mini__n{color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-mini__ne{color:var(--sw-y-700);font-size:10px}
[data-swim-view="cribado"] .swim-cb-mini__c{font-size:10px;opacity:.8}
[data-swim-view="cribado"] .swim-cb-mini__x{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:24px;height:24px;border-radius:4px;border:0;background:color-mix(in srgb,var(--sw-r-500) 10%,transparent);color:var(--sw-r-600);opacity:0;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .15s;padding:0}
[data-swim-view="cribado"] .swim-cb-mini:hover .swim-cb-mini__x,[data-swim-view="cribado"] .swim-cb-mini__x:focus{opacity:1}
[data-swim-view="cribado"] .swim-cb-mini__x:hover{background:var(--sw-r-500);color:var(--sw-on)}
/* ── Modal «Añadir Profesor» y confirmaciones (oscuro) ── */
[data-swim-view="cribado"] .swim-modal{background:color-mix(in srgb,var(--sw-n-100) 60%,transparent);backdrop-filter:blur(4px);z-index:100}
[data-swim-view="cribado"] .swim-modal__box{background:var(--sw-n-200);border:1px solid var(--sw-n-300);color:var(--sw-n-800);border-radius:16px;box-shadow:0 25px 50px -12px rgba(0,0,0,.6)}
[data-swim-view="cribado"] .swim-modal__head,[data-swim-view="cribado"] .swim-modal__foot{border:0;background:transparent;padding:24px 24px 8px}
[data-swim-view="cribado"] .swim-modal__body{padding:0 24px 24px}
[data-swim-view="cribado"] .swim-modal__foot{padding:0 24px 24px;gap:12px}
[data-swim-view="cribado"] .swim-modal__title{font-size:20px;font-weight:700;color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-modal__body p{color:var(--sw-n-700)!important}
[data-swim-view="cribado"] .swim-modal__foot .swim-btn{border-radius:8px;font-weight:500;font-size:14px;height:auto;padding:8px 16px}
[data-swim-view="cribado"] .swim-modal__foot .swim-btn--ghost{background:var(--sw-n-300);border-color:var(--sw-n-300);color:var(--sw-n-800)}
[data-swim-view="cribado"] .swim-modal__foot .swim-btn--red{background:var(--sw-r-600);box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-r-600) 20%,transparent)}
[data-swim-view="cribado"] .swim-cb-mbox{max-width:512px;padding:0;overflow:hidden}
[data-swim-view="cribado"] .swim-cb-mhead{padding:20px;border-bottom:1px solid var(--sw-n-300);display:flex;justify-content:space-between;align-items:center;background:color-mix(in srgb,var(--sw-n-200) 80%,transparent)}
[data-swim-view="cribado"] .swim-cb-mhead h2{margin:0;font-size:20px;font-weight:700;color:var(--sw-n-900);display:flex;align-items:center;gap:8px}
[data-swim-view="cribado"] .swim-cb-mclose{border:0;background:transparent;color:var(--sw-n-600);cursor:pointer;padding:0;display:inline-flex}
[data-swim-view="cribado"] .swim-cb-mclose:hover{color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-mform{padding:20px;overflow-y:auto;flex:1;display:flex;flex-direction:column;gap:20px}
[data-swim-view="cribado"] .swim-cb-2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
[data-swim-view="cribado"] .swim-cb-lbl{display:block;font-size:12px;font-weight:600;color:var(--sw-n-600);text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px}
[data-swim-view="cribado"] .swim-cb-lbl b{color:var(--sw-r-500)}
[data-swim-view="cribado"] .swim-cb-swatches{gap:8px}
[data-swim-view="cribado"] .swim-cb-swatches .swim-swatch{width:24px;height:24px;border:2px solid var(--sw-n-200);box-shadow:0 0 0 1px var(--sw-n-400)}
[data-swim-view="cribado"] .swim-cb-swatches input:checked+.swim-swatch{box-shadow:0 0 0 2px var(--sw-card)}
[data-swim-view="cribado"] .swim-cb-swatches input:focus-visible+.swim-swatch{outline:2px solid var(--sw-a-500);outline-offset:2px}
[data-swim-view="cribado"] .swim-cb-catpick{display:flex;flex-wrap:wrap;gap:8px}
[data-swim-view="cribado"] .swim-cb-catpick label{cursor:pointer;position:relative}
[data-swim-view="cribado"] .swim-cb-catpick input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="cribado"] .swim-cb-catpick span{display:inline-flex;align-items:center;padding:6px 12px;border-radius:999px;font-size:12px;font-weight:700;border:1px solid var(--sw-n-400);color:var(--sw-n-600);background:transparent;opacity:.5;filter:grayscale(1);transition:all .15s}
[data-swim-view="cribado"] .swim-cb-catpick span i{display:none;font-style:normal;margin-right:4px}
[data-swim-view="cribado"] .swim-cb-catpick label:hover span{filter:none}
[data-swim-view="cribado"] .swim-cb-catpick input:checked+span{background:var(--cbg);color:var(--cdk);border-color:var(--cbd);opacity:1;filter:none;box-shadow:0 1px 2px currentColor}
[data-swim-view="cribado"] .swim-cb-catpick input:checked+span i{display:inline}
[data-swim-view="cribado"] .swim-cb-catpick input:focus-visible+span{outline:2px solid var(--sw-a-500);outline-offset:2px}
[data-swim-view="cribado"] .swim-cb-err{font-size:12px;color:var(--sw-r-600);margin:8px 0 0}
[data-swim-view="cribado"] .swim-cb-err[hidden]{display:none}
[data-swim-view="cribado"] .swim-cb-hint{font-size:11px;color:var(--sw-n-500);margin:6px 0 0}
[data-swim-view="cribado"] .swim-cb-mfoot{padding:20px;border-top:1px solid var(--sw-n-300);background:color-mix(in srgb,var(--sw-n-200) 80%,transparent);display:flex;justify-content:flex-end;gap:12px}
[data-swim-view="cribado"] .swim-cb-mbtn{padding:8px 16px;background:var(--sw-n-300);color:var(--sw-n-800);border:0;border-radius:8px;font-size:14px;font-weight:500;cursor:pointer;font-family:inherit}
[data-swim-view="cribado"] .swim-cb-mbtn:hover{background:var(--sw-n-400)}
[data-swim-view="cribado"] .swim-cb-mbtn--primary{padding:8px 20px;background:var(--sw-a-600);color:var(--sw-on);font-weight:700;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-a-500) 20%,transparent)}
[data-swim-view="cribado"] .swim-cb-mbtn--primary:hover{background:var(--sw-a-500)}
[data-swim-view="cribado"] .swim-cb-mbtn--primary[disabled]{opacity:.5;cursor:not-allowed}
/* ── Ficha lateral del alumno (InfoPanel) ── */
[data-swim-view="cribado"] .swim-cb-drawer{position:fixed;top:0;right:0;left:auto;bottom:auto;height:100vh;width:min(448px,100%);z-index:90;display:flex;justify-content:flex-end;background:transparent;pointer-events:none}
[data-swim-view="cribado"] .swim-cb-drawer .swim-cb-drawer__panel{pointer-events:auto}
[data-swim-view="cribado"] .swim-cb-drawer__panel{width:100%;max-width:448px;height:100%;background:var(--sw-n-200);overflow-y:auto;box-shadow:0 25px 50px -12px rgba(0,0,0,.6);display:flex;flex-direction:column;border-left:1px solid var(--sw-n-300);animation:swimSlideLeft .35s cubic-bezier(.16,1,.3,1);color:var(--sw-n-700)}
[data-swim-view="cribado"] .swim-cb-ip__head{padding:24px;border-bottom:1px solid var(--sw-n-300);display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
[data-swim-view="cribado"] .swim-cb-ip__head h2{margin:0 0 4px;font-size:24px;font-weight:700;color:var(--sw-n-900);line-height:1.25}
[data-swim-view="cribado"] .swim-cb-ip__chips{display:flex;flex-wrap:wrap;gap:8px}
[data-swim-view="cribado"] .swim-cb-ip__chip{padding:4px 12px;border-radius:999px;font-size:12px;font-weight:700;box-shadow:0 1px 2px rgba(0,0,0,.1)}
[data-swim-view="cribado"] .swim-cb-ip__chip--age{background:var(--sw-n-300);color:var(--sw-n-800);font-weight:400}
[data-swim-view="cribado"] .swim-cb-ip__chip--ne{background:var(--sw-r-500);color:var(--sw-on);display:inline-flex;align-items:center;gap:4px}
[data-swim-view="cribado"] .swim-cb-ip__chip--code{background:var(--sw-n-100);color:var(--sw-n-600);font-weight:600;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;border:1px solid var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-ip__x{padding:8px;background:var(--sw-n-300);border:0;border-radius:999px;color:var(--sw-n-700);cursor:pointer;display:inline-flex;flex:none}
[data-swim-view="cribado"] .swim-cb-ip__x:hover{background:var(--sw-n-400)}
[data-swim-view="cribado"] .swim-cb-ip__body{padding:24px;flex:1;display:flex;flex-direction:column;gap:24px}
[data-swim-view="cribado"] .swim-cb-ip__body h3{margin:0 0 12px;font-size:14px;font-weight:600;color:var(--sw-n-600);text-transform:uppercase;letter-spacing:.05em;display:flex;align-items:center;gap:8px}
[data-swim-view="cribado"] .swim-cb-ip__box{padding:16px;border-radius:12px;border:1px solid var(--sw-n-300);box-shadow:inset 0 2px 4px rgba(0,0,0,.15)}
[data-swim-view="cribado"] .swim-cb-ip__pref{display:flex;justify-content:space-between;align-items:center;background:var(--sw-n-200);padding:12px;border-radius:8px;gap:6px}
[data-swim-view="cribado"] .swim-cb-ip__days{display:flex;gap:4px}
[data-swim-view="cribado"] .swim-cb-ip__days span{width:32px;height:32px;display:flex;align-items:center;justify-content:center;border-radius:6px;font-weight:700;font-size:14px;background:var(--sw-n-300);color:var(--sw-n-500)}
[data-swim-view="cribado"] .swim-cb-ip__days span.is-on{background:var(--sw-a-600);color:var(--sw-on)}
[data-swim-view="cribado"] .swim-cb-ip__time{font-size:13px;white-space:nowrap;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:var(--sw-n-100);padding:4px 12px;border-radius:8px;border:1px solid var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-ip__info{padding:16px;border-radius:12px;border:1px solid var(--sw-n-300);font-size:14px;display:flex;flex-direction:column;gap:8px}
[data-swim-view="cribado"] .swim-cb-ip__info p{margin:0}
[data-swim-view="cribado"] .swim-cb-ip__info b{font-weight:600;color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-ip__info .v{color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-ip__extra{padding-top:8px;margin-top:8px;border-top:1px solid var(--sw-n-400)}
[data-swim-view="cribado"] .swim-cb-ip__extra>div{font-size:12px;color:var(--sw-n-500);font-weight:700;margin-bottom:4px;text-transform:uppercase;letter-spacing:.1em}
[data-swim-view="cribado"] .swim-cb-ip__extra p{margin-bottom:4px}
[data-swim-view="cribado"] .swim-cb-ip__extra .v{color:var(--sw-n-800)}
[data-swim-view="cribado"] .swim-cb-ip__cls{display:flex;flex-direction:column;gap:8px}
[data-swim-view="cribado"] .swim-cb-ip__cl{display:flex;align-items:center;gap:12px;background:color-mix(in srgb,var(--sw-n-300) 50%,transparent);padding:12px;border-radius:8px;border:1px solid var(--sw-n-400)}
[data-swim-view="cribado"] .swim-cb-ip__cl .swim-cb-av{font-size:16px}
[data-swim-view="cribado"] .swim-cb-ip__cl strong{display:block;font-weight:600;color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-ip__cl small{font-size:12px;color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-ip__none{padding:16px;border:1px dashed var(--sw-n-400);border-radius:12px;text-align:center;color:var(--sw-n-500);font-size:14px}
[data-swim-view="cribado"] .swim-cb-ip__sib{padding:12px;border-radius:8px;border:1px solid var(--sw-n-300);display:flex;justify-content:space-between;align-items:center;gap:8px}
[data-swim-view="cribado"] .swim-cb-ip__sib span:first-child{font-size:14px;font-weight:500}
[data-swim-view="cribado"] .swim-cb-ip__sib span:last-child{font-size:12px;background:var(--sw-n-400);padding:4px 8px;border-radius:4px}
[data-swim-view="cribado"] .swim-cb-ip__contact{background:var(--sw-n-200);padding:12px;border-radius:12px;border:1px solid var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-ip__contact .r{font-size:12px;font-weight:700;color:var(--sw-a-500);margin-bottom:4px}
[data-swim-view="cribado"] .swim-cb-ip__contact .n{font-size:14px;color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-ip__contact .m{font-size:12px;color:var(--sw-n-600);display:flex;justify-content:space-between;gap:8px;margin-top:8px;flex-wrap:wrap}
[data-swim-view="cribado"] .swim-cb-ip__why{font-size:12px;color:var(--sw-y-700);background:color-mix(in srgb,var(--sw-y-400) 10%,transparent);border:1px solid color-mix(in srgb,var(--sw-y-600) 25%,transparent);border-radius:8px;padding:8px 10px}
[data-swim-view="cribado"] .swim-cb-ip__contacts{margin-top:auto}
@media (max-width:720px){
  [data-swim-view="cribado"].swim-root{border-radius:0}
  [data-swim-view="cribado"] .swim-cb-body{flex-direction:column;height:auto}
  [data-swim-view="cribado"] .swim-cb-side{width:100%;max-height:45vh;border-right:0;border-bottom:1px solid var(--sw-n-300)}
  [data-swim-view="cribado"] .swim-cb-side.is-collapsed{width:100%;max-height:64px}
  [data-swim-view="cribado"] .swim-cb-main{padding:12px;height:70vh}
  [data-swim-view="cribado"] .swim-cb-actions{flex-wrap:wrap}
  [data-swim-view="cribado"] .swim-cb-mid{flex-wrap:wrap}
  [data-swim-view="cribado"] .swim-cb-days{overflow-x:auto;max-width:100%}
  [data-swim-view="cribado"] .swim-cb-2{grid-template-columns:1fr}
}
/* ── Auditoría del cribado (Gemini «Engine de Cribado & Ratios») ── */
[data-swim-view="cribado"] .swim-modal[role="alertdialog"]{z-index:110}
[data-swim-view="cribado"] .swim-cb-btn--audit{position:relative;background:var(--sw-a-600);border-color:var(--sw-a-400);color:var(--sw-on);font-weight:700;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-a-400) 20%,transparent)}
[data-swim-view="cribado"] .swim-cb-btn__s{display:none}
[data-swim-view="cribado"] .swim-cb-badge{position:absolute;top:-7px;right:-7px;min-width:20px;height:20px;padding:0 5px;border-radius:999px;background:var(--sw-r-600);color:var(--sw-on);font-size:11px;font-weight:800;line-height:20px;text-align:center;border:2px solid var(--sw-n-200);box-shadow:0 2px 6px color-mix(in srgb,var(--sw-r-600) 45%,transparent)}
[data-swim-view="cribado"] .swim-cb-abox{max-width:1180px;width:calc(100vw - 32px);max-height:calc(100vh - 48px);padding:0;overflow:hidden;display:flex;flex-direction:column;background:var(--sw-n-100);border-color:var(--sw-n-200)}
[data-swim-view="cribado"] .swim-cb-ahead{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:22px 24px;border-bottom:1px solid var(--sw-n-200);background:var(--sw-n-100)}
[data-swim-view="cribado"] .swim-cb-ahead h2{margin:0;display:flex;align-items:center;gap:10px;font-size:20px;font-weight:800;color:var(--sw-n-900)}
[data-swim-view="cribado"] .swim-cb-ahead h2 .swim-ico{color:var(--sw-a-700)}
[data-swim-view="cribado"] .swim-cb-ahead p{margin:6px 0 0;font-size:12px;color:var(--sw-n-600);max-width:780px;line-height:1.45}
[data-swim-view="cribado"] .swim-cb-ahead__a{display:flex;align-items:center;gap:10px;flex:none}
[data-swim-view="cribado"] .swim-cb-abtn{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:10px;border:1px solid var(--sw-a-400);background:var(--sw-a-600);color:var(--sw-on);font-weight:700;font-size:13px;line-height:1.2;font-family:inherit;cursor:pointer;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-a-400) 20%,transparent)}
[data-swim-view="cribado"] .swim-cb-abtn:hover{background:var(--sw-a-400)}
[data-swim-view="cribado"] .swim-cb-abtn span{opacity:.8;font-weight:600}
[data-swim-view="cribado"] .swim-cb-abtn[disabled],[data-swim-view="cribado"] .swim-cb-iss__fix[disabled]{opacity:.5;cursor:wait}
[data-swim-view="cribado"] .swim-cb-abody{overflow-y:auto;padding:20px 24px 24px;display:flex;flex-direction:column;gap:20px}
[data-swim-view="cribado"] .swim-cb-asec{flex:none;background:var(--sw-n-100);border:1px solid var(--sw-n-200);border-radius:16px;padding:18px 20px}
[data-swim-view="cribado"] .swim-cb-asec__h{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
[data-swim-view="cribado"] .swim-cb-asec__h h3{margin:0;display:flex;align-items:center;gap:8px;font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--sw-n-800)}
[data-swim-view="cribado"] .swim-cb-asec__h h3 .swim-ico{color:var(--sw-a-700)}
[data-swim-view="cribado"] .swim-cb-asec__h--rep{margin:16px 0 12px}
[data-swim-view="cribado"] .swim-cb-asec__h--rep h3 .swim-ico{color:var(--sw-y-700)}
[data-swim-view="cribado"] .swim-cb-asec__h>span{font-size:11px;color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-ratios{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}
[data-swim-view="cribado"] .swim-cb-ratio{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 10px;border:1px solid;border-radius:12px;background:color-mix(in srgb,var(--sw-n-100) 80%,transparent);font-size:11px;min-width:0}
[data-swim-view="cribado"] .swim-cb-ratio__n{display:flex;align-items:center;gap:8px;font-weight:700;color:var(--sw-n-800);min-width:0;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
[data-swim-view="cribado"] .swim-cb-ratio__n i{width:10px;height:10px;border-radius:999px;flex:none}
[data-swim-view="cribado"] .swim-cb-ratio b{flex:none;padding:2px 8px;border-radius:5px;font-size:10px;font-weight:900}
[data-swim-view="cribado"] .swim-cb-asum{display:flex;align-items:center;gap:10px;padding:12px 14px;border-radius:12px;border:1px solid;font-size:12px}
[data-swim-view="cribado"] .swim-cb-asum--warn{background:color-mix(in srgb,var(--sw-y-50) 60%,transparent);border-color:color-mix(in srgb,var(--sw-y-400) 40%,transparent);color:var(--sw-y-200)}
[data-swim-view="cribado"] .swim-cb-asum--ok{background:color-mix(in srgb,var(--sw-n-200) 60%,transparent);border-color:color-mix(in srgb,var(--sw-g-500) 40%,transparent);color:var(--sw-g-700)}
[data-swim-view="cribado"] .swim-cb-issues{display:flex;flex-direction:column;gap:10px;max-height:430px;overflow-y:auto;padding-right:2px}
[data-swim-view="cribado"] .swim-cb-iss{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:12px 14px;border:1px solid;border-radius:12px;font-size:12px}
[data-swim-view="cribado"] .swim-cb-iss p{margin:6px 0 0;line-height:1.45}
[data-swim-view="cribado"] .swim-cb-iss__code{display:inline-block;padding:2px 8px;border-radius:5px;font-size:10px;font-weight:800;letter-spacing:.05em;text-transform:uppercase}
[data-swim-view="cribado"] .swim-cb-iss--red{background:color-mix(in srgb,var(--sw-r-50) 45%,transparent);border-color:var(--sw-r-800);color:var(--sw-r-800)}
[data-swim-view="cribado"] .swim-cb-iss--red .swim-cb-iss__code{background:var(--sw-r-100);color:var(--sw-r-100)}
[data-swim-view="cribado"] .swim-cb-iss--amber{background:color-mix(in srgb,var(--sw-y-50) 45%,transparent);border-color:var(--sw-y-700);color:var(--sw-y-900)}
[data-swim-view="cribado"] .swim-cb-iss--amber .swim-cb-iss__code{background:var(--sw-y-100);color:var(--sw-y-50)}
[data-swim-view="cribado"] .swim-cb-iss--indigo{background:color-mix(in srgb,var(--sw-a-50) 50%,transparent);border-color:var(--sw-a-900);color:var(--sw-a-800)}
[data-swim-view="cribado"] .swim-cb-iss--indigo .swim-cb-iss__code{background:var(--sw-a-100);color:var(--sw-a-100)}
[data-swim-view="cribado"] .swim-cb-iss__fix{flex:none;padding:7px 12px;border:0;border-radius:8px;background:var(--sw-n-200);color:var(--sw-n-900);font-weight:700;font-size:11px;line-height:1.2;font-family:inherit;cursor:pointer}
[data-swim-view="cribado"] .swim-cb-iss__fix:hover{background:var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-iss__tag{flex:none;font-size:10px;font-weight:700;color:var(--sw-a-700);text-transform:uppercase;letter-spacing:.05em}
[data-swim-view="cribado"] .swim-cb-iss__none{margin:0;font-size:12px;font-style:italic;color:var(--sw-n-500)}
[data-swim-view="cribado"] .swim-cb-asec--grid{padding:0;overflow:hidden}
[data-swim-view="cribado"] .swim-cb-asec__h--grid{margin:0;padding:16px 20px;border-bottom:1px solid var(--sw-n-200)}
[data-swim-view="cribado"] .swim-cb-asec__plain{text-transform:none!important;letter-spacing:0!important;font-size:13px!important;font-weight:700!important}
[data-swim-view="cribado"] .swim-cb-info{display:inline-grid;place-items:center;width:15px;height:15px;border-radius:999px;background:var(--sw-a-300);color:var(--sw-n-100);font-size:10px;font-weight:900;font-style:normal}
[data-swim-view="cribado"] .swim-cb-agempty{padding:18px 20px}
[data-swim-view="cribado"] .swim-cb-agwrap{overflow-x:auto}
[data-swim-view="cribado"] .swim-cb-agrid{width:100%;border-collapse:collapse;font-size:11px;min-width:860px;table-layout:fixed}
[data-swim-view="cribado"] .swim-cb-agrid th{padding:12px 8px;font-size:12px;font-weight:700;color:var(--sw-n-700);text-align:center;background:var(--sw-n-100);border-bottom:1px solid var(--sw-n-200)}
[data-swim-view="cribado"] .swim-cb-agrid thead th:first-child{width:128px}
[data-swim-view="cribado"] .swim-cb-agrid tbody th{background:color-mix(in srgb,var(--sw-n-100) 80%,transparent);color:var(--sw-n-600);font-weight:700;white-space:nowrap;border-right:1px solid var(--sw-n-200)}
[data-swim-view="cribado"] .swim-cb-agrid td{padding:8px;vertical-align:top;border:1px solid color-mix(in srgb,var(--sw-n-200) 40%,transparent);background:var(--sw-n-100)}
[data-swim-view="cribado"] .swim-cb-blk__none{display:block;text-align:center;color:var(--sw-n-400);padding:22px 0}
[data-swim-view="cribado"] .swim-cb-blk{padding:8px 9px;border:1px solid var(--sw-n-300);border-radius:12px;background:color-mix(in srgb,var(--sw-n-100) 90%,transparent);margin-bottom:6px}
[data-swim-view="cribado"] .swim-cb-blk.is-breach{background:color-mix(in srgb,var(--sw-r-50) 60%,transparent);border-color:var(--sw-r-500);animation:swimCbPulse 2s ease-in-out infinite}
[data-swim-view="cribado"] .swim-cb-blk__top{display:flex;justify-content:space-between;align-items:center;gap:6px}
[data-swim-view="cribado"] .swim-cb-blk__c{font-weight:700;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="cribado"] .swim-cb-blk__top b{flex:none;padding:1px 6px;border-radius:5px;font-size:9px;font-weight:900;background:var(--sw-n-200);color:var(--sw-n-700)}
[data-swim-view="cribado"] .swim-cb-blk.is-breach .swim-cb-blk__top b{background:var(--sw-r-600);color:var(--sw-on)}
[data-swim-view="cribado"] .swim-cb-blk__p{margin-top:4px;font-size:10px;color:var(--sw-n-600);display:flex;align-items:center;gap:5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="cribado"] .swim-cb-blk__p i{width:7px;height:7px;border-radius:999px;flex:none}
[data-swim-view="cribado"] .swim-cb-blk__w{margin-top:3px;font-size:9px;font-weight:700;color:var(--sw-r-600)}
[data-swim-view="cribado"] .swim-cb-blk__more summary{cursor:pointer;list-style:none;font-size:10px;font-weight:700;color:var(--sw-a-700);padding:2px 4px}
[data-swim-view="cribado"] .swim-cb-blk__more summary::-webkit-details-marker{display:none}
[data-swim-view="cribado"] .swim-cb-blk__more[open] summary{margin-bottom:6px}
@keyframes swimCbPulse{50%{box-shadow:0 0 0 3px color-mix(in srgb,var(--sw-r-500) 25%,transparent)}}
@media (prefers-reduced-motion:reduce){[data-swim-view="cribado"] .swim-cb-blk.is-breach{animation:none}}
/* ── Forzar (pre-horario de Vercel) ── */
[data-swim-view="cribado"] .swim-cb-card__foot{margin-top:8px;padding-top:7px;border-top:1px solid color-mix(in srgb,var(--sw-n-400) 60%,transparent);display:flex;justify-content:space-between;align-items:center;gap:6px}
[data-swim-view="cribado"] .swim-cb-card__foot>span{font-size:9px;font-weight:500;color:var(--sw-n-500)}
[data-swim-view="cribado"] .swim-cb-force{display:inline-flex;align-items:center;gap:2px;padding:2px 4px;border:0;background:none;color:var(--sw-a-500);font-weight:900;font-size:10px;line-height:1.2;font-family:inherit;cursor:pointer;border-radius:4px}
[data-swim-view="cribado"] .swim-cb-force:hover{color:var(--sw-a-800);background:color-mix(in srgb,var(--sw-a-600) 15%,transparent)}
[data-swim-view="cribado"] .swim-cb-forced{display:inline-block;margin-left:2px;padding:0 5px;border-radius:4px;background:color-mix(in srgb,var(--sw-a-600) 20%,transparent);border:1px solid color-mix(in srgb,var(--sw-a-500) 50%,transparent);color:var(--sw-a-800);font-size:9px;font-weight:800;line-height:14px;opacity:1}
[data-swim-view="cribado"] .swim-cb-fwho{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border:1px solid var(--sw-n-300);border-radius:12px;background:var(--sw-n-100)}
[data-swim-view="cribado"] .swim-cb-fwho strong{display:block;color:var(--sw-n-900);font-size:14px}
[data-swim-view="cribado"] .swim-cb-fwho small{display:block;color:var(--sw-n-600);font-size:11px;margin-top:2px}
[data-swim-view="cribado"] .swim-cb-fwarn{display:flex;align-items:flex-start;gap:8px;padding:10px 12px;border-radius:10px;background:color-mix(in srgb,var(--sw-y-50) 55%,transparent);border:1px solid color-mix(in srgb,var(--sw-y-600) 45%,transparent);color:var(--sw-y-800);font-size:12px;font-weight:600;line-height:1.4}
[data-swim-view="cribado"] .swim-cb-fwarn .swim-ico{flex:none;margin-top:1px}
[data-swim-view="cribado"] .swim-cb-mbtn--force{display:inline-flex;align-items:center;gap:6px;padding:8px 20px;background:var(--sw-a-300);color:var(--sw-on);font-weight:700;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-a-600) 25%,transparent)}
[data-swim-view="cribado"] .swim-cb-mbtn--force:hover{background:var(--sw-a-600)}
[data-swim-view="cribado"] .swim-cb-mbtn--force[disabled]{opacity:.5;cursor:wait}
[data-swim-view="cribado"] .swim-cb-ip__force{display:inline-flex;align-items:center;gap:6px;margin-top:10px;padding:7px 12px;border-radius:8px;border:1px solid var(--sw-a-700);background:color-mix(in srgb,var(--sw-a-300) 15%,transparent);color:var(--sw-a-800);font-weight:700;font-size:12px;line-height:1.2;font-family:inherit;cursor:pointer}
[data-swim-view="cribado"] .swim-cb-ip__force:hover{background:color-mix(in srgb,var(--sw-a-300) 30%,transparent)}
@container (max-width:1640px){
  [data-swim-view="cribado"] .swim-cb-btn__l{display:none}
  [data-swim-view="cribado"] .swim-cb-btn__s{display:inline}
}
@container (max-width:1480px){
  [data-swim-view="cribado"] .swim-cb-btn--audit{width:38px;padding:0;justify-content:center}
  [data-swim-view="cribado"] .swim-cb-btn--audit .swim-cb-btn__s{display:none}
}
@container (max-width:1180px){
  [data-swim-view="cribado"] .swim-cb-btn--audit{width:auto;padding:8px 12px}
  [data-swim-view="cribado"] .swim-cb-btn--audit .swim-cb-btn__s{display:inline}
}
@media (max-width:900px){
  [data-swim-view="cribado"] .swim-cb-ratios{grid-template-columns:repeat(2,minmax(0,1fr))}
  [data-swim-view="cribado"] .swim-cb-ahead{flex-direction:column}
  [data-swim-view="cribado"] .swim-cb-iss{flex-direction:column;align-items:flex-start}
  [data-swim-view="cribado"] .swim-cb-abody{padding:14px}
}
/* ── Ola 4: bandeja Pendientes / Excedente, turnos en pestañas, color libre y herramientas táctiles ── */
[data-swim-view="cribado"] .swim-cb-clear{border:0;background:none;color:var(--sw-n-500);font-size:10px;font-weight:700;font-family:inherit;cursor:pointer;padding:2px 4px;border-radius:4px;margin-left:auto;margin-right:6px}
[data-swim-view="cribado"] .swim-cb-clear:hover{color:var(--sw-r-600);background:color-mix(in srgb,var(--sw-r-500) 10%,transparent)}
[data-swim-view="cribado"] .swim-cb-side.is-collapsed .swim-cb-clear{display:none}
[data-swim-view="cribado"] .swim-cb-pref{display:flex;justify-content:space-between;align-items:baseline;gap:6px;margin-top:8px;font-size:10px;font-weight:600;color:var(--sw-n-600)}
[data-swim-view="cribado"] .swim-cb-pref b{font-weight:700;color:var(--sw-n-700);white-space:nowrap}
[data-swim-view="cribado"] .swim-cb-why{display:flex;align-items:flex-start;gap:4px}
[data-swim-view="cribado"] .swim-cb-why .swim-ico{flex:none;margin-top:1px}
[data-swim-view="cribado"] .swim-cb-card.is-exc{border-color:var(--sw-n-300)}
[data-swim-view="cribado"] .swim-cb-none--all{display:flex;flex-direction:column;align-items:center;gap:4px}
[data-swim-view="cribado"] .swim-cb-none--all .swim-ico{color:var(--sw-n-400)}
[data-swim-view="cribado"] .swim-cb-day{display:inline-flex;flex-direction:column;align-items:center;justify-content:center}
[data-swim-view="cribado"] .swim-cb-day__t{font-style:normal;font-weight:500;opacity:.85;font-size:10px;line-height:12px;white-space:nowrap}
[data-swim-view="cribado"] .swim-cb-day:has(.swim-cb-day__t){padding-top:2px;padding-bottom:2px}
[data-swim-view="cribado"] .swim-cb-day__t.swim-cb-day__s{font-size:9px;line-height:11px}
/* Con el turno en la pestaña, los nombres largos solo caben con la barra muy ancha */
@container (max-width:1760px) and (min-width:1181px){
  [data-swim-view="cribado"] .swim-cb-h1 span{display:none}
}
@container (max-width:1760px){
  [data-swim-view="cribado"] .swim-cb-day{padding-left:12px;padding-right:12px}
  [data-swim-view="cribado"] .swim-cb-day__l{display:none}
  [data-swim-view="cribado"] .swim-cb-day__s{display:inline}
}
[data-swim-view="cribado"] .swim-cb-colorrow{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
[data-swim-view="cribado"] .swim-cb-freecolor{display:inline-flex;align-items:center;cursor:pointer;border-radius:8px}
[data-swim-view="cribado"] .swim-cb-freecolor input[type="color"]{width:44px;height:30px;padding:2px;border:1px solid var(--sw-n-400);border-radius:8px;background:var(--sw-n-100);cursor:pointer}
[data-swim-view="cribado"] .swim-cb-freecolor input[type="radio"]:checked+input[type="color"]{box-shadow:0 0 0 2px var(--sw-card)}
@media (hover:none),(pointer:coarse),(max-width:1023px){
  [data-swim-view="cribado"] .swim-cb-col__tools{opacity:1}
  [data-swim-view="cribado"] .swim-cb-mini__x{opacity:1}
}
</style>
<script data-fragment-script="swim-cribado">
(function () {
  var root = document.querySelector('[data-swim-view="cribado"]'); if (!root) return;
  var DATA = <?php echo swim_js($payload); ?>;
  var UI = window.SwimUI;
  var VIEW = 'natacion_cribado';
  var P = DATA.period;
  var side = root.querySelector('[data-cb-side]');
  var list = root.querySelector('[data-cb-list]');
  var main = root.querySelector('[data-cb-main]');
  var qIn = root.querySelector('[data-cb-q]');
  var catIn = root.querySelector('[data-cb-cat]');
  var fileIn = root.querySelector('[data-cb-file]');
  var fileOver = root.querySelector('[data-cb-fileover]');
  var dragStudent = null;
  var esc = UI.esc;

  function store(kind, key, val) { try { var s = kind === 'l' ? window.localStorage : window.sessionStorage; if (val === undefined) return s.getItem(key); if (val === null) s.removeItem(key); else s.setItem(key, val); } catch (e) { return null; } return null; }
  function toast(msg, type) { UI.toast((type === 'error' ? '⚠ ' : (type === 'success' ? '✓ ' : 'ℹ ')) + msg, type); }
  function url(params) {
    var p = { period_id: P ? P.id : '', day: DATA.day, date: DATA.date };
    Object.keys(params || {}).forEach(function (k) { p[k] = params[k]; });
    var q = 'router.php?view=' + VIEW;
    Object.keys(p).forEach(function (k) { if (p[k] !== null && p[k] !== undefined && p[k] !== '') q += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(p[k]); });
    return q;
  }
  function saveState() {
    store('s', 'swimCbState', JSON.stringify({ k: (P ? P.id : 0) + '|' + DATA.day, ml: main ? main.scrollLeft : 0, mt: main ? main.scrollTop : 0, lt: list ? list.scrollTop : 0, q: qIn ? qIn.value : '', c: catIn ? catIn.value : '' }));
  }
  function done(res, opts) {
    opts = opts || {};
    if (res && res.ok) {
      if (!opts.silent) toast(res.message || 'Hecho.', res.tone === 'info' ? 'info' : 'success');
      if (opts.reload !== false) { saveState(); UI.reload(); }
    } else {
      toast((res && (res.error || res.message)) || 'No se pudo completar la acción.', 'error');
    }
    return res;
  }
  function act(action, data) { data = data || {}; if (P && !(data instanceof FormData)) data.period_id = P.id; return UI.post(VIEW, action, data); }

  // ── Restaurar estado (scroll, filtros) tras recargar ──
  (function () {
    var raw = store('s', 'swimCbState'); if (!raw) return; store('s', 'swimCbState', null);
    var st = null; try { st = JSON.parse(raw); } catch (e) { return; }
    if (!st) return;
    if (qIn && st.q) qIn.value = st.q;
    if (catIn && st.c) catIn.value = st.c;
    if (st.k === (P ? P.id : 0) + '|' + DATA.day) {
      requestAnimationFrame(function () { if (main) { main.scrollLeft = st.ml || 0; main.scrollTop = st.mt || 0; } if (list) list.scrollTop = st.lt || 0; });
    }
  })();
  if (side && store('l', 'swimCbCollapsed') === '1') side.classList.add('is-collapsed');
  if (store('s', 'swimCbAudit') === String(P ? P.id : 0) || <?php echo !empty($_GET['audit']) ? 'true' : 'false'; ?>) { store('s', 'swimCbAudit', null); if (root.querySelector('[data-swim-modal="cb-audit"]')) UI.openModal('cb-audit'); }

  // ── Filtro de Pendientes ──
  function filter() {
    if (!list) return;
    var q = (qIn && qIn.value || '').trim().toLowerCase();
    var c = catIn ? catIn.value : '';
    var n = 0;
    list.querySelectorAll('.swim-cb-card').forEach(function (card) {
      var ok = (!c || card.getAttribute('data-cb-catcode') === c) && (!q || card.getAttribute('data-cb-name').indexOf(q) >= 0);
      card.hidden = !ok; if (ok) n++;
    });
    var cnt = root.querySelector('[data-cb-count]'); if (cnt) cnt.textContent = n;
    var none = root.querySelector('[data-cb-none]'); if (none) none.hidden = n > 0 || !list.querySelector('.swim-cb-card');
  }
  if (qIn) qIn.addEventListener('input', UI.debounce(filter, 120));
  if (catIn) catIn.addEventListener('change', filter);
  filter();

  // ── Navegación: periodo y fecha ──
  var perSel = root.querySelector('[data-cb-period]');
  if (perSel) perSel.addEventListener('change', function () { if (perSel.value) UI.go(url({ period_id: perSel.value, day: '', date: '' })); });
  var dateIn = root.querySelector('[data-cb-date]');
  if (dateIn) dateIn.addEventListener('change', function () { if (/^\d{4}-\d{2}-\d{2}$/.test(dateIn.value)) UI.go(url({ date: dateIn.value })); });

  // ── Ficha lateral del alumno ──
  function catChip(code, cls) { var c = DATA.cats[code] || { l: code || 'Sin categoría', bg: '#f3f4f6', dk: '#1f2937', b: '#94a3b8' }; return '<span class="' + (cls || 'swim-cb-ip__chip') + '" style="background:' + esc(c.bg) + ';color:' + esc(c.dk) + '">' + esc(c.l) + '</span>'; }
  // La ficha va a la derecha, debajo de la barra superior del CRM y a la altura visible de la ventana,
  // sin tapar el resto del Cribado (que sigue visible y utilizable).
  function placeInfo() {
    if (!document.body.contains(root)) { window.removeEventListener('scroll', placeInfo, true); window.removeEventListener('resize', placeInfo); return; }
    var d = root.querySelector('[data-swim-modal="cb-info"]'); if (!d || d.classList.contains('hidden')) return;
    var r = root.getBoundingClientRect(), hdr = 0;
    try {
      document.elementsFromPoint(Math.max(1, Math.min(window.innerWidth - 24, r.right - 24)), 2).forEach(function (el) {
        if (root.contains(el)) return; var cs = getComputedStyle(el);
        if (cs.position === 'fixed' || cs.position === 'sticky') hdr = Math.max(hdr, el.getBoundingClientRect().bottom);
      });
    } catch (e) {}
    var top = Math.max(hdr, 0), bottom = window.innerHeight;
    d.style.top = '0px'; var off = top - d.getBoundingClientRect().top;
    d.style.top = off + 'px'; d.style.height = Math.max(240, bottom - top) + 'px';
  }
  window.addEventListener('scroll', placeInfo, true);
  window.addEventListener('resize', placeInfo);

  function openInfo(id) {
    var s = DATA.students[id]; if (!s) return;
    var c = DATA.cats[s.c] || { b: '#475569' };
    var h = '<div class="swim-cb-ip__head" style="border-bottom-color:' + esc(c.b) + '"><div><h2>' + esc(s.n) + ' ' + esc(s.s) + '</h2><div class="swim-cb-ip__chips">' + catChip(s.c) + '<span class="swim-cb-ip__chip swim-cb-ip__chip--age">' + esc(s.age) + '</span>';
    if (s.ne) h += '<span class="swim-cb-ip__chip swim-cb-ip__chip--ne">⚠ ' + esc(DATA.sensitive ? (s.net || 'Necesidad especial') : 'NE') + '</span>';
    h += '<span class="swim-cb-ip__chip swim-cb-ip__chip--code">' + esc(s.code) + '</span></div></div><button type="button" class="swim-cb-ip__x" data-swim-close aria-label="Cerrar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div><div class="swim-cb-ip__body">';
    if (s.st === 'excedente' && s.why) h += '<div class="swim-cb-ip__why"><strong>Excedente:</strong> ' + esc(s.why) + '</div>';
    if (DATA.canEdit && s.in && s.st !== 'baja' && root.querySelector('[data-cb-force-form]')) h += '<div><button type="button" class="swim-cb-ip__force" data-cb-force="' + esc(id) + '" title="Asignar ignorando cupo y especialidad">⚡ Forzar asignación</button></div>';
    h += '<section class="swim-cb-ip__box"><h3>Preferencias Horarias</h3><div class="swim-cb-ip__pref"><span class="swim-cb-ip__days">';
    ['L', 'M', 'X', 'J', 'V', 'S'].forEach(function (d) { h += '<span class="' + (s.days.indexOf(d) >= 0 ? 'is-on' : '') + '" title="' + esc(DATA.dayNames[d]) + '">' + d + '</span>'; });
    h += '</span><span class="swim-cb-ip__time">' + esc(s.ts || '--:--') + ' - ' + esc(s.te || '--:--') + '</span></div></section>';
    h += '<section><h3>Información del Alumno</h3><div class="swim-cb-ip__info"><p><b>Nivel / Experiencia:</b> <span class="v">' + esc(s.exp) + '</span></p>';
    var ex = s.x ? Object.keys(s.x) : [];
    if (ex.length) {
      h += '<div class="swim-cb-ip__extra"><div>Datos extraídos:</div>';
      ex.forEach(function (k) { var v = s.x[k]; h += '<p><b>' + esc(k) + ':</b> <span class="v">' + esc(v !== null && typeof v === 'object' ? JSON.stringify(v) : v) + '</span></p>'; });
      h += '</div>';
    }
    h += '</div></section><section><h3>Clases Asignadas</h3>';
    var as = DATA.assign[id] ? Object.keys(DATA.assign[id]).map(function (d) { return DATA.assign[id][d]; }) : [];
    as.sort(function (a, b) { return DATA.weekdays.indexOf(a.d) - DATA.weekdays.indexOf(b.d); });
    if (as.length) {
      h += '<div class="swim-cb-ip__cls">';
      as.forEach(function (a) { var t = DATA.teachers[a.t] || { name: 'Profesor #' + a.t, color: '#64748b' }; h += '<div class="swim-cb-ip__cl"><div class="swim-cb-av" style="background:' + esc(t.color) + '">' + esc(t.name.charAt(0).toUpperCase()) + '</div><div><strong>' + esc(t.name) + '</strong><small>' + esc(DATA.dayNames[a.d] || a.d) + ' • ' + esc(a.f) + (DATA.fin[a.f] ? ' - ' + esc(DATA.fin[a.f]) : '') + '</small></div></div>'; });
      h += '</div>';
    } else {
      h += '<div class="swim-cb-ip__none">Aún no tiene clases asignadas</div>';
    }
    h += '</section>';
    if (s.ln && s.ln.length) {
      h += '<section><h3><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>Vínculos Familiares</h3><div class="swim-cb-ip__cls">';
      s.ln.forEach(function (l) { var o = DATA.students[l.id]; if (!o) return; var oc = DATA.cats[o.c]; h += '<div class="swim-cb-ip__sib"><span>' + esc(o.n + ' ' + o.s) + '</span><span>' + esc(oc ? oc.l : o.c) + '</span></div>'; });
      h += '</div></section>';
    }
    h += '<section class="swim-cb-ip__contacts"><h3>Contacto</h3>';
    if (!DATA.sensitive) {
      h += '<div class="swim-cb-ip__none">Los contactos solo se muestran con permiso de datos sensibles.</div>';
    } else if (s.ct && s.ct.length) {
      h += '<div class="swim-cb-ip__cls">';
      s.ct.forEach(function (c) { h += '<div class="swim-cb-ip__contact"><div class="r">' + esc(c.role ? c.role.charAt(0).toUpperCase() + c.role.slice(1) : 'Contacto') + '</div><div class="n">' + esc(c.name || '—') + '</div><div class="m"><span>📞 ' + esc(c.phone || '—') + '</span><span>✉ ' + esc(c.email || '—') + '</span></div></div>'; });
      h += '</div>';
    } else {
      h += '<div class="swim-cb-ip__none">Sin contactos registrados</div>';
    }
    h += '</section></div>';
    var panel = root.querySelector('[data-cb-info]'); panel.innerHTML = h;
    UI.openModal('cb-info');
    placeInfo();
  }

  // ── Arrastrar y soltar ──
  function isFileDrag(e) { var t = e.dataTransfer && e.dataTransfer.types; if (!t) return false; for (var i = 0; i < t.length; i++) { if (t[i] === 'Files') return true; } return false; }
  root.addEventListener('dragstart', function (e) {
    var el = e.target.closest && e.target.closest('[data-cb-student][draggable="true"]'); if (!el) return;
    dragStudent = { id: el.getAttribute('data-cb-student'), from: el.getAttribute('data-cb-from') || '' };
    try { e.dataTransfer.setData('text/plain', 'swim-student:' + dragStudent.id); e.dataTransfer.effectAllowed = 'move'; } catch (err) {}
    el.classList.add('is-dragging');
  });
  root.addEventListener('dragend', function (e) {
    var el = e.target.closest && e.target.closest('[data-cb-student]'); if (el) el.classList.remove('is-dragging');
    dragStudent = null;
    root.querySelectorAll('.swim-cb-slot.is-drag').forEach(function (s) { s.classList.remove('is-drag'); });
    if (list) list.classList.remove('is-drop');
  });
  root.addEventListener('dragover', function (e) {
    if (isFileDrag(e)) {
      if (side && side.contains(e.target) && fileIn) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; if (fileOver) fileOver.hidden = false; }
      return;
    }
    if (!dragStudent) return;
    var slot = e.target.closest('.swim-cb-slot');
    if (slot && !slot.classList.contains('is-off')) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; slot.classList.add('is-drag'); return; }
    if (dragStudent.from && side && side.contains(e.target)) { e.preventDefault(); list.classList.add('is-drop'); }
  });
  root.addEventListener('dragleave', function (e) {
    var slot = e.target.closest && e.target.closest('.swim-cb-slot');
    if (slot && !slot.contains(e.relatedTarget)) slot.classList.remove('is-drag');
    if (side && !side.contains(e.relatedTarget)) { if (fileOver) fileOver.hidden = true; if (list) list.classList.remove('is-drop'); }
  });
  root.addEventListener('drop', function (e) {
    if (isFileDrag(e)) {
      if (fileOver) fileOver.hidden = true;
      if (side && side.contains(e.target) && fileIn) { e.preventDefault(); var f = e.dataTransfer.files && e.dataTransfer.files[0]; if (f) importFile(f); }
      return;
    }
    if (!dragStudent) return;
    var d = dragStudent; dragStudent = null;
    var slot = e.target.closest('.swim-cb-slot');
    if (slot) {
      e.preventDefault(); slot.classList.remove('is-drag');
      if (slot.classList.contains('is-off')) return;
      var col = slot.closest('[data-cb-teacher]');
      act('cribado_assign', { student_id: d.id, teacher_user_id: col.getAttribute('data-cb-teacher'), day: DATA.day, franja: slot.getAttribute('data-cb-slot') }).then(done);
      return;
    }
    if (d.from && side && side.contains(e.target)) {
      e.preventDefault(); list.classList.remove('is-drop');
      act('cribado_unassign', { student_id: d.id, day: d.from }).then(done);
    }
  });

  // ── Importación ──
  function importFile(f) {
    if (!P) return;
    var ext = (f.name.split('.').pop() || '').toLowerCase();
    if (ext === 'pdf') { toast('El PDF no se puede importar con fiabilidad: expórtalo a Excel (.xlsx), CSV, JSON o XML.', 'error'); return; }
    if (['xlsx', 'xls', 'csv', 'txt', 'json', 'xml'].indexOf(ext) < 0) { toast('Formato no soportado. Usa Excel (.xlsx), CSV, XML o JSON.', 'error'); return; }
    if (ext === 'xml') toast('Procesando XML nativamente...', 'info');
    else if (ext !== 'json') toast('Leyendo datos desde Excel...', 'info');
    var fd = new FormData(); fd.append('period_id', P.id); fd.append('file', f, f.name);
    UI.post(VIEW, 'cribado_import', fd).then(done);
  }
  if (fileIn) fileIn.addEventListener('change', function () { var f = fileIn.files && fileIn.files[0]; if (f) importFile(f); fileIn.value = ''; });

  // ── Modal «Añadir Profesor» ──
  var tForm = root.querySelector('[data-cb-teacher-form]');
  var tSave = root.querySelector('[data-cb-teacher-save]');
  function tValidate() {
    if (!tForm) return false;
    var cats = tForm.querySelectorAll('input[name="specialties[]"]:checked').length;
    var err = root.querySelector('[data-cb-cat-err]'); if (err) err.hidden = cats > 0;
    var ok = !!tForm.elements.user_id.value && cats > 0;
    if (tSave) tSave.disabled = !ok;
    return ok;
  }
  var colorIn = root.querySelector('[data-cb-color]');
  var colorRadio = root.querySelector('[data-cb-color-radio]');
  if (colorIn && colorRadio) colorIn.addEventListener('input', function () { colorRadio.value = colorIn.value; colorRadio.checked = true; });
  if (tForm) { tForm.addEventListener('change', tValidate); tForm.addEventListener('submit', function (e) { e.preventDefault(); if (tSave && !tSave.disabled) tSave.click(); }); tValidate(); }
  if (tSave) tSave.addEventListener('click', function () {
    if (!tValidate()) return;
    var from = tForm.elements.contract_from.value, until = tForm.elements.contract_until.value;
    if (from && until && until < from) { toast('La fecha de fin no puede ser anterior a la de inicio.', 'error'); return; }
    tSave.disabled = true;
    UI.post(VIEW, 'add_cribado_teacher', new FormData(tForm)).then(function (r) { tSave.disabled = false; if (r && r.ok) { UI.closeModal('cb-teacher'); r.message = 'Profesor añadido correctamente'; } done(r); });
  });

  // ── Auditoría del cribado ──
  function fixIssue(btn, data, label) {
    btn.disabled = true;
    toast(label, 'info');
    act('cribado_audit_fix', data).then(function (r) {
      btn.disabled = false;
      if (r && r.ok) store('s', 'swimCbAudit', String(P ? P.id : 0));
      if (r && r.ok && r.tone === 'info') { done(r, { reload: false }); return; }
      done(r);
    });
  }

  // ── Modal «Forzar» ──
  var fForm = root.querySelector('[data-cb-force-form]');
  var fSave = root.querySelector('[data-cb-force-save]');
  function fFill() {
    if (!fForm) return;
    var s = DATA.students[fForm.elements.student_id.value] || {};
    var d = fForm.elements.day.value;
    var ts = s.ts || '';
    var fr = fForm.elements.franja, keepF = fr.value, hf = '';
    fr.innerHTML = '';
    (DATA.center[d] || []).forEach(function (c) {
      var o = document.createElement('option'); o.value = c.h; o.textContent = c.h + ' - ' + c.f + (c.a ? '' : ' (inactiva)'); fr.appendChild(o);
      if (!hf && ts && ts >= c.h && ts < c.f) hf = c.h;
    });
    if (keepF && fr.querySelector('option[value="' + keepF + '"]')) fr.value = keepF; else if (hf) fr.value = hf;
    var ts2 = fForm.elements.teacher_user_id, keepT = ts2.value;
    ts2.innerHTML = '';
    var list = (DATA.teacherOrder || []).map(function (id) { return { id: id, t: DATA.teachers[id] }; }).filter(function (x) { return x.t && x.t.on.indexOf(d) >= 0; });
    list.forEach(function (x) { x.ok = !x.t.spec.length || x.t.spec.indexOf(s.c) >= 0; });
    list.sort(function (a, b) { return (b.ok ? 1 : 0) - (a.ok ? 1 : 0) || a.t.name.localeCompare(b.t.name, 'es'); });
    var catL = DATA.cats[s.c] ? DATA.cats[s.c].l : (s.c || 'su categoría');
    list.forEach(function (x) { var o = document.createElement('option'); o.value = x.id; o.textContent = x.t.name + (x.ok ? '' : ' — ⚠ sin especialidad ' + catL); ts2.appendChild(o); });
    if (!list.length) { var o = document.createElement('option'); o.value = ''; o.textContent = 'Ningún profesor trabaja el ' + (DATA.dayNames[d] || d); ts2.appendChild(o); }
    if (keepT && ts2.querySelector('option[value="' + keepT + '"]')) ts2.value = keepT;
    fSpec();
  }
  function fSpec() {
    var hint = root.querySelector('[data-cb-force-spec]'); if (!hint || !fForm) return;
    var o = fForm.elements.teacher_user_id.selectedOptions[0];
    hint.textContent = o && o.textContent.indexOf('⚠') >= 0 ? 'Este profesor no tiene la especialidad del alumno: la asignación saldrá como forzada en la auditoría.' : 'Los profesores marcados con ⚠ no tienen la especialidad del alumno.';
  }
  function openForce(id) {
    var s = DATA.students[id]; if (!s || !fForm) return;
    fForm.reset(); fForm.elements.student_id.value = id;
    var c = DATA.cats[s.c] || { l: s.c || 'Sin categoría', bg: '#f3f4f6', dk: '#1f2937' };
    var who = root.querySelector('[data-cb-force-who]');
    who.innerHTML = '<div><strong>' + esc(s.s ? s.s + ', ' + s.n : s.n) + '</strong><small>Preferencia: ' + esc(s.days.length ? s.days.join(',') : 'Cualquiera') + (s.ts ? ' a las ' + esc(s.ts) : '') + (s.st === 'excedente' && s.why ? ' · ' + esc(s.why) : '') + '</small></div>' + catChip(s.c, 'swim-cb-pill');
    var days = s.days.filter(function (d) { return DATA.weekdays.indexOf(d) >= 0; });
    if (!days.length) days = DATA.weekdays.slice();
    var sel = fForm.elements.day; sel.innerHTML = '';
    days.forEach(function (d) { var o = document.createElement('option'); o.value = d; o.textContent = DATA.dayNames[d] || d; sel.appendChild(o); });
    sel.value = days.indexOf(DATA.day) >= 0 ? DATA.day : days[0];
    fForm.elements.franja.innerHTML = ''; fForm.elements.teacher_user_id.innerHTML = '';
    fFill();
    UI.closeModal('cb-info');
    UI.openModal('cb-force');
  }
  if (fForm) {
    fForm.elements.day.addEventListener('change', function () { fForm.elements.franja.value = ''; fFill(); });
    fForm.elements.teacher_user_id.addEventListener('change', fSpec);
    fForm.addEventListener('submit', function (e) { e.preventDefault(); if (fSave && !fSave.disabled) fSave.click(); });
  }
  if (fSave) fSave.addEventListener('click', function () {
    if (!fForm.elements.day.value || !fForm.elements.franja.value || !fForm.elements.teacher_user_id.value) { toast('Elige día, profesor y franja.', 'error'); return; }
    var fd = new FormData(fForm); fd.append('period_id', P.id);
    fSave.disabled = true;
    UI.post(VIEW, 'cribado_force', fd).then(function (r) { fSave.disabled = false; if (r && r.ok) UI.closeModal('cb-force'); done(r); });
  });

  // ── Clics ──
  root.addEventListener('click', function (e) {
    var t = e.target;
    if (t.classList && t.classList.contains('swim-cb-drawer')) { UI.closeModal(t); return; }
    if (t.closest('[data-cb-audit-open]')) { UI.openModal('cb-audit'); return; }
    var fx = t.closest('[data-cb-fix]');
    if (fx) { var iss = fx.closest('[data-cb-issue]'); fixIssue(fx, { code: iss.getAttribute('data-code'), day: iss.getAttribute('data-day'), franja: iss.getAttribute('data-franja'), teacher_user_id: iss.getAttribute('data-teacher'), slot_id: iss.getAttribute('data-slot') }, 'Reequilibrando el bloque...'); return; }
    var fa = t.closest('[data-cb-fix-all]');
    if (fa) {
      UI.confirm('Se retirarán de sus bloques los alumnos que incumplen ratio, turno o especialidad y el motor los recolocará en huecos compatibles; los que no quepan volverán a Pendientes/Excedentes. Las asignaciones forzadas no se tocan.', { title: 'Auto-Corregir todo', accept: 'Auto-Corregir' })
        .then(function (ok) { if (ok) fixIssue(fa, { all: 1 }, 'Corrigiendo todas las incidencias...'); });
      return;
    }
    var fo = t.closest('[data-cb-force]');
    if (fo) { e.stopPropagation(); var fid = fo.getAttribute('data-cb-force') || (fo.closest('[data-cb-student]') || { getAttribute: function () { return ''; } }).getAttribute('data-cb-student'); if (fid) openForce(fid); return; }
    var x = t.closest('[data-cb-unassign]');
    if (x) { e.stopPropagation(); var m = x.closest('[data-cb-student]'); act('cribado_unassign', { student_id: m.getAttribute('data-cb-student'), day: m.getAttribute('data-cb-from') }).then(done); return; }
    var sw = t.closest('[data-cb-franja]');
    if (sw && !sw.disabled) { act('cribado_toggle_franja', { day: DATA.day, franja: sw.getAttribute('data-cb-franja'), active: sw.getAttribute('data-cb-active') === '1' ? '0' : '1' }).then(function (r) { done(r, { silent: true }); }); return; }
    var sh = t.closest('[data-cb-shift]');
    if (sh && !sh.disabled) { act('cribado_teacher_day', { user_id: sh.closest('[data-cb-teacher]').getAttribute('data-cb-teacher'), day: DATA.day, op: sh.getAttribute('data-cb-shift') }).then(done); return; }
    var fz = t.closest('[data-cb-freeze]');
    if (fz) { act('cribado_teacher_day', { user_id: fz.closest('[data-cb-teacher]').getAttribute('data-cb-teacher'), day: DATA.day, op: 'freeze' }).then(done); return; }
    var rm = t.closest('[data-cb-remove]');
    if (rm) {
      var uid = rm.closest('[data-cb-teacher]').getAttribute('data-cb-teacher');
      UI.confirm('¿Estás seguro de eliminar a ' + rm.getAttribute('data-cb-tname') + ' del cuadrante del ' + DATA.dayNames[DATA.day] + '? Se desasignarán los alumnos de esta sesión, pero no se borrará del historial.', { title: 'Eliminar profesor del día', tone: 'danger', accept: 'Eliminar' })
        .then(function (ok) { if (ok) act('cribado_teacher_day', { user_id: uid, day: DATA.day, op: 'remove' }).then(done); });
      return;
    }
    if (t.closest('[data-cb-clear]')) {
      UI.confirm('¿Vaciar la lista de pendientes de «' + P.name + '»? Se quitan del periodo los alumnos pendientes y excedentes que no tienen ninguna clase asignada (la ficha del alumno no se borra).', { title: 'Limpiar pendientes', tone: 'danger', accept: 'Limpiar' })
        .then(function (ok) { if (ok) act('cribado_reset', { scope: 'pendientes' }).then(done); });
      return;
    }
    var rs = t.closest('[data-cb-reset]');
    if (rs) {
      var scope = rs.getAttribute('data-cb-reset');
      var what = scope === 'todo' ? 'TODA la base de datos del cribado de «' + P.name + '» (alumnos y profesores del periodo)' : (scope === 'alumnos' ? 'todos los alumnos pendientes y asignados del cribado de «' + P.name + '»' : 'todos los profesores configurados en «' + P.name + '»');
      UI.confirm('¿Estás seguro de que deseas borrar ' + what + '? Los alumnos y usuarios del CRM no se borran. Esta acción no se puede deshacer.', { title: 'Borrar Base de Datos', tone: 'danger', accept: 'Eliminar' })
        .then(function (ok) { if (ok) act('cribado_reset', { scope: scope }).then(done); });
      return;
    }
    var au = t.closest('[data-cb-auto]');
    if (au) { toast('Buscando huecos compatibles...', 'info'); act('cribado_autoassign', { limit: au.getAttribute('data-cb-auto'), date: DATA.date }).then(done); return; }
    if (t.closest('[data-cb-export]')) { exportCsv(); return; }
    if (t.closest('[data-cb-consolidate]')) {
      var vf = (DATA.date >= DATA.today && P && DATA.date >= P.starts_on && DATA.date <= P.ends_on) ? DATA.date : '';
      var when = vf ? vf.split('-').reverse().join('/') : 'hoy (o el inicio del periodo)';
      UI.confirm('Se colocarán en el Horario curso, con alta desde ' + when + ', todos los alumnos asignados en el pre-horario de «' + P.name + '». Los que ya estén colocados no se tocan.', { title: 'Confirmar pre-horario', accept: 'Confirmar' })
        .then(function (ok) { if (ok) act('cribado_consolidate', { valid_from: vf }).then(function (r) { if (r && r.ok && r.errors && r.errors.length) { setTimeout(function () { toast('Sin sitio: ' + r.errors.slice(0, 3).join(' · ') + (r.errors.length > 3 ? '…' : ''), 'error'); }, 400); } done(r); }); });
      return;
    }
    if (t.closest('[data-cb-open-teacher]')) { if (tForm) { tForm.reset(); tValidate(); } UI.openModal('cb-teacher'); return; }
    if (t.closest('[data-cb-pick]')) { if (fileIn) fileIn.click(); return; }
    if (t.closest('[data-cb-collapse]')) { side.classList.toggle('is-collapsed'); store('l', 'swimCbCollapsed', side.classList.contains('is-collapsed') ? '1' : '0'); return; }
    var card = t.closest('[data-cb-student]');
    if (card) { openInfo(card.getAttribute('data-cb-student')); }
  });
  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var card = e.target.closest && e.target.closest('.swim-cb-card,.swim-cb-mini');
    if (card && e.target === card) { e.preventDefault(); openInfo(card.getAttribute('data-cb-student')); }
  });

  // ── Exportar cuadrante (CSV en el navegador) ──
  function exportCsv() {
    var rows = [['Periodo', 'Día', 'Franja', 'Profesor', 'Alumno', 'Apellidos', 'Código', 'Categoría', 'Edad', 'Hora pedida']];
    var out = [];
    Object.keys(DATA.assign).forEach(function (sid) {
      var s = DATA.students[sid]; var byDay = DATA.assign[sid];
      Object.keys(byDay).forEach(function (d) {
        var a = byDay[d]; var t = DATA.teachers[a.t] || { name: '#' + a.t };
        out.push({ o: DATA.weekdays.indexOf(d), f: a.f, t: t.name, r: [P ? P.name : '', DATA.dayNames[d] || d, a.f + (DATA.fin[a.f] ? '-' + DATA.fin[a.f] : ''), t.name, s ? s.n : '#' + sid, s ? s.s : '', s ? s.code : '', s && DATA.cats[s.c] ? DATA.cats[s.c].l : (s ? s.c : ''), s ? s.age : '', s ? s.ts : ''] });
      });
    });
    if (!out.length) { toast('El cuadrante está vacío: no hay nada que exportar.', 'info'); return; }
    out.sort(function (a, b) { return a.o - b.o || (a.f < b.f ? -1 : a.f > b.f ? 1 : 0) || a.t.localeCompare(b.t, 'es') || a.r[4].localeCompare(b.r[4], 'es'); });
    out.forEach(function (x) { rows.push(x.r); });
    var csv = '﻿' + rows.map(function (r) { return r.map(function (v) { v = String(v == null ? '' : v); return /[;"\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(';'); }).join('\r\n');
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob);
    a.download = 'cuadrante_cribado_' + (P ? P.name.replace(/[^A-Za-z0-9]+/g, '_') : 'periodo') + '.csv';
    document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    toast('Cuadrante exportado (' + out.length + ' asignaciones)', 'success');
  }
})();
</script>
</div>
