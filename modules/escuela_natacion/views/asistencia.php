<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/asistencia.php — «Control de asistencia» (natacion_asistencia)
// Réplica del prototipo «Control de Asistencia y Gestión de Alumnos»: las 5 entradas de su barra lateral
// son pestañas (?tab=panel|ranking|toma|qr|bd). Datos reales del periodo vigente; la asistencia sale
// de mod_swim_daily_marks. Faltas = marcas 'ausente'; asistencias = presente + retraso.

declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/asistencia_helpers.php';

$pdo = swim_as_pdo($pdo ?? null);
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$swimGroup = isset($current_group_id) ? (int) $current_group_id : null;
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, $swimGroup);
$canEdit = swim_can('natacion_asistencia.editar', $gestor_modulos ?? null, $swimGroup);

$asTabs = [
    'panel' => ['Panel Resumen', 'panel'],
    'ranking' => ['Ranking Faltas', 'ranking'],
    'toma' => ['Toma Asistencia', 'calendar'],
    'qr' => ['Lector / Pases QR', 'qr'],
    'bd' => ['Alumnos', 'users'],
];
$tab = (string) ($_GET['tab'] ?? 'panel');
if (!isset($asTabs[$tab])) {
    $tab = 'panel';
}
$today = swim_today();
$date = swim_valid_date((string) ($_GET['date'] ?? '')) ?? $today;
$slotSel = max(0, (int) ($_GET['slot'] ?? 0));
$qrMode = ($_GET['mode'] ?? '') === 'carnet' ? 'carnet' : 'scan';
$dayNames = swim_days();
$payLabels = ['pagado' => 'Pagado', 'pendiente' => 'Pendiente', 'fallido' => 'Vencido', 'validacion' => 'Validación pendiente'];
$payClasses = ['pagado' => 'swim-as-pill--emerald', 'pendiente' => 'swim-as-pill--amber', 'fallido' => 'swim-as-pill--rose', 'validacion' => 'swim-as-pill--blue'];
$statusLabels = swim_mark_statuses();

$period = null;
$periods = [];
$categories = [];
$teachers = [];
$students = [];
$kpi = ['total' => 0, 'alertas' => 0, 'faltas' => 0, 'pagos' => 0];
$monthTop = [];
$alerts = [];
$upcoming = [];
$upcomingTotal = 0;
$proj = null;
$classOptions = [];
$tomaRows = [];
$todayRows = [];
$todaySessions = [];
$recentIn = [];
$loadError = false;

$icon = static function (string $name, string $cls = 'swim-ico'): string {
    static $extra = [
        'panel' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'ranking' => '<path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10m-6 0a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2m0 0V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-2a2 2 0 0 1-2-2z"/>',
        'whatsapp' => '',
    ];
    if (isset($extra[$name]) && $extra[$name] !== '') {
        return '<svg class="' . s($cls) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $extra[$name] . '</svg>';
    }
    return swim_icon($name, $cls);
};
$waIcon = '<svg class="swim-ico" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M.057 24l1.687-6.163A11.867 11.867 0 0 1 .157 11.89C.16 5.335 5.495 0 12.05 0a11.82 11.82 0 0 1 8.413 3.488 11.82 11.82 0 0 1 3.48 8.414c-.003 6.557-5.338 11.892-11.893 11.892a11.9 11.9 0 0 1-5.688-1.448L.057 24zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>';

try {
    if (!$pdo) {
        throw new RuntimeException('Sin conexión PDO');
    }
    $periods = swim_periods($pdo);
    $period = swim_as_period($pdo);
    if ($period) {
        $pid = (int) $period['id'];
        $categories = swim_categories($pdo, $pid);
        foreach (swim_period_teachers($pdo, $pid) as $t) {
            $teachers[$t['user_id']] = $t;
        }
        $refDate = swim_reference_date($period);
        $ids = swim_as_period_student_ids($pdo, $pid);
        $brief = swim_students_brief($pdo, $ids, $canSensitive);
        $slotsBy = swim_as_student_slots($pdo, $pid, $refDate);
        $stats = swim_as_mark_stats($pdo, $pid, $today);
        $monthStats = swim_as_mark_stats($pdo, $pid, $today, date('Y-m-01', strtotime($today)));
        $follow = swim_as_followups($pdo, $pid);
        $req = [];
        foreach (array_chunk($ids, 400) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            foreach ($pdo->query("SELECT id, requested_days_json, requested_time_start, requested_time_end FROM mod_swim_students WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $req[(int) $r['id']] = $r;
            }
        }
        foreach ($ids as $sid) {
            if (!isset($brief[$sid])) {
                continue;
            }
            $b = $brief[$sid];
            $slots = $slotsBy[$sid] ?? [];
            $tNames = [];
            foreach ($slots as $sl) {
                $tn = $teachers[$sl['teacher_user_id']]['name'] ?? ('Profesor #' . $sl['teacher_user_id']);
                $tNames[$sl['teacher_user_id']] = $tn;
            }
            $st = $stats[$sid] ?? [];
            $contact = $canSensitive ? ($b['contacts'][0] ?? null) : null;
            $fu = $follow[$sid] ?? ['called' => false, 'called_at' => null, 'notes' => ''];
            $days = swim_json_decode((string) ($req[$sid]['requested_days_json'] ?? ''), []);
            $students[$sid] = [
                'id' => $sid,
                'code' => $b['code'],
                'first_name' => $b['first_name'],
                'last_name' => $b['last_name'],
                'name' => $b['name'],
                'initials' => swim_initials($b['name']),
                'category' => $b['category'],
                'category_label' => swim_category_label($categories, $b['category']),
                'payment' => in_array($b['payment_status'], ['pagado', 'pendiente', 'fallido', 'validacion'], true) ? $b['payment_status'] : 'pendiente',
                'faltas' => (int) ($st['ausente'] ?? 0),
                'faltas_mes' => (int) ($monthStats[$sid]['ausente'] ?? 0),
                'asistencias' => (int) ($st['presente'] ?? 0) + (int) ($st['retraso'] ?? 0),
                'justificadas' => (int) ($st['justificado'] ?? 0),
                'avisadas' => (int) ($st['avisada'] ?? 0),
                'called' => (bool) $fu['called'],
                'called_at' => $canSensitive ? $fu['called_at'] : null,
                'call_notes' => $canSensitive ? $fu['notes'] : '',
                'teacher_ids' => array_keys($tNames),
                'teachers' => $tNames !== [] ? implode(', ', $tNames) : 'Sin profesor',
                'schedule' => swim_as_schedule_label($slots),
                'has_slots' => $slots !== [],
                'phone' => $contact['phone'] ?? '',
                'tutor' => $contact['name'] ?? '',
                'email' => $contact['email'] ?? '',
                'has_need' => $b['has_special_need'],
                'need' => $canSensitive ? $b['special_need'] : '',
                'days' => is_array($days) ? array_values(array_filter(array_map('strval', $days), static fn($d) => isset($dayNames[$d]))) : [],
                'time_start' => substr((string) ($req[$sid]['requested_time_start'] ?? ''), 0, 5),
                'time_end' => substr((string) ($req[$sid]['requested_time_end'] ?? ''), 0, 5),
            ];
        }
        $kpi['total'] = count($students);
        foreach ($students as $s) {
            $kpi['faltas'] += $s['faltas'];
            if ($s['faltas'] >= 3 && !$s['called']) {
                $kpi['alertas']++;
            }
            if ($s['payment'] !== 'pagado') {
                $kpi['pagos']++;
            }
        }
        // Como el prototipo: los 4 con más faltas TOTALES del periodo (aunque sean 0).
        $monthTop = array_values($students);
        usort($monthTop, static fn($a, $b) => [$b['faltas'], $a['called'] ? 1 : 0, $a['name']] <=> [$a['faltas'], $b['called'] ? 1 : 0, $b['name']]);
        $monthTop = array_slice($monthTop, 0, 4);
        $alerts = swim_as_alerts($pdo, $pid, $today);

        // Ausencias avisadas próximas (plazas liberadas en el horario de uso diario).
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_daily_marks m INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id WHERE m.status = 'avisada' AND m.mark_date >= :d AND cs.period_id = :p");
        $cnt->execute([':d' => $today, ':p' => $pid]);
        $upcomingTotal = (int) $cnt->fetchColumn();
        $up = $pdo->prepare("SELECT m.mark_date, m.student_id, m.notes, cs.start_time, cs.end_time, cs.teacher_user_id, cs.category_code FROM mod_swim_daily_marks m INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id WHERE m.status = 'avisada' AND m.mark_date >= :d AND cs.period_id = :p ORDER BY m.mark_date, cs.start_time, m.id LIMIT 8");
        $up->execute([':d' => $today, ':p' => $pid]);
        $upcoming = $up->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // Toma de asistencia (fecha elegida) y lista «tocar para asistencia directa» (hoy).
    $buildRows = static function (array $projection, int $onlySlot) use ($pdo, $canSensitive, &$students, $categories, $teachers): array {
        $rows = [];
        $options = [];
        $need = [];
        foreach ($projection['teachers'] as $col) {
            foreach ($col['slots'] as $slot) {
                foreach ($slot['regular'] as $r) {
                    $need[] = $r['student_id'];
                }
                foreach ($slot['extras'] as $x) {
                    $need[] = $x['student_id'];
                }
            }
        }
        $missing = array_values(array_filter(array_unique($need), static fn($id) => !isset($students[$id])));
        $extraBrief = $missing ? swim_students_brief($pdo, $missing, $canSensitive) : [];
        $cats = $categories ?: swim_categories($pdo, $projection['period']['id'] ?? null);
        foreach ($projection['teachers'] as $col) {
            $t = $col['teacher'];
            foreach ($col['slots'] as $slot) {
                if ($slot['regular'] === [] && $slot['extras'] === []) {
                    continue;
                }
                $catLabel = swim_category_label($cats, $slot['category_code']);
                $hours = substr((string) $slot['start_time'], 0, 5) . '-' . substr((string) $slot['end_time'], 0, 5);
                $options[] = ['id' => (int) $slot['id'], 'label' => $t['name'] . ' · ' . $hours . ' · ' . $catLabel, 'start' => $hours];
                if ($onlySlot > 0 && (int) $slot['id'] !== $onlySlot) {
                    continue;
                }
                $group = ['slot_id' => (int) $slot['id'], 'teacher' => $t['name'], 'color' => $t['color'], 'hours' => $hours, 'category' => $slot['category_code'], 'category_label' => $catLabel, 'absent' => (bool) $col['absent'], 'capacity' => (int) $slot['capacity'], 'free' => (int) $slot['free'], 'items' => []];
                $mk = static function (int $sid, string $status, ?string $kind) use ($students, $extraBrief): array {
                    $s = $students[$sid] ?? null;
                    $b = $extraBrief[$sid] ?? null;
                    return [
                        'student_id' => $sid,
                        'name' => $s['name'] ?? ($b['name'] ?? ('Alumno #' . $sid)),
                        'code' => $s['code'] ?? ($b['code'] ?? ''),
                        'phone' => $s['phone'] ?? ((($b['contacts'][0]['phone'] ?? '')) ?: ''),
                        'has_need' => (bool) ($s['has_need'] ?? ($b['has_special_need'] ?? false)),
                        'need' => $s['need'] ?? ($b['special_need'] ?? ''),
                        'status' => $status,
                        'extra' => $kind,
                    ];
                };
                foreach ($slot['regular'] as $r) {
                    $group['items'][] = $mk((int) $r['student_id'], (string) $r['status'], null);
                }
                foreach ($slot['extras'] as $x) {
                    $group['items'][] = $mk((int) $x['student_id'], (string) $x['status'], (string) $x['kind']);
                }
                $rows[] = $group;
            }
        }
        usort($options, static fn($a, $b) => [$a['start'], $a['label']] <=> [$b['start'], $b['label']]);
        usort($rows, static fn($a, $b) => [$a['hours'], $a['teacher']] <=> [$b['hours'], $b['teacher']]);
        return [$rows, $options];
    };
    if ($tab === 'toma') {
        $proj = swim_day_projection($pdo, $date);
        [$tomaRows, $classOptions] = $buildRows($proj, $slotSel);
        if ($slotSel > 0 && !in_array($slotSel, array_column($classOptions, 'id'), true)) {
            $slotSel = 0;
            [$tomaRows, $classOptions] = $buildRows($proj, 0);
        }
    }
    if ($tab === 'qr') {
        [$todayGroups] = $buildRows(swim_day_projection($pdo, $today), 0);
        foreach ($todayGroups as $g) {
            $todaySessions[] = ['teacher' => $g['teacher'], 'hours' => str_replace('-', '–', $g['hours']), 'count' => count($g['items'])];
            foreach ($g['items'] as $it) {
                $todayRows[] = $it + ['hours' => $g['hours'], 'teacher' => $g['teacher'], 'category_label' => $g['category_label']];
            }
        }
        // «Últimos registros» (Asistencia QR de Vercel): las 8 últimas entradas «presente» de hoy.
        $rq = $pdo->prepare("SELECT student_id, updated_at FROM mod_swim_daily_marks WHERE mark_date = :d AND status = 'presente' ORDER BY updated_at DESC, id DESC LIMIT 8");
        $rq->execute([':d' => $today]);
        $recentRows = $rq->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $recentMissing = array_values(array_filter(array_map(static fn($r) => (int) $r['student_id'], $recentRows), static fn($id) => !isset($students[$id])));
        $recentBrief = $recentMissing ? swim_students_brief($pdo, $recentMissing, false) : [];
        foreach ($recentRows as $r) {
            $rid = (int) $r['student_id'];
            $recentIn[] = [
                'id' => $rid,
                'name' => $students[$rid]['name'] ?? ($recentBrief[$rid]['name'] ?? ('Alumno #' . $rid)),
                'time' => substr((string) $r['updated_at'], 11, 8),
                'faltas' => (int) ($students[$rid]['faltas'] ?? 0),
            ];
        }
    }
} catch (Throwable $e) {
    $loadError = true;
    error_log('escuela_natacion vista asistencia: ' . $e->getMessage());
}

$pidParam = $period ? (int) $period['id'] : null;
$tabUrl = static fn(string $t, array $extra = []): string => swim_view_url('natacion_asistencia', ['tab' => $t, 'period_id' => $pidParam] + $extra);
$selfParams = ['tab' => $tab, 'period_id' => $pidParam];
if ($tab === 'toma') {
    $selfParams['date'] = $date !== $today ? $date : null;
    $selfParams['slot'] = $slotSel ?: null;
    $selfParams['alerts'] = ($_GET['alerts'] ?? '') === '1' ? '1' : null;
}
if ($tab === 'qr' && $qrMode === 'carnet') {
    $selfParams['mode'] = 'carnet';
}
$selfUrl = swim_view_url('natacion_asistencia', $selfParams);
$diarioUrl = swim_view_url('natacion_horario_diario', ['date' => $tab === 'toma' ? $date : $today]);
$isFuture = $date > $today;

$ranked = array_values($students); // todos, también con 0 faltas (como el prototipo)
usort($ranked, static fn($a, $b) => [$b['faltas'], $a['called'] ? 1 : 0, $a['name']] <=> [$a['faltas'], $b['called'] ? 1 : 0, $b['name']]);
$allSorted = array_values($students);
usort($allSorted, static fn($a, $b) => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);

$fmtDate = static function (string $d) use ($dayNames): string {
    $ts = strtotime($d);
    if ($ts === false) {
        return $d;
    }
    $letter = swim_day_letter_for_date($d);
    return ($letter ? mb_substr($dayNames[$letter], 0, 3, 'UTF-8') . ' ' : '') . date('d/m', $ts);
};
$faltaBadge = static fn(int $n): string => $n >= 4 ? 'swim-as-pill--rose' : 'swim-as-pill--amber';

$payload = [
    'view' => 'natacion_asistencia',
    'tab' => $tab,
    'periodId' => $pidParam,
    'periodName' => $period['name'] ?? '',
    'today' => $today,
    'date' => $date,
    'slot' => $slotSel,
    'future' => $isFuture,
    'canEdit' => $canEdit,
    'sensitive' => $canSensitive,
    'baseUrl' => swim_view_url('natacion_asistencia', ['period_id' => $pidParam]),
    'diarioUrl' => $diarioUrl,
    'students' => array_values(array_map(static fn($s) => [
        'id' => $s['id'], 'code' => $s['code'], 'first_name' => $s['first_name'], 'last_name' => $s['last_name'], 'name' => $s['name'],
        'category' => $s['category'], 'category_label' => $s['category_label'], 'payment' => $s['payment'], 'faltas' => $s['faltas'],
        'asistencias' => $s['asistencias'], 'justificadas' => $s['justificadas'], 'called' => $s['called'], 'called_at' => $s['called_at'],
        'call_notes' => $s['call_notes'], 'teachers' => $s['teachers'], 'schedule' => $s['schedule'], 'phone' => $s['phone'],
        'tutor' => $s['tutor'], 'email' => $s['email'], 'days' => $s['days'], 'time_start' => $s['time_start'], 'time_end' => $s['time_end'],
    ], $allSorted)),
    'payLabels' => $payLabels,
];
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="asistencia" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <header class="swim-as-top swim-noprint">
    <div class="swim-as-brand">
      <span class="swim-as-brand__logo"><?php echo swim_icon('qr', 'swim-ico swim-ico--lg'); ?></span>
      <span>
        <span class="swim-as-brand__name">CONTROL ASISTENCIA</span>
        <span class="swim-as-brand__sub">Gestión Académica</span>
      </span>
    </div>
    <nav class="swim-as-tabs" aria-label="Secciones de control de asistencia">
      <?php foreach ($asTabs as $key => [$label, $ico]): ?>
        <a class="swim-as-tab<?php echo $tab === $key ? ' is-active' : ''; ?>" <?php echo swim_nav_attrs($tabUrl($key)); ?><?php echo $tab === $key ? ' aria-current="page"' : ''; ?>>
          <?php echo $icon($ico, 'swim-ico swim-ico--lg'); ?><span><?php echo s($label); ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <span class="swim-as-version">Sistema V2.5 • Control de Ausencias</span>
  </header>

  <main class="swim-as-main">
<?php if ($period): ?>
    <div class="swim-as-perbar swim-noprint">
      <span class="swim-as-perbar__t"><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?> <?php echo s($period['name']); ?> · <?php echo s(date('d/m/Y', strtotime((string) $period['starts_on']))); ?> – <?php echo s(date('d/m/Y', strtotime((string) $period['ends_on']))); ?></span>
      <?php if (count($periods) > 1): ?>
        <select class="<?php echo s(swim_field_classes('select', 'sm', 'auto')); ?>" data-as-period aria-label="Periodo">
          <?php foreach ($periods as $p): ?>
            <option value="<?php echo (int) $p['id']; ?>"<?php echo (int) $p['id'] === (int) $period['id'] ? ' selected' : ''; ?>><?php echo s($p['name']); ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($loadError): ?>
    <div class="swim-empty">No se pudieron cargar los datos de asistencia. Revisa el registro de errores del servidor.</div>
<?php elseif (!$period): ?>
    <div class="swim-empty">
      <p style="margin:0 0 10px">No hay ningún periodo (curso o intensivo) configurado.</p>
      <a class="swim-btn swim-btn--indigo swim-btn--sm" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Ir a Temporadas y parámetros</a>
    </div>
<?php elseif ($tab === 'panel'): ?>
    <section class="swim-as-stack swim-fade">
      <div>
        <h2 class="swim-as-h2">Panel de Control</h2>
        <p class="swim-as-lead">Resumen general de asistencia y alertas del centro · <?php echo s($period['name']); ?></p>
      </div>

      <div class="swim-as-kpis">
        <div class="swim-as-card swim-as-kpi">
          <span class="swim-as-kpi__ico swim-as-kpi__ico--indigo"><?php echo swim_icon('user'); ?></span>
          <div><span class="swim-as-kpi__l">Total Alumnos</span><span class="swim-as-kpi__v"><?php echo $kpi['total']; ?></span></div>
        </div>
        <div class="swim-as-card swim-as-kpi">
          <span class="swim-as-kpi__ico swim-as-kpi__ico--amber"><?php echo swim_icon('alert', 'swim-ico swim-ico--lg'); ?></span>
          <div><span class="swim-as-kpi__l">Alertas Faltas</span><span class="swim-as-kpi__v swim-as-kpi__v--amber"><?php echo $kpi['alertas']; ?></span><span class="swim-as-kpi__s">requieren llamada</span></div>
        </div>
        <div class="swim-as-card swim-as-kpi">
          <span class="swim-as-kpi__ico swim-as-kpi__ico--rose"><?php echo swim_icon('clock'); ?></span>
          <div><span class="swim-as-kpi__l">Faltas Acumuladas</span><span class="swim-as-kpi__v"><?php echo $kpi['faltas']; ?></span></div>
        </div>
        <div class="swim-as-card swim-as-kpi">
          <span class="swim-as-kpi__ico swim-as-kpi__ico--emerald"><?php echo swim_icon('database'); ?></span>
          <div><span class="swim-as-kpi__l">Pagos Pendientes</span><span class="swim-as-kpi__v"><?php echo $kpi['pagos']; ?></span></div>
        </div>
      </div>

      <?php if ($kpi['alertas'] > 0): ?>
        <div class="swim-as-alert">
          <div class="swim-row" style="gap:12px">
            <span class="swim-as-alert__ico"><?php echo swim_icon('alert', 'swim-ico swim-ico--lg'); ?></span>
            <div>
              <h4 class="swim-as-alert__t">Atención: Hay <?php echo $kpi['alertas']; ?> alumno(s) con más de 3 faltas sin contactar</h4>
              <p class="swim-as-alert__p">Se recomienda realizar seguimiento telefónico a los padres.</p>
            </div>
          </div>
          <a class="swim-as-btn swim-as-btn--amber" <?php echo swim_nav_attrs($tabUrl('ranking', ['q' => 'pendientes'])); ?>>Ver Ranking de Faltas</a>
        </div>
      <?php endif; ?>

      <div class="swim-as-card swim-as-pad6">
        <div class="swim-between swim-row" style="margin-bottom:16px">
          <h3 class="swim-as-h3">Alumnos con Más Faltas este Mes</h3>
          <a class="swim-as-link" <?php echo swim_nav_attrs($tabUrl('ranking')); ?>>Ver todos →</a>
        </div>
        <?php if ($monthTop === []): ?>
          <div class="swim-as-empty">Aún no hay alumnos inscritos en este periodo.</div>
        <?php else: ?>
          <div class="swim-as-divide">
            <?php foreach ($monthTop as $st): ?>
              <div class="swim-as-toprow">
                <div class="swim-row" style="gap:12px;min-width:0">
                  <span class="swim-as-ini"><?php echo s($st['initials']); ?></span>
                  <div style="min-width:0">
                    <div class="swim-as-name"><?php echo s($st['name']); ?></div>
                    <div class="swim-as-sub"><?php echo s($st['category_label']); ?> • <?php echo s($st['teachers']); ?></div>
                  </div>
                </div>
                <div class="swim-row" style="gap:16px">
                  <span class="swim-as-pill <?php echo $faltaBadge($st['faltas']); ?>"><?php echo $st['faltas']; ?> Faltas</span>
                  <span class="swim-as-chip <?php echo $st['called'] ? 'swim-as-chip--ok' : ''; ?>"><?php echo $st['called'] ? 'Llamado ✓' : 'Sin llamar'; ?></span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="swim-as-card swim-as-pad6">
        <div class="swim-between swim-row swim-wrap" style="margin-bottom:12px">
          <div>
            <h3 class="swim-as-h3">Ausencias avisadas próximas</h3>
            <p class="swim-as-sub" style="margin:2px 0 0">Cada aviso libera la plaza en el horario de uso diario (apoyo o cambio puntual).</p>
          </div>
          <a class="swim-as-link" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_diario', ['date' => $today])); ?>><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?> Horario de uso diario →</a>
        </div>
        <?php if ($upcoming === []): ?>
          <div class="swim-as-empty">No hay ausencias avisadas desde hoy. Regístralas en <a class="swim-as-link" <?php echo swim_nav_attrs($tabUrl('toma')); ?>>Toma Asistencia → Avisar ausencia</a>.</div>
        <?php else: ?>
          <div class="swim-as-divide">
            <?php foreach ($upcoming as $u):
                $usid = (int) $u['student_id'];
                $uname = $students[$usid]['name'] ?? ('Alumno #' . $usid);
                $uteacher = $teachers[(int) $u['teacher_user_id']]['name'] ?? '';
                ?>
              <div class="swim-as-toprow">
                <div class="swim-row" style="gap:12px;min-width:0">
                  <span class="swim-as-date"><?php echo s($fmtDate((string) $u['mark_date'])); ?></span>
                  <div style="min-width:0">
                    <div class="swim-as-name"><?php echo s($uname); ?></div>
                    <div class="swim-as-sub"><?php echo s(substr((string) $u['start_time'], 0, 5) . '-' . substr((string) $u['end_time'], 0, 5)); ?> • <?php echo s($uteacher); ?> • <?php echo s(swim_category_label($categories, $u['category_code'])); ?><?php echo trim((string) $u['notes']) !== '' ? ' • ' . s((string) $u['notes']) : ''; ?></div>
                  </div>
                </div>
                <a class="swim-as-freed" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_diario', ['date' => (string) $u['mark_date']])); ?>>Hueco libre</a>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if ($upcomingTotal > count($upcoming)): ?>
            <p class="swim-as-sub" style="margin:10px 0 0">y <?php echo $upcomingTotal - count($upcoming); ?> aviso(s) más.</p>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>

<?php elseif ($tab === 'ranking'): ?>
    <section class="swim-as-stack swim-fade">
      <div>
        <h2 class="swim-as-h2">Ranking de Faltas y Seguimiento</h2>
        <p class="swim-as-lead">Gestión telefónica y control de ausencias de alumnos</p>
      </div>
      <div class="swim-as-card swim-as-toolbar">
        <label class="swim-as-search">
          <span class="swim-as-search__i"><?php echo swim_icon('search'); ?></span>
          <input type="search" class="<?php echo s(swim_field_classes('text', 'md')); ?> swim-as-search__in" placeholder="Buscar alumno o padre..." data-rk-q aria-label="Buscar alumno o padre">
        </label>
        <div class="swim-as-toolbar__sel">
          <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?>" data-rk-cat aria-label="Categoría o profesor">
            <option value="">Todas las Clases</option>
            <optgroup label="Categorías">
              <?php foreach ($categories as $code => $c): ?><option value="cat:<?php echo s($code); ?>"><?php echo s($c['label']); ?></option><?php endforeach; ?>
            </optgroup>
            <optgroup label="Profesores">
              <?php foreach ($teachers as $t): ?><option value="prof:<?php echo (int) $t['user_id']; ?>"><?php echo s($t['name']); ?></option><?php endforeach; ?>
            </optgroup>
          </select>
          <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?>" data-rk-state aria-label="Estado de llamada">
            <option value="todos">Todos los Estados</option>
            <option value="pendientes"<?php echo ($_GET['q'] ?? '') === 'pendientes' ? ' selected' : ''; ?>>Pendiente de Llamar</option>
            <option value="llamados">Llamados / Contactados</option>
          </select>
        </div>
      </div>

      <div class="swim-as-list" data-rk-list>
        <?php foreach ($ranked as $i => $s):
            $critical = $s['faltas'] >= 4;
            $hay = mb_strtolower($s['name'] . ' ' . $s['tutor'] . ' ' . $s['code'], 'UTF-8');
            ?>
          <article class="swim-as-card swim-as-rk<?php echo $critical ? ' is-critical' : ''; ?>" data-rk-item data-hay="<?php echo s($hay); ?>" data-cat="<?php echo s($s['category']); ?>" data-prof="<?php echo s(implode(',', $s['teacher_ids'])); ?>" data-called="<?php echo $s['called'] ? '1' : '0'; ?>" data-faltas="<?php echo $s['faltas']; ?>">
            <div class="swim-row swim-as-rk__main" style="gap:16px">
              <span class="swim-as-pos<?php echo $i === 0 ? ' is-first' : ''; ?>" data-rk-pos>#<?php echo $i + 1; ?></span>
              <div style="min-width:0">
                <div class="swim-row swim-wrap" style="gap:8px">
                  <h3 class="swim-as-rk__name"><?php echo s($s['name']); ?></h3>
                  <span class="swim-as-code"><?php echo s($s['code']); ?></span>
                  <?php if ($s['has_need']): ?><span class="swim-as-ne" title="<?php echo s($canSensitive && $s['need'] !== '' ? $s['need'] : 'Necesidad especial (detalle con permiso de datos sensibles)'); ?>">⚠ NE</span><?php endif; ?>
                </div>
                <div class="swim-as-meta">
                  <span><b>Categoría:</b> <?php echo s($s['category_label']); ?></span>
                  <span>• <b>Horario:</b> <?php echo s($s['schedule']); ?></span>
                  <?php if ($canSensitive): ?>
                    <span>• <b>Contacto:</b> <?php echo $s['tutor'] !== '' || $s['phone'] !== '' ? s(trim($s['tutor'] . ($s['phone'] !== '' ? ' (' . $s['phone'] . ')' : ''))) : 'Sin contacto'; ?></span>
                  <?php else: ?>
                    <span>• <b>Contacto:</b> <span class="swim-as-restricted">Contacto restringido</span></span>
                  <?php endif; ?>
                </div>
                <?php if ($canSensitive && trim($s['call_notes']) !== ''): ?>
                  <div class="swim-as-note">" <?php echo s($s['call_notes']); ?> "</div>
                <?php endif; ?>
              </div>
            </div>
            <div class="swim-as-rk__side">
              <div style="text-align:right">
                <span class="swim-as-pill swim-as-pill--bold <?php echo $faltaBadge($s['faltas']); ?>"><?php echo $s['faltas']; ?> Faltas Registradas</span>
                <span class="swim-as-prev"><?php echo $s['asistencias']; ?> asistencias previas</span>
              </div>
              <?php if ($canSensitive): ?>
                <button type="button" class="swim-as-call<?php echo $s['called'] ? ' is-called' : ''; ?>" data-call="<?php echo (int) $s['id']; ?>">
                  <?php echo swim_icon('phone'); ?><?php echo $s['called'] ? 'Llamado ✓ (Modificar)' : 'Marcar Llamado'; ?>
                </button>
              <?php else: ?>
                <span class="swim-as-chip <?php echo $s['called'] ? 'swim-as-chip--ok' : ''; ?>"><?php echo $s['called'] ? 'Llamado ✓' : 'Sin llamar'; ?></span>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
        <div class="swim-as-card swim-as-none<?php echo $ranked === [] ? '' : ' hidden'; ?>" data-rk-empty>
          <?php echo $students === [] ? 'Aún no hay alumnos inscritos en este periodo.' : 'No se encontraron alumnos con los filtros seleccionados.'; ?>
        </div>
      </div>
    </section>

    <?php if ($canSensitive): ?>
    <div class="swim-modal hidden" data-swim-modal="as-call" role="dialog" aria-modal="true" aria-labelledby="swim-as-call-title">
      <div class="swim-modal__box swim-as-modal">
        <div class="swim-as-modal__head">
          <div>
            <h3 class="swim-as-modal__title" id="swim-as-call-title">Seguimiento de Llamada</h3>
            <p class="swim-as-sub" style="margin:0" data-call-sub></p>
          </div>
          <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
        </div>
        <form hx-boost="false" data-call-form>
          <input type="hidden" name="student_id" value="">
          <input type="hidden" name="called" value="0">
          <div class="swim-as-modal__body">
            <div class="swim-as-phonebox">
              <div style="min-width:0">
                <span class="swim-as-phonebox__l">Teléfono de Contacto</span>
                <span class="swim-as-phonebox__v" data-call-phone></span>
                <span class="swim-as-phonebox__t" data-call-tutor></span>
              </div>
              <div class="swim-row" style="gap:8px">
                <a class="swim-as-mini swim-as-mini--call" data-call-tel href="#"><?php echo swim_icon('phone'); ?> Llamar</a>
                <a class="swim-as-mini swim-as-mini--wa" data-call-wa href="#" target="_blank" rel="noopener noreferrer"><?php echo $waIcon; ?> WhatsApp</a>
              </div>
            </div>
            <div>
              <span class="swim-as-lab">Estado de Contacto</span>
              <div class="swim-row" style="gap:12px">
                <button type="button" class="swim-as-state" data-call-state="1">✓ Marcado como Contactado</button>
                <button type="button" class="swim-as-state" data-call-state="0">⚠ Pendiente de Contacto</button>
              </div>
            </div>
            <div>
              <label class="swim-as-lab" for="swim-as-call-notes">Notas / Motivo de Faltas</label>
              <textarea id="swim-as-call-notes" name="notes" rows="4" maxlength="2000" class="<?php echo s(swim_field_classes('textarea', 'md')); ?>" placeholder="Ej. El alumno estuvo enfermo o avisaron por adelantado..."></textarea>
            </div>
          </div>
          <div class="swim-as-modal__foot">
            <button type="button" class="swim-as-btn swim-as-btn--ghost" data-swim-close>Cancelar</button>
            <button type="submit" class="swim-as-btn swim-as-btn--indigo">Guardar Registro</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

<?php elseif ($tab === 'toma'):
    $totalItems = 0;
    $listAlerts = 0;
    foreach ($tomaRows as $g) {
        $totalItems += count($g['items']);
        foreach ($g['items'] as $it) {
            if (isset($alerts[(int) $it['student_id']])) {
                $listAlerts++;
            }
        }
    }
    $onlyAlerts = ($_GET['alerts'] ?? '') === '1';
    $markButtons = [
        'presente' => '✓ Presente',
        'ausente' => '✕ Ausente',
        'justificado' => '⚠ Justificado',
        'retraso' => '◷ Retraso',
        'avisada' => 'No asistencia avisada ⚠',
    ];
    ?>
    <section class="swim-as-stack swim-fade">
      <div class="swim-between swim-row swim-wrap">
        <div>
          <div class="swim-row swim-wrap" style="gap:8px">
            <h2 class="swim-as-h2">Toma de Asistencia Diaria</h2>
            <span class="swim-as-alertbadge" data-tk-alertbadge title="Alumnos del periodo con alerta de asistencia">⚠ <?php echo count($alerts); ?> Alertas Activas</span>
          </div>
          <p class="swim-as-lead">Selecciona el día y la clase para marcar asistencia</p>
        </div>
        <div class="swim-row swim-wrap" style="gap:8px">
          <div class="swim-as-afilter" role="group" aria-label="Filtro de alertas">
            <button type="button" class="swim-as-afilter__b swim-as-afilter__b--all<?php echo $onlyAlerts ? '' : ' is-on'; ?>" data-tk-filter="all" aria-pressed="<?php echo $onlyAlerts ? 'false' : 'true'; ?>">Todos los Registros</button>
            <button type="button" class="swim-as-afilter__b swim-as-afilter__b--alerts<?php echo $onlyAlerts ? ' is-on' : ''; ?>" data-tk-filter="alerts" aria-pressed="<?php echo $onlyAlerts ? 'true' : 'false'; ?>">⚠ Solo Alertas (<?php echo $listAlerts; ?>)</button>
          </div>
          <a class="swim-as-btn swim-as-btn--ghost" <?php echo swim_nav_attrs($diarioUrl); ?>><?php echo swim_icon('calendar'); ?> Horario de uso diario</a>
        </div>
      </div>

      <div class="swim-as-card swim-as-pad5 swim-as-grid2">
        <div>
          <label class="swim-as-lab" for="swim-as-date">Fecha de la Clase</label>
          <input id="swim-as-date" type="date" class="<?php echo s(swim_field_classes('text', 'md')); ?>" value="<?php echo s($date); ?>" data-tk-date>
        </div>
        <div>
          <label class="swim-as-lab" for="swim-as-class">Seleccionar Clase / Curso</label>
          <select id="swim-as-class" class="<?php echo s(swim_field_classes('select', 'md')); ?>" data-tk-slot>
            <option value="0">Todas las clases del día</option>
            <?php foreach ($classOptions as $o): ?>
              <option value="<?php echo (int) $o['id']; ?>"<?php echo $slotSel === (int) $o['id'] ? ' selected' : ''; ?>><?php echo s($o['label']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <?php if ($isFuture): ?>
        <div class="swim-as-info">Fecha futura: solo se puede registrar la <b>No asistencia avisada</b>, que libera la plaza en el horario de ese día.</div>
      <?php endif; ?>

      <div class="swim-as-card swim-as-flush" data-tk-list>
        <div class="swim-as-listhead">
          <span class="swim-as-listhead__t">Listado de Alumnos (<?php echo $totalItems; ?>)</span>
          <span class="swim-as-listhead__c" data-tk-counts></span>
          <span class="swim-as-listhead__d">Fecha: <b><?php echo s($date); ?></b></span>
        </div>
        <?php if ($tomaRows === []): ?>
          <div class="swim-as-empty swim-as-empty--pad">
            <?php if (!$proj || !$proj['period']): ?>
              No hay ningún periodo activo en esta fecha.
            <?php elseif ($proj['teachers'] === []): ?>
              No hay clases programadas el <?php echo s(mb_strtolower($fmtDate($date), 'UTF-8')); ?>. Revisa el <a class="swim-as-link" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_curso')); ?>>Horario curso</a>.
            <?php else: ?>
              No hay alumnos inscritos en las clases de este día. Consolida el <a class="swim-as-link" <?php echo swim_nav_attrs(swim_view_url('natacion_cribado')); ?>>Cribado</a> en el Horario curso.
            <?php endif; ?>
          </div>
        <?php else: ?>
          <?php foreach ($tomaRows as $g): ?>
            <?php if ($slotSel === 0 || $g['absent']): ?>
              <div class="swim-as-group" data-tk-group>
                <span class="swim-as-group__dot" style="--c:<?php echo s($g['color']); ?>"></span>
                <b><?php echo s($g['hours']); ?></b> · <?php echo s($g['teacher']); ?>
                <?php echo swim_category_chip($categories ?: [], $g['category']); ?>
                <span class="swim-as-group__cap"><?php echo count($g['items']); ?>/<?php echo $g['capacity']; ?><?php echo $g['free'] > 0 ? ' · ' . $g['free'] . ' libre' . ($g['free'] === 1 ? '' : 's') : ''; ?></span>
                <?php if ($g['absent']): ?><span class="swim-as-pill swim-as-pill--rose">Profesor ausente</span><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php foreach ($g['items'] as $it):
                $isExtra = $it['extra'] !== null;
                $alertWhy = $alerts[(int) $it['student_id']] ?? null;
                ?>
              <div class="swim-as-trow<?php echo $alertWhy !== null ? ' is-alert' : ''; ?><?php echo $onlyAlerts && $alertWhy === null ? ' hidden' : ''; ?>" data-tk-row data-student="<?php echo (int) $it['student_id']; ?>" data-slot="<?php echo (int) $g['slot_id']; ?>" data-status="<?php echo s($it['status']); ?>"<?php echo $isExtra ? ' data-extra="1"' : ''; ?><?php echo $alertWhy !== null ? ' data-alert="1"' : ''; ?>>
                <div class="swim-row" style="gap:12px;min-width:0;align-items:flex-start">
                <span class="swim-as-adot<?php echo $alertWhy !== null ? ' is-alert' : ''; ?>" aria-hidden="true"></span>
                <div style="min-width:0">
                  <div class="swim-as-name swim-row swim-wrap" style="gap:6px">
                    <?php echo s($it['name']); ?>
                    <?php if ($isExtra): ?><span class="swim-as-pill swim-as-pill--teal">+ <?php echo s(['apoyo' => 'Apoyo', 'cambio_puntual' => 'Cambio puntual', 'recuperacion' => 'Recuperación'][$it['extra']] ?? 'Extra'); ?></span><?php endif; ?>
                    <?php if ($it['has_need']): ?><span class="swim-as-ne" title="<?php echo s($canSensitive && $it['need'] !== '' ? $it['need'] : 'Necesidad especial'); ?>">⚠ NE</span><?php endif; ?>
                    <span class="swim-as-tag" data-tk-tag></span>
                  </div>
                  <p class="swim-as-areason<?php echo $alertWhy !== null ? ' is-alert' : ''; ?>"><?php echo $alertWhy !== null ? '⚠ Alerta: ' . s($alertWhy) : 'Asistencia regular (100%)'; ?></p>
                  <div class="swim-as-sub">Prof: <?php echo s($g['teacher']); ?> • <?php echo s($g['hours']); ?> • <?php echo s($g['category_label']); ?><?php echo $canSensitive && $it['phone'] !== '' ? ' • Tel: ' . s($it['phone']) : ''; ?> • <span class="swim-mono"><?php echo s($it['code']); ?></span></div>
                </div>
                </div>
                <div class="swim-as-marks" role="group" aria-label="Asistencia de <?php echo s($it['name']); ?>">
                  <?php foreach ($markButtons as $st => $lbl):
                      if ($isExtra && $st === 'avisada') {
                          continue;
                      }
                      $disabled = !$canEdit || ($isFuture && $st !== 'avisada');
                      ?>
                    <button type="button" class="swim-as-mk swim-as-mk--<?php echo s($st); ?><?php echo $it['status'] === $st ? ' is-on' : ''; ?>" data-mk="<?php echo s($st); ?>" aria-pressed="<?php echo $it['status'] === $st ? 'true' : 'false'; ?>"<?php echo $disabled ? ' disabled' : ''; ?>><?php echo s($lbl); ?></button>
                  <?php endforeach; ?>
                  <?php if ($canEdit): ?>
                    <button type="button" class="swim-as-unmark<?php echo in_array($it['status'], ['pendiente', 'reservado', 'cambio'], true) ? ' hidden' : ''; ?>" data-unmark title="Quitar la marca de asistencia" aria-label="Quitar la marca de <?php echo s($it['name']); ?>"<?php echo $isFuture && $it['status'] !== 'avisada' ? ' disabled' : ''; ?>>Quitar</button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endforeach; ?>
        <?php endif; ?>
        <?php if ($tomaRows !== []): ?>
          <div class="swim-as-empty swim-as-empty--pad<?php echo $onlyAlerts && $listAlerts === 0 ? '' : ' hidden'; ?>" data-tk-noalerts>Ningún alumno de esta lista tiene alertas activas.</div>
        <?php endif; ?>
        <div class="swim-as-listfoot">
          <span class="swim-as-sync"><svg class="swim-ico swim-ico--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg> Notificaciones a familias sincronizadas</span>
          <a class="swim-as-inter" <?php echo swim_nav_attrs($diarioUrl); ?>>
            <?php echo swim_icon('link', 'swim-ico swim-ico--sm'); ?> <b>Interconexión:</b> Ausencia Avisada ➔ Libera Hueco en Horario Diario
          </a>
          <?php if ($canEdit): ?>
            <button type="button" class="swim-as-btn swim-as-btn--indigo" data-tk-bulk<?php echo $isFuture || $tomaRows === [] ? ' disabled' : ''; ?>><?php echo swim_icon('clipboard'); ?> Guardar Parte de Asistencia</button>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($canEdit): ?>
      <div class="swim-as-card swim-as-pad5">
        <h3 class="swim-as-h3" style="margin-bottom:4px">Avisar ausencia</h3>
        <p class="swim-as-sub" style="margin:0 0 14px">Marca «No asistencia avisada» en cada clase del alumno dentro del rango: su plaza queda libre para clases de apoyo o cambios puntuales.</p>
        <form hx-boost="false" class="swim-as-notice" data-tk-notice>
          <div class="swim-as-notice__st">
            <label class="swim-as-lab" for="swim-as-n-st">Alumno</label>
            <select id="swim-as-n-st" name="student_id" class="<?php echo s(swim_field_classes('select', 'md')); ?>" required>
              <option value="">Seleccionar alumno…</option>
              <?php foreach ($allSorted as $s): if (!$s['has_slots']) { continue; } ?>
                <option value="<?php echo (int) $s['id']; ?>"><?php echo s($s['name'] . ' · ' . $s['code'] . ' · ' . $s['schedule']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="swim-as-lab" for="swim-as-n-from">Desde</label>
            <input id="swim-as-n-from" type="date" name="date_from" required value="<?php echo s(max($date, $today)); ?>" class="<?php echo s(swim_field_classes('text', 'md')); ?>">
          </div>
          <div>
            <label class="swim-as-lab" for="swim-as-n-to">Hasta</label>
            <input id="swim-as-n-to" type="date" name="date_to" value="<?php echo s(max($date, $today)); ?>" class="<?php echo s(swim_field_classes('text', 'md')); ?>">
          </div>
          <div class="swim-as-notice__notes">
            <label class="swim-as-lab" for="swim-as-n-notes">Nota</label>
            <input id="swim-as-n-notes" type="text" name="notes" maxlength="500" placeholder="Ej. Avisa la familia: viaje" class="<?php echo s(swim_field_classes('text', 'md')); ?>">
          </div>
          <div class="swim-as-notice__go">
            <button type="submit" class="swim-as-btn swim-as-btn--amber"><?php echo swim_icon('bell'); ?> Avisar ausencia</button>
          </div>
        </form>
      </div>
      <?php endif; ?>
    </section>

<?php elseif ($tab === 'qr'): ?>
    <section class="swim-as-stack swim-fade">
      <div class="swim-between swim-row swim-wrap" style="gap:16px">
        <div>
          <h2 class="swim-as-h2">Lector &amp; Pases QR</h2>
          <p class="swim-as-lead">Escanear entrada rápida de alumnos o generar pases de acceso</p>
        </div>
        <div class="swim-as-seg swim-noprint" role="tablist">
          <button type="button" class="swim-as-seg__b<?php echo $qrMode === 'scan' ? ' is-active' : ''; ?>" data-qr-mode="scan" role="tab" aria-selected="<?php echo $qrMode === 'scan' ? 'true' : 'false'; ?>">Escáner QR</button>
          <button type="button" class="swim-as-seg__b<?php echo $qrMode === 'carnet' ? ' is-active' : ''; ?>" data-qr-mode="carnet" role="tab" aria-selected="<?php echo $qrMode === 'carnet' ? 'true' : 'false'; ?>">Carnet / Pase QR</button>
        </div>
      </div>

      <div class="swim-as-scan<?php echo $qrMode === 'scan' ? '' : ' hidden'; ?>" data-qr-pane="scan">
        <div class="swim-as-cam">
          <div class="swim-as-cam__frame">
            <span class="swim-as-cam__ico"><?php echo swim_icon('qr', 'swim-ico swim-ico--lg'); ?></span>
            <span class="swim-as-cam__line"></span>
          </div>
          <p class="swim-as-cam__txt">Apunta el carnet del alumno hacia la cámara o usa simulación manual</p>
        </div>
        <div class="swim-as-card swim-as-pad6">
          <h3 class="swim-as-h3" style="margin-bottom:8px">Ingreso Rápido por Código</h3>
          <form hx-boost="false" class="swim-row" style="gap:8px;margin-bottom:24px" data-qr-form>
            <input type="text" name="code" class="<?php echo s(swim_field_classes('text', 'md')); ?> swim-as-upper" placeholder="Ingresar p.ej: STU-1001 o 1001" autocomplete="off" aria-label="Código del alumno"<?php echo $canEdit ? '' : ' disabled'; ?>>
            <button type="submit" class="swim-as-btn swim-as-btn--indigo"<?php echo $canEdit ? '' : ' disabled'; ?>>Registrar</button>
          </form>
          <p class="swim-as-opdate">Fecha operativa: <?php echo s($today); ?> · <?php echo s($dayNames[swim_day_letter_for_date($today) ?? ''] ?? ''); ?></p>
          <h4 class="swim-as-eyebrow">Tocar para Asistencia Directa · hoy <?php echo s($fmtDate($today)); ?></h4>
          <?php if ($todayRows === []): ?>
            <div class="swim-as-empty">Hoy no hay alumnos con clase.</div>
          <?php else: ?>
            <div class="swim-as-tap">
              <?php foreach ($todayRows as $it): $present = in_array($it['status'], ['presente', 'retraso'], true); ?>
                <button type="button" class="swim-as-tap__i<?php echo $present ? ' is-in' : ''; ?>" data-qr-tap="<?php echo (int) $it['student_id']; ?>"<?php echo $canEdit ? '' : ' disabled'; ?>>
                  <span style="min-width:0;text-align:left">
                    <span class="swim-as-tap__n"><?php echo s($it['name']); ?></span>
                    <span class="swim-as-sub" style="display:block"><?php echo s($it['category_label'] . ' · ' . $it['hours'] . ' · ' . $it['teacher']); ?></span>
                  </span>
                  <span class="swim-row" style="gap:6px">
                    <span class="swim-as-pill swim-as-pill--emerald<?php echo $present ? '' : ' hidden'; ?>" data-qr-in>✓ Dentro</span>
                    <?php if ($it['status'] === 'avisada'): ?><span class="swim-as-pill swim-as-pill--amber">Avisada</span><?php endif; ?>
                    <span class="swim-as-codebox"><?php echo s($it['code']); ?></span>
                  </span>
                </button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="swim-as-grid2 swim-as-qrlog<?php echo $qrMode === 'scan' ? '' : ' hidden'; ?>" data-qr-pane="scan">
        <div class="swim-as-card swim-as-pad6">
          <h3 class="swim-as-h3" style="margin-bottom:12px">Últimos registros</h3>
          <p class="swim-as-norec<?php echo $recentIn === [] ? '' : ' hidden'; ?>" data-qr-norec>Sin registros aún</p>
          <ul class="swim-as-reclist" data-qr-recent>
            <?php foreach ($recentIn as $r): ?>
              <li data-id="<?php echo (int) $r['id']; ?>"><span class="swim-as-reclist__n"><?php echo s($r['name']); ?></span><span class="swim-as-reclist__m"><?php echo s($r['time']); ?> · faltas calc.: <?php echo (int) $r['faltas']; ?></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="swim-as-sessions">
          <p class="swim-as-sessions__t">Sesiones del día (<?php echo count($todaySessions); ?>)</p>
          <?php if ($todaySessions === []): ?>
            <p class="swim-as-sessions__i">Hoy no hay sesiones programadas.</p>
          <?php else: ?>
            <?php foreach (array_slice($todaySessions, 0, 5) as $ses): ?>
              <p class="swim-as-sessions__i"><?php echo s($ses['teacher'] . ' ' . $ses['hours']); ?> · <?php echo (int) $ses['count']; ?> alumno<?php echo $ses['count'] === 1 ? '' : 's'; ?></p>
            <?php endforeach; ?>
            <?php if (count($todaySessions) > 5): ?><p class="swim-as-sessions__i swim-as-sub">y <?php echo count($todaySessions) - 5; ?> más en el <a class="swim-as-link" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_diario', ['date' => $today])); ?>>Horario de uso diario</a>.</p><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <div class="swim-as-card swim-as-pad6<?php echo $qrMode === 'carnet' ? '' : ' hidden'; ?>" data-qr-pane="carnet">
        <div class="swim-between swim-row swim-wrap swim-noprint" style="gap:16px">
          <div>
            <h3 class="swim-as-h3">Seleccionar Alumno para Carnet</h3>
            <p class="swim-as-sub" style="margin:2px 0 0">Imprime el pase de entrada con código QR.</p>
          </div>
          <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?>" data-qr-student aria-label="Alumno del carnet">
            <?php foreach ($allSorted as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo s($s['name']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php if ($allSorted === []): ?>
          <div class="swim-as-empty" style="margin-top:16px">No hay alumnos en este periodo.</div>
        <?php else: ?>
          <div class="swim-as-passwrap">
            <div class="swim-as-pass" data-qr-card>
              <div class="swim-as-pass__top">
                <div>
                  <span class="swim-as-pass__eyebrow">Carnet de Estudiante</span>
                  <h4 class="swim-as-pass__name" data-p-first></h4>
                  <p class="swim-as-pass__last" data-p-last></p>
                </div>
                <span class="swim-as-pass__av" data-p-ini></span>
              </div>
              <div class="swim-as-pass__qrbox">
                <div class="swim-as-pass__qr" data-p-qr></div>
                <span class="swim-as-pass__code" data-p-code></span>
              </div>
              <div class="swim-as-pass__info">
                <div><b>Categoría:</b> <span data-p-cat></span></div>
                <div><b>Profesor:</b> <span data-p-prof></span></div>
                <div><b>Horario:</b> <span data-p-hor></span></div>
              </div>
            </div>
            <button type="button" class="swim-as-btn swim-as-btn--dark swim-noprint" data-qr-print><?php echo swim_icon('printer'); ?> Imprimir Carnet QR</button>
          </div>
        <?php endif; ?>
      </div>
    </section>

<?php else: /* bd */ ?>
    <section class="swim-as-stack swim-fade">
      <div class="swim-between swim-row swim-wrap" style="gap:16px">
        <div>
          <h2 class="swim-as-h2">Alumnos</h2>
          <p class="swim-as-lead">Gestión completa, fichas individuales e informes exportables</p>
        </div>
        <div class="swim-row swim-wrap" style="gap:8px">
          <?php if ($canEdit): ?>
            <button type="button" class="swim-as-btn swim-as-btn--indigo" data-bd-new><?php echo swim_icon('plus'); ?> Nuevo Alumno</button>
          <?php endif; ?>
          <button type="button" class="swim-as-btn swim-as-btn--dark" data-bd-csv><?php echo swim_icon('download'); ?> CSV</button>
          <button type="button" class="swim-as-btn swim-as-btn--slate" data-bd-json>Backup JSON</button>
        </div>
      </div>
      <div class="swim-as-card swim-as-toolbar">
        <label class="swim-as-search">
          <span class="swim-as-search__i"><?php echo swim_icon('search'); ?></span>
          <input type="search" class="<?php echo s(swim_field_classes('text', 'md')); ?> swim-as-search__in" placeholder="<?php echo $canSensitive ? 'Buscar por nombre, teléfono o tutor...' : 'Buscar por nombre o código...'; ?>" data-bd-q aria-label="Buscar alumno">
        </label>
        <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?>" data-bd-cat aria-label="Categoría">
          <option value="">Todas las Clases</option>
          <?php foreach ($categories as $code => $c): ?><option value="<?php echo s($code); ?>"><?php echo s($c['label']); ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="swim-as-card swim-as-tablewrap">
        <table class="swim-as-table">
          <thead>
            <tr>
              <th>Código / Alumno</th>
              <th>Categoría &amp; Profesor</th>
              <?php if ($canSensitive): ?><th>Contacto Padres</th><?php endif; ?>
              <th>Faltas</th>
              <th>Mensualidad</th>
              <th style="text-align:right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allSorted as $s):
                $hay = mb_strtolower($s['name'] . ' ' . $s['code'] . ' ' . $s['phone'] . ' ' . $s['tutor'], 'UTF-8');
                $payCls = $payClasses[$s['payment']] ?? 'swim-as-pill--amber';
                ?>
              <tr data-bd-row data-hay="<?php echo s($hay); ?>" data-cat="<?php echo s($s['category']); ?>">
                <td>
                  <div class="swim-as-name"><?php echo s($s['name']); ?></div>
                  <div class="swim-as-sub swim-mono"><?php echo s($s['code']); ?></div>
                </td>
                <td>
                  <div class="swim-as-strong"><?php echo s($s['category_label']); ?></div>
                  <div class="swim-as-sub"><?php echo s($s['teachers']); ?></div>
                </td>
                <?php if ($canSensitive): ?>
                  <td>
                    <div><?php echo s($s['tutor'] !== '' ? $s['tutor'] : '—'); ?></div>
                    <div class="swim-as-sub"><?php echo s($s['phone']); ?></div>
                  </td>
                <?php endif; ?>
                <td><span class="swim-as-pill swim-as-pill--bold <?php echo $s['faltas'] >= 4 ? 'swim-as-pill--rose' : 'swim-as-pill--slate'; ?>"><?php echo $s['faltas']; ?></span></td>
                <td><span class="swim-as-pill <?php echo $payCls; ?>"><?php echo s($payLabels[$s['payment']]); ?></span></td>
                <td style="text-align:right;white-space:nowrap">
                  <?php if ($canEdit): ?>
                    <button type="button" class="swim-as-ibtn" data-bd-edit="<?php echo (int) $s['id']; ?>" title="Editar" aria-label="Editar <?php echo s($s['name']); ?>"><?php echo swim_icon('edit'); ?></button>
                    <button type="button" class="swim-as-ibtn swim-as-ibtn--del" data-bd-del="<?php echo (int) $s['id']; ?>" title="Eliminar" aria-label="Eliminar <?php echo s($s['name']); ?>"><?php echo swim_icon('trash'); ?></button>
                  <?php else: ?>
                    <span class="swim-as-sub">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <tr data-bd-empty<?php echo $allSorted === [] ? '' : ' class="hidden"'; ?>><td colspan="<?php echo $canSensitive ? 6 : 5; ?>" class="swim-as-none"><?php echo $allSorted === [] ? 'No hay registros de alumnos en este periodo.' : 'No hay alumnos con esos filtros.'; ?></td></tr>
          </tbody>
        </table>
      </div>
      <p class="swim-as-sub" style="margin:0"><?php echo count($allSorted); ?> alumno(s) en <?php echo s($period['name']); ?>. Eliminar da de baja al alumno y lo retira del horario curso desde hoy; su historial se conserva.</p>
    </section>

    <?php if ($canEdit): ?>
    <div class="swim-modal hidden" data-swim-modal="as-confirm" role="alertdialog" aria-modal="true" aria-labelledby="swim-as-cf-title">
      <div class="swim-modal__box swim-as-modal swim-as-confirm">
        <div class="swim-as-confirm__head">
          <span class="swim-as-confirm__ico"><svg class="swim-ico swim-ico--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg></span>
          <h3 class="swim-as-confirm__title" id="swim-as-cf-title">¿Eliminar alumno?</h3>
        </div>
        <p class="swim-as-confirm__msg" data-confirm-msg></p>
        <div class="swim-as-confirm__foot">
          <button type="button" class="swim-as-btn swim-as-btn--ghost" data-swim-close>Cancelar</button>
          <button type="button" class="swim-as-btn swim-as-btn--rose" data-confirm-ok>Confirmar</button>
        </div>
      </div>
    </div>
    <div class="swim-modal hidden" data-swim-modal="as-student" role="dialog" aria-modal="true" aria-labelledby="swim-as-st-title">
      <div class="swim-modal__box swim-as-modal swim-as-modal--xl">
        <div class="swim-as-modal__head">
          <h3 class="swim-as-modal__title" id="swim-as-st-title" data-st-title>Registrar Nuevo Alumno</h3>
          <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
        </div>
        <form hx-boost="false" data-st-form>
          <input type="hidden" name="student_id" value="">
          <input type="hidden" name="period_id" value="<?php echo (int) $pidParam; ?>">
          <div class="swim-as-modal__body">
            <div class="swim-as-grid2">
              <div><label class="swim-as-lab" for="swim-as-f-fn">Nombre *</label><input id="swim-as-f-fn" name="first_name" required maxlength="120" class="<?php echo s(swim_field_classes('text', 'md')); ?>"></div>
              <div><label class="swim-as-lab" for="swim-as-f-ln">Apellidos *</label><input id="swim-as-f-ln" name="last_name" required maxlength="160" class="<?php echo s(swim_field_classes('text', 'md')); ?>"></div>
            </div>
            <div class="swim-as-grid2">
              <div>
                <label class="swim-as-lab" for="swim-as-f-cat">Categoría</label>
                <select id="swim-as-f-cat" name="category" class="<?php echo s(swim_field_classes('select', 'md')); ?>">
                  <?php foreach ($categories as $code => $c): ?><option value="<?php echo s($code); ?>"<?php echo $code === 'nino' ? ' selected' : ''; ?>><?php echo s($c['label']); ?></option><?php endforeach; ?>
                </select>
              </div>
              <div>
                <label class="swim-as-lab" for="swim-as-f-pay">Estado Mensualidad</label>
                <select id="swim-as-f-pay" name="payment_status" class="<?php echo s(swim_field_classes('select', 'md')); ?>">
                  <option value="pagado" selected>Pagado</option>
                  <option value="pendiente">Pendiente</option>
                  <option value="fallido">Vencido</option>
                  <option value="validacion">Validación pendiente</option>
                </select>
              </div>
            </div>
            <div data-st-contact>
              <div class="swim-as-grid2">
                <div><label class="swim-as-lab" for="swim-as-f-ph">Teléfono de Contacto *</label><input id="swim-as-f-ph" name="phone" type="tel" maxlength="20" class="<?php echo s(swim_field_classes('text', 'md')); ?>"></div>
                <div><label class="swim-as-lab" for="swim-as-f-em">Email Padres</label><input id="swim-as-f-em" name="email" type="email" maxlength="160" class="<?php echo s(swim_field_classes('text', 'md')); ?>"></div>
              </div>
              <div style="margin-top:16px"><label class="swim-as-lab" for="swim-as-f-tu">Nombre Padres / Tutores</label><input id="swim-as-f-tu" name="tutor" maxlength="160" placeholder="Ej. María Pérez (Madre)" class="<?php echo s(swim_field_classes('text', 'md')); ?>"></div>
            </div>
            <p class="swim-as-info hidden" data-st-nocontact>El contacto de la familia solo se puede ver y editar con el permiso de datos sensibles.</p>
            <div class="swim-as-grid2">
              <div>
                <span class="swim-as-lab">Días pedidos</span>
                <div class="swim-as-days">
                  <?php foreach ($dayNames as $letter => $dname): ?>
                    <label class="swim-as-day" title="<?php echo s($dname); ?>"><input type="checkbox" name="days[]" value="<?php echo s($letter); ?>"><span><?php echo s($letter); ?></span></label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div>
                <label class="swim-as-lab" for="swim-as-f-ts">Hora preferida</label>
                <div class="swim-row" style="gap:8px">
                  <input id="swim-as-f-ts" name="time_start" type="time" step="300" class="<?php echo s(swim_field_classes('text', 'md')); ?>" aria-label="Desde">
                  <span class="swim-as-sub">a</span>
                  <input name="time_end" type="time" step="300" class="<?php echo s(swim_field_classes('text', 'md')); ?>" aria-label="Hasta">
                </div>
              </div>
            </div>
            <p class="swim-as-sub" style="margin-bottom:0">El alumno queda inscrito en <?php echo s($period['name']); ?> como pendiente de cribado. El horario se asigna en el Pre-horario · Cribado.</p>
          </div>
          <div class="swim-as-modal__foot">
            <button type="button" class="swim-as-btn swim-as-btn--ghost" data-swim-close>Cancelar</button>
            <button type="submit" class="swim-as-btn swim-as-btn--indigo" data-st-submit>Crear Alumno</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>
<?php endif; ?>
  </main>

<style>
.swim-root[data-swim-view="asistencia"]{background:var(--sw-n-100);padding:12px}
[data-swim-view="asistencia"] .swim-as-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
[data-swim-view="asistencia"] .swim-as-top{display:flex;align-items:center;gap:14px 20px;flex-wrap:wrap;background:var(--sw-n-900);color:var(--sw-on);border:1px solid var(--sw-n-800);border-radius:16px;padding:12px 16px}
[data-swim-view="asistencia"] .swim-as-brand{display:flex;align-items:center;gap:12px}
[data-swim-view="asistencia"] .swim-as-brand__logo{padding:8px;background:var(--sw-a-700);border-radius:12px;display:inline-flex;color:var(--sw-on)}
[data-swim-view="asistencia"] .swim-as-brand__name{display:block;font-size:16px;font-weight:700;line-height:1.15;letter-spacing:-.01em}
[data-swim-view="asistencia"] .swim-as-brand__sub{display:block;font-size:10px;color:var(--sw-a-500);text-transform:uppercase;letter-spacing:.14em;font-weight:600}
[data-swim-view="asistencia"] .swim-as-tabs{display:flex;gap:6px;flex-wrap:wrap;flex:1 1 auto}
[data-swim-view="asistencia"] .swim-as-tab{display:inline-flex;align-items:center;gap:10px;padding:10px 16px;border-radius:12px;font-size:14px;font-weight:500;color:var(--sw-n-400);text-decoration:none;transition:all .15s}
[data-swim-view="asistencia"] .swim-as-tab:hover{background:var(--sw-n-800);color:var(--sw-on)}
[data-swim-view="asistencia"] .swim-as-tab.is-active{background:var(--sw-a-700);color:var(--sw-on);box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-a-700) 30%,transparent),0 4px 6px -4px color-mix(in srgb,var(--sw-a-700) 30%,transparent)}
[data-swim-view="asistencia"] .swim-as-version{font-size:12px;color:var(--sw-n-500);max-width:170px;line-height:1.35;margin-left:auto;padding-left:14px;border-left:1px solid var(--sw-n-800)}
[data-swim-view="asistencia"] .swim-as-main{max-width:1280px;margin:0 auto;padding:14px 20px 12px}
[data-swim-view="asistencia"] .swim-as-perbar{display:flex;justify-content:space-between;align-items:center;gap:8px 12px;flex-wrap:wrap;margin-bottom:18px;font-size:12px;color:var(--sw-n-500)}
[data-swim-view="asistencia"] .swim-as-perbar__t{display:inline-flex;align-items:center;gap:6px;font-weight:600}
[data-swim-view="asistencia"] .swim-as-stack>*+*{margin-top:24px}
[data-swim-view="asistencia"] .swim-as-h2{font-size:24px;font-weight:700;color:var(--sw-n-800);margin:0;line-height:1.3}
[data-swim-view="asistencia"] .swim-as-h3{font-size:16px;font-weight:700;color:var(--sw-n-800);margin:0}
[data-swim-view="asistencia"] .swim-as-lead{font-size:14px;color:var(--sw-n-500);margin:2px 0 0}
[data-swim-view="asistencia"] .swim-as-sub{font-size:12px;color:var(--sw-n-400)}
[data-swim-view="asistencia"] .swim-as-name{font-weight:600;color:var(--sw-n-800);font-size:14px}
[data-swim-view="asistencia"] .swim-as-strong{color:var(--sw-n-800)}
[data-swim-view="asistencia"] .swim-as-link{font-size:12px;font-weight:600;color:var(--sw-a-700);text-decoration:none;display:inline-flex;align-items:center;gap:4px}
[data-swim-view="asistencia"] .swim-as-link:hover{color:var(--sw-a-900)}
[data-swim-view="asistencia"] .swim-as-card{background:var(--sw-card);border:1px solid color-mix(in srgb,var(--sw-n-200) 80%,transparent);border-radius:16px;box-shadow:0 1px 2px 0 rgba(0,0,0,.05)}
[data-swim-view="asistencia"] .swim-as-pad6{padding:24px}[data-swim-view="asistencia"] .swim-as-pad5{padding:20px}
[data-swim-view="asistencia"] .swim-as-flush{overflow:hidden}
[data-swim-view="asistencia"] .swim-as-grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
[data-swim-view="asistencia"] .swim-as-modal__body .swim-as-grid2+*,[data-swim-view="asistencia"] .swim-as-modal__body>*+*{margin-top:16px}
/* KPI */
[data-swim-view="asistencia"] .swim-as-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
[data-swim-view="asistencia"] .swim-as-kpi{padding:20px;display:flex;align-items:center;gap:16px}
[data-swim-view="asistencia"] .swim-as-kpi__ico{width:48px;height:48px;border-radius:12px;display:grid;place-items:center;flex:none}
[data-swim-view="asistencia"] .swim-as-kpi__ico--indigo{background:var(--sw-a-50);color:var(--sw-a-700)}[data-swim-view="asistencia"] .swim-as-kpi__ico--amber{background:var(--sw-y-50);color:var(--sw-y-500)}[data-swim-view="asistencia"] .swim-as-kpi__ico--rose{background:var(--sw-r-50);color:var(--sw-r-600)}[data-swim-view="asistencia"] .swim-as-kpi__ico--emerald{background:var(--sw-g-50);color:var(--sw-g-600)}
[data-swim-view="asistencia"] .swim-as-kpi__l{display:block;font-size:12px;color:var(--sw-n-400);font-weight:500;text-transform:uppercase;letter-spacing:.05em}
[data-swim-view="asistencia"] .swim-as-kpi__v{display:block;font-size:24px;font-weight:700;color:var(--sw-n-800);line-height:1.3}
[data-swim-view="asistencia"] .swim-as-kpi__v--amber{color:var(--sw-y-500)}
[data-swim-view="asistencia"] .swim-as-kpi__s{display:block;font-size:12px;color:var(--sw-n-400)}
/* Aviso ámbar */
[data-swim-view="asistencia"] .swim-as-alert{background:var(--sw-y-50);border:1px solid var(--sw-y-100);border-radius:16px;padding:16px;display:flex;justify-content:space-between;align-items:center;gap:16px;box-shadow:0 1px 2px 0 rgba(0,0,0,.05)}
[data-swim-view="asistencia"] .swim-as-alert__ico{padding:8px;background:var(--sw-y-400);color:var(--sw-on);border-radius:12px;display:inline-flex;flex:none}
[data-swim-view="asistencia"] .swim-as-alert__t{font-size:14px;font-weight:700;color:var(--sw-y-900);margin:0}
[data-swim-view="asistencia"] .swim-as-alert__p{font-size:12px;color:var(--sw-y-600);margin:0}
[data-swim-view="asistencia"] .swim-as-info{background:var(--sw-y-50);border:1px dashed var(--sw-y-400);color:var(--sw-y-700);border-radius:12px;padding:10px 14px;font-size:13px;margin:0}
/* Botones */
[data-swim-view="asistencia"] .swim-as-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:8px 16px;border-radius:12px;font-size:12px;font-weight:600;border:1px solid transparent;cursor:pointer;white-space:nowrap;text-decoration:none;line-height:1.35;box-shadow:0 1px 3px 0 rgba(0,0,0,.1),0 1px 2px -1px rgba(0,0,0,.1);transition:background .15s}
[data-swim-view="asistencia"] .swim-as-btn[disabled]{opacity:.5;cursor:not-allowed}
[data-swim-view="asistencia"] .swim-as-btn--amber{background:var(--sw-y-500);color:var(--sw-on)}[data-swim-view="asistencia"] .swim-as-btn--amber:hover{background:var(--sw-y-600)}
[data-swim-view="asistencia"] .swim-as-btn--indigo{background:var(--sw-a-700);color:var(--sw-on)}[data-swim-view="asistencia"] .swim-as-btn--indigo:hover{background:var(--sw-a-800)}
[data-swim-view="asistencia"] .swim-as-btn--dark{background:var(--sw-n-800);color:var(--sw-on)}[data-swim-view="asistencia"] .swim-as-btn--dark:hover{background:var(--sw-n-900)}
[data-swim-view="asistencia"] .swim-as-btn--slate{background:var(--sw-n-700);color:var(--sw-on)}[data-swim-view="asistencia"] .swim-as-btn--slate:hover{background:var(--sw-n-800)}
[data-swim-view="asistencia"] .swim-as-btn--ghost{background:var(--sw-card);color:var(--sw-n-600);border-color:var(--sw-n-300);box-shadow:none}[data-swim-view="asistencia"] .swim-as-btn--ghost:hover{background:var(--sw-n-50)}
/* Listas y pastillas */
[data-swim-view="asistencia"] .swim-as-divide>*+*{border-top:1px solid var(--sw-n-100)}
[data-swim-view="asistencia"] .swim-as-toprow{padding:12px 0;display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:14px}
[data-swim-view="asistencia"] .swim-as-ini{width:36px;height:36px;border-radius:999px;background:var(--sw-n-100);display:grid;place-items:center;font-weight:700;color:var(--sw-n-600);font-size:12px;flex:none}
[data-swim-view="asistencia"] .swim-as-date{min-width:62px;padding:6px 8px;border-radius:10px;background:var(--sw-y-50);color:var(--sw-y-600);font-size:12px;font-weight:700;text-align:center;flex:none}
[data-swim-view="asistencia"] .swim-as-pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap;line-height:1.35}
[data-swim-view="asistencia"] .swim-as-pill--bold{font-weight:700}
[data-swim-view="asistencia"] .swim-as-pill--rose{background:var(--sw-r-100);color:var(--sw-r-700)}[data-swim-view="asistencia"] .swim-as-pill--amber{background:var(--sw-y-50);color:var(--sw-y-600)}[data-swim-view="asistencia"] .swim-as-pill--emerald{background:var(--sw-g-100);color:var(--sw-g-700)}[data-swim-view="asistencia"] .swim-as-pill--slate{background:var(--sw-n-100);color:var(--sw-n-700)}[data-swim-view="asistencia"] .swim-as-pill--teal{background:var(--sw-g-100);color:var(--sw-g-700);padding:1px 8px;font-size:11px}
[data-swim-view="asistencia"] .swim-as-chip{display:inline-block;font-size:12px;padding:2px 8px;border-radius:999px;font-weight:500;background:var(--sw-n-100);color:var(--sw-n-500);white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-chip--ok{background:var(--sw-g-100);color:var(--sw-g-700)}
[data-swim-view="asistencia"] .swim-as-freed{font-size:12px;font-weight:700;color:var(--sw-y-600);background:var(--sw-y-50);border:2px dashed var(--sw-y-400);border-radius:10px;padding:4px 10px;text-decoration:none;white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-empty{color:var(--sw-n-400);font-size:14px;text-align:center;padding:24px 8px}
[data-swim-view="asistencia"] .swim-as-empty--pad{padding:40px 16px}
[data-swim-view="asistencia"] .swim-as-none{text-align:center;padding:48px 16px;color:var(--sw-n-400);font-size:14px}
/* Ranking */
[data-swim-view="asistencia"] .swim-as-toolbar{padding:16px;display:flex;gap:16px;justify-content:space-between;align-items:center}
[data-swim-view="asistencia"] .swim-as-toolbar__sel{display:flex;flex-wrap:wrap;gap:12px}
[data-swim-view="asistencia"] .swim-as-search{position:relative;flex:1 1 auto;min-width:0;display:block}
[data-swim-view="asistencia"] .swim-as-search__i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--sw-n-400);display:inline-flex;pointer-events:none}
[data-swim-view="asistencia"] .swim-as-search__in{padding-left:36px!important;width:100%}
[data-swim-view="asistencia"] .swim-as-list>*+*{margin-top:12px}
[data-swim-view="asistencia"] .swim-as-rk{padding:20px;display:flex;justify-content:space-between;align-items:center;gap:16px;transition:all .2s}
[data-swim-view="asistencia"] .swim-as-rk.is-critical{border-left:4px solid var(--sw-r-500)}
[data-swim-view="asistencia"] .swim-as-rk__main{min-width:0}
[data-swim-view="asistencia"] .swim-as-pos{width:32px;height:32px;border-radius:999px;display:grid;place-items:center;font-weight:700;font-size:12px;background:var(--sw-n-100);color:var(--sw-n-600);flex:none}
[data-swim-view="asistencia"] .swim-as-pos.is-first{background:var(--sw-y-50);color:var(--sw-y-600)}
[data-swim-view="asistencia"] .swim-as-rk__name{font-weight:700;color:var(--sw-n-800);font-size:16px;margin:0}
[data-swim-view="asistencia"] .swim-as-code{font-size:12px;background:var(--sw-n-100);color:var(--sw-n-600);padding:2px 8px;border-radius:4px;font-family:"Geist Mono",ui-monospace,SFMono-Regular,Menlo,monospace}
[data-swim-view="asistencia"] .swim-as-ne{font-size:11px;font-weight:700;color:var(--sw-y-600);background:var(--sw-y-50);border-radius:6px;padding:1px 6px;cursor:help}
[data-swim-view="asistencia"] .swim-as-meta{font-size:12px;color:var(--sw-n-500);margin-top:2px;display:flex;flex-wrap:wrap;gap:4px 12px}
[data-swim-view="asistencia"] .swim-as-meta b{color:var(--sw-n-600)}
[data-swim-view="asistencia"] .swim-as-restricted{color:var(--sw-n-400);font-style:italic}
[data-swim-view="asistencia"] .swim-as-note{margin-top:8px;font-size:12px;background:var(--sw-n-50);padding:8px;border-radius:8px;border:1px solid var(--sw-n-100);color:var(--sw-n-600);font-style:italic}
[data-swim-view="asistencia"] .swim-as-rk__side{display:flex;align-items:center;gap:16px;flex:none}
[data-swim-view="asistencia"] .swim-as-prev{display:block;font-size:11px;color:var(--sw-n-400);margin-top:4px}
[data-swim-view="asistencia"] .swim-as-call{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:12px;font-size:12px;font-weight:600;border:0;cursor:pointer;background:var(--sw-g-600);color:var(--sw-on);box-shadow:0 1px 2px 0 rgba(0,0,0,.05);white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-call:hover{background:var(--sw-g-700)}
[data-swim-view="asistencia"] .swim-as-call.is-called{background:var(--sw-g-100);color:var(--sw-g-800)}[data-swim-view="asistencia"] .swim-as-call.is-called:hover{background:var(--sw-g-200)}
/* Modales */
[data-swim-view="asistencia"] .swim-as-modal{max-width:512px;border-radius:16px}
[data-swim-view="asistencia"] .swim-as-modal--xl{max-width:576px}
[data-swim-view="asistencia"] .swim-as-modal form{display:flex;flex-direction:column;min-height:0;overflow:hidden}
[data-swim-view="asistencia"] .swim-as-modal__head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:24px 24px 0;padding-bottom:12px;border-bottom:1px solid var(--sw-n-100)}
[data-swim-view="asistencia"] .swim-as-modal__title{font-size:18px;font-weight:700;color:var(--sw-n-800);margin:0}
[data-swim-view="asistencia"] .swim-as-modal__body{padding:16px 24px 0;overflow:auto;font-size:14px}
[data-swim-view="asistencia"] .swim-as-modal__foot{display:flex;justify-content:flex-end;gap:12px;margin:24px 24px 24px;padding-top:12px;border-top:1px solid var(--sw-n-100)}
[data-swim-view="asistencia"] .swim-as-lab{display:block;font-size:12px;font-weight:600;color:var(--sw-n-700);margin-bottom:4px}
[data-swim-view="asistencia"] .swim-as-phonebox{background:var(--sw-n-50);padding:12px;border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:12px;border:1px solid var(--sw-n-200);flex-wrap:wrap}
[data-swim-view="asistencia"] .swim-as-phonebox__l{display:block;font-size:12px;color:var(--sw-n-500)}
[data-swim-view="asistencia"] .swim-as-phonebox__v{display:block;font-weight:600;color:var(--sw-n-800)}
[data-swim-view="asistencia"] .swim-as-phonebox__t{display:block;font-size:12px;color:var(--sw-n-400)}
[data-swim-view="asistencia"] .swim-as-mini{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;color:var(--sw-on);text-decoration:none}
[data-swim-view="asistencia"] .swim-as-mini--call{background:var(--sw-g-600)}[data-swim-view="asistencia"] .swim-as-mini--call:hover{background:var(--sw-g-700)}
[data-swim-view="asistencia"] .swim-as-mini--wa{background:var(--sw-g-500)}[data-swim-view="asistencia"] .swim-as-mini--wa:hover{background:var(--sw-g-600)}
[data-swim-view="asistencia"] .swim-as-mini.is-off{opacity:.45;pointer-events:none}
[data-swim-view="asistencia"] .swim-as-state{flex:1;padding:8px;border-radius:12px;font-size:12px;font-weight:600;border:1px solid var(--sw-n-200);background:var(--sw-card);color:var(--sw-n-600);cursor:pointer}
[data-swim-view="asistencia"] .swim-as-state[data-call-state="1"].is-on{background:var(--sw-g-50);border-color:var(--sw-g-500);color:var(--sw-g-700)}
[data-swim-view="asistencia"] .swim-as-state[data-call-state="0"].is-on{background:var(--sw-y-50);border-color:var(--sw-y-400);color:var(--sw-y-600)}
[data-swim-view="asistencia"] .swim-as-days{display:flex;gap:6px;flex-wrap:wrap}
[data-swim-view="asistencia"] .swim-as-day{cursor:pointer;position:relative}
[data-swim-view="asistencia"] .swim-as-day input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="asistencia"] .swim-as-day span{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;border:1px solid var(--sw-n-300);font-size:13px;font-weight:700;color:var(--sw-n-600);background:var(--sw-card)}
[data-swim-view="asistencia"] .swim-as-day input:checked+span{background:var(--sw-a-700);border-color:var(--sw-a-700);color:var(--sw-on)}
[data-swim-view="asistencia"] .swim-as-day input:focus-visible+span{outline:2px solid var(--sw-a-600);outline-offset:2px}
/* Toma de asistencia */
[data-swim-view="asistencia"] .swim-as-listhead{padding:16px;background:var(--sw-n-50);border-bottom:1px solid var(--sw-n-200);display:flex;justify-content:space-between;align-items:center;gap:8px 16px;flex-wrap:wrap}
[data-swim-view="asistencia"] .swim-as-listhead__t{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--sw-n-500)}
[data-swim-view="asistencia"] .swim-as-listhead__c{font-size:12px;color:var(--sw-n-500);display:flex;gap:10px;flex-wrap:wrap;flex:1 1 auto;justify-content:center}
[data-swim-view="asistencia"] .swim-as-listhead__d{font-size:12px;color:var(--sw-n-400)}[data-swim-view="asistencia"] .swim-as-listhead__d b{color:var(--sw-n-700)}
[data-swim-view="asistencia"] .swim-as-group{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 16px;background:color-mix(in srgb,var(--sw-n-50) 80%,transparent);border-top:1px solid var(--sw-n-100);border-bottom:1px solid var(--sw-n-100);font-size:12px;color:var(--sw-n-600)}
[data-swim-view="asistencia"] .swim-as-group__dot{width:10px;height:10px;border-radius:999px;background:var(--c,var(--sw-a-600));display:inline-block}
[data-swim-view="asistencia"] .swim-as-group__cap{margin-left:auto;color:var(--sw-n-400);font-weight:600}
[data-swim-view="asistencia"] .swim-as-trow{padding:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;border-top:1px solid var(--sw-n-100)}
[data-swim-view="asistencia"] .swim-as-trow:hover{background:color-mix(in srgb,var(--sw-n-50) 50%,transparent)}
[data-swim-view="asistencia"] .swim-as-trow[data-status="avisada"]{background:repeating-linear-gradient(135deg,var(--sw-y-50) 0 10px,var(--sw-card) 10px 20px)}
[data-swim-view="asistencia"] .swim-as-tag:empty{display:none}
[data-swim-view="asistencia"] .swim-as-tag{font-size:11px;font-weight:700;color:var(--sw-y-600);border:1px dashed var(--sw-y-400);border-radius:6px;padding:0 6px;background:var(--sw-y-50)}
[data-swim-view="asistencia"] .swim-as-marks{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}
[data-swim-view="asistencia"] .swim-as-mk{padding:6px 12px;border-radius:12px;font-size:12px;font-weight:600;border:1px solid var(--sw-n-200);background:var(--sw-card);color:var(--sw-n-600);cursor:pointer;transition:all .15s;white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-mk:hover:not([disabled]){background:var(--sw-n-100)}
[data-swim-view="asistencia"] .swim-as-mk[disabled]{opacity:.4;cursor:not-allowed}
[data-swim-view="asistencia"] .swim-as-mk.is-on{box-shadow:0 1px 2px 0 rgba(0,0,0,.05);color:var(--sw-on)}
[data-swim-view="asistencia"] .swim-as-mk--presente.is-on{background:var(--sw-g-600);border-color:var(--sw-g-600)}
[data-swim-view="asistencia"] .swim-as-mk--ausente.is-on{background:var(--sw-r-600);border-color:var(--sw-r-600)}
[data-swim-view="asistencia"] .swim-as-mk--justificado.is-on{background:var(--sw-y-400);border-color:var(--sw-y-400)}
[data-swim-view="asistencia"] .swim-as-mk--retraso.is-on{background:var(--sw-a-600);border-color:var(--sw-a-600)}
[data-swim-view="asistencia"] .swim-as-mk--avisada{border-style:dashed;color:var(--sw-y-600);border-color:var(--sw-y-200)}
[data-swim-view="asistencia"] .swim-as-mk--avisada.is-on{background:var(--sw-y-50);border:2px dashed var(--sw-y-500);color:var(--sw-y-700);opacity:1}
[data-swim-view="asistencia"] .swim-as-mk.is-busy{opacity:.6;pointer-events:none}
[data-swim-view="asistencia"] .swim-as-listfoot{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 16px;border-top:1px solid var(--sw-n-200);background:var(--sw-n-50)}
[data-swim-view="asistencia"] .swim-as-inter{font-size:12px;color:var(--sw-y-600);text-decoration:none;display:inline-flex;align-items:center;gap:6px;border:1px dashed var(--sw-y-400);background:var(--sw-y-50);border-radius:10px;padding:6px 10px}
[data-swim-view="asistencia"] .swim-as-notice{display:grid;grid-template-columns:minmax(0,2.2fr) minmax(0,1fr) minmax(0,1fr) minmax(0,1.6fr) auto;gap:12px;align-items:end}
/* QR */
[data-swim-view="asistencia"] .swim-as-seg{background:var(--sw-n-200);padding:4px;border-radius:12px;display:flex;gap:4px}
[data-swim-view="asistencia"] .swim-as-seg__b{padding:8px 16px;border-radius:8px;font-size:12px;font-weight:600;border:0;background:transparent;color:var(--sw-n-600);cursor:pointer;transition:all .15s}
[data-swim-view="asistencia"] .swim-as-seg__b.is-active{background:var(--sw-card);color:var(--sw-a-700);box-shadow:0 1px 2px 0 rgba(0,0,0,.05)}
[data-swim-view="asistencia"] .swim-as-scan{display:grid;grid-template-columns:1fr 1fr;gap:24px}
[data-swim-view="asistencia"] .swim-as-cam{background:var(--sw-n-900);border-radius:24px;padding:32px;color:var(--sw-on);text-align:center;display:flex;flex-direction:column;justify-content:center;align-items:center;min-height:320px;box-shadow:0 20px 25px -5px rgba(0,0,0,.1),0 8px 10px -6px rgba(0,0,0,.1);position:relative;overflow:hidden;border:1px solid var(--sw-n-800)}
[data-swim-view="asistencia"] .swim-as-cam__frame{width:192px;height:192px;border:2px dashed var(--sw-a-500);border-radius:16px;display:flex;align-items:center;justify-content:center;position:relative;animation:swimAsPulse 2s cubic-bezier(.4,0,.6,1) infinite}
[data-swim-view="asistencia"] .swim-as-cam__ico{color:var(--sw-a-500);display:inline-flex}
[data-swim-view="asistencia"] .swim-as-cam__line{position:absolute;left:0;right:0;top:50%;height:2px;background:var(--sw-a-600);box-shadow:0 0 12px 2px color-mix(in srgb,var(--sw-a-600) 50%,transparent);animation:swimAsScan 2.4s ease-in-out infinite}
[data-swim-view="asistencia"] .swim-as-cam__txt{font-size:12px;color:var(--sw-n-400);margin:24px 0 0}
@keyframes swimAsPulse{0%,100%{opacity:1}50%{opacity:.5}}
@keyframes swimAsScan{0%,100%{top:12%}50%{top:88%}}
@media (prefers-reduced-motion:reduce){[data-swim-view="asistencia"] .swim-as-cam__frame,[data-swim-view="asistencia"] .swim-as-cam__line{animation:none}}
[data-swim-view="asistencia"] .swim-as-upper{text-transform:uppercase;flex:1 1 auto;min-width:0}
[data-swim-view="asistencia"] .swim-as-eyebrow{font-size:12px;font-weight:700;color:var(--sw-n-400);text-transform:uppercase;letter-spacing:.05em;margin:0 0 12px}
[data-swim-view="asistencia"] .swim-as-tap{max-height:224px;overflow-y:auto;padding-right:4px;display:flex;flex-direction:column;gap:8px}
[data-swim-view="asistencia"] .swim-as-tap__i{padding:12px;background:var(--sw-n-50);border-radius:12px;border:1px solid var(--sw-n-100);display:flex;justify-content:space-between;align-items:center;gap:8px;cursor:pointer;transition:all .15s;width:100%;font:inherit;color:inherit}
[data-swim-view="asistencia"] .swim-as-tap__i:hover:not([disabled]){background:color-mix(in srgb,var(--sw-a-50) 60%,transparent)}
[data-swim-view="asistencia"] .swim-as-tap__i.is-in{background:var(--sw-g-50);border-color:var(--sw-g-100)}
[data-swim-view="asistencia"] .swim-as-tap__n{display:block;font-weight:600;color:var(--sw-n-800);font-size:14px}
[data-swim-view="asistencia"] .swim-as-codebox{padding:4px 10px;background:var(--sw-card);border:1px solid var(--sw-n-200);border-radius:8px;font-size:12px;font-family:"Geist Mono",ui-monospace,SFMono-Regular,Menlo,monospace;color:var(--sw-n-600);white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-passwrap{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px 0 0}
[data-swim-view="asistencia"] .swim-as-pass{width:320px;max-width:100%;background:var(--sw-n-900);color:var(--sw-on);border-radius:16px;padding:24px;box-shadow:0 25px 50px -12px rgba(0,0,0,.25);border:1px solid var(--sw-n-800);position:relative}
[data-swim-view="asistencia"] .swim-as-pass__top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px}
[data-swim-view="asistencia"] .swim-as-pass__eyebrow{display:block;font-size:10px;color:var(--sw-a-500);font-weight:700;text-transform:uppercase;letter-spacing:.05em}
[data-swim-view="asistencia"] .swim-as-pass__name{font-size:18px;font-weight:700;margin:0;color:var(--sw-on)}
[data-swim-view="asistencia"] .swim-as-pass__last{font-size:12px;color:var(--sw-n-300);margin:0}
[data-swim-view="asistencia"] .swim-as-pass__av{width:32px;height:32px;border-radius:999px;background:var(--sw-a-700);display:grid;place-items:center;font-weight:700;font-size:12px;flex:none}
[data-swim-view="asistencia"] .swim-as-pass__qrbox{background:var(--sw-card);padding:16px;border-radius:12px;color:var(--sw-n-900);display:flex;flex-direction:column;align-items:center;margin-bottom:16px}
[data-swim-view="asistencia"] .swim-as-pass__qr{width:128px;height:128px;display:grid;place-items:center}
[data-swim-view="asistencia"] .swim-as-pass__qr svg,[data-swim-view="asistencia"] .swim-as-pass__qr canvas{width:128px;height:128px;display:block;image-rendering:pixelated}
[data-swim-view="asistencia"] .swim-as-pass__code{font-family:"Geist Mono",ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;font-weight:700;margin-top:8px;color:var(--sw-n-700)}
[data-swim-view="asistencia"] .swim-as-pass__info{font-size:11px;color:var(--sw-n-400);line-height:1.55}
[data-swim-view="asistencia"] .swim-as-pass__info b{color:var(--sw-n-400)}
[data-swim-view="asistencia"] [data-qr-print]{margin-top:24px;padding:10px 20px}
/* Base de datos */
[data-swim-view="asistencia"] .swim-as-tablewrap{overflow-x:auto}
[data-swim-view="asistencia"] .swim-as-table{width:100%;text-align:left;font-size:14px;color:var(--sw-n-600);border-collapse:collapse}
[data-swim-view="asistencia"] .swim-as-table thead{background:var(--sw-n-50);color:var(--sw-n-500);font-size:12px;text-transform:uppercase;font-weight:700;border-bottom:1px solid var(--sw-n-200)}
[data-swim-view="asistencia"] .swim-as-table th{padding:16px;font-weight:700;white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-table td{padding:16px;border-top:1px solid var(--sw-n-100);vertical-align:middle}
[data-swim-view="asistencia"] .swim-as-table tbody tr:hover td{background:color-mix(in srgb,var(--sw-n-50) 50%,transparent)}
[data-swim-view="asistencia"] .swim-as-ibtn{padding:6px;color:var(--sw-n-500);background:transparent;border:0;border-radius:8px;cursor:pointer;display:inline-flex;margin-left:6px}
[data-swim-view="asistencia"] .swim-as-ibtn:hover{background:var(--sw-n-100);color:var(--sw-a-700)}
[data-swim-view="asistencia"] .swim-as-ibtn--del:hover{color:var(--sw-r-600)}
/* Capa de alertas (Playoff) */
[data-swim-view="asistencia"] .swim-as-alertbadge{background:var(--sw-y-50);color:var(--sw-y-700);font-size:12px;font-weight:700;padding:2px 10px;border-radius:999px;white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-afilter{display:flex;gap:8px;flex-wrap:wrap}
[data-swim-view="asistencia"] .swim-as-afilter__b{padding:6px 14px;border-radius:12px;font-size:12px;font-weight:700;border:0;cursor:pointer;white-space:nowrap;background:var(--sw-n-100);color:var(--sw-n-600);transition:all .15s}
[data-swim-view="asistencia"] .swim-as-afilter__b--all.is-on{background:var(--sw-n-800);color:var(--sw-on);box-shadow:0 1px 3px rgba(0,0,0,.15)}
[data-swim-view="asistencia"] .swim-as-afilter__b--alerts{background:var(--sw-y-50);color:var(--sw-y-700)}
[data-swim-view="asistencia"] .swim-as-afilter__b--alerts:hover{background:var(--sw-y-100)}
[data-swim-view="asistencia"] .swim-as-afilter__b--alerts.is-on{background:var(--sw-y-400);color:var(--sw-n-900);box-shadow:0 0 0 2px var(--sw-y-200)}
[data-swim-view="asistencia"] .swim-as-trow.is-alert{background:color-mix(in srgb,var(--sw-y-50) 60%,transparent);border-left:4px solid var(--sw-y-400)}
[data-swim-view="asistencia"] .swim-as-adot{width:12px;height:12px;border-radius:999px;background:var(--sw-g-500);flex:none;margin-top:5px}
[data-swim-view="asistencia"] .swim-as-adot.is-alert{background:var(--sw-y-400);animation:swimAsPulse 1.6s ease-in-out infinite}
[data-swim-view="asistencia"] .swim-as-areason{margin:2px 0 2px;font-size:11px;color:var(--sw-n-500)}
[data-swim-view="asistencia"] .swim-as-areason.is-alert{color:var(--sw-y-700);font-weight:700}
[data-swim-view="asistencia"] .swim-as-sync{font-size:12px;color:var(--sw-n-500);display:inline-flex;align-items:center;gap:6px}
[data-swim-view="asistencia"] .swim-as-sync svg{color:var(--sw-g-600)}
[data-swim-view="asistencia"] .swim-as-unmark{padding:4px 8px;border-radius:8px;font-size:11px;font-weight:600;border:1px solid var(--sw-n-200);background:var(--sw-n-50);color:var(--sw-n-500);cursor:pointer;white-space:nowrap;align-self:center}
[data-swim-view="asistencia"] .swim-as-unmark:hover:not([disabled]){background:var(--sw-n-100);color:var(--sw-r-700)}
[data-swim-view="asistencia"] .swim-as-unmark[disabled]{opacity:.45;cursor:not-allowed}
/* QR: fecha operativa, últimos registros y sesiones del día */
[data-swim-view="asistencia"] .swim-as-opdate{font-size:11px;color:var(--sw-n-400);margin:-16px 0 20px}
[data-swim-view="asistencia"] .swim-as-norec{font-size:14px;color:var(--sw-n-400);font-style:italic;margin:0}
[data-swim-view="asistencia"] .swim-as-reclist{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
[data-swim-view="asistencia"] .swim-as-reclist li{display:flex;justify-content:space-between;gap:8px 12px;flex-wrap:wrap;font-size:14px;border-bottom:1px solid var(--sw-n-50);padding:8px 0}
[data-swim-view="asistencia"] .swim-as-reclist__n{font-weight:600;color:var(--sw-n-800)}
[data-swim-view="asistencia"] .swim-as-reclist__m{font-size:12px;color:var(--sw-n-400);white-space:nowrap}
[data-swim-view="asistencia"] .swim-as-sessions{border:1px solid var(--sw-n-200);background:var(--sw-n-50);border-radius:16px;padding:16px;font-size:12px;color:var(--sw-n-600);align-self:start}
[data-swim-view="asistencia"] .swim-as-sessions__t{font-weight:700;margin:0 0 8px}
[data-swim-view="asistencia"] .swim-as-sessions__i{margin:0 0 4px}
/* ConfirmModal del prototipo */
[data-swim-view="asistencia"] .swim-as-confirm{max-width:28rem;padding:24px}
[data-swim-view="asistencia"] .swim-as-confirm__head{display:flex;align-items:center;gap:12px;color:var(--sw-y-500);margin-bottom:12px}
[data-swim-view="asistencia"] .swim-as-confirm__ico{display:inline-flex}
[data-swim-view="asistencia"] .swim-as-confirm__title{font-size:18px;font-weight:700;color:var(--sw-n-800);margin:0}
[data-swim-view="asistencia"] .swim-as-confirm__msg{color:var(--sw-n-600);font-size:14px;margin:0 0 24px}
[data-swim-view="asistencia"] .swim-as-confirm__foot{display:flex;justify-content:flex-end;gap:12px}
[data-swim-view="asistencia"] .swim-as-btn--rose{background:var(--sw-r-600);color:var(--sw-on)}[data-swim-view="asistencia"] .swim-as-btn--rose:hover{background:var(--sw-r-700)}
[data-swim-view="asistencia"] .swim-as-pill--blue{background:var(--sw-a-100);color:var(--sw-a-700)}
/* Responsive */
@media (max-width:1100px){[data-swim-view="asistencia"] .swim-as-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}[data-swim-view="asistencia"] .swim-as-notice{grid-template-columns:1fr 1fr}[data-swim-view="asistencia"] .swim-as-notice__st,[data-swim-view="asistencia"] .swim-as-notice__notes{grid-column:1/-1}}
@media (max-width:1023px){[data-swim-view="asistencia"] .swim-as-scan{grid-template-columns:1fr}}
@media (max-width:767px){
  .swim-root[data-swim-view="asistencia"]{padding:8px}
  [data-swim-view="asistencia"] .swim-as-main{padding:20px 4px 8px}
  [data-swim-view="asistencia"] .swim-as-top{padding:12px}
  [data-swim-view="asistencia"] .swim-as-tabs{order:3;flex-basis:100%;overflow-x:auto;flex-wrap:nowrap;padding-bottom:2px}
  [data-swim-view="asistencia"] .swim-as-tab{padding:8px 12px;font-size:13px;flex:none}
  [data-swim-view="asistencia"] .swim-as-version{display:none}
  [data-swim-view="asistencia"] .swim-as-toolbar{flex-direction:column;align-items:stretch}
  [data-swim-view="asistencia"] .swim-as-toolbar__sel>*{flex:1 1 140px}
  [data-swim-view="asistencia"] .swim-as-rk{flex-direction:column;align-items:flex-start}
  [data-swim-view="asistencia"] .swim-as-rk__side{width:100%;justify-content:space-between;border-top:1px solid var(--sw-n-100);padding-top:12px;flex-wrap:wrap;gap:10px 12px;min-width:0}
  [data-swim-view="asistencia"] .swim-as-rk__side>div{min-width:0;flex:1 1 150px}
  [data-swim-view="asistencia"] .swim-as-rk .swim-as-pill{white-space:normal}
  [data-swim-view="asistencia"] .swim-as-rk .swim-as-call{white-space:normal;text-align:left}
  [data-swim-view="asistencia"] .swim-as-rk__main{width:100%}
  [data-swim-view="asistencia"] .swim-as-alert{flex-direction:column;align-items:flex-start}
  [data-swim-view="asistencia"] .swim-as-trow{flex-direction:column;align-items:flex-start}
  [data-swim-view="asistencia"] .swim-as-marks{width:100%;justify-content:flex-start}
  [data-swim-view="asistencia"] .swim-as-mk{flex:1 1 auto}
  [data-swim-view="asistencia"] .swim-as-toprow{flex-wrap:wrap}
  [data-swim-view="asistencia"] .swim-as-toprow>:last-child{margin-left:48px}
}
@media (max-width:639px){[data-swim-view="asistencia"] .swim-as-kpis,[data-swim-view="asistencia"] .swim-as-grid2,[data-swim-view="asistencia"] .swim-as-notice{grid-template-columns:1fr}[data-swim-view="asistencia"] .swim-as-h2{font-size:21px}}
@media print{
  html.swim-as-printing body *{visibility:hidden!important}
  html.swim-as-printing [data-swim-view="asistencia"] .swim-as-pass,html.swim-as-printing [data-swim-view="asistencia"] .swim-as-pass *{visibility:visible!important}
  html.swim-as-printing [data-swim-view="asistencia"] .swim-as-pass{position:fixed;left:24px;top:24px;box-shadow:none;-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
</style>
<script data-fragment-script="swim-asistencia">
(function () {
  var root = document.querySelector('[data-swim-view="asistencia"]'); if (!root) return;
  var DATA = <?php echo swim_js($payload); ?>;
  var UI = window.SwimUI; if (!UI) return;
  var byId = {}; DATA.students.forEach(function (s) { byId[s.id] = s; });
  function norm(v) { return String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function q(sel) { return root.querySelector(sel); }
  function qa(sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }
  function withParams(extra) {
    var url = DATA.baseUrl; Object.keys(extra).forEach(function (k) { if (extra[k] !== '' && extra[k] !== null && extra[k] !== undefined) url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(extra[k]); });
    return url;
  }
  function busy(btn, on) { if (!btn) return; btn.disabled = !!on; btn.classList.toggle('is-busy', !!on); }

  // Pestañas: en móvil la tira se desplaza; deja visible la activa.
  var at = q('.swim-as-tab.is-active');
  if (at && at.parentNode.scrollWidth > at.parentNode.clientWidth) { at.parentNode.scrollLeft = Math.max(0, at.offsetLeft - at.parentNode.offsetLeft - 16); }
  // Periodo
  var per = q('[data-as-period]');
  if (per) per.addEventListener('change', function () { UI.go('router.php?view=natacion_asistencia&tab=' + encodeURIComponent(DATA.tab) + '&period_id=' + encodeURIComponent(per.value)); });

  // ── Ranking ──
  var rkQ = q('[data-rk-q]'), rkCat = q('[data-rk-cat]'), rkState = q('[data-rk-state]');
  function rkFilter() {
    var text = norm(rkQ ? rkQ.value : ''), cat = rkCat ? rkCat.value : '', state = rkState ? rkState.value : 'todos', n = 0;
    qa('[data-rk-item]').forEach(function (el) {
      var ok = !text || norm(el.getAttribute('data-hay')).indexOf(text) >= 0;
      if (ok && cat.indexOf('cat:') === 0) ok = el.getAttribute('data-cat') === cat.slice(4);
      if (ok && cat.indexOf('prof:') === 0) ok = (',' + el.getAttribute('data-prof') + ',').indexOf(',' + cat.slice(5) + ',') >= 0;
      if (ok && state !== 'todos') ok = (state === 'llamados') === (el.getAttribute('data-called') === '1');
      el.classList.toggle('hidden', !ok);
      if (ok) { var pos = el.querySelector('[data-rk-pos]'); pos.textContent = '#' + (n + 1); pos.classList.toggle('is-first', n === 0); n++; }
    });
    var empty = q('[data-rk-empty]'); if (empty && qa('[data-rk-item]').length) { empty.textContent = 'No se encontraron alumnos con los filtros seleccionados.'; empty.classList.toggle('hidden', n > 0); }
  }
  if (rkQ) { rkQ.addEventListener('input', UI.debounce(rkFilter, 120)); rkCat.addEventListener('change', rkFilter); rkState.addEventListener('change', rkFilter); rkFilter(); }

  // CallModal
  var callForm = q('[data-call-form]');
  function setCallState(v) { callForm.elements.called.value = v ? '1' : '0'; qa('[data-call-state]').forEach(function (b) { var on = b.getAttribute('data-call-state') === (v ? '1' : '0'); b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); }); }
  root.addEventListener('click', function (e) {
    var c = e.target.closest('[data-call]'); if (c && callForm) {
      var s = byId[c.getAttribute('data-call')]; if (!s) return;
      callForm.elements.student_id.value = s.id;
      q('[data-call-sub]').textContent = s.name + ' (' + s.category_label + ')' + (s.called_at ? ' · última llamada ' + s.called_at.slice(0, 16) : '');
      var digits = String(s.phone || '').replace(/[^0-9+]/g, '');
      q('[data-call-phone]').textContent = s.phone || 'Sin teléfono registrado';
      q('[data-call-tutor]').textContent = s.tutor || '';
      var intl = digits.replace(/^\+/, ''); if (intl.indexOf('00') === 0) intl = intl.slice(2); if (intl.length === 9) intl = '34' + intl;
      var tel = q('[data-call-tel]'), wa = q('[data-call-wa]');
      tel.setAttribute('href', digits ? 'tel:' + digits : '#'); tel.classList.toggle('is-off', !digits);
      wa.setAttribute('href', digits ? 'https://wa.me/' + intl + '?text=' + encodeURIComponent('Hola, nos comunicamos de la academia sobre las asistencias de ' + s.first_name + '.') : '#'); wa.classList.toggle('is-off', !digits);
      setCallState(!!s.called);
      callForm.elements.notes.value = s.call_notes || '';
      UI.openModal('as-call');
      return;
    }
    var st = e.target.closest('[data-call-state]'); if (st && callForm) { setCallState(st.getAttribute('data-call-state') === '1'); }
  });
  if (callForm) callForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = callForm.querySelector('[type=submit]'); busy(btn, true);
    UI.post(DATA.view, 'followup_save', { period_id: DATA.periodId, student_id: callForm.elements.student_id.value, called: callForm.elements.called.value, notes: callForm.elements.notes.value })
      .then(function (r) { busy(btn, false); if (r && r.ok) UI.closeModal('as-call'); UI.handle(r); });
  });

  // ── Toma de asistencia ──
  var tkDate = q('[data-tk-date]'), tkSlot = q('[data-tk-slot]');
  if (tkDate) tkDate.addEventListener('change', function () { if (tkDate.value) UI.go(withParams({ tab: 'toma', date: tkDate.value })); });
  if (tkSlot) tkSlot.addEventListener('change', function () { UI.go(withParams({ tab: 'toma', date: DATA.date, slot: tkSlot.value !== '0' ? tkSlot.value : '' })); });
  function tkPaint(row) {
    var st = row.getAttribute('data-status');
    row.querySelectorAll('[data-mk]').forEach(function (b) { var on = b.getAttribute('data-mk') === st; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    var tag = row.querySelector('[data-tk-tag]'); if (tag) tag.textContent = st === 'avisada' ? 'Hueco libre' : (st === 'reservado' ? 'Reservado' : '');
    var un = row.querySelector('[data-unmark]'); if (un) { un.classList.toggle('hidden', st === 'pendiente' || st === 'reservado' || st === 'cambio'); un.disabled = DATA.future && st !== 'avisada'; }
  }
  // Toast con enlace («Ver en Horario Diario»): el kit solo pinta texto.
  function linkToast(msg, label, url) {
    var host = document.querySelector('.swim-toasts'); if (!host) { UI.toast(msg, 'success'); host = document.querySelector('.swim-toasts'); var last = host && host.lastChild; if (last) last.remove(); }
    var t = document.createElement('div'); t.className = 'swim-toast swim-toast--ok'; t.setAttribute('role', 'status');
    var span = document.createElement('span'); span.textContent = msg; t.appendChild(span);
    var b = document.createElement('button'); b.type = 'button'; b.textContent = label;
    b.setAttribute('style', 'flex:none;background:var(--sw-card);color:var(--sw-g-700);border:0;border-radius:10px;padding:6px 10px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;white-space:nowrap');
    b.addEventListener('click', function () { t.remove(); UI.go(url); });
    t.appendChild(b); host.appendChild(t);
    setTimeout(function () { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 320); }, 6000);
  }
  // Filtro «Todos los Registros / ⚠ Solo Alertas (N)» (respeta ?alerts=1 del Panel).
  function tkFilter(mode) {
    var only = mode === 'alerts';
    qa('[data-tk-filter]').forEach(function (b) { var on = b.getAttribute('data-tk-filter') === mode; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    var shown = 0;
    qa('[data-tk-row]').forEach(function (r) { var hide = only && !r.hasAttribute('data-alert'); r.classList.toggle('hidden', hide); if (!hide) shown++; });
    qa('[data-tk-group]').forEach(function (g) { var n = g.nextElementSibling, any = false; while (n && n.hasAttribute('data-tk-row')) { if (!n.classList.contains('hidden')) any = true; n = n.nextElementSibling; } g.classList.toggle('hidden', !any); });
    var none = q('[data-tk-noalerts]'); if (none) none.classList.toggle('hidden', !(only && shown === 0));
    root.setAttribute('data-swim-url', withParams({ tab: 'toma', date: DATA.date !== DATA.today ? DATA.date : '', slot: DATA.slot || '', alerts: only ? '1' : '' }));
  }
  qa('[data-tk-filter]').forEach(function (b) { b.addEventListener('click', function () { tkFilter(b.getAttribute('data-tk-filter')); }); });
  if (q('[data-tk-filter="alerts"].is-on')) tkFilter('alerts');
  function tkCounts() {
    var box = q('[data-tk-counts]'); if (!box) return;
    var c = { presente: 0, ausente: 0, justificado: 0, retraso: 0, avisada: 0, pendiente: 0 };
    qa('[data-tk-row]').forEach(function (r) { var s = r.getAttribute('data-status'); if (s === 'reservado') s = 'pendiente'; if (c[s] !== undefined) c[s]++; });
    box.innerHTML = '<span style="color:var(--sw-g-700)">✓ ' + c.presente + '</span><span style="color:var(--sw-r-700)">✕ ' + c.ausente + '</span><span style="color:var(--sw-y-600)">⚠ ' + c.justificado + '</span><span style="color:var(--sw-a-600)">◷ ' + c.retraso + '</span><span style="color:var(--sw-y-700)">Avisadas ' + c.avisada + '</span><span>Sin marcar ' + c.pendiente + '</span>';
  }
  qa('[data-tk-row]').forEach(tkPaint); tkCounts();
  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mk], [data-unmark]'); if (!b || b.disabled) return;
    var row = b.closest('[data-tk-row]'); if (!row) return;
    // Como el prototipo: pulsar un estado lo fija (aunque ya esté marcado). Quitar la marca va en «Quitar».
    var status = b.hasAttribute('data-unmark') ? 'pendiente' : b.getAttribute('data-mk');
    if (DATA.future && status !== 'avisada' && status !== 'pendiente') return;
    row.querySelectorAll('[data-mk], [data-unmark]').forEach(function (x) { x.classList.add('is-busy'); });
    UI.post(DATA.view, 'attendance_mark', { date: DATA.date, slot_id: row.getAttribute('data-slot'), student_id: row.getAttribute('data-student'), status: status })
      .then(function (r) {
        row.querySelectorAll('[data-mk], [data-unmark]').forEach(function (x) { x.classList.remove('is-busy'); });
        if (r && r.ok) {
          row.setAttribute('data-status', status === 'pendiente' ? (row.hasAttribute('data-extra') ? 'reservado' : 'pendiente') : status);
          tkPaint(row); tkCounts();
          if (status === 'avisada') linkToast('No Asistencia Avisada registrada ➔ Slot liberado en Horario Diario', 'Ver en Horario Diario', DATA.diarioUrl);
          else UI.toast('Asistencia actualizada', 'success');
        } else { UI.handle(r); }
      });
  });
  var bulk = q('[data-tk-bulk]');
  if (bulk) bulk.addEventListener('click', function () {
    busy(bulk, true);
    UI.post(DATA.view, 'attendance_bulk', { date: DATA.date, slot_id: DATA.slot || '' }).then(function (r) { busy(bulk, false); UI.handle(r); });
  });
  var notice = q('[data-tk-notice]');
  if (notice) notice.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = notice.querySelector('[type=submit]'); busy(btn, true);
    UI.post(DATA.view, 'attendance_notice', new FormData(notice)).then(function (r) { busy(btn, false); UI.handle(r); });
  });

  // ── Lector / Pases QR ──
  function setMode(mode) {
    qa('[data-qr-mode]').forEach(function (b) { var on = b.getAttribute('data-qr-mode') === mode; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    qa('[data-qr-pane]').forEach(function (p) { p.classList.toggle('hidden', p.getAttribute('data-qr-pane') !== mode); });
    root.setAttribute('data-swim-url', withParams({ tab: 'qr', mode: mode === 'carnet' ? 'carnet' : '' }));
    if (mode === 'carnet') renderPass();
  }
  qa('[data-qr-mode]').forEach(function (b) { b.addEventListener('click', function () { setMode(b.getAttribute('data-qr-mode')); }); });
  function markIn(id) {
    qa('[data-qr-tap="' + id + '"]').forEach(function (el) { el.classList.add('is-in'); var p = el.querySelector('[data-qr-in]'); if (p) p.classList.remove('hidden'); });
  }
  function addRecent(id, msg) {
    var list = q('[data-qr-recent]'); if (!list) return;
    var s = byId[id]; var d = new Date(); var p2 = function (n) { return (n < 10 ? '0' : '') + n; };
    var name = s ? s.name : String(msg || '').replace(/^✓ Entrado:\s*/, '');
    qa('[data-qr-recent] li[data-id="' + id + '"]').forEach(function (li) { li.remove(); });
    var li = document.createElement('li'); li.setAttribute('data-id', id);
    li.innerHTML = '<span class="swim-as-reclist__n">' + UI.esc(name) + '</span><span class="swim-as-reclist__m">' + p2(d.getHours()) + ':' + p2(d.getMinutes()) + ':' + p2(d.getSeconds()) + ' · faltas calc.: ' + (s ? s.faltas : 0) + '</span>';
    list.insertBefore(li, list.firstChild);
    while (list.children.length > 8) list.removeChild(list.lastChild);
    var none = q('[data-qr-norec]'); if (none) none.classList.add('hidden');
  }
  function qrRegister(data, btn) {
    busy(btn, true);
    return UI.post(DATA.view, 'attendance_qr', data).then(function (r) {
      busy(btn, false);
      if (r && r.ok) { UI.toast(r.message || 'Asistencia registrada', 'success'); if (r.student_id) { markIn(r.student_id); if (!r.already) addRecent(r.student_id, r.message); } }
      else { UI.toast((r && (r.error || r.message)) || 'No se pudo registrar.', 'error'); }
      return r;
    });
  }
  var qrForm = q('[data-qr-form]');
  if (qrForm) qrForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var code = qrForm.elements.code.value.trim().toUpperCase(); if (!code) return;
    qrRegister({ code: code }, qrForm.querySelector('[type=submit]')).then(function (r) { if (r && r.ok) qrForm.elements.code.value = ''; qrForm.elements.code.focus(); });
  });
  root.addEventListener('click', function (e) { var t = e.target.closest('[data-qr-tap]'); if (t && !t.disabled) qrRegister({ student_id: t.getAttribute('data-qr-tap') }, t); });

  // Codificador QR mínimo (modo byte, nivel M, versiones 1-3, máscara 0). Sin librerías.
  function swimQrMatrix(text) {
    var bytes = []; var enc = unescape(encodeURIComponent(String(text)));
    for (var b = 0; b < enc.length; b++) { bytes.push(enc.charCodeAt(b) & 255); }
    var specs = [null, { d: 16, e: 10, a: 0 }, { d: 28, e: 16, a: 18 }, { d: 44, e: 26, a: 22 }];
    var ver = 0;
    for (var v = 1; v <= 3; v++) { if (bytes.length + 2 <= specs[v].d) { ver = v; break; } }
    if (!ver) { return null; }
    var sp = specs[ver], size = ver * 4 + 17;
    var bits = [];
    function put(val, len) { for (var i = len - 1; i >= 0; i--) { bits.push((val >>> i) & 1); } }
    put(4, 4); put(bytes.length, 8); bytes.forEach(function (x) { put(x, 8); });
    var cap = sp.d * 8;
    put(0, Math.min(4, cap - bits.length));
    while (bits.length % 8) { bits.push(0); }
    var data = [];
    for (var k = 0; k < bits.length; k += 8) { var byte = 0; for (var q2 = 0; q2 < 8; q2++) { byte = (byte << 1) | bits[k + q2]; } data.push(byte); }
    for (var pad = 0xEC; data.length < sp.d; pad ^= 0xEC ^ 0x11) { data.push(pad); }
    function mul(x, y) { var z = 0; for (var i = 7; i >= 0; i--) { z = (z << 1) ^ ((z >>> 7) * 0x11D); z ^= ((y >>> i) & 1) * x; } return z & 255; }
    var div = []; for (var i0 = 0; i0 < sp.e - 1; i0++) { div.push(0); } div.push(1);
    var rootv = 1;
    for (var i1 = 0; i1 < sp.e; i1++) { for (var j1 = 0; j1 < div.length; j1++) { div[j1] = mul(div[j1], rootv); if (j1 + 1 < div.length) { div[j1] ^= div[j1 + 1]; } } rootv = mul(rootv, 2); }
    var rem = div.map(function () { return 0; });
    data.forEach(function (x) { var f = x ^ rem.shift(); rem.push(0); div.forEach(function (c, i) { rem[i] ^= mul(c, f); }); });
    var all = data.concat(rem);
    var m = [], fn = [];
    for (var y = 0; y < size; y++) { m.push([]); fn.push([]); for (var x = 0; x < size; x++) { m[y].push(false); fn[y].push(false); } }
    function setF(x, y, dark) { m[y][x] = dark; fn[y][x] = true; }
    for (var t = 0; t < size; t++) { setF(6, t, t % 2 === 0); setF(t, 6, t % 2 === 0); }
    [[3, 3], [size - 4, 3], [3, size - 4]].forEach(function (c) {
      for (var dy = -4; dy <= 4; dy++) { for (var dx = -4; dx <= 4; dx++) { var xx = c[0] + dx, yy = c[1] + dy; if (xx >= 0 && xx < size && yy >= 0 && yy < size) { var dist = Math.max(Math.abs(dx), Math.abs(dy)); setF(xx, yy, dist !== 2 && dist !== 4); } } }
    });
    if (sp.a) { for (var ay = -2; ay <= 2; ay++) { for (var ax = -2; ax <= 2; ax++) { setF(sp.a + ax, sp.a + ay, Math.max(Math.abs(ax), Math.abs(ay)) !== 1); } } }
    (function drawFormat() {
      var r = 0;
      for (var i = 0; i < 10; i++) { r = (r << 1) ^ ((r >>> 9) * 0x537); }
      var fb = r ^ 0x5412;
      function g(i) { return ((fb >>> i) & 1) !== 0; }
      for (var a = 0; a <= 5; a++) { setF(8, a, g(a)); }
      setF(8, 7, g(6)); setF(8, 8, g(7)); setF(7, 8, g(8));
      for (var b2 = 9; b2 < 15; b2++) { setF(14 - b2, 8, g(b2)); }
      for (var c2 = 0; c2 < 8; c2++) { setF(size - 1 - c2, 8, g(c2)); }
      for (var e2 = 8; e2 < 15; e2++) { setF(8, size - 15 + e2, g(e2)); }
      setF(8, size - 8, true);
    })();
    var n = 0, total = all.length * 8;
    for (var right = size - 1; right >= 1; right -= 2) {
      if (right === 6) { right = 5; }
      for (var vert = 0; vert < size; vert++) {
        for (var j = 0; j < 2; j++) {
          var cx = right - j, up = ((right + 1) & 2) === 0, cy = up ? size - 1 - vert : vert;
          if (!fn[cy][cx] && n < total) { m[cy][cx] = ((all[n >>> 3] >>> (7 - (n & 7))) & 1) !== 0; n++; }
        }
      }
    }
    for (var yy2 = 0; yy2 < size; yy2++) { for (var xx2 = 0; xx2 < size; xx2++) { if (!fn[yy2][xx2] && (xx2 + yy2) % 2 === 0) { m[yy2][xx2] = !m[yy2][xx2]; } } }
    return m;
  }
  function qrSvg(text) {
    var m = swimQrMatrix(text); if (!m) return '';
    var s = m.length, qz = 2, d = '';
    for (var y = 0; y < s; y++) { for (var x = 0; x < s; x++) { if (m[y][x]) d += 'M' + (x + qz) + ' ' + (y + qz) + 'h1v1h-1z'; } }
    return '<svg viewBox="0 0 ' + (s + 2 * qz) + ' ' + (s + 2 * qz) + '" shape-rendering="crispEdges" role="img" aria-label="Código QR ' + UI.esc(text) + '"><rect width="100%" height="100%" fill="#fff"/><path fill="#0f172a" d="' + d + '"/></svg>';
  }
  var passSel = q('[data-qr-student]');
  function renderPass() {
    var card = q('[data-qr-card]'); if (!card || !passSel) return;
    var s = byId[passSel.value]; if (!s) return;
    card.querySelector('[data-p-first]').textContent = s.first_name;
    card.querySelector('[data-p-last]').textContent = s.last_name;
    card.querySelector('[data-p-ini]').textContent = (s.first_name || '?').charAt(0).toUpperCase();
    card.querySelector('[data-p-code]').textContent = s.code;
    card.querySelector('[data-p-cat]').textContent = s.category_label;
    card.querySelector('[data-p-prof]').textContent = s.teachers;
    card.querySelector('[data-p-hor]').textContent = s.schedule;
    var box = card.querySelector('[data-p-qr]');
    if (window.CoreQr && typeof window.CoreQr.renderToCanvas === 'function') {
      box.innerHTML = '<canvas width="128" height="128" aria-label="Código QR ' + UI.esc(s.code) + '"></canvas>';
      try { window.CoreQr.renderToCanvas(box.firstChild, s.code, { width: 128, margin: 1 }); return; } catch (err) { /* respaldo SVG */ }
    }
    box.innerHTML = qrSvg(s.code);
  }
  if (passSel) { passSel.addEventListener('change', renderPass); renderPass(); }
  var pr = q('[data-qr-print]');
  if (pr) pr.addEventListener('click', function () {
    var h = document.documentElement; h.classList.add('swim-as-printing');
    var off = function () { h.classList.remove('swim-as-printing'); window.removeEventListener('afterprint', off); };
    window.addEventListener('afterprint', off); window.print(); setTimeout(off, 1500);
  });

  // ── Base de datos ──
  var bdQ = q('[data-bd-q]'), bdCat = q('[data-bd-cat]');
  function bdFilter() {
    var text = norm(bdQ ? bdQ.value : ''), cat = bdCat ? bdCat.value : '', n = 0;
    qa('[data-bd-row]').forEach(function (tr) { var ok = (!text || norm(tr.getAttribute('data-hay')).indexOf(text) >= 0) && (!cat || tr.getAttribute('data-cat') === cat); tr.classList.toggle('hidden', !ok); if (ok) n++; });
    var empty = q('[data-bd-empty]'); if (empty && qa('[data-bd-row]').length) empty.classList.toggle('hidden', n > 0);
  }
  if (bdQ) { bdQ.addEventListener('input', UI.debounce(bdFilter, 120)); bdCat.addEventListener('change', bdFilter); }
  function download(name, mime, content) {
    var blob = new Blob([content], { type: mime }); var url = URL.createObjectURL(blob);
    var a = document.createElement('a'); a.href = url; a.download = name; document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }
  function csvCell(v) { var s = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(s)) s = "'" + s; return /[",;\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; }
  var stamp = DATA.today;
  var csvBtn = q('[data-bd-csv]');
  if (csvBtn) csvBtn.addEventListener('click', function () {
    var head = ['ID', 'Codigo', 'Nombre', 'Apellidos', 'Faltas', 'Asistencias', 'Categoria', 'Mensualidad', 'Profesor', 'Horario'];
    if (DATA.sensitive) head.push('Telefono', 'Padres', 'Email', 'Llamado', 'Notas llamada');
    var lines = [head.join(',')];
    DATA.students.forEach(function (s) {
      var row = [s.id, s.code, s.first_name, s.last_name, s.faltas, s.asistencias, s.category_label, DATA.payLabels[s.payment] || s.payment, s.teachers, s.schedule];
      if (DATA.sensitive) row.push(s.phone, s.tutor, s.email, s.called ? 'Si' : 'No', s.call_notes);
      lines.push(row.map(csvCell).join(','));
    });
    download('Control_Asistencia_' + stamp + '.csv', 'text/csv;charset=utf-8', '﻿' + lines.join('\r\n'));
    UI.toast('Archivo CSV descargado correctamente', 'success');
  });
  var jsonBtn = q('[data-bd-json]');
  if (jsonBtn) jsonBtn.addEventListener('click', function () {
    var out = { exportado: new Date().toISOString(), periodo: DATA.periodName, datos_sensibles: DATA.sensitive, alumnos: DATA.students };
    download('Backup_Alumnos_' + stamp + '.json', 'application/json', JSON.stringify(out, null, 2));
    UI.toast('Copia de seguridad descargada', 'success');
  });
  var stForm = q('[data-st-form]');
  function openStudent(s) {
    if (!stForm) return;
    stForm.reset();
    var f = stForm.elements;
    f.student_id.value = s ? s.id : '';
    q('[data-st-title]').textContent = s ? 'Editar Alumno' : 'Registrar Nuevo Alumno';
    q('[data-st-submit]').textContent = s ? 'Guardar Cambios' : 'Crear Alumno';
    var showContact = !s || DATA.sensitive;
    q('[data-st-contact]').classList.toggle('hidden', !showContact);
    q('[data-st-nocontact]').classList.toggle('hidden', showContact);
    f.phone.required = showContact;
    if (s) {
      f.first_name.value = s.first_name; f.last_name.value = s.last_name;
      f.category.value = s.category; f.payment_status.value = s.payment;
      f.phone.value = s.phone || ''; f.email.value = s.email || ''; f.tutor.value = s.tutor || '';
      f.time_start.value = s.time_start || ''; f.time_end.value = s.time_end || '';
      qa('[data-st-form] input[name="days[]"]').forEach(function (cb) { cb.checked = (s.days || []).indexOf(cb.value) >= 0; });
    }
    UI.openModal('as-student');
  }
  root.addEventListener('click', function (e) {
    if (e.target.closest('[data-bd-new]')) { openStudent(null); return; }
    var ed = e.target.closest('[data-bd-edit]'); if (ed) { openStudent(byId[ed.getAttribute('data-bd-edit')]); return; }
    var del = e.target.closest('[data-bd-del]');
    if (del) {
      var s = byId[del.getAttribute('data-bd-del')]; if (!s) return;
      var cm = q('[data-swim-modal="as-confirm"]'); if (!cm) return;
      cm.querySelector('[data-confirm-msg]').textContent = '¿Estás seguro de que deseas eliminar a ' + s.first_name + ' ' + s.last_name + '? Esta acción no se puede deshacer.';
      cm.setAttribute('data-sid', s.id);
      UI.openModal('as-confirm');
      return;
    }
    var ok = e.target.closest('[data-confirm-ok]');
    if (ok) {
      var box = ok.closest('[data-swim-modal]'); var sid = box.getAttribute('data-sid'); if (!sid) return;
      busy(ok, true);
      UI.post(DATA.view, 'attendance_student_delete', { student_id: sid }).then(function (r) {
        busy(ok, false);
        if (r && r.ok) { UI.closeModal('as-confirm'); UI.toast('Alumno eliminado de la base de datos', 'error'); UI.reload(); }
        else { UI.handle(r); }
      });
    }
  });
  if (stForm) stForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = q('[data-st-submit]'); busy(btn, true);
    UI.post(DATA.view, 'attendance_student_save', new FormData(stForm)).then(function (r) { busy(btn, false); if (r && r.ok) UI.closeModal('as-student'); UI.handle(r); });
  });
})();
</script>
</div>
