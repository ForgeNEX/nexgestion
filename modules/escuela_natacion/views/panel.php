<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/panel.php
// «Panel General» (natacion_coordinacion). Reproduce el prototipo «EduGestion PLAYOFF – Sistema
// Creador v2.4» (opción B): cabecera con el flujo Playoff, 3 indicadores, flujo en tiempo real,
// proyección del horario de uso diario de hoy, reasignaciones de huecos avisados y el
// Sincronizador de la Base de Datos Playoff (playoff_preview → playoff_apply).

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/panel_helpers.php';
require_once dirname(__DIR__) . '/includes/alertas_helpers.php';
foreach (['finanzas_helpers.php', 'lista_espera_helpers.php'] as $swimPgInc) {
    if (is_file(dirname(__DIR__) . '/includes/' . $swimPgInc)) {
        require_once dirname(__DIR__) . '/includes/' . $swimPgInc;
    }
}

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canEdit = swim_can('natacion_coordinacion.gestionar', $gestor_modulos ?? null, $groupId);

$today = swim_today();
$nowTime = date('H:i');
$period = null;
$periods = [];
$categories = [];
$lastSync = null;
$pendingImport = null;
$kpi = ['capacity' => 0, 'occupied' => 0, 'free' => 0, 'faltas30' => 0, 'justificadas30' => 0, 'avisadas_hoy' => 0, 'proposals' => 0, 'prop_students' => 0, 'cribado_pending' => 0, 'clases_hoy' => 0];
$todayItems = [];
$huecos = [];
$huecosTotal = 0;
$ranking = [];
$students = [];
$proposalStudents = [];
$projectionToday = null;

try {
    $periods = swim_periods($pdo);
    $period = swim_period_for_date($pdo, $today) ?? swim_selected_period($pdo);
    $categories = swim_categories($pdo, $period['id'] ?? null);
    $lastSync = swim_pg_last_sync($pdo);

    // Última previsualización pendiente de aplicar (se precarga en el sincronizador).
    $lastImport = $pdo->query('SELECT * FROM mod_swim_playoff_imports ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($lastImport && (string) $lastImport['status'] === 'previsualizado') {
        $rowsSt = $pdo->prepare("SELECT row_kind, playoff_ref, payload_json, diff_json, message FROM mod_swim_playoff_import_rows WHERE import_id = :id AND row_kind <> 'igual' ORDER BY CASE row_kind WHEN 'alta' THEN 0 WHEN 'baja' THEN 1 WHEN 'cambio' THEN 2 ELSE 3 END, id LIMIT 400");
        $rowsSt->execute([':id' => (int) $lastImport['id']]);
        $detail = [];
        foreach ($rowsSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $payload = swim_json_decode((string) ($r['payload_json'] ?? ''), []);
            $detail[] = ['kind' => (string) $r['row_kind'], 'name' => (string) ($payload['display_name'] ?? trim(($payload['first_name'] ?? '') . ' ' . ($payload['last_name'] ?? ''))), 'ref' => (string) ($r['playoff_ref'] ?? ''), 'message' => (string) ($r['message'] ?? ''), 'diff' => swim_json_decode((string) ($r['diff_json'] ?? ''), null)];
        }
        $pp = swim_period($pdo, (int) $lastImport['period_id']);
        $pendingImport = [
            'import_id' => (int) $lastImport['id'], 'period_id' => (int) $lastImport['period_id'], 'period_name' => $pp['name'] ?? '', 'mode' => (string) $lastImport['mode'],
            'file_name' => (string) $lastImport['file_name'], 'total_rows' => (int) $lastImport['total_rows'], 'created_at' => swim_pg_datetime_label((string) $lastImport['created_at']),
            'counts' => ['alta' => (int) $lastImport['altas'], 'baja' => (int) $lastImport['bajas'], 'cambio' => (int) $lastImport['cambios'], 'igual' => (int) $lastImport['iguales'], 'error' => (int) $lastImport['errores']],
            'rows' => $detail,
        ];
    }

    if ($period) {
        // Plazas: capacidad de las franjas con alumnos del horario curso de la semana (cálculo común
        // con la barra de ocupación de Gestión del Curso).
        $occ = swim_pg_occupancy($pdo, $period);
        $kpi['capacity'] = $occ['capacity'];
        $kpi['occupied'] = $occ['occupied'];
        $kpi['free'] = $occ['free'];
        $kpi['classes'] = $occ['classes'];
        $pend = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_period_students WHERE period_id = :p AND status IN ('pendiente','excedente')");
        $pend->execute([':p' => $period['id']]);
        $kpi['cribado_pending'] = (int) $pend->fetchColumn();
    }

    $from30 = date('Y-m-d', strtotime($today . ' -30 days'));
    $f = $pdo->prepare("SELECT COUNT(*) AS n, SUM(CASE WHEN status = 'justificado' THEN 1 ELSE 0 END) AS j FROM mod_swim_daily_marks WHERE status IN ('ausente','justificado') AND is_extra = 0 AND mark_date >= :f AND mark_date <= :t");
    $f->execute([':f' => $from30, ':t' => $today]);
    $fr = $f->fetch(PDO::FETCH_ASSOC) ?: [];
    $kpi['faltas30'] = (int) ($fr['n'] ?? 0);
    $kpi['justificadas30'] = (int) ($fr['j'] ?? 0);

    $kpi['proposals'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_swim_support_proposals WHERE status NOT IN ('cancelada','realizada')")->fetchColumn();
    $ps = $pdo->query("SELECT ss.proposal_id, ss.student_id, p.code, p.title, p.category_code FROM mod_swim_support_students ss INNER JOIN mod_swim_support_proposals p ON p.id = ss.proposal_id WHERE ss.status = 'pendiente' AND p.status NOT IN ('cancelada','realizada') ORDER BY p.code, ss.id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $kpi['prop_students'] = count($ps);

    // Proyección de hoy y huecos por ausencias avisadas (hoy + 6 días).
    $nameIds = [];
    $projections = [];
    for ($i = 0; $i < 7; $i++) {
        $date = date('Y-m-d', strtotime($today . ' +' . $i . ' days'));
        $proj = swim_day_projection($pdo, $date);
        $projections[$date] = $proj;
        foreach ($proj['teachers'] as $col) {
            foreach ($col['slots'] as $slot) {
                foreach ($slot['regular'] as $r) {
                    if (in_array($r['status'], swim_freeing_statuses(), true)) {
                        $nameIds[] = $r['student_id'];
                    }
                }
            }
        }
    }
    $projectionToday = $projections[$today];
    $kpi['avisadas_hoy'] = (int) $projectionToday['totals']['avisadas'];
    $kpi['clases_hoy'] = (int) $projectionToday['totals']['slots'];
    foreach ($ps as $row) {
        $nameIds[] = (int) $row['student_id'];
    }
    foreach ($pdo->query('SELECT id, first_name, last_name, category, student_code FROM mod_swim_students WHERE is_active = 1 ORDER BY first_name, last_name')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $students[] = ['id' => (int) $row['id'], 'name' => trim($row['first_name'] . ' ' . $row['last_name']), 'code' => (string) ($row['student_code'] ?: 'STU-' . (1000 + (int) $row['id'])), 'category' => (string) $row['category']];
    }

    // Ranking de faltas, 60 días.
    $from60 = date('Y-m-d', strtotime($today . ' -60 days'));
    $rk = $pdo->prepare("SELECT student_id, COUNT(*) AS total, SUM(CASE WHEN status = 'justificado' THEN 1 ELSE 0 END) AS justified, MAX(mark_date) AS last_date FROM mod_swim_daily_marks WHERE status IN ('ausente','justificado') AND is_extra = 0 AND mark_date >= :f AND mark_date <= :t GROUP BY student_id HAVING COUNT(*) >= 2 ORDER BY total DESC, last_date DESC LIMIT 8");
    $rk->execute([':f' => $from60, ':t' => $today]);
    $ranking = $rk->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($ranking as $row) {
        $nameIds[] = (int) $row['student_id'];
    }

    $brief = swim_students_brief($pdo, $nameIds);
    $nameOf = static fn(int $id): string => $brief[$id]['name'] ?? ('Alumno #' . $id);
    foreach ($ps as $row) {
        $proposalStudents[] = ['proposal_id' => (int) $row['proposal_id'], 'code' => (string) $row['code'], 'title' => (string) $row['title'], 'category' => (string) ($row['category_code'] ?? ''), 'student_id' => (int) $row['student_id'], 'name' => $nameOf((int) $row['student_id'])];
    }

    // Lista «Proyección hoy».
    foreach ($projectionToday['teachers'] as $col) {
        foreach ($col['slots'] as $slot) {
            if ($slot['regular'] === [] && $slot['extras'] === []) {
                continue;
            }
            $avisados = [];
            foreach ($slot['regular'] as $r) {
                if (in_array($r['status'], swim_freeing_statuses(), true)) {
                    $avisados[] = $nameOf($r['student_id']);
                }
            }
            $todayItems[] = [
                'start' => $slot['start_time'], 'end' => $slot['end_time'], 'teacher' => $col['teacher']['name'], 'teacher_absent' => $col['absent'],
                'category' => $slot['category_code'], 'count' => count($slot['regular']) - $slot['freed_by_notice'] + count($slot['extras']), 'capacity' => $slot['capacity'],
                'avisados' => $avisados, 'extras' => count($slot['extras']), 'upcoming' => $slot['end_time'] > $nowTime,
            ];
        }
    }
    usort($todayItems, static fn($a, $b) => [$a['upcoming'] ? 0 : 1, $a['start']] <=> [$b['upcoming'] ? 0 : 1, $b['start']]);
    $picked = [];
    $regularLeft = max(0, 5 - count(array_filter($todayItems, static fn($it) => $it['avisados'] !== [])));
    foreach ($todayItems as $it) {
        if ($it['avisados'] !== []) {
            $picked[] = $it;
        } elseif ($regularLeft > 0) {
            $picked[] = $it;
            $regularLeft--;
        }
    }
    $todayTotalItems = count($todayItems);
    $todayItems = array_slice($picked, 0, 6);

    // Huecos por ausencia avisada.
    foreach ($projections as $date => $proj) {
        foreach ($proj['teachers'] as $col) {
            if ($col['absent']) {
                continue;
            }
            foreach ($col['slots'] as $slot) {
                if ($slot['freed_by_notice'] <= 0 || $slot['free'] <= 0) {
                    continue;
                }
                if ($date === $today && $slot['end_time'] <= $nowTime) {
                    continue;
                }
                $absent = [];
                $exclude = [];
                foreach ($slot['regular'] as $r) {
                    $exclude[] = $r['student_id'];
                    if (in_array($r['status'], swim_freeing_statuses(), true)) {
                        $absent[] = $nameOf($r['student_id']);
                    }
                }
                foreach ($slot['extras'] as $x) {
                    $exclude[] = $x['student_id'];
                }
                $spots = min($slot['free'], max(0, $slot['freed_by_notice'] - count($slot['extras'])));
                if ($spots <= 0) {
                    continue;
                }
                $huecosTotal += $spots;
                $huecos[] = [
                    'key' => $date . '_' . $slot['id'], 'date' => $date, 'date_label' => $date === $today ? 'Hoy' : swim_pg_short_date($date), 'slot_id' => $slot['id'],
                    'teacher' => $col['teacher']['name'], 'start' => $slot['start_time'], 'end' => $slot['end_time'], 'category' => (string) $slot['category_code'],
                    'category_label' => swim_category_label($categories, $slot['category_code']), 'free' => $slot['free'], 'spots' => $spots, 'absent' => $absent, 'exclude' => $exclude,
                ];
            }
        }
    }
} catch (Throwable $e) {
    error_log('escuela_natacion panel: ' . $e->getMessage());
}

// ── Alertas de asistencia: una sola regla por alumno (includes/alertas_helpers.php).
$alerts = swim_al_alerts($pdo, isset($period['id']) ? (int) $period['id'] : null, $today);
$kpi['alerts'] = count($alerts);

// ── Banda «Panel de Control» (prototipo bolt del Loom).
$bolt = ['activos' => 0, 'altas7' => 0, 'ingresos' => 0, 'ingresos_prev' => 0, 'ingresos_pct' => null, 'pagos_pend' => 0, 'pagos_atrasados' => 0, 'espera' => 0, 'fin' => false];
try {
    $bolt['activos'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_swim_students WHERE is_active = 1')->fetchColumn();
    $a7 = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_students WHERE is_active = 1 AND created_at >= :f');
    $a7->execute([':f' => date('Y-m-d', (int) strtotime($today . ' -6 days'))]);
    $bolt['altas7'] = (int) $a7->fetchColumn();
} catch (Throwable $e) {
    error_log('escuela_natacion panel bolt alumnos: ' . $e->getMessage());
}
try {
    $monthStart = date('Y-m-01', (int) strtotime($today));
    $nextMonth = date('Y-m-01', (int) strtotime($monthStart . ' +1 month'));
    $prevMonth = date('Y-m-01', (int) strtotime($monthStart . ' -1 month'));
    $sum = $pdo->prepare("SELECT COALESCE(SUM(amount_cents), 0) FROM mod_swim_payments WHERE status = 'pagado' AND paid_at >= :f AND paid_at < :t");
    $sum->execute([':f' => $monthStart, ':t' => $nextMonth]);
    $bolt['ingresos'] = (int) $sum->fetchColumn();
    $sum->execute([':f' => $prevMonth, ':t' => $monthStart]);
    $bolt['ingresos_prev'] = (int) $sum->fetchColumn();
    if ($bolt['ingresos_prev'] > 0) {
        $bolt['ingresos_pct'] = round(($bolt['ingresos'] - $bolt['ingresos_prev']) * 100 / $bolt['ingresos_prev'], 1);
    }
    $pp = $pdo->prepare("SELECT COUNT(*) AS n, SUM(CASE WHEN due_date < :d THEN 1 ELSE 0 END) AS late FROM mod_swim_payments WHERE status = 'pendiente'");
    $pp->execute([':d' => $today]);
    $ppr = $pp->fetch(PDO::FETCH_ASSOC) ?: [];
    $bolt['pagos_pend'] = (int) ($ppr['n'] ?? 0);
    $bolt['pagos_atrasados'] = (int) ($ppr['late'] ?? 0);
    $bolt['fin'] = true;
} catch (Throwable $e) {
    error_log('escuela_natacion panel bolt pagos: ' . $e->getMessage());
}
try {
    if ($period && function_exists('swim_le_queue')) {
        $bolt['espera'] = count(swim_le_queue($pdo, $period, false));
    } elseif ($period) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_period_students WHERE period_id = :p AND status IN ('pendiente','excedente')");
        $q->execute([':p' => $period['id']]);
        $bolt['espera'] = (int) $q->fetchColumn();
    }
} catch (Throwable $e) {
    error_log('escuela_natacion panel bolt espera: ' . $e->getMessage());
}
$eur = static fn(int $cents): string => function_exists('swim_fin_eur') ? swim_fin_eur($cents) : number_format($cents / 100, 0, ',', '.') . ' €';

// ── Alumnos con Ausencias (bolt): 2 o más faltas (ausente o justificada) en 30 días.
$absentees = [];
try {
    $from30b = date('Y-m-d', (int) strtotime($today . ' -30 days'));
    $ab = $pdo->prepare("SELECT student_id, COUNT(*) AS n FROM mod_swim_daily_marks WHERE status IN ('ausente','justificado') AND is_extra = 0 AND mark_date >= :f AND mark_date <= :t GROUP BY student_id HAVING COUNT(*) >= 2 ORDER BY n DESC, student_id LIMIT 12");
    $ab->execute([':f' => $from30b, ':t' => $today]);
    $abRows = $ab->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($abRows !== []) {
        $abIds = array_map(static fn($r) => (int) $r['student_id'], $abRows);
        $abBrief = swim_students_brief($pdo, $abIds);
        $teacherName = [];
        if ($period) {
            foreach (swim_period_teachers($pdo, $period['id']) as $t) {
                $teacherName[$t['user_id']] = $t['name'];
            }
        }
        $teacherOf = [];
        $in = implode(',', array_fill(0, count($abIds), '?'));
        $ts = $pdo->prepare('SELECT ss.student_id, cs.teacher_user_id FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE ss.student_id IN (' . $in . ') AND cs.period_id = ? AND ss.valid_from <= ? AND (ss.valid_until IS NULL OR ss.valid_until >= ?) ORDER BY cs.day, cs.start_time');
        $ts->execute(array_merge($abIds, [(int) ($period['id'] ?? 0), $today, $today]));
        foreach ($ts->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $teacherOf[(int) $r['student_id']] ??= $teacherName[(int) $r['teacher_user_id']] ?? '';
        }
        foreach ($abRows as $r) {
            $sid = (int) $r['student_id'];
            $absentees[] = ['id' => $sid, 'name' => $abBrief[$sid]['name'] ?? ('Alumno #' . $sid), 'category' => swim_category_label($categories, (string) ($abBrief[$sid]['category'] ?? '')), 'teacher' => $teacherOf[$sid] ?? '', 'n' => (int) $r['n']];
        }
    }
} catch (Throwable $e) {
    error_log('escuela_natacion panel ausencias: ' . $e->getMessage());
}

// ── Resumen Ejecutivo (Vercel): profesores en turno, clases pendientes y gráficos.
$exec = ['teachers' => 0, 'teachers_absent' => 0, 'pendientes' => 0, 'closed' => null];
try {
    if ($projectionToday) {
        $exec['closed'] = $projectionToday['closed'] ?? null;
        foreach ($projectionToday['teachers'] as $col) {
            if ($col['absent']) {
                $exec['teachers_absent']++;
            } else {
                $exec['teachers']++;
            }
        }
        $exec['pendientes'] = (int) $projectionToday['totals']['pendientes'];
    }
} catch (Throwable $e) {
    error_log('escuela_natacion panel resumen: ' . $e->getMessage());
}
$growth = swim_pg_growth($pdo, $today, 6);
$weekly = swim_pg_weekly_attendance($pdo, $today, 8);
$growthTot = ['altas' => array_sum(array_column($growth, 'altas')), 'bajas' => array_sum(array_column($growth, 'bajas'))];
$weeklyTot = array_sum(array_column($weekly, 'count'));

// ── Diagnóstico del Engine de Cribado (Gemini).
$diag = swim_pg_engine_diag($pdo, $period);

// ── Campana de la franja.
$bellItems = swim_pg_bell_items($pdo, $period, $today, $alerts);

$openSync = (string) ($_GET['sync'] ?? '') === '1';
$selfUrl = swim_view_url('natacion_coordinacion', ['sync' => $openSync ? 1 : null]);
$periodLabel = $period ? ($period['name'] . ' · ' . ($period['kind'] === 'intensivo' ? 'Intensivo de verano' : 'Curso regular')) : 'Sin periodo vigente';
$url = [
    'horario_curso' => swim_view_url('natacion_horario_curso', ['period_id' => $period['id'] ?? null]),
    'cribado' => swim_view_url('natacion_cribado', ['period_id' => $period['id'] ?? null]),
    'diario' => swim_view_url('natacion_horario_diario', ['date' => $today]),
    'asistencia' => swim_view_url('natacion_asistencia'),
    'ranking' => swim_view_url('natacion_asistencia', ['tab' => 'ranking']),
    'alertas' => swim_view_url('natacion_asistencia', ['tab' => 'toma', 'alerts' => 1]),
    'alumnos' => swim_view_url('natacion_alumnos'),
    'finanzas' => swim_view_url('natacion_finanzas'),
    'espera' => swim_view_url('natacion_lista_espera', ['period_id' => $period['id'] ?? null]),
    'audit' => swim_view_url('natacion_cribado', ['period_id' => $period['id'] ?? null, 'audit' => 1]),
    'horario_cribado' => swim_view_url('natacion_horario_curso', ['period_id' => $period['id'] ?? null]),
    'apoyo' => swim_view_url('natacion_apoyo'),
    'parametros' => swim_view_url('natacion_parametros'),
];
$syncWhen = $lastSync ? swim_pg_datetime_label((string) $lastSync['applied_at']) : '';
$payload = [
    'today' => $today,
    'canEdit' => $canEdit,
    'openSync' => $openSync,
    'pending' => $pendingImport,
    'huecos' => $huecos,
    'students' => $students,
    'proposalStudents' => $proposalStudents,
    'categories' => array_map(static fn($c) => $c['label'], $categories),
];
$S = '[data-swim-view="panel"]';
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="panel" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_pg_strip('Panel General', $lastSync, true, $canEdit, swim_pg_bell($bellItems, count($alerts))); ?>
<div class="swim-pg-main">
<?php echo swim_flash($flash); ?>

  <!-- Panel de Control (prototipo bolt «Escuela del Agua OS» del Loom) -->
  <section class="swim-pg-bolt" aria-labelledby="pg-bolt-title">
    <div class="swim-pg-bolt__head">
      <h1 id="pg-bolt-title">Panel de Control</h1>
      <p>Bienvenido a Escuela del Agua OS</p>
    </div>
    <div class="swim-pg-bolt__grid">
      <a class="swim-pg-bcard swim-pg-bcard--blue" <?php echo swim_nav_attrs($url['alumnos']); ?>>
        <span class="swim-pg-bcard__txt">
          <span class="swim-pg-bcard__l">Alumnos Activos</span>
          <span class="swim-pg-bcard__v"><?php echo (int) $bolt['activos']; ?></span>
          <span class="swim-pg-bcard__s">+<?php echo (int) $bolt['altas7']; ?> esta semana</span>
        </span>
        <span class="swim-pg-bcard__ico"><?php echo swim_icon('users'); ?></span>
      </a>
      <a class="swim-pg-bcard swim-pg-bcard--green" <?php echo swim_nav_attrs($url['finanzas']); ?>>
        <span class="swim-pg-bcard__txt">
          <span class="swim-pg-bcard__l">Ingresos Mensuales</span>
          <span class="swim-pg-bcard__v"><?php echo s($eur($bolt['ingresos'])); ?></span>
          <span class="swim-pg-bcard__s"><?php if ($bolt['ingresos_pct'] !== null): ?><?php echo ($bolt['ingresos_pct'] >= 0 ? '+' : '') . s(number_format((float) $bolt['ingresos_pct'], 1, ',', '.')); ?>% vs mes anterior<?php else: ?><?php echo $bolt['fin'] ? 'Cobrado este mes' : 'Finanzas sin configurar'; ?><?php endif; ?></span>
        </span>
        <span class="swim-pg-bcard__ico"><?php echo swim_icon('euro'); ?></span>
      </a>
      <a class="swim-pg-bcard swim-pg-bcard--red" <?php echo swim_nav_attrs($url['finanzas']); ?>>
        <span class="swim-pg-bcard__txt">
          <span class="swim-pg-bcard__l">Pagos Pendientes</span>
          <span class="swim-pg-bcard__v"><?php echo (int) $bolt['pagos_pend']; ?></span>
          <span class="swim-pg-bcard__s"><?php echo (int) $bolt['pagos_atrasados']; ?> <?php echo $bolt['pagos_atrasados'] === 1 ? 'atrasado' : 'atrasados'; ?></span>
        </span>
        <span class="swim-pg-bcard__ico"><?php echo swim_pg_icon('info'); ?></span>
      </a>
      <a class="swim-pg-bcard swim-pg-bcard--purple" <?php echo swim_nav_attrs($url['espera']); ?>>
        <span class="swim-pg-bcard__txt">
          <span class="swim-pg-bcard__l">Lista de Espera</span>
          <span class="swim-pg-bcard__v"><?php echo (int) $bolt['espera']; ?></span>
          <span class="swim-pg-bcard__s"><?php echo $period ? s($period['name']) : 'Sin periodo vigente'; ?></span>
        </span>
        <span class="swim-pg-bcard__ico"><?php echo swim_icon('clock'); ?></span>
      </a>
    </div>
  </section>

  <?php if (!$period): ?>
    <div class="swim-empty">No hay ningún periodo (curso o intensivo) vigente. Créalo primero en <a <?php echo swim_nav_attrs($url['parametros']); ?>>Temporadas y parámetros</a>, después haz el <a <?php echo swim_nav_attrs($url['cribado']); ?>>Cribado</a> y confirma el <a <?php echo swim_nav_attrs($url['horario_curso']); ?>>Horario curso</a>.</div>
  <?php endif; ?>

  <!-- Indicadores principales -->
  <section>
    <div class="swim-pg-sechead">
      <h3><?php echo swim_pg_icon('grid', 'swim-ico swim-ico--sm'); ?> Indicadores Principales</h3>
    </div>
    <div class="swim-pg-kpis">
      <a class="swim-pg-kpi" <?php echo swim_nav_attrs($url['horario_curso']); ?>>
        <span class="swim-pg-kpi__q"></span>
        <span class="swim-pg-kpi__in">
          <span class="swim-pg-kpi__head"><span class="swim-pg-kpi__label">Plazas disponibles</span><span class="swim-pg-kpi__ico"><?php echo swim_icon('user-plus'); ?></span></span>
          <span class="swim-pg-kpi__val"><b><?php echo (int) $kpi['free']; ?></b><span class="swim-pg-kpi__of">/ <?php echo (int) $kpi['capacity']; ?> libres</span></span>
          <span class="swim-pg-kpi__den">de <?php echo (int) $kpi['capacity']; ?> plazas en clases con alumnos</span>
          <span class="swim-pg-kpi__sub">Afectado por altas/bajas de DB · <?php echo (int) $kpi['occupied']; ?> plazas ocupadas en <?php echo (int) ($kpi['classes'] ?? 0); ?> clases con alumnos del horario curso de la semana (las clases vacías no cuentan)</span>
          <span class="swim-pg-kpi__foot"><span><?php echo swim_pg_icon('login', 'swim-ico swim-ico--sm'); ?> Ir al Horario curso</span><?php echo swim_icon('chevron-right', 'swim-ico swim-ico--sm swim-pg-chev'); ?></span>
        </span>
      </a>
      <a class="swim-pg-kpi swim-pg-kpi--amber" <?php echo swim_nav_attrs($url['alertas']); ?>>
        <span class="swim-pg-kpi__q"></span>
        <span class="swim-pg-kpi__in">
          <span class="swim-pg-kpi__head"><span class="swim-pg-kpi__label">Alertas de Asistencia</span><span class="swim-pg-kpi__ico"><?php echo swim_icon('alert'); ?></span></span>
          <span class="swim-pg-kpi__val"><b><?php echo (int) $kpi['alerts']; ?></b><span class="swim-pg-badge-amber">⚠ <?php echo $kpi['alerts'] === 1 ? 'Alumno con alerta' : 'Alumnos con alerta'; ?></span></span>
          <span class="swim-pg-kpi__sub">3+ faltas sin justificar o 3+ retrasos en 30 días, o ausencia avisada hoy · <?php echo (int) $kpi['faltas30']; ?> faltas registradas (<?php echo (int) $kpi['justificadas30']; ?> justificadas) · <strong><?php echo (int) $kpi['avisadas_hoy']; ?> <?php echo $kpi['avisadas_hoy'] === 1 ? 'ausencia avisada' : 'ausencias avisadas'; ?> hoy</strong></span>
          <span class="swim-pg-kpi__foot"><span><?php echo swim_icon('clipboard', 'swim-ico swim-ico--sm'); ?> Ver <?php echo (int) $kpi['alerts']; ?> Alertas y Liberar Huecos</span><?php echo swim_icon('chevron-right', 'swim-ico swim-ico--sm swim-pg-chev'); ?></span>
        </span>
      </a>
      <a class="swim-pg-kpi swim-pg-kpi--emerald" <?php echo swim_nav_attrs($url['apoyo']); ?>>
        <span class="swim-pg-kpi__q"></span>
        <span class="swim-pg-kpi__in">
          <span class="swim-pg-kpi__head"><span class="swim-pg-kpi__label">Total de Propuestas de Apoyo</span><span class="swim-pg-kpi__ico"><?php echo swim_icon('hand'); ?></span></span>
          <span class="swim-pg-kpi__val"><b><?php echo (int) $kpi['proposals']; ?></b><span class="swim-pg-badge-emerald">Listas para reasignar</span></span>
          <span class="swim-pg-kpi__sub">Se reasignan en espacios de ausencias avisadas · <?php echo (int) $kpi['prop_students']; ?> <?php echo $kpi['prop_students'] === 1 ? 'alumno pendiente' : 'alumnos pendientes'; ?> de hueco</span>
          <span class="swim-pg-kpi__foot"><span><?php echo swim_pg_icon('folder', 'swim-ico swim-ico--sm'); ?> Revisar y Asignar Apoyos</span><?php echo swim_icon('chevron-right', 'swim-ico swim-ico--sm swim-pg-chev'); ?></span>
        </span>
      </a>
    </div>
  </section>

  <!-- Diagnóstico en tiempo real del Engine de Cribado (Gemini) -->
  <section class="swim-pg-panel swim-pg-diag">
    <div class="swim-pg-panel__bar">
      <h4><?php echo swim_icon('settings', 'swim-ico swim-ico--sm'); ?> Diagnóstico en tiempo real del Engine de Cribado</h4>
      <a class="swim-pg-diag__run" <?php echo swim_nav_attrs($url['audit']); ?>><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm'); ?> Ejecutar Cribado</a>
    </div>
    <?php if (!$period): ?>
      <div class="swim-pg-diag__box is-ok"><span><?php echo swim_pg_icon('info', 'swim-ico swim-ico--sm'); ?> <b>Engine de Cribado:</b> sin periodo vigente que auditar.</span></div>
    <?php elseif ($diag['incongruencias'] > 0): ?>
      <div class="swim-pg-diag__box is-warn">
        <span class="swim-grow"><?php echo swim_icon('alert', 'swim-ico swim-ico--sm'); ?> <b>Engine de Cribado:</b> Se detectaron <?php echo (int) $diag['incongruencias']; ?> <?php echo $diag['incongruencias'] === 1 ? 'incongruencia' : 'incongruencias'; ?> o faltas de ratio en el pre-horario de <?php echo s($period['name']); ?>.<?php if ($diag['messages'] !== []): ?><small><?php echo s(implode(' · ', $diag['messages'])); ?></small><?php endif; ?></span>
        <a class="swim-pg-diag__go" <?php echo swim_nav_attrs($url['horario_cribado']); ?>>Ver en Horarios</a>
      </div>
    <?php else: ?>
      <div class="swim-pg-diag__box is-ok">
        <span class="swim-grow"><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> <b>Engine de Cribado:</b> Sin incidencias en el pre-horario de <?php echo s($period['name']); ?><?php echo $diag['forced'] > 0 ? ' · ' . (int) $diag['forced'] . ' asignaciones forzadas a mano' : ''; ?>.</span>
        <a class="swim-pg-diag__go swim-pg-diag__go--ok" <?php echo swim_nav_attrs($url['horario_cribado']); ?>>Ver en Horarios</a>
      </div>
    <?php endif; ?>
  </section>

  <!-- Flujo de trabajo en tiempo real -->
  <section class="swim-pg-panel">
    <div class="swim-pg-panel__bar">
      <h4><?php echo swim_pg_icon('network', 'swim-ico swim-ico--sm'); ?> Flujo de Trabajo en Tiempo Real (Infografía)</h4>
      <?php if ($lastSync): ?>
        <span class="swim-pg-okbadge"><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm'); ?> Sincronizado con la DB · <?php echo s($syncWhen); ?></span>
      <?php else: ?>
        <span class="swim-pg-okbadge is-warn"><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm'); ?> Sin sincronizar con la DB</span>
      <?php endif; ?>
    </div>
    <div class="swim-pg-nodes">
      <button type="button" class="swim-pg-node" data-swim-open="pg-sync">
        <span class="swim-pg-node__ico swim-pg-node__ico--db"><?php echo swim_icon('database'); ?></span>
        <span class="swim-pg-node__t">DB</span>
        <span class="swim-pg-node__s">Bajas, altas o cambios</span>
        <span class="swim-pg-node__v"><?php echo $lastSync ? 'Última: ' . s($syncWhen) : 'Sin sincronizar'; ?></span>
      </button>
      <a class="swim-pg-node" <?php echo swim_nav_attrs($url['cribado']); ?>>
        <span class="swim-pg-node__ico swim-pg-node__ico--indigo"><?php echo swim_icon('filter'); ?></span>
        <span class="swim-pg-node__t">Cribado &amp; Horario</span>
        <span class="swim-pg-node__s">Horario del Curso</span>
        <span class="swim-pg-node__v"><?php echo (int) $kpi['cribado_pending']; ?> pendientes de cribado</span>
      </a>
      <a class="swim-pg-node swim-pg-node--blue" <?php echo swim_nav_attrs($url['diario']); ?>>
        <span class="swim-pg-node__ico"><?php echo swim_icon('calendar'); ?></span>
        <span class="swim-pg-node__t">Horario Uso Diario</span>
        <span class="swim-pg-node__s">Proyecta horarios diarios</span>
        <span class="swim-pg-node__v"><?php echo (int) $kpi['clases_hoy']; ?> clases hoy</span>
      </a>
      <a class="swim-pg-node swim-pg-node--amber" <?php echo swim_nav_attrs($url['asistencia']); ?>>
        <span class="swim-pg-node__ico"><?php echo swim_pg_icon('user-clock'); ?></span>
        <span class="swim-pg-node__t">Gestión Ausencias</span>
        <span class="swim-pg-node__s">Libera huecos avisados</span>
        <span class="swim-pg-node__v"><?php echo (int) $kpi['avisadas_hoy']; ?> avisadas hoy</span>
      </a>
      <a class="swim-pg-node swim-pg-node--emerald" <?php echo swim_nav_attrs($url['apoyo']); ?>>
        <span class="swim-pg-node__ico"><?php echo swim_icon('hand'); ?></span>
        <span class="swim-pg-node__t">Clases de Apoyo</span>
        <span class="swim-pg-node__s">Reasignación puntual</span>
        <span class="swim-pg-node__v"><?php echo (int) $kpi['proposals']; ?> propuestas</span>
      </a>
    </div>
  </section>

  <div class="swim-pg-duo">
    <!-- Horario de uso diario (proyección hoy) -->
    <section class="swim-pg-panel swim-pg-col">
      <div>
        <div class="swim-pg-phead">
          <div>
            <h4><?php echo swim_icon('clock', 'swim-ico swim-pg-blue'); ?> Horario de Uso Diario (Proyección Hoy)</h4>
            <p>Muestra los huecos liberados por ausencias avisadas · <?php echo s(swim_pg_long_date($today)); ?></p>
          </div>
          <a class="swim-pg-link" <?php echo swim_nav_attrs($url['diario']); ?>>Ver Completo</a>
        </div>
        <div class="swim-pg-list">
          <?php if ($todayItems === []): ?>
            <div class="swim-empty">Hoy no hay clases con alumnos en el horario de uso diario<?php echo $projectionToday && $projectionToday['period'] === null ? ' (no hay periodo vigente)' : ''; ?>. Revisa el <a <?php echo swim_nav_attrs($url['horario_curso']); ?>>Horario curso</a>.</div>
          <?php endif; ?>
          <?php foreach ($todayItems as $it): $warn = $it['avisados'] !== []; ?>
            <div class="swim-pg-item<?php echo $warn ? ' swim-pg-item--warn' : ''; ?><?php echo $it['upcoming'] ? '' : ' is-past'; ?>">
              <div class="swim-pg-item__l">
                <span class="swim-pg-bar"></span>
                <div class="swim-pg-item__txt">
                  <p class="swim-pg-item__t"><?php echo s($it['start'] . ' - ' . $it['end']); ?> · <?php echo s(swim_category_label($categories, $it['category'])); ?></p>
                  <?php if ($warn): ?>
                    <p class="swim-pg-item__s"><?php echo swim_pg_icon('user-x', 'swim-ico swim-ico--sm'); ?> Ausencia avisada: <?php echo s(implode(', ', $it['avisados'])); ?> ➔ Hueco Libre</p>
                  <?php else: ?>
                    <p class="swim-pg-item__s"><?php echo s($it['teacher']); ?> · <?php echo (int) $it['count']; ?>/<?php echo (int) $it['capacity']; ?> alumnos<?php echo $it['extras'] ? ' · ' . (int) $it['extras'] . ' de apoyo' : ''; ?><?php echo $it['teacher_absent'] ? ' · profesor ausente' : ''; ?></p>
                  <?php endif; ?>
                </div>
              </div>
              <?php if ($warn): ?>
                <a class="swim-pg-mini" <?php echo swim_nav_attrs($url['diario']); ?>>Reasignar Apoyo</a>
              <?php else: ?>
                <span class="swim-pg-tag"><?php echo $it['upcoming'] ? 'Regular' : 'Finalizada'; ?></span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($todayTotalItems > count($todayItems)): ?>
            <p class="swim-pg-more">+<?php echo (int) ($todayTotalItems - count($todayItems)); ?> clases más hoy en el horario de uso diario.</p>
          <?php endif; ?>
        </div>
      </div>
      <a class="swim-pg-wide" <?php echo swim_nav_attrs($url['diario']); ?>><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?> Abrir Proyección Completa de Uso Diario</a>
    </section>

    <!-- Reasignaciones de apoyo disponibles -->
    <section class="swim-pg-panel swim-pg-col">
      <div>
        <div class="swim-pg-phead">
          <div>
            <h4><?php echo swim_pg_icon('swap', 'swim-ico swim-pg-amber'); ?> Reasignaciones de Apoyo Disponibles</h4>
            <p>Plazas liberadas por ausencias avisadas (hoy y próximos 6 días) para alumnos de apoyo o cambio puntual</p>
          </div>
          <span class="swim-pg-countbadge">Huecos Libres: <?php echo (int) $huecosTotal; ?></span>
        </div>
        <div class="swim-pg-list">
          <?php if ($huecos === []): ?>
            <div class="swim-empty">No hay huecos por ausencias avisadas en los próximos 7 días.<?php if ($canEdit): ?> Registra una con <button type="button" class="swim-pg-inline" data-swim-open="pg-notice">Avisar ausencia</button>.<?php endif; ?></div>
          <?php endif; ?>
          <?php foreach (array_slice($huecos, 0, 6) as $i => $h): ?>
            <div class="swim-pg-slot">
              <div class="swim-grow">
                <p class="swim-pg-slot__t"><?php echo s($h['teacher']); ?> · <?php echo s($h['start'] . '-' . $h['end']); ?> <span class="swim-pg-when"><?php echo s($h['date_label']); ?> · <?php echo s($h['category_label']); ?></span></p>
                <p class="swim-pg-slot__s">Ausente: <?php echo s(implode(', ', $h['absent'])); ?> (Avisado) ➔ <b>Hueco Disponible</b><?php echo $h['spots'] > 1 ? ' ×' . (int) $h['spots'] : ''; ?></p>
              </div>
              <?php if ($canEdit): ?>
                <button type="button" class="swim-pg-reassign" data-pg-reassign="<?php echo (int) $i; ?>"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Reasignar</button>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if (count($huecos) > 6): ?>
            <p class="swim-pg-more">+<?php echo count($huecos) - 6; ?> huecos más en el <a <?php echo swim_nav_attrs($url['diario']); ?>>Horario de uso diario</a>.</p>
          <?php endif; ?>
        </div>
      </div>
      <a class="swim-pg-wide swim-pg-wide--amber" <?php echo swim_nav_attrs($url['asistencia']); ?>><?php echo swim_icon('clipboard', 'swim-ico swim-ico--sm'); ?> Gestionar Ausencias y Registro Diario</a>
    </section>
  </div>

  <?php
  // Cumpleaños hoy (Panel de Control del prototipo del Loom).
  $birthdays = [];
  try {
      $md = date('m-d', (int) strtotime($today));
      foreach ($pdo->query("SELECT id, first_name, last_name, birth_date, category FROM mod_swim_students WHERE is_active = 1 AND birth_date IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $b) {
          $ts = strtotime((string) $b['birth_date']);
          if ($ts !== false && date('m-d', $ts) === $md) {
              $b['age'] = (int) date('Y', (int) strtotime($today)) - (int) date('Y', $ts);
              $birthdays[] = $b;
          }
      }
  } catch (Throwable $e) {
      error_log('escuela_natacion panel birthdays: ' . $e->getMessage());
  }
  $pgCats = swim_categories($pdo);
  // Actividad reciente (Dashboard de Vercel): historial de acciones del módulo.
  $activity = swim_activity($pdo, 6);
  $actIcon = static function (string $type): array {
      return match (true) {
          str_starts_with($type, 'cribado') => ['filter', 'var(--sw-a-500)'],
          str_starts_with($type, 'playoff') => ['database', 'var(--sw-g-500)'],
          str_starts_with($type, 'horario') || str_starts_with($type, 'profesor') || $type === 'disponibilidad_semana' => ['calendar', 'var(--sw-a-500)'],
          str_starts_with($type, 'reasign') || str_starts_with($type, 'apoyo') || $type === 'lista_espera' => ['refresh', 'var(--sw-y-500)'],
          str_starts_with($type, 'ausencia') || $type === 'parte_asistencia' => ['clipboard', 'var(--sw-r-500)'],
          str_starts_with($type, 'pago') || $type === 'mensualidades' => ['euro', 'var(--sw-g-600)'],
          str_starts_with($type, 'inscripcion') || str_starts_with($type, 'alumno') || str_starts_with($type, 'curso') => ['user-plus', 'var(--sw-a-500)'],
          default => ['settings', 'var(--sw-n-500)'],
      };
  };
  $ago = static function (string $at): string {
      $diff = time() - (int) strtotime($at);
      return match (true) {
          $diff < 60 => 'ahora',
          $diff < 3600 => 'hace ' . intdiv($diff, 60) . ' min',
          $diff < 86400 => 'hace ' . intdiv($diff, 3600) . ' h',
          $diff < 172800 => 'ayer',
          default => date('d/m/Y H:i', (int) strtotime($at)),
      };
  };
  ?>
  <!-- Resumen Ejecutivo (Dashboard de Vercel) -->
  <section class="swim-pg-exec" aria-labelledby="pg-exec-title">
    <div class="swim-pg-exec__head">
      <div>
        <h3 id="pg-exec-title">Resumen Ejecutivo</h3>
        <p>Visión rápida del estado operativo de la escuela.</p>
      </div>
      <span class="swim-pg-exec__upd">Última actualización: hoy</span>
    </div>
    <div class="swim-pg-exec__kpis">
      <a class="swim-pg-vk" <?php echo swim_nav_attrs($url['diario']); ?>>
        <span class="swim-pg-vk__l">Profesores en turno</span>
        <span class="swim-pg-vk__v"><?php echo (int) $exec['teachers']; ?></span>
        <span class="swim-pg-vk__s<?php echo $exec['teachers_absent'] > 0 ? ' is-warn' : ''; ?>"><?php echo $exec['closed'] !== null ? 'Hoy es día no lectivo: ' . s((string) $exec['closed']) : ($exec['teachers_absent'] > 0 ? (int) $exec['teachers_absent'] . ' ausente' . ($exec['teachers_absent'] === 1 ? '' : 's') . ' hoy' : 'Hoy, sin ausencias'); ?></span>
        <span class="swim-pg-vk__ico"><?php echo swim_icon('graduation'); ?></span>
      </a>
      <a class="swim-pg-vk" <?php echo swim_nav_attrs($url['diario']); ?>>
        <span class="swim-pg-vk__l">Clases pendientes hoy</span>
        <span class="swim-pg-vk__v"><?php echo (int) $exec['pendientes']; ?></span>
        <span class="swim-pg-vk__s">Por pasar lista · <?php echo (int) $kpi['clases_hoy']; ?> clases con alumnos hoy</span>
        <span class="swim-pg-vk__ico"><?php echo swim_icon('clock'); ?></span>
      </a>
    </div>
    <div class="swim-pg-exec__grid">
      <div class="swim-pg-chart" aria-label="Crecimiento de alumnos · Altas vs bajas">
        <div class="swim-pg-chart__head">
          <div><h4>Crecimiento de alumnos</h4><p>Altas vs bajas · últimos 6 meses</p></div>
          <span class="swim-pg-chart__meta">+<?php echo (int) $growthTot['altas']; ?> / −<?php echo (int) $growthTot['bajas']; ?></span>
        </div>
        <?php echo swim_pg_bars_svg($growth, [['key' => 'altas', 'label' => 'Altas', 'color' => 'var(--sw-a-600)'], ['key' => 'bajas', 'label' => 'Bajas', 'color' => 'var(--sw-r-600)']], 'Crecimiento de alumnos · Altas vs bajas por mes'); ?>
        <div class="swim-pg-chart__legend"><span><i style="background:var(--sw-a-600)"></i>Altas (inscripciones)</span><span><i style="background:var(--sw-r-600)"></i>Bajas</span></div>
        <details class="swim-pg-chart__table"><summary>Ver datos</summary><table class="swim-table"><thead><tr><th>Mes</th><th>Altas</th><th>Bajas</th></tr></thead><tbody><?php foreach ($growth as $g): ?><tr><td><?php echo s($g['label'] . ' ' . substr($g['month'], 0, 4)); ?></td><td><?php echo (int) $g['altas']; ?></td><td><?php echo (int) $g['bajas']; ?></td></tr><?php endforeach; ?></tbody></table></details>
      </div>
      <div class="swim-pg-chart" aria-label="Asistencia semanal · Asistencias registradas">
        <div class="swim-pg-chart__head">
          <div><h4>Asistencia semanal</h4><p>Asistencias registradas · últimas 8 semanas</p></div>
          <span class="swim-pg-chart__meta"><?php echo (int) $weeklyTot; ?></span>
        </div>
        <?php echo swim_pg_bars_svg(array_map(static fn($w) => ['label' => $w['label'], 'count' => $w['count']], $weekly), [['key' => 'count', 'label' => 'Asistencias', 'color' => 'var(--sw-a-600)']], 'Asistencia semanal · Asistencias registradas por semana'); ?>
        <div class="swim-pg-chart__legend"><span class="swim-muted">Presentes y retrasos por semana (lunes a domingo)</span></div>
        <details class="swim-pg-chart__table"><summary>Ver datos</summary><table class="swim-table"><thead><tr><th>Semana del</th><th>Asistencias</th></tr></thead><tbody><?php foreach ($weekly as $w): ?><tr><td><?php echo s(date('d/m/Y', (int) strtotime($w['week']))); ?></td><td><?php echo (int) $w['count']; ?></td></tr><?php endforeach; ?></tbody></table></details>
      </div>
      <div class="swim-pg-chart">
        <div class="swim-pg-chart__head">
          <div><h4>Actividad reciente</h4><p>Cribado, horario, asistencia, apoyos, DB y cobros</p></div>
          <span class="swim-pg-chart__meta swim-pg-chart__meta--plain">Últimos movimientos</span>
        </div>
        <?php if ($activity === []): ?>
          <div class="swim-empty">Todavía no hay actividad registrada.</div>
        <?php else: ?>
          <ul class="swim-pg-act">
            <?php foreach ($activity as $a): [$ico, $col] = $actIcon($a['event_type']); ?>
              <li>
                <span class="swim-pg-act__ico" style="color:<?php echo s($col); ?>;background:color-mix(in srgb, <?php echo s($col); ?> 12%, var(--sw-card))"><?php echo swim_icon($ico); ?></span>
                <div class="swim-grow">
                  <div class="swim-pg-act__m"><?php echo s($a['message']); ?></div>
                  <div class="swim-pg-act__w"><?php echo s($ago($a['created_at'])); ?><?php echo $a['user'] !== '' ? ' · ' . s($a['user']) : ''; ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <div class="swim-pg-duo">
    <!-- Alumnos con Ausencias (prototipo bolt) -->
    <section class="swim-pg-panel swim-pg-abs">
      <div class="swim-pg-phead">
        <div>
          <h4><?php echo swim_pg_icon('user-x', 'swim-ico swim-pg-orange'); ?> Alumnos con Ausencias</h4>
          <p>Alumnos con 2 o más faltas recientes (ausente o justificada, últimos 30 días)</p>
        </div>
        <a class="swim-pg-link" <?php echo swim_nav_attrs($url['ranking']); ?>>Ver ranking completo</a>
      </div>
      <?php if ($absentees === []): ?>
        <p class="swim-pg-abs__none">No hay alumnos con ausencias significativas</p>
      <?php else: ?>
        <div class="swim-pg-list">
          <?php foreach (array_slice($absentees, 0, 8) as $ab): ?>
            <div class="swim-pg-abs__row">
              <div class="swim-grow">
                <p class="swim-pg-abs__n"><?php echo s($ab['name']); ?></p>
                <p class="swim-pg-abs__s"><?php echo s($ab['category']); ?> • <?php echo s($ab['teacher'] !== '' ? $ab['teacher'] : 'Sin profesor asignado'); ?></p>
              </div>
              <span class="swim-pg-abs__pill"><?php echo (int) $ab['n']; ?> faltas</span>
            </div>
          <?php endforeach; ?>
          <?php if (count($absentees) > 8): ?><p class="swim-pg-more">+<?php echo count($absentees) - 8; ?> alumnos más en el <a <?php echo swim_nav_attrs($url['ranking']); ?>>ranking completo</a>.</p><?php endif; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="swim-pg-panel">
      <div class="swim-pg-phead">
        <div>
          <h4><?php echo swim_icon('star', 'swim-ico swim-pg-pink'); ?> Cumpleaños Hoy</h4>
          <p>Celebra con ellos en la piscina</p>
        </div>
      </div>
      <?php if ($birthdays === []): ?>
        <p class="swim-pg-abs__none">No hay cumpleaños hoy</p>
      <?php else: ?>
        <div class="swim-pg-list">
          <?php foreach ($birthdays as $b): ?>
            <div class="swim-card swim-card--tight swim-row">
              <span class="swim-avatar swim-avatar--sm" style="--av:var(--sw-r-500)"><?php echo s(swim_initials(trim($b['first_name'] . ' ' . $b['last_name']))); ?></span>
              <div class="swim-grow"><div class="swim-bold">🎂 <?php echo s(trim($b['first_name'] . ' ' . $b['last_name'])); ?></div><div class="swim-xs swim-muted">Cumple <?php echo (int) $b['age']; ?> años</div></div>
              <?php echo swim_category_chip($pgCats, (string) $b['category']); ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- MODAL: Sincronizador Base de Datos Playoff -->
<div class="swim-modal hidden" data-swim-modal="pg-sync" role="dialog" aria-modal="true" aria-labelledby="pg-sync-title">
  <div class="swim-pg-mbox">
    <div class="swim-pg-mhead">
      <div class="swim-row">
        <span class="swim-pg-mico"><?php echo swim_icon('database'); ?></span>
        <div>
          <h3 id="pg-sync-title">Sincronizador DB</h3>
          <p>Proceso automático de Cribado e Impacto de Cambios</p>
        </div>
      </div>
      <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
    </div>
    <div class="swim-pg-mbody">
      <div class="swim-pg-status">
        <p class="swim-bold">Estado Conexión DB:</p>
        <?php if ($lastSync): ?>
          <p class="swim-pg-status__ok"><?php echo swim_pg_icon('circle', 'swim-pg-dotico'); ?> Sincronizado el <?php echo s($syncWhen); ?> · <?php echo s((string) $lastSync['file_name']); ?> (+<?php echo (int) $lastSync['altas']; ?> / −<?php echo (int) $lastSync['bajas']; ?> / <?php echo (int) $lastSync['cambios']; ?> cambios)</p>
        <?php else: ?>
          <p class="swim-pg-status__warn"><?php echo swim_pg_icon('circle', 'swim-pg-dotico'); ?> Sin sincronizar todavía</p>
        <?php endif; ?>
        <p class="swim-pg-status__hint">La DB es externa: exporta desde la DB el listado de alumnos en Excel o CSV y súbelo aquí.</p>
      </div>
      <?php if ($canEdit): ?>
        <form hx-boost="false" class="swim-pg-upload" data-pg-upload>
          <label class="swim-pg-drop" data-pg-drop>
            <input type="file" name="file" accept=".xlsx,.csv,.txt,.json,.xml" data-pg-file>
            <?php echo swim_icon('upload', 'swim-ico swim-ico--lg'); ?>
            <span class="swim-pg-drop__t" data-pg-fname>Arrastra aquí el fichero exportado de la DB</span>
            <span class="swim-pg-drop__s">o pulsa para elegirlo · .xlsx, .csv, .json o .xml</span>
          </label>
          <div class="swim-pg-uprow">
            <div class="swim-grow">
              <label class="<?php echo s(swim_label_classes()); ?>" for="pg-period">Periodo destino</label>
              <select id="pg-period" name="period_id" class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
                <?php foreach ($periods as $p): ?>
                  <option value="<?php echo (int) $p['id']; ?>"<?php echo $period && $p['id'] === $period['id'] ? ' selected' : ''; ?>><?php echo s($p['name'] . ' (' . ($p['kind'] === 'intensivo' ? 'intensivo' : 'curso') . ')'); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button type="submit" class="swim-pg-btn swim-pg-btn--dark" data-pg-analyze><?php echo swim_icon('search', 'swim-ico swim-ico--sm'); ?> Analizar fichero</button>
          </div>
          <label class="swim-pg-full"><input type="checkbox" name="mode" value="completo" data-pg-mode> <span><b>Listado completo</b>: el fichero trae todos los alumnos del periodo, así que los que tengan referencia de la DB y no aparezcan se darán de <b>baja</b> (se cierran sus clases desde hoy).</span></label>
        </form>
      <?php else: ?>
        <p class="swim-muted swim-small">No tienes permiso para sincronizar con la DB.</p>
      <?php endif; ?>
      <div class="swim-pg-changes" data-pg-summary></div>
      <div class="swim-pg-resultbox" data-pg-result></div>
    </div>
    <div class="swim-pg-mfoot">
      <button type="button" class="swim-pg-btn swim-pg-btn--soft" data-swim-close>Cerrar</button>
      <?php if ($canEdit): ?>
        <button type="button" class="swim-pg-btn swim-pg-btn--blue" data-pg-apply disabled><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm'); ?> Ejecutar Sincronización &amp; Cribado</button>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($canEdit): ?>
<!-- MODAL: Reasignar hueco -->
<div class="swim-modal hidden" data-swim-modal="pg-reassign" role="dialog" aria-modal="true" aria-labelledby="pg-reassign-title">
  <form hx-boost="false" class="swim-pg-mbox swim-pg-mbox--sm" data-pg-reassign-form>
    <div class="swim-pg-mhead">
      <div class="swim-row">
        <span class="swim-pg-mico swim-pg-mico--emerald"><?php echo swim_pg_icon('swap'); ?></span>
        <div>
          <h3 id="pg-reassign-title">Reasignar hueco disponible</h3>
          <p data-pg-rinfo></p>
        </div>
      </div>
      <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
    </div>
    <div class="swim-pg-mbody">
      <div>
        <span class="<?php echo s(swim_label_classes()); ?>">Tipo de reasignación</span>
        <div class="swim-seg" data-pg-kind>
          <button type="button" class="swim-seg__b is-active" data-kind="apoyo"><?php echo swim_icon('hand', 'swim-ico swim-ico--sm'); ?> Clase de apoyo</button>
          <button type="button" class="swim-seg__b" data-kind="cambio_puntual"><?php echo swim_pg_icon('swap', 'swim-ico swim-ico--sm'); ?> Cambio puntual</button>
        </div>
      </div>
      <div>
        <label class="<?php echo s(swim_label_classes()); ?>" for="pg-rstudent">Alumno</label>
        <select id="pg-rstudent" class="<?php echo s(swim_field_classes('select', 'sm')); ?>" data-pg-rstudent required></select>
        <p class="swim-pg-help" data-pg-rhelp></p>
      </div>
    </div>
    <div class="swim-pg-mfoot">
      <button type="button" class="swim-pg-btn swim-pg-btn--soft" data-swim-close>Cancelar</button>
      <button type="submit" class="swim-pg-btn swim-pg-btn--emerald"><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Reasignar</button>
    </div>
  </form>
</div>

<!-- MODAL: Avisar ausencia -->
<div class="swim-modal hidden" data-swim-modal="pg-notice" role="dialog" aria-modal="true" aria-labelledby="pg-notice-title">
  <form hx-boost="false" class="swim-pg-mbox swim-pg-mbox--sm" data-pg-notice-form>
    <div class="swim-pg-mhead">
      <div class="swim-row">
        <span class="swim-pg-mico swim-pg-mico--amber"><?php echo swim_pg_icon('user-x'); ?></span>
        <div>
          <h3 id="pg-notice-title">Avisar ausencia</h3>
          <p>La no asistencia avisada deja la plaza disponible en el horario de ese día</p>
        </div>
      </div>
      <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
    </div>
    <div class="swim-pg-mbody">
      <div>
        <label class="<?php echo s(swim_label_classes()); ?>" for="pg-nfilter">Alumno</label>
        <input id="pg-nfilter" type="search" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Filtrar por nombre o código..." data-pg-nfilter autocomplete="off">
        <select class="<?php echo s(swim_field_classes('select', 'sm')); ?> swim-pg-mt" size="6" data-pg-nstudent aria-label="Alumno" required></select>
      </div>
      <div class="swim-form swim-form-2">
        <div>
          <label class="<?php echo s(swim_label_classes()); ?>" for="pg-nfrom">Desde</label>
          <input id="pg-nfrom" type="date" name="date_from" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" value="<?php echo s($today); ?>" required>
        </div>
        <div>
          <label class="<?php echo s(swim_label_classes()); ?>" for="pg-nto">Hasta (opcional)</label>
          <input id="pg-nto" type="date" name="date_to" class="<?php echo s(swim_field_classes('text', 'sm')); ?>">
        </div>
      </div>
      <div>
        <label class="<?php echo s(swim_label_classes()); ?>" for="pg-nnotes">Nota</label>
        <textarea id="pg-nnotes" name="notes" rows="2" maxlength="500" class="<?php echo s(swim_field_classes('textarea', 'sm')); ?>" placeholder="Ej.: avisa la madre por teléfono"></textarea>
      </div>
    </div>
    <div class="swim-pg-mfoot">
      <button type="button" class="swim-pg-btn swim-pg-btn--soft" data-swim-close>Cancelar</button>
      <button type="submit" class="swim-pg-btn swim-pg-btn--amber"><?php echo swim_pg_icon('user-x', 'swim-ico swim-ico--sm'); ?> Registrar aviso</button>
    </div>
  </form>
</div>
<?php endif; ?>

<style>
<?php echo swim_pg_strip_css($S); ?>
<?php echo $S; ?> .swim-pg-main{max-width:80rem;margin:0 auto;padding:24px 8px 8px;display:flex;flex-direction:column;gap:24px}
<?php echo $S; ?> .swim-pg-hero{position:relative;overflow:hidden;background:linear-gradient(90deg,var(--sw-n-900) 0%,var(--sw-a-950) 50%,var(--sw-n-900) 100%);color:var(--sw-on);padding:24px;border-radius:16px;border:1px solid var(--sw-n-800);box-shadow:0 20px 25px -5px rgba(0,0,0,.1),0 8px 10px -6px rgba(0,0,0,.1)}
<?php echo $S; ?> .swim-pg-hero__mark{position:absolute;right:40px;top:0;bottom:0;display:flex;align-items:center;opacity:.1;pointer-events:none}
<?php echo $S; ?> .swim-pg-hero__markico{width:128px;height:128px}
<?php echo $S; ?> .swim-pg-hero__in{position:relative;z-index:1}
<?php echo $S; ?> .swim-pg-flow{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:8px}
<?php echo $S; ?> .swim-pg-pill{display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:500;line-height:16px}
<?php echo $S; ?> .swim-pg-pill--db{padding:2px 10px;border-radius:8px;font-weight:700;background:color-mix(in srgb,var(--sw-g-500) 20%,transparent);border:1px solid color-mix(in srgb,var(--sw-g-400) 30%,transparent);color:var(--sw-g-300)}
<?php echo $S; ?> .swim-pg-pill--blue{background:color-mix(in srgb,var(--sw-a-500) 20%,transparent);color:var(--sw-a-300)}
<?php echo $S; ?> .swim-pg-pill--amber{background:color-mix(in srgb,var(--sw-y-400) 20%,transparent);color:var(--sw-y-200)}
<?php echo $S; ?> .swim-pg-pill--purple{background:color-mix(in srgb,var(--sw-a-500) 20%,transparent);color:var(--sw-a-300)}
<?php echo $S; ?> .swim-pg-arrow{color:var(--sw-n-400);font-size:12px}
<?php echo $S; ?> .swim-pg-h2{font-size:24px;line-height:32px;font-weight:900;letter-spacing:-.025em;color:var(--sw-on);margin:0}
<?php echo $S; ?> .swim-pg-lead{color:var(--sw-n-300);font-size:12px;line-height:16px;margin:4px 0 0;max-width:42rem}
<?php echo $S; ?> .swim-pg-lead strong{color:var(--sw-on)}
<?php echo $S; ?> .swim-pg-meta{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
<?php echo $S; ?> .swim-pg-meta span{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:8px;background:color-mix(in srgb,var(--sw-n-900) 55%,transparent);border:1px solid color-mix(in srgb,var(--sw-n-400) 25%,transparent);color:var(--sw-n-200);font-size:11px;font-weight:600}
<?php echo $S; ?> .swim-pg-meta em{font-style:normal;color:var(--sw-n-400);font-weight:500}
<?php echo $S; ?> .swim-pg-sechead{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:12px}
<?php echo $S; ?> .swim-pg-sechead h3{margin:0;font-size:12px;font-weight:700;color:var(--sw-n-700);text-transform:uppercase;letter-spacing:.05em;display:flex;align-items:center;gap:8px}
<?php echo $S; ?> .swim-pg-sechead h3 .swim-ico{color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-link{font-size:12px;font-weight:700;color:var(--sw-a-600);text-decoration:none;display:inline-flex;align-items:center;gap:4px;white-space:nowrap}
<?php echo $S; ?> .swim-pg-link:hover{text-decoration:underline}
<?php echo $S; ?> .swim-pg-kpis{display:grid;grid-template-columns:1fr;gap:20px}
<?php echo $S; ?> .swim-pg-kpi{display:block;position:relative;overflow:hidden;background:var(--sw-card);border-radius:16px;padding:20px;border:2px solid var(--sw-n-200);color:inherit;text-decoration:none;cursor:pointer;transition:all .2s}
<?php echo $S; ?> .swim-pg-kpi:hover{border-color:var(--sw-a-500);box-shadow:0 20px 25px -5px rgba(0,0,0,.1),0 8px 10px -6px rgba(0,0,0,.1);transform:translateY(-4px)}
<?php echo $S; ?> .swim-pg-kpi__q{position:absolute;top:-16px;right:-16px;width:96px;height:96px;background:var(--sw-a-50);border-bottom-left-radius:9999px;transition:transform .2s}
<?php echo $S; ?> .swim-pg-kpi:hover .swim-pg-kpi__q{transform:scale(1.1)}
<?php echo $S; ?> .swim-pg-kpi__in{position:relative;z-index:1;display:block}
<?php echo $S; ?> .swim-pg-kpi__head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
<?php echo $S; ?> .swim-pg-kpi__label{font-size:12px;font-weight:700;color:var(--sw-n-500);text-transform:uppercase;letter-spacing:.05em}
<?php echo $S; ?> .swim-pg-kpi__ico{width:36px;height:36px;border-radius:12px;background:var(--sw-a-100);color:var(--sw-a-600);display:grid;place-items:center;flex:none}
<?php echo $S; ?> .swim-pg-kpi__val{display:flex;align-items:baseline;flex-wrap:wrap;gap:8px;margin-top:4px}
<?php echo $S; ?> .swim-pg-kpi__val b{font-size:36px;line-height:40px;font-weight:900;color:var(--sw-n-900);letter-spacing:-.025em;font-variant-numeric:tabular-nums}
<?php echo $S; ?> .swim-pg-kpi__of{font-size:16px;font-weight:700;color:var(--sw-n-400)}
<?php echo $S; ?> .swim-pg-kpi__sub{display:block;font-size:11px;line-height:15px;color:var(--sw-n-500);margin-top:8px}
<?php echo $S; ?> .swim-pg-kpi__sub strong{color:var(--sw-y-600)}
<?php echo $S; ?> .swim-pg-kpi__foot{margin-top:16px;padding-top:12px;border-top:1px solid var(--sw-n-100);display:flex;align-items:center;justify-content:space-between;font-size:12px;font-weight:700;color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-kpi__foot>span{display:inline-flex;align-items:center;gap:4px}
<?php echo $S; ?> .swim-pg-kpi:hover .swim-pg-kpi__foot{color:var(--sw-a-700)}
<?php echo $S; ?> .swim-pg-chev{transition:transform .2s}
<?php echo $S; ?> .swim-pg-kpi:hover .swim-pg-chev{transform:translateX(4px)}
<?php echo $S; ?> .swim-pg-kpi--amber{border-color:var(--sw-y-100)}
<?php echo $S; ?> .swim-pg-kpi--amber:hover{border-color:var(--sw-y-400)}
<?php echo $S; ?> .swim-pg-kpi--amber .swim-pg-kpi__q{background:var(--sw-y-50)}
<?php echo $S; ?> .swim-pg-kpi--amber .swim-pg-kpi__label{color:var(--sw-y-600)}
<?php echo $S; ?> .swim-pg-kpi--amber .swim-pg-kpi__ico{background:var(--sw-y-50);color:var(--sw-y-500)}
<?php echo $S; ?> .swim-pg-kpi--amber .swim-pg-kpi__val b{color:var(--sw-y-500)}
<?php echo $S; ?> .swim-pg-kpi--amber .swim-pg-kpi__foot{color:var(--sw-y-600)}
<?php echo $S; ?> .swim-pg-kpi--amber:hover .swim-pg-kpi__foot{color:var(--sw-y-700)}
<?php echo $S; ?> .swim-pg-kpi--emerald:hover{border-color:var(--sw-g-500)}
<?php echo $S; ?> .swim-pg-kpi--emerald .swim-pg-kpi__q{background:var(--sw-g-50)}
<?php echo $S; ?> .swim-pg-kpi--emerald .swim-pg-kpi__ico{background:var(--sw-g-100);color:var(--sw-g-600)}
<?php echo $S; ?> .swim-pg-kpi--emerald .swim-pg-kpi__foot{color:var(--sw-g-600)}
<?php echo $S; ?> .swim-pg-kpi--emerald:hover .swim-pg-kpi__foot{color:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-badge-amber{display:inline-flex;align-items:center;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:700;background:var(--sw-y-50);color:var(--sw-y-900)}
<?php echo $S; ?> .swim-pg-badge-emerald{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;background:var(--sw-g-100);color:var(--sw-g-800)}
<?php echo $S; ?> .swim-pg-panel{background:var(--sw-card);border-radius:16px;padding:20px;border:1px solid var(--sw-n-200);box-shadow:0 1px 2px rgba(0,0,0,.05);min-width:0}
<?php echo $S; ?> .swim-pg-panel__bar{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding-bottom:12px;border-bottom:1px solid var(--sw-n-100)}
<?php echo $S; ?> .swim-pg-panel__bar h4{margin:0;font-size:12px;font-weight:700;color:var(--sw-n-800);text-transform:uppercase;letter-spacing:.05em;display:flex;align-items:center;gap:8px}
<?php echo $S; ?> .swim-pg-panel__bar h4 .swim-ico{color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-okbadge{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:700;color:var(--sw-g-600);background:var(--sw-g-50);padding:2px 8px;border-radius:4px;border:1px solid var(--sw-g-200)}
<?php echo $S; ?> .swim-pg-okbadge.is-warn{color:var(--sw-y-600);background:var(--sw-y-50);border-color:var(--sw-y-100)}
<?php echo $S; ?> .swim-pg-nodes{display:grid;grid-template-columns:1fr;gap:12px;margin-top:16px}
<?php echo $S; ?> .swim-pg-node{display:flex;flex-direction:column;align-items:center;gap:4px;padding:12px;border-radius:12px;border:1px solid var(--sw-n-200);background:var(--sw-n-50);text-align:center;cursor:pointer;text-decoration:none;color:inherit;font-family:inherit;transition:background .15s}
<?php echo $S; ?> .swim-pg-node:hover{background:var(--sw-n-100)}
<?php echo $S; ?> .swim-pg-node__ico{width:32px;height:32px;border-radius:8px;display:grid;place-items:center;background:var(--sw-a-100);color:var(--sw-a-700)}
<?php echo $S; ?> .swim-pg-node__ico--indigo{background:var(--sw-a-100);color:var(--sw-a-800)}
<?php echo $S; ?> .swim-pg-node__t{font-size:11px;font-weight:700;color:var(--sw-n-800)}
<?php echo $S; ?> .swim-pg-node__s{font-size:10px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-node__v{margin-top:2px;font-size:10px;font-weight:800;color:var(--sw-n-700);background:color-mix(in srgb,var(--sw-card) 80%,transparent);border:1px solid color-mix(in srgb,var(--sw-n-400) 35%,transparent);border-radius:999px;padding:1px 8px}
<?php echo $S; ?> .swim-pg-node--blue{background:var(--sw-a-50);border-color:var(--sw-a-200)}
<?php echo $S; ?> .swim-pg-node--blue:hover{background:var(--sw-a-100)}
<?php echo $S; ?> .swim-pg-node--blue .swim-pg-node__ico{background:var(--sw-a-600);color:var(--sw-on)}
<?php echo $S; ?> .swim-pg-node--blue .swim-pg-node__t{color:var(--sw-a-900)}
<?php echo $S; ?> .swim-pg-node--blue .swim-pg-node__s,<?php echo $S; ?> .swim-pg-node--blue .swim-pg-node__v{color:var(--sw-a-700)}
<?php echo $S; ?> .swim-pg-node--amber{background:var(--sw-y-50);border-color:var(--sw-y-100)}
<?php echo $S; ?> .swim-pg-node--amber:hover{background:var(--sw-y-50)}
<?php echo $S; ?> .swim-pg-node--amber .swim-pg-node__ico{background:var(--sw-y-400);color:var(--sw-n-900)}
<?php echo $S; ?> .swim-pg-node--amber .swim-pg-node__t{color:var(--sw-y-900)}
<?php echo $S; ?> .swim-pg-node--amber .swim-pg-node__s,<?php echo $S; ?> .swim-pg-node--amber .swim-pg-node__v{color:var(--sw-y-700)}
<?php echo $S; ?> .swim-pg-node--emerald{background:var(--sw-g-50);border-color:var(--sw-g-200)}
<?php echo $S; ?> .swim-pg-node--emerald:hover{background:var(--sw-g-100)}
<?php echo $S; ?> .swim-pg-node--emerald .swim-pg-node__ico{background:var(--sw-g-600);color:var(--sw-on)}
<?php echo $S; ?> .swim-pg-node--emerald .swim-pg-node__t{color:var(--sw-g-900)}
<?php echo $S; ?> .swim-pg-node--emerald .swim-pg-node__s,<?php echo $S; ?> .swim-pg-node--emerald .swim-pg-node__v{color:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-duo{display:grid;grid-template-columns:1fr;gap:24px}
<?php echo $S; ?> .swim-pg-col{display:flex;flex-direction:column;justify-content:space-between}
<?php echo $S; ?> .swim-pg-phead{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:16px}
<?php echo $S; ?> .swim-pg-phead h4{margin:0;font-size:14px;font-weight:700;color:var(--sw-n-800);display:flex;align-items:center;gap:8px}
<?php echo $S; ?> .swim-pg-phead p{margin:2px 0 0;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-blue{color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-amber{color:var(--sw-y-400)}
<?php echo $S; ?> .swim-pg-list{display:flex;flex-direction:column;gap:12px}
<?php echo $S; ?> .swim-pg-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px;border-radius:12px;background:var(--sw-n-50);border:1px solid var(--sw-n-200)}
<?php echo $S; ?> .swim-pg-item.is-past{opacity:.7}
<?php echo $S; ?> .swim-pg-item__l{display:flex;align-items:center;gap:12px;min-width:0}
<?php echo $S; ?> .swim-pg-bar{width:8px;height:32px;border-radius:999px;background:var(--sw-a-500);flex:none}
<?php echo $S; ?> .swim-pg-item__txt{min-width:0}
<?php echo $S; ?> .swim-pg-item__t{margin:0;font-size:12px;font-weight:700;color:var(--sw-n-800)}
<?php echo $S; ?> .swim-pg-item__s{margin:0;font-size:11px;color:var(--sw-n-500);display:flex;align-items:center;gap:4px;flex-wrap:wrap}
<?php echo $S; ?> .swim-pg-item--warn{background:var(--sw-y-50);border-color:var(--sw-y-100)}
<?php echo $S; ?> .swim-pg-item--warn .swim-pg-bar{background:var(--sw-y-400);animation:swimPgPulse 2s cubic-bezier(.4,0,.6,1) infinite}
<?php echo $S; ?> .swim-pg-item--warn .swim-pg-item__s{color:var(--sw-y-700);font-weight:600}
<?php echo $S; ?> .swim-pg-tag{font-size:10px;font-weight:700;padding:4px 8px;background:var(--sw-n-200);color:var(--sw-n-700);border-radius:8px;white-space:nowrap}
<?php echo $S; ?> .swim-pg-mini{font-size:10px;font-weight:700;padding:4px 10px;background:var(--sw-g-600);color:var(--sw-on);border-radius:8px;text-decoration:none;white-space:nowrap;box-shadow:0 1px 3px rgba(0,0,0,.15)}
<?php echo $S; ?> .swim-pg-mini:hover{background:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-more{margin:0;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-more a{color:var(--sw-a-600);font-weight:700}
<?php echo $S; ?> .swim-pg-wide{margin-top:16px;width:100%;display:flex;align-items:center;justify-content:center;gap:6px;padding:8px;background:var(--sw-n-100);color:var(--sw-n-700);font-size:12px;font-weight:700;border-radius:12px;text-decoration:none;transition:background .15s;border:1px solid transparent}
<?php echo $S; ?> .swim-pg-wide:hover{background:var(--sw-n-200)}
<?php echo $S; ?> .swim-pg-wide--amber{background:var(--sw-y-50);color:var(--sw-y-700);border-color:var(--sw-y-100)}
<?php echo $S; ?> .swim-pg-wide--amber:hover{background:var(--sw-y-50)}
<?php echo $S; ?> .swim-pg-countbadge{font-size:11px;font-weight:700;padding:2px 8px;background:var(--sw-y-50);color:var(--sw-y-700);border-radius:4px;white-space:nowrap}
<?php echo $S; ?> .swim-pg-slot{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px;background:var(--sw-y-50);border:1px solid var(--sw-y-100);border-radius:12px}
<?php echo $S; ?> .swim-pg-slot__t{margin:0;font-size:12px;font-weight:700;color:var(--sw-n-800)}
<?php echo $S; ?> .swim-pg-slot__s{margin:0;font-size:11px;color:var(--sw-y-700)}
<?php echo $S; ?> .swim-pg-when{font-size:10px;font-weight:700;color:var(--sw-y-600);background:var(--sw-y-50);border-radius:6px;padding:1px 6px;margin-left:4px;white-space:nowrap}
<?php echo $S; ?> .swim-pg-reassign{display:inline-flex;align-items:center;gap:4px;padding:6px 12px;background:var(--sw-g-600);color:var(--sw-on);border:0;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.15);white-space:nowrap;font-family:inherit}
<?php echo $S; ?> .swim-pg-reassign:hover{background:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-inline{border:0;background:none;padding:0;color:var(--sw-y-600);font-weight:700;text-decoration:underline;cursor:pointer;font-size:inherit;font-family:inherit}
<?php echo $S; ?> .swim-pg-tablewrap{overflow-x:auto}
<?php echo $S; ?> .swim-pg-mbox{background:var(--sw-card);color:var(--sw-n-800);border-radius:16px;width:100%;max-width:512px;max-height:92vh;overflow:auto;padding:24px;box-shadow:0 25px 50px -12px rgba(0,0,0,.25);display:flex;flex-direction:column;gap:16px;animation:swimSlideIn .25s cubic-bezier(.16,1,.3,1)}
<?php echo $S; ?> .swim-pg-mbox--sm{max-width:440px}
<?php echo $S; ?> .swim-pg-mhead{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-bottom:12px;border-bottom:1px solid var(--sw-n-200)}
<?php echo $S; ?> .swim-pg-mhead h3{margin:0;font-size:14px;font-weight:700;color:var(--sw-n-900)}
<?php echo $S; ?> .swim-pg-mhead p{margin:0;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-mico{width:32px;height:32px;border-radius:8px;background:var(--sw-a-600);color:var(--sw-on);display:grid;place-items:center;flex:none}
<?php echo $S; ?> .swim-pg-mico--emerald{background:var(--sw-g-600)}
<?php echo $S; ?> .swim-pg-mico--amber{background:var(--sw-y-400);color:var(--sw-n-900)}
<?php echo $S; ?> .swim-pg-mbody{display:flex;flex-direction:column;gap:12px;font-size:12px}
<?php echo $S; ?> .swim-pg-mfoot{display:flex;justify-content:flex-end;gap:8px;padding-top:12px;flex-wrap:wrap}
<?php echo $S; ?> .swim-pg-status{padding:12px;background:var(--sw-n-50);border:1px solid var(--sw-n-200);border-radius:12px}
<?php echo $S; ?> .swim-pg-status p{margin:0}
<?php echo $S; ?> .swim-pg-status .swim-bold{color:var(--sw-n-800)}
<?php echo $S; ?> .swim-pg-status__ok,<?php echo $S; ?> .swim-pg-status__warn{margin-top:2px!important;font-weight:600;color:var(--sw-g-600);display:flex;align-items:center;gap:4px}
<?php echo $S; ?> .swim-pg-status__warn{color:var(--sw-y-500)}
<?php echo $S; ?> .swim-pg-status__hint{margin-top:4px!important;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-dotico{width:9px;height:9px;flex:none}
<?php echo $S; ?> .swim-pg-upload{display:flex;flex-direction:column;gap:10px}
<?php echo $S; ?> .swim-pg-drop{position:relative;display:flex;flex-direction:column;align-items:center;gap:4px;padding:16px;border:2px dashed var(--sw-n-300);border-radius:12px;background:var(--sw-card);color:var(--sw-n-500);text-align:center;cursor:pointer;transition:all .15s}
<?php echo $S; ?> .swim-pg-drop:hover,<?php echo $S; ?> .swim-pg-drop.is-over{border-color:var(--sw-a-500);background:var(--sw-a-50);color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-drop.has-file{border-style:solid;border-color:var(--sw-g-500);background:var(--sw-g-50);color:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-drop input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%}
<?php echo $S; ?> .swim-pg-drop__t{font-weight:700;color:var(--sw-n-700);font-size:12px;overflow-wrap:anywhere}
<?php echo $S; ?> .swim-pg-drop__s{font-size:11px}
<?php echo $S; ?> .swim-pg-uprow{display:flex;align-items:flex-end;gap:8px}
<?php echo $S; ?> .swim-pg-full{display:flex;align-items:flex-start;gap:8px;font-size:11px;color:var(--sw-n-600);line-height:15px;cursor:pointer}
<?php echo $S; ?> .swim-pg-full input{margin-top:2px;flex:none}
<?php echo $S; ?> .swim-pg-changes:empty,<?php echo $S; ?> .swim-pg-resultbox:empty{display:none}
<?php echo $S; ?> .swim-pg-changes{border:1px solid var(--sw-n-200);border-radius:12px;padding:12px;display:flex;flex-direction:column;gap:8px}
<?php echo $S; ?> .swim-pg-changes__t{margin:0;font-weight:700;color:var(--sw-n-700)}
<?php echo $S; ?> .swim-pg-changes__f{margin:0;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-crow{display:flex;justify-content:space-between;gap:8px;font-size:11px}
<?php echo $S; ?> .swim-pg-c-em{font-weight:700;color:var(--sw-g-600)}
<?php echo $S; ?> .swim-pg-c-ro{font-weight:700;color:var(--sw-r-600)}
<?php echo $S; ?> .swim-pg-c-am{font-weight:700;color:var(--sw-y-500)}
<?php echo $S; ?> .swim-pg-c-sl{font-weight:700;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-changes details{border-top:1px solid var(--sw-n-100);padding-top:8px}
<?php echo $S; ?> .swim-pg-changes summary{cursor:pointer;font-size:11px;font-weight:700;color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-dlist{list-style:none;margin:8px 0 0;padding:0;max-height:220px;overflow:auto;display:flex;flex-direction:column;gap:4px}
<?php echo $S; ?> .swim-pg-dlist li{display:flex;gap:8px;align-items:flex-start;font-size:11px;padding:4px 6px;border-radius:8px;background:var(--sw-n-50)}
<?php echo $S; ?> .swim-pg-dlist b{color:var(--sw-n-800)}
<?php echo $S; ?> .swim-pg-dlist small{display:block;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-k{flex:none;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;padding:2px 6px;border-radius:6px;margin-top:1px}
<?php echo $S; ?> .swim-pg-k--alta{background:var(--sw-g-100);color:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-k--baja{background:var(--sw-r-100);color:var(--sw-r-700)}
<?php echo $S; ?> .swim-pg-k--cambio{background:var(--sw-y-50);color:var(--sw-y-600)}
<?php echo $S; ?> .swim-pg-k--error{background:var(--sw-n-200);color:var(--sw-n-700)}
<?php echo $S; ?> .swim-pg-result{padding:12px;border-radius:12px;background:var(--sw-g-50);border:1px solid var(--sw-g-200);color:var(--sw-g-800);display:flex;flex-direction:column;gap:6px}
<?php echo $S; ?> .swim-pg-result p{margin:0}
<?php echo $S; ?> .swim-pg-result a{color:var(--sw-g-700);font-weight:800}
<?php echo $S; ?> .swim-pg-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:8px 16px;border-radius:12px;font-size:12px;font-weight:700;border:0;cursor:pointer;white-space:nowrap;font-family:inherit;line-height:16px;text-decoration:none}
<?php echo $S; ?> .swim-pg-btn[disabled]{opacity:.5;cursor:not-allowed}
<?php echo $S; ?> .swim-pg-btn--soft{background:var(--sw-n-100);color:var(--sw-n-600)}
<?php echo $S; ?> .swim-pg-btn--soft:hover{background:var(--sw-n-200)}
<?php echo $S; ?> .swim-pg-btn--blue{background:var(--sw-a-600);color:var(--sw-on);box-shadow:0 1px 3px rgba(0,0,0,.15)}
<?php echo $S; ?> .swim-pg-btn--blue:hover:not([disabled]){background:var(--sw-a-700)}
<?php echo $S; ?> .swim-pg-btn--dark{background:var(--sw-n-800);color:var(--sw-on);height:32px;padding:0 12px}
<?php echo $S; ?> .swim-pg-btn--emerald{background:var(--sw-g-600);color:var(--sw-on)}
<?php echo $S; ?> .swim-pg-btn--emerald:hover{background:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-btn--amber{background:var(--sw-y-400);color:var(--sw-n-900)}
<?php echo $S; ?> .swim-pg-btn--amber:hover{background:var(--sw-y-500)}
<?php echo $S; ?> .swim-pg-help{margin:6px 0 0;font-size:11px;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-mt{margin-top:6px;height:auto!important}
<?php echo $S; ?> .swim-pg-bolt__head h1{margin:0;font-size:30px;line-height:36px;font-weight:700;color:var(--sw-n-900);letter-spacing:-.01em}
<?php echo $S; ?> .swim-pg-bolt__head p{margin:4px 0 0;color:var(--sw-n-600);font-size:14px}
<?php echo $S; ?> .swim-pg-bolt__grid{display:grid;grid-template-columns:1fr;gap:24px;margin-top:20px}
<?php echo $S; ?> .swim-pg-bcard{display:flex;align-items:center;justify-content:space-between;gap:12px;border-radius:12px;padding:24px;color:var(--sw-on);text-decoration:none;box-shadow:0 10px 15px -3px rgba(0,0,0,.1),0 4px 6px -4px rgba(0,0,0,.1);transition:transform .15s,box-shadow .15s;min-width:0}
<?php echo $S; ?> .swim-pg-bcard:hover{transform:translateY(-2px);box-shadow:0 20px 25px -5px rgba(0,0,0,.12)}
<?php echo $S; ?> .swim-pg-bcard--blue{background:linear-gradient(to bottom right,var(--sw-a-500),var(--sw-a-600))}
<?php echo $S; ?> .swim-pg-bcard--green{background:linear-gradient(to bottom right,var(--sw-g-400),var(--sw-g-500))}
<?php echo $S; ?> .swim-pg-bcard--red{background:linear-gradient(to bottom right,var(--sw-r-500),var(--sw-r-600))}
<?php echo $S; ?> .swim-pg-bcard--purple{background:linear-gradient(to bottom right,var(--sw-a-500),var(--sw-a-600))}
<?php echo $S; ?> .swim-pg-bcard__txt{display:flex;flex-direction:column;min-width:0}
<?php echo $S; ?> .swim-pg-bcard__l{font-size:14px;font-weight:500;color:color-mix(in srgb,var(--sw-on) 82%,transparent)}
<?php echo $S; ?> .swim-pg-bcard__v{font-size:30px;line-height:36px;font-weight:700;margin-top:8px;font-variant-numeric:tabular-nums;white-space:nowrap}
<?php echo $S; ?> .swim-pg-bcard__s{font-size:12px;font-weight:600;color:color-mix(in srgb,var(--sw-on) 88%,transparent);margin-top:2px;line-height:15px}
<?php echo $S; ?> .swim-pg-kpi__den{display:block;margin-top:2px;font-size:12px;font-weight:700;color:var(--sw-n-600)}
<?php echo $S; ?> .swim-pg-bcard__ico{flex:none;background:color-mix(in srgb,var(--sw-card) 20%,transparent);padding:12px;border-radius:8px;display:grid;place-items:center}
<?php echo $S; ?> .swim-pg-bcard__ico .swim-ico{width:32px;height:32px}
<?php echo $S; ?> .swim-pg-diag .swim-pg-panel__bar h4 .swim-ico{color:var(--sw-a-600)}
<?php echo $S; ?> .swim-pg-diag__run{display:inline-flex;align-items:center;gap:6px;background:var(--sw-a-600);color:var(--sw-on);border-radius:999px;padding:5px 12px;font-size:12px;font-weight:700;text-decoration:none}
<?php echo $S; ?> .swim-pg-diag__run:hover{background:var(--sw-a-700)}
<?php echo $S; ?> .swim-pg-diag__box{margin-top:14px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 16px;border-radius:12px;font-size:12px;border:1px solid}
<?php echo $S; ?> .swim-pg-diag__box>span{display:flex;align-items:flex-start;gap:6px;flex-wrap:wrap;min-width:0}
<?php echo $S; ?> .swim-pg-diag__box small{flex-basis:100%;font-size:11px;opacity:.85;padding-left:20px}
<?php echo $S; ?> .swim-pg-diag__box.is-warn{background:var(--sw-y-50);border-color:var(--sw-y-400);color:var(--sw-y-700)}
<?php echo $S; ?> .swim-pg-diag__box.is-warn b{color:var(--sw-y-600)}
<?php echo $S; ?> .swim-pg-diag__box.is-ok{background:var(--sw-g-50);border-color:var(--sw-g-200);color:var(--sw-g-800)}
<?php echo $S; ?> .swim-pg-diag__go{margin-left:auto;background:var(--sw-y-400);color:var(--sw-n-900);border-radius:8px;padding:5px 12px;font-size:11px;font-weight:800;text-decoration:none;white-space:nowrap}
<?php echo $S; ?> .swim-pg-diag__go:hover{background:var(--sw-y-500)}
<?php echo $S; ?> .swim-pg-diag__go--ok{background:var(--sw-g-600);color:var(--sw-on)}
<?php echo $S; ?> .swim-pg-diag__go--ok:hover{background:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-exec__head{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;flex-wrap:wrap}
<?php echo $S; ?> .swim-pg-exec__head h3{margin:0;font-size:28px;line-height:34px;font-weight:800;letter-spacing:-.02em;color:var(--sw-n-900)}
<?php echo $S; ?> .swim-pg-exec__head p{margin:2px 0 0;font-size:14px;color:var(--sw-n-600)}
<?php echo $S; ?> .swim-pg-exec__upd{font-size:12px;font-weight:700;color:var(--sw-n-600)}
<?php echo $S; ?> .swim-pg-exec__kpis{display:grid;grid-template-columns:1fr;gap:20px;margin-top:16px}
<?php echo $S; ?> .swim-pg-vk{position:relative;display:flex;flex-direction:column;background:var(--sw-card);border:1px solid var(--sw-n-200);border-radius:16px;padding:20px;text-decoration:none;color:inherit;box-shadow:0 1px 3px color-mix(in srgb,var(--sw-n-900) 6%,transparent);transition:box-shadow .15s}
<?php echo $S; ?> .swim-pg-vk:hover{box-shadow:0 8px 20px color-mix(in srgb,var(--sw-n-900) 8%,transparent)}
<?php echo $S; ?> .swim-pg-vk__l{font-size:12px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--sw-n-600);padding-right:52px}
<?php echo $S; ?> .swim-pg-vk__v{font-size:30px;line-height:36px;font-weight:800;color:var(--sw-n-900);margin-top:10px;font-variant-numeric:tabular-nums}
<?php echo $S; ?> .swim-pg-vk__s{margin-top:8px;font-size:13px;font-weight:700;color:var(--sw-g-700)}
<?php echo $S; ?> .swim-pg-vk__s.is-warn{color:var(--sw-y-600)}
<?php echo $S; ?> .swim-pg-vk__ico{position:absolute;top:20px;right:20px;width:44px;height:44px;border-radius:14px;background:var(--sw-n-100);color:var(--sw-n-700);display:grid;place-items:center}
<?php echo $S; ?> .swim-pg-exec__grid{display:grid;grid-template-columns:1fr;gap:20px;margin-top:20px}
<?php echo $S; ?> .swim-pg-chart{background:var(--sw-card);border:1px solid var(--sw-n-200);border-radius:16px;padding:20px;min-width:0;box-shadow:0 1px 3px color-mix(in srgb,var(--sw-n-900) 6%,transparent)}
<?php echo $S; ?> .swim-pg-chart__head{display:flex;justify-content:space-between;gap:8px;align-items:flex-start;margin-bottom:12px}
<?php echo $S; ?> .swim-pg-chart__head h4{margin:0;font-size:14px;font-weight:800;color:var(--sw-n-900)}
<?php echo $S; ?> .swim-pg-chart__head p{margin:2px 0 0;font-size:12px;color:var(--sw-n-600)}
<?php echo $S; ?> .swim-pg-chart__meta{font-size:12px;font-weight:700;color:var(--sw-n-600);white-space:nowrap;font-variant-numeric:tabular-nums}
<?php echo $S; ?> .swim-pg-chart__meta--plain{color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-chart__svg{display:block;width:100%;height:auto;background:linear-gradient(var(--sw-n-50),var(--sw-n-100));border:1px solid var(--sw-n-200);border-radius:12px}
<?php echo $S; ?> .swim-pg-chart__grid{stroke:var(--sw-n-200);stroke-width:1}
<?php echo $S; ?> .swim-pg-chart__axis{stroke:var(--sw-n-400);stroke-width:1}
<?php echo $S; ?> .swim-pg-chart__tick{font-size:10px;fill:var(--sw-n-500);font-family:inherit}
<?php echo $S; ?> .swim-pg-chart__bar{transition:opacity .15s}
<?php echo $S; ?> .swim-pg-chart__svg:hover .swim-pg-chart__bar{opacity:.55}
<?php echo $S; ?> .swim-pg-chart__svg .swim-pg-chart__bar:hover{opacity:1}
<?php echo $S; ?> .swim-pg-chart__legend{display:flex;gap:14px;flex-wrap:wrap;margin-top:10px;font-size:11px;color:var(--sw-n-700);font-weight:600}
<?php echo $S; ?> .swim-pg-chart__legend span{display:inline-flex;align-items:center;gap:6px}
<?php echo $S; ?> .swim-pg-chart__legend i{width:10px;height:10px;border-radius:3px;display:inline-block}
<?php echo $S; ?> .swim-pg-chart__table{margin-top:8px;font-size:11px}
<?php echo $S; ?> .swim-pg-chart__table summary{cursor:pointer;color:var(--sw-a-600);font-weight:700}
<?php echo $S; ?> .swim-pg-act{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px}
<?php echo $S; ?> .swim-pg-act li{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border:1px solid var(--sw-n-200);border-radius:12px;background:var(--sw-n-50)}
<?php echo $S; ?> .swim-pg-act__ico{width:30px;height:30px;border-radius:10px;display:inline-grid;place-items:center;flex:none}
<?php echo $S; ?> .swim-pg-act__m{font-size:12px;font-weight:700;color:var(--sw-n-900);line-height:16px;overflow-wrap:anywhere}
<?php echo $S; ?> .swim-pg-act__w{font-size:11px;color:var(--sw-n-500);margin-top:2px}
<?php echo $S; ?> .swim-pg-orange{color:var(--sw-y-400)}
<?php echo $S; ?> .swim-pg-pink{color:var(--sw-r-500)}
<?php echo $S; ?> .swim-pg-abs__none{margin:0;font-size:13px;font-style:italic;color:var(--sw-n-500)}
<?php echo $S; ?> .swim-pg-abs__row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px;background:var(--sw-y-50);border:1px solid var(--sw-y-200);border-radius:8px}
<?php echo $S; ?> .swim-pg-abs__n{margin:0;font-weight:600;color:var(--sw-n-900);font-size:14px}
<?php echo $S; ?> .swim-pg-abs__s{margin:2px 0 0;font-size:13px;color:var(--sw-n-600)}
<?php echo $S; ?> .swim-pg-abs__pill{flex:none;background:var(--sw-y-400);color:var(--sw-on);padding:4px 12px;border-radius:999px;font-size:13px;font-weight:600;white-space:nowrap}
<?php echo $S; ?> .swim-pg-result__links{display:flex;flex-wrap:wrap;gap:14px}
<?php echo $S; ?> .swim-pg-dlist li.swim-pg-dlist__warn{background:var(--sw-y-50)}
@media (min-width:768px){<?php echo $S; ?> .swim-pg-bolt__grid{grid-template-columns:repeat(2,minmax(0,1fr))}<?php echo $S; ?> .swim-pg-exec__kpis{grid-template-columns:repeat(2,minmax(0,1fr))}<?php echo $S; ?> .swim-pg-exec__grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (min-width:1024px){<?php echo $S; ?> .swim-pg-bolt__grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (min-width:1280px){<?php echo $S; ?> .swim-pg-exec__grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:720px){<?php echo $S; ?> .swim-pg-bolt__head h1{font-size:24px;line-height:30px}<?php echo $S; ?> .swim-pg-bcard{padding:18px}<?php echo $S; ?> .swim-pg-exec__head h3{font-size:22px}<?php echo $S; ?> .swim-pg-diag__go{margin-left:0}}
@keyframes swimPgPulse{0%,100%{opacity:1}50%{opacity:.5}}
@media (min-width:768px){<?php echo $S; ?> .swim-pg-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}<?php echo $S; ?> .swim-pg-nodes{grid-template-columns:repeat(5,minmax(0,1fr))}}
@media (min-width:1024px){<?php echo $S; ?> .swim-pg-duo{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:720px){<?php echo $S; ?> .swim-pg-main{padding:16px 0 0;gap:18px}<?php echo $S; ?> .swim-pg-hero{padding:18px}<?php echo $S; ?> .swim-pg-hero__mark{right:-20px}<?php echo $S; ?> .swim-pg-h2{font-size:20px;line-height:26px}<?php echo $S; ?> .swim-pg-panel{padding:16px}<?php echo $S; ?> .swim-pg-slot,<?php echo $S; ?> .swim-pg-item{flex-wrap:wrap}<?php echo $S; ?> .swim-pg-phead{flex-wrap:wrap}<?php echo $S; ?> .swim-pg-uprow{flex-wrap:wrap}<?php echo $S; ?> .swim-pg-mbox{padding:18px}}
</style>
<script data-fragment-script="swim-panel">
(function () {
  var root = document.querySelector('[data-swim-view="panel"]'); if (!root || !window.SwimUI) return;
  var DATA = <?php echo swim_js($payload); ?>;
  var esc = SwimUI.esc;
  <?php echo swim_pg_strip_js(); ?>

  /* ── Sincronizador Playoff ── */
  var syncModal = root.querySelector('[data-swim-modal="pg-sync"]');
  var summary = root.querySelector('[data-pg-summary]');
  var resultBox = root.querySelector('[data-pg-result]');
  var applyBtn = root.querySelector('[data-pg-apply]');
  var uploadForm = root.querySelector('[data-pg-upload]');
  var fileInput = root.querySelector('[data-pg-file]');
  var drop = root.querySelector('[data-pg-drop]');
  var fname = root.querySelector('[data-pg-fname]');
  var current = null, applied = false, busy = false;
  function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
  function renderSummary(d) {
    current = d;
    var c = d.counts || {};
    var html = '<p class="swim-pg-changes__t">Cambios pendientes de cribado:</p>'
      + '<p class="swim-pg-changes__f">' + esc(d.file_name || '') + ' · ' + esc(d.period_name || '') + ' · ' + plural(d.total_rows || 0, 'fila', 'filas') + (d.mode === 'completo' ? ' · listado completo' : '') + (d.created_at ? ' · analizado ' + esc(d.created_at) : '') + '</p>'
      + '<div class="swim-pg-crow"><span>• Altas de nuevos alumnos:</span><span class="swim-pg-c-em">+' + plural(c.alta || 0, 'Alumno', 'Alumnos') + '</span></div>'
      + '<div class="swim-pg-crow"><span>• Bajas registradas:</span><span class="swim-pg-c-ro">−' + plural(c.baja || 0, 'Alumno', 'Alumnos') + '</span></div>'
      + '<div class="swim-pg-crow"><span>• Cambios de grupo/horario:</span><span class="swim-pg-c-am">' + plural(c.cambio || 0, 'Modificación', 'Modificaciones') + '</span></div>'
      + '<div class="swim-pg-crow"><span>• Sin cambios:</span><span class="swim-pg-c-sl">' + plural(c.igual || 0, 'Alumno', 'Alumnos') + '</span></div>'
      + '<div class="swim-pg-crow"><span>• Errores (filas sin nombre o repetidas):</span><span class="' + ((c.error || 0) ? 'swim-pg-c-ro' : 'swim-pg-c-sl') + '">' + plural(c.error || 0, 'Error', 'Errores') + '</span></div>'
      + (d.warnings ? '<div class="swim-pg-crow"><span>• Avisos (días no lectivos o categorías deshabilitadas):</span><span class="swim-pg-c-am">' + plural(d.warnings, 'Fila', 'Filas') + '</span></div>' : '');
    var rows = d.rows || [];
    if (rows.length) {
      var labels = { alta: 'Alta', baja: 'Baja', cambio: 'Cambio', error: 'Error' };
      html += '<details><summary>Ver detalle (' + rows.length + ')</summary><ul class="swim-pg-dlist">' + rows.map(function (r) {
        var warn = (r.warnings && r.warnings.length) ? ' swim-pg-dlist__warn' : '';
        return '<li class="' + warn + '"><span class="swim-pg-k swim-pg-k--' + esc(r.kind) + '">' + esc(labels[r.kind] || r.kind) + '</span><span><b>' + esc(r.name) + '</b>' + (r.ref ? ' <span class="swim-muted">' + esc(r.ref) + '</span>' : '') + '<small>' + esc(r.message) + '</small></span></li>';
      }).join('') + '</ul></details>';
    }
    summary.innerHTML = html;
    var pendingChanges = (c.alta || 0) + (c.baja || 0) + (c.cambio || 0);
    if (applyBtn) { applyBtn.disabled = !(d.import_id && pendingChanges > 0); }
  }
  if (DATA.pending) { renderSummary(DATA.pending); }
  function setFile(f) {
    if (!f) return;
    try { var dt = new DataTransfer(); dt.items.add(f); fileInput.files = dt.files; } catch (e) {}
    fname.textContent = f.name + ' · ' + Math.max(1, Math.round(f.size / 1024)) + ' KB';
    drop.classList.add('has-file');
  }
  if (fileInput) {
    fileInput.addEventListener('change', function () { if (fileInput.files && fileInput.files[0]) setFile(fileInput.files[0]); });
    ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]; if (f) setFile(f); });
  }
  if (uploadForm) {
    uploadForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (busy) return;
      if (!fileInput.files || !fileInput.files[0]) { SwimUI.toast('Elige el fichero exportado de la DB.', 'error'); return; }
      var fd = new FormData();
      fd.append('file', fileInput.files[0]);
      fd.append('period_id', uploadForm.querySelector('[name=period_id]').value);
      if (uploadForm.querySelector('[data-pg-mode]').checked) fd.append('mode', 'completo');
      var btn = uploadForm.querySelector('[data-pg-analyze]'); busy = true; btn.disabled = true; resultBox.innerHTML = '';
      SwimUI.post('natacion_coordinacion', 'playoff_preview', fd).then(function (r) {
        busy = false; btn.disabled = false;
        if (r && r.ok) { renderSummary(r); SwimUI.toast(r.message, 'success'); }
        else { SwimUI.toast((r && (r.error || r.message)) || 'No se pudo analizar el fichero.', 'error'); }
      });
    });
  }
  if (applyBtn) {
    applyBtn.addEventListener('click', function () {
      if (!current || !current.import_id || busy) return;
      var c = current.counts || {};
      SwimUI.confirm('Se aplicarán +' + (c.alta || 0) + ' altas, −' + (c.baja || 0) + ' bajas y ' + (c.cambio || 0) + ' cambios en ' + (current.period_name || 'el periodo') + '. Las clases afectadas se cierran desde hoy y los alumnos vuelven al Cribado.', { title: 'Ejecutar sincronización', accept: 'Ejecutar' }).then(function (ok) {
        if (!ok) return;
        busy = true; applyBtn.disabled = true;
        SwimUI.post('natacion_coordinacion', 'playoff_apply', { import_id: current.import_id }).then(function (r) {
          busy = false;
          if (r && r.ok) {
            applied = true;
            var a = r.applied || {}, cr = r.cribado || {};
            resultBox.innerHTML = '<div class="swim-pg-result"><p><b>Sincronización aplicada.</b> +' + (a.altas || 0) + ' altas, −' + (a.bajas || 0) + ' bajas, ' + (a.cambios || 0) + ' cambios (' + (a.rehorario || 0) + ' vuelven al cribado; ' + (a.franjas_cerradas || 0) + ' clases cerradas desde hoy).</p>'
              + '<p>Cribado automático: ' + (cr.assigned || 0) + ' días asignados · ' + (r.pending || 0) + ' alumnos siguen pendientes.</p>'
              + '<p class="swim-pg-result__links"><a href="' + esc(r.cribado_url) + '" data-swim-go>Revisar y confirmar en el Cribado ➔</a>'
              + (r.diario_url ? '<a href="' + esc(r.diario_url) + '" data-swim-go>Ver proyección diaria ➔</a>' : '') + '</p>'
              + ((a.bajas || 0) ? '<p class="swim-xs">Bajas por periodo: ' + (a.desactivados || 0) + ' alumno(s) desactivados por no tener otra inscripción viva.</p>' : '') + '</div>';
            SwimUI.toast(r.message, 'success');
          } else {
            applyBtn.disabled = false;
            SwimUI.toast((r && (r.error || r.message)) || 'No se pudo aplicar la sincronización.', 'error');
          }
        });
      });
    });
  }
  root.addEventListener('click', function (e) {
    if (!applied) return;
    if (e.target === syncModal || (e.target.closest('[data-swim-close]') && syncModal.contains(e.target))) { applied = false; SwimUI.reload(); }
  });
  if (DATA.openSync) { SwimUI.openModal('pg-sync'); }

  /* ── Reasignar hueco ── */
  var rForm = root.querySelector('[data-pg-reassign-form]');
  var hueco = null, kind = 'apoyo', byId = {};
  DATA.students.forEach(function (s) { byId[s.id] = s; });
  function fillStudents() {
    var sel = rForm.querySelector('[data-pg-rstudent]'); var help = rForm.querySelector('[data-pg-rhelp]');
    var exclude = {}; (hueco.exclude || []).forEach(function (id) { exclude[id] = true; });
    var catLabel = hueco.category_label || 'la categoría';
    var html = '<option value="">Elige un alumno…</option>', nProp = 0;
    if (kind === 'apoyo') {
      var props = DATA.proposalStudents.filter(function (p) { var st = byId[p.student_id]; return st && !exclude[p.student_id] && (!hueco.category || st.category === hueco.category); });
      nProp = props.length;
      if (props.length) {
        html += '<optgroup label="Propuestas de apoyo pendientes · ' + esc(catLabel) + '">' + props.map(function (p) { return '<option value="' + p.student_id + '" data-proposal="' + p.proposal_id + '">' + esc(p.name) + ' — ' + esc(p.code) + ' ' + esc(p.title) + '</option>'; }).join('') + '</optgroup>';
      }
    }
    var others = DATA.students.filter(function (s) { return !exclude[s.id] && (!hueco.category || s.category === hueco.category); });
    if (others.length) {
      html += '<optgroup label="' + (kind === 'apoyo' ? 'Otros alumnos de ' : 'Alumnos de ') + esc(catLabel) + '">' + others.map(function (s) { return '<option value="' + s.id + '">' + esc(s.name) + ' · ' + esc(s.code) + '</option>'; }).join('') + '</optgroup>';
    }
    sel.innerHTML = html;
    help.textContent = kind === 'apoyo'
      ? (nProp ? nProp + ' alumno(s) de propuestas pendientes encajan en esta clase (' + catLabel + ').' : 'No hay alumnos de propuestas pendientes de ' + catLabel + ': puedes elegir cualquier alumno de la categoría.')
      : 'El alumno deja libre su clase habitual de ese día y ocupa este hueco solo esa fecha.';
  }
  if (rForm) {
    root.addEventListener('click', function (e) {
      var b = e.target.closest('[data-pg-reassign]'); if (!b) return;
      hueco = DATA.huecos[parseInt(b.getAttribute('data-pg-reassign'), 10)]; if (!hueco) return;
      rForm.querySelector('[data-pg-rinfo]').textContent = hueco.date_label + ' · ' + hueco.teacher + ' · ' + hueco.start + '-' + hueco.end + ' · ' + hueco.category_label + ' · ' + hueco.free + ' plaza(s) libre(s)';
      fillStudents(); SwimUI.openModal('pg-reassign');
    });
    rForm.querySelector('[data-pg-kind]').addEventListener('click', function (e) {
      var b = e.target.closest('[data-kind]'); if (!b) return;
      kind = b.getAttribute('data-kind');
      rForm.querySelectorAll('[data-kind]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
      if (hueco) fillStudents();
    });
    rForm.addEventListener('submit', function (e) {
      e.preventDefault(); if (!hueco) return;
      var sel = rForm.querySelector('[data-pg-rstudent]'); var opt = sel.options[sel.selectedIndex];
      if (!sel.value) { SwimUI.toast('Elige el alumno que ocupará el hueco.', 'error'); return; }
      var data = { date: hueco.date, slot_id: hueco.slot_id, student_id: sel.value, kind: kind };
      if (kind === 'apoyo' && opt && opt.getAttribute('data-proposal')) data.proposal_id = opt.getAttribute('data-proposal');
      var btn = rForm.querySelector('[type=submit]'); btn.disabled = true;
      SwimUI.post('natacion_coordinacion', 'panel_reassign', data).then(function (r) { btn.disabled = false; if (r && r.ok) SwimUI.closeModal('pg-reassign'); SwimUI.handle(r); });
    });
  }

  /* ── Avisar ausencia ── */
  var nForm = root.querySelector('[data-pg-notice-form]');
  if (nForm) {
    var nSel = nForm.querySelector('[data-pg-nstudent]'); var nFilter = nForm.querySelector('[data-pg-nfilter]');
    var fold = function (v) { return String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    var fillN = function () {
      var q = fold(nFilter.value.trim()); var keep = nSel.value;
      var list = DATA.students.filter(function (s) { return !q || fold(s.name + ' ' + s.code).indexOf(q) >= 0; }).slice(0, 300);
      nSel.innerHTML = list.map(function (s) { return '<option value="' + s.id + '"' + (String(s.id) === keep ? ' selected' : '') + '>' + esc(s.name) + ' · ' + esc(s.code) + ' · ' + esc(DATA.categories[s.category] || s.category) + '</option>'; }).join('');
      if (list.length === 1 || (list.length && nSel.selectedIndex < 0)) nSel.selectedIndex = 0;
    };
    fillN();
    nFilter.addEventListener('input', SwimUI.debounce(fillN, 150));
    nForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!nSel.value) { SwimUI.toast('Elige el alumno.', 'error'); return; }
      var from = nForm.querySelector('[name=date_from]').value, to = nForm.querySelector('[name=date_to]').value;
      if (!from) { SwimUI.toast('Indica la fecha de la ausencia.', 'error'); return; }
      if (to && to < from) { SwimUI.toast('La fecha «hasta» no puede ser anterior a «desde».', 'error'); return; }
      var btn = nForm.querySelector('[type=submit]'); btn.disabled = true;
      SwimUI.post('natacion_coordinacion', 'panel_notice', { student_id: nSel.value, date_from: from, date_to: to, notes: nForm.querySelector('[name=notes]').value }).then(function (r) { btn.disabled = false; if (r && r.ok) SwimUI.closeModal('pg-notice'); SwimUI.handle(r); });
    });
  }
})();
</script>
</div>
