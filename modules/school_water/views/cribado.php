<?php
/** @var PDO $pdo */
$weekInput = trim((string) ($_GET['week'] ?? ''));
$dayFilter = trim((string) ($_GET['day'] ?? ''));

$today = new DateTimeImmutable('today');
$baseDate = $today;
if ($weekInput !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekInput) === 1) {
    try { $baseDate = new DateTimeImmutable($weekInput); } catch (Throwable $e) { $baseDate = $today; }
}
$weekStart = $baseDate->modify('monday this week');
$weekEnd = $weekStart->modify('+6 days');
$weekStartStr = $weekStart->format('Y-m-d');
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$proposalBlocks = $proposalAssignments = $proposalExcess = [];
try {
    $proposalBlocks = $pdo->query("SELECT b.id, b.staff_user_id, b.day_of_week, b.start_time, b.end_time, b.capacity, b.is_frozen, u.name AS teacher_name FROM mod_water_sandbox_blocks b LEFT JOIN users u ON u.id = b.staff_user_id ORDER BY b.day_of_week, b.start_time, b.id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach (($pdo->query('SELECT sandbox_block_id, student_id FROM mod_water_sandbox_assignments ORDER BY student_id')->fetchAll(PDO::FETCH_ASSOC) ?: []) as $assignment) {
        $proposalAssignments[(int) $assignment['sandbox_block_id']][] = (int) $assignment['student_id'];
    }
    $proposalExcess = $pdo->query('SELECT student_id, reject_reason FROM mod_water_sandbox_excedentes ORDER BY student_id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { error_log('school_water proposal view error: ' . $e->getMessage()); }

// Cargar Profesores
$teachers = [];
$teacherMeta = [];
try {
    $stmt = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC");
    $allUsers = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    
    $stmtMeta = $pdo->query("SELECT user_id, color_hex, specialties_json, is_pool_enabled FROM mod_water_teacher_meta");
    foreach (($stmtMeta ? $stmtMeta->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        if ($row['is_pool_enabled']) {
            $teacherMeta[(int) ($row['user_id'] ?? 0)] = [
                'color' => (string) ($row['color_hex'] ?? '#94a3b8'),
                'specialties' => json_decode($row['specialties_json'] ?: '[]', true) ?: []
            ];
        }
    }
    foreach ($allUsers as $u) {
        if (isset($teacherMeta[(int)$u['id']])) {
            $teachers[] = $u;
        }
    }
} catch (Throwable $e) { error_log('school_water screening teachers error: ' . $e->getMessage()); }

$dayTranslations = ['Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles', 'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo'];
$dayKeys = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado']; 

// -- Congestion Data for Flatpickr --
$congestionStart = clone $baseDate;
$congestionStart = $congestionStart->modify('-1 month')->modify('first day of this month');
$congestionEnd = clone $baseDate;
$congestionEnd = $congestionEnd->modify('+2 months')->modify('last day of this month');

$sqlCongestion = "
    SELECT DATE(e.start_at) as cdate, e.description, 
           (SELECT COUNT(*) FROM mod_water_block_students WHERE calendar_event_id = e.id) as assigned
    FROM core_calendar_events e
    WHERE e.context = 'module' AND e.description LIKE '[[WATER_MODULE:school_water]]%'
      AND e.start_at BETWEEN :cstart AND :cend
";
$congestionByDay = [];
try {
    $stmtC = $pdo->prepare($sqlCongestion);
    $stmtC->execute([':cstart' => $congestionStart->format('Y-m-d 00:00:00'), ':cend' => $congestionEnd->format('Y-m-d 23:59:59')]);
    foreach ($stmtC->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dk = $r['cdate'];
        if (!isset($congestionByDay[$dk])) $congestionByDay[$dk] = ['cap' => 0, 'ass' => 0];
        $cap = 0;
        if (preg_match('/\[\[WATER_CAPACITY:(\d+)\]\]/i', $r['description'], $m)) $cap = max(1, (int)$m[1]);
        $congestionByDay[$dk]['cap'] += $cap;
        $congestionByDay[$dk]['ass'] += (int)$r['assigned'];
    }
} catch (Throwable $e) { error_log('school_water screening congestion error: ' . $e->getMessage()); }

$flatpickrDates = [];
foreach ($congestionByDay as $dk => $c) {
    if ($c['cap'] == 0) continue;
    $pct = $c['ass'] / $c['cap'];
    if ($pct >= 1) $color = 'red';
    elseif ($pct >= 0.6) $color = 'orange';
    else $color = 'green';
    $flatpickrDates[$dk] = $color;
}
$flatpickrDatesJson = json_encode($flatpickrDates);

// Cargar Bloques
$blocks = [];
$allEventIds = [];
$startSql = $weekStart->format('Y-m-d 00:00:00');
$endSql = $weekEnd->modify('+1 day')->format('Y-m-d 00:00:00');

try {
    $sql = "SELECT id, title, start_at, end_at, owner_user_id, description FROM core_calendar_events 
            WHERE start_at < :end_at AND end_at >= :start_at AND context = 'module' AND description LIKE :water_marker";
    $params = [':start_at' => $startSql, ':end_at' => $endSql, ':water_marker' => '[[WATER_MODULE:school_water]]%'];
    $sql .= " ORDER BY start_at ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $startTs = strtotime($row['start_at']);
        
        $capacity = 0;
        if (preg_match('/\[\[WATER_CAPACITY:(\d+)\]\]/i', $row['description'], $mCap)) {
            $capacity = max(1, (int)$mCap[1]);
        }
        $blocks[] = [
            'id' => (int)$row['id'],
            'title' => $row['title'],
            'start' => date('H:i', $startTs),
            'end' => date('H:i', strtotime($row['end_at'])),
            'day_name' => $dayTranslations[date('l', $startTs)] ?? date('l', $startTs),
            'date_str' => date('d/m/Y', $startTs),
            'teacher_id' => (int)$row['owner_user_id'],
            'capacity' => $capacity,
            'students' => []
        ];
        $allEventIds[] = (int)$row['id'];
    }
} catch (Throwable $e) { error_log('school_water screening blocks error: ' . $e->getMessage()); }

// Count pendientes (Actives not in any block globally)
$pendientesCount = 0;
try {
    $stmtP = $pdo->query("SELECT COUNT(*) FROM mod_water_students s LEFT JOIN mod_water_block_students bs ON s.id = bs.student_id WHERE s.is_active = 1 AND bs.id IS NULL");
    if ($stmtP) {
        $pendientesCount = (int) $stmtP->fetchColumn();
    }
} catch (Throwable $e) { error_log('school_water screening waitlist count error: ' . $e->getMessage()); }

// Cargar Asignaciones para conteo
$allStudentsMap = [];
try {
    $stmtStudents = $pdo->query("SELECT id FROM mod_water_students WHERE is_active = 1");
    $allStudents = $stmtStudents ? $stmtStudents->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($allStudents as $st) {
        $allStudentsMap[(int)$st['id']] = $st;
    }
} catch (Throwable $e) { error_log('school_water screening students error: ' . $e->getMessage()); }

$assignedToday = 0; 
if (!empty($allEventIds)) {
    $ph = implode(',', array_fill(0, count($allEventIds), '?'));
    try {
        $stmtAssign = $pdo->prepare("SELECT calendar_event_id, student_id FROM mod_water_block_students WHERE calendar_event_id IN ($ph)");
        $stmtAssign->execute($allEventIds);
        foreach ($stmtAssign->fetchAll(PDO::FETCH_ASSOC) as $ar) {
            $eid = (int)$ar['calendar_event_id'];
            $sid = (int)$ar['student_id'];
            if (isset($allStudentsMap[$sid])) {
                foreach ($blocks as $key => $b) {
                    if ($b['id'] === $eid) {
                        $blocks[$key]['students'][] = $sid;
                    }
                }
            }
        }
    } catch (Throwable $e) { error_log('school_water screening assignments error: ' . $e->getMessage()); }
}

// Organize blocks by Day -> Teacher
$blocksByDayAndTeacher = [];
foreach ($dayKeys as $dk) {
    $blocksByDayAndTeacher[$dk] = [];
    foreach ($teachers as $t) {
        $blocksByDayAndTeacher[$dk][$t['id']] = [];
    }
}
foreach ($blocks as $b) {
    $dk = $b['day_name'];
    $tid = $b['teacher_id'];
    if (isset($blocksByDayAndTeacher[$dk][$tid])) {
        $blocksByDayAndTeacher[$dk][$tid][] = $b;
    }
}

$todayName = $dayTranslations[date('l')] ?? 'Lunes';
$activeDay = in_array($todayName, $dayKeys) ? $todayName : 'Lunes';
if ($weekStartStr !== $today->modify('monday this week')->format('Y-m-d')) {
    $activeDay = 'Lunes';
}
if (in_array($dayFilter, $dayKeys)) {
    $activeDay = $dayFilter;
}

// Calculate active teachers and assigned for active day
$activeTeachersCount = 0;
$assignedActiveDayCount = 0;
foreach ($teachers as $t) {
    $tb = $blocksByDayAndTeacher[$activeDay][$t['id']] ?? [];
    if (!empty($tb)) {
        $activeTeachersCount++;
        foreach ($tb as $b) {
            $assignedActiveDayCount += count($b['students']);
        }
    }
}

$getInitials = function($name) {
    $parts = explode(' ', trim($name));
    $f = $parts[0] ?? '';
    $l = $parts[1] ?? $f;
    return mb_strtoupper(mb_substr($f, 0, 1) . mb_substr($l, 0, 1));
};

$timeBlocks = [
    ['label' => 'Mañana 09-11', 'start' => '09:00', 'end' => '11:00'],
    ['label' => 'Mañana 11-13:30', 'start' => '11:00', 'end' => '13:30'],
    ['label' => 'Tarde 15:30-17:30', 'start' => '15:30', 'end' => '17:30'],
    ['label' => 'Tarde 17:30-19:30', 'start' => '17:30', 'end' => '19:30'],
    ['label' => 'Tarde 19:30-21', 'start' => '19:30', 'end' => '21:00']
];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Cribado (Pre-horario)';
    $moduleHeroDescription = 'Gestión operativa de Cribado (Pre-horario).';
    ob_start();
?>
    <a href="router.php?view=water_lista_espera" hx-get="router.php?view=water_lista_espera" hx-target="#main-content" class="inline-flex rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold text-primary">Lista de espera</a>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="water-screening-root" class="mx-auto min-h-screen max-w-[1500px] bg-surface pb-12 pt-4" data-ds-dashboard="1">
    <?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? $flash['success'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? '')); ?><div data-action-feedback="1" data-feedback-type="<?= $feedbackOk ? 'success' : 'error' ?>" data-feedback-message="<?= s($feedbackMessage) ?>" data-ds-component="badge" data-ds-accent="<?= $feedbackOk ? 'success' : 'danger' ?>" data-ds-accent-role="indicator" role="<?= $feedbackOk ? 'status' : 'alert' ?>" class="mx-6 mb-4 rounded-lg border px-4 py-3 text-sm"><?= s($feedbackMessage) ?></div><?php endif; ?>
    <div class="px-6 mb-4 flex items-center text-sm">
        <span data-ds-component="badge" data-ds-accent="primary" data-ds-accent-role="badge" class="rounded-full border border-secondary/20 px-3 py-1 text-xs font-bold">Pre-horario curso</span>
        <span aria-hidden="true" class="mx-2 text-secondary">→</span>
        <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="rounded-full border border-secondary/20 px-3 py-1 text-xs font-medium">Horario curso (<?= $pendientesCount ?> pend.)</span>
    </div>

    <div class="mb-4 border-b border-secondary/15 px-6 pb-4">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-6">
            <div class="flex flex-wrap items-center gap-6">

                <!-- Date Picker & Form -->
                <form id="cribado-form" hx-get="router.php?view=water_cribado" hx-target="#main-content" class="flex items-center gap-3">
                    <input type="hidden" name="day" id="cribado-day" value="<?= $activeDay ?>">
                    <div class="relative">
                        <input type="text" id="cribado-week-picker" name="week" value="<?= $weekStartStr ?>"
                               class="w-40 cursor-pointer rounded-lg border border-secondary/20 bg-surface py-2 pl-4 pr-10 text-sm font-bold text-primary outline-hidden focus:border-tertiary"
                               readonly placeholder="Seleccionar semana...">
                    </div>
                </form>

                <!-- Stats -->
                <div data-ds-component="dashboard-layout" class="flex items-center gap-6">
                    <div data-ds-widget-kind="kpi" data-ds-accent="warning" class="flex flex-col items-center">
                        <span data-ds-accent-role="value" class="text-2xl font-black leading-none"><?= $pendientesCount ?></span>
                        <span class="mt-1 text-[10px] font-bold uppercase tracking-wide text-secondary">Pendientes</span>
                    </div>
                    <div data-ds-widget-kind="kpi" data-ds-accent="success" class="flex flex-col items-center">
                        <span data-ds-accent-role="value" class="text-2xl font-black leading-none"><?= $assignedActiveDayCount ?></span>
                        <span class="mt-1 text-[10px] font-bold uppercase tracking-wide text-secondary">Encuadrados hoy</span>
                    </div>
                    <div data-ds-widget-kind="kpi" data-ds-accent="info" class="flex flex-col items-center">
                        <span data-ds-accent-role="value" class="text-2xl font-black leading-none"><?= $activeTeachersCount ?></span>
                        <span class="mt-1 text-[10px] font-bold uppercase tracking-wide text-secondary">Profesores</span>
                    </div>
                    <div data-ds-widget-kind="kpi" data-ds-accent="neutral" class="flex flex-col items-center">
                        <span data-ds-accent-role="value" class="text-2xl font-black leading-none">0</span>
                        <span class="mt-1 text-[10px] font-bold uppercase tracking-wide text-secondary">Ausentes</span>
                    </div>
                </div>
            </div>

            <!-- Search & Filters -->
            <div class="flex items-center gap-3">
                <div class="relative">
                    <input type="search" id="cribado-teacher-search" placeholder="Buscar profesor" autocomplete="off" class="w-48 rounded-full border border-secondary/20 bg-surface py-2 pl-4 pr-3 text-sm outline-hidden focus:border-tertiary">
                </div>
            </div>
        </div>

        <!-- Secondary Actions & Time Blocks -->
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <form hx-post="router.php?view=water_cribado&action=run_cribado" hx-target="#main-content"><input type="hidden" name="week" value="<?= htmlspecialchars($weekStartStr) ?>"><button class="rounded-full bg-tertiary px-4 py-2 text-sm font-bold text-white transition hover:brightness-110">Recalcular propuesta</button></form>
            <button type="button" data-open-screening-commit="1" class="rounded-full border border-secondary/20 bg-primary px-4 py-2 text-sm font-bold text-surface transition hover:brightness-110">Confirmar propuesta</button>
            
            <div class="mx-2 h-6 w-px bg-secondary/20"></div>
            
            <?php foreach ($timeBlocks as $tb): ?>
                <button type="button" class="rounded-full border border-secondary/20 bg-neutral px-4 py-1.5 text-xs font-bold text-primary transition hover:bg-secondary/10">
                    <?= $tb['label'] ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <section data-ds-widget-kind="health" class="mx-6 mb-8 rounded-2xl border border-secondary/15 bg-neutral/20 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-black text-primary">Propuesta antes de confirmar</h2><p class="mt-1 text-xs text-secondary">Compatibilidad por disponibilidad, especialidad operativa y capacidad. Congelar conserva la columna en los siguientes cálculos.</p></div><span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="rounded-full border border-secondary/20 px-3 py-1 text-xs font-bold"><?= count($proposalBlocks) ?> bloques</span></div>
        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <?php foreach ($proposalBlocks as $proposal): $studentRefs = $proposalAssignments[(int) $proposal['id']] ?? []; ?>
                <article data-ds-accent="<?= (int) $proposal['is_frozen'] === 1 ? 'special' : 'neutral' ?>" class="rounded-xl border border-secondary/20 bg-surface p-3">
                    <div class="flex items-start justify-between gap-2"><div><strong data-ds-accent-role="text" class="text-sm"><?= htmlspecialchars((string) (($proposal['teacher_name'] ?? '') ?: 'Sin profesor asignado')) ?></strong><p class="text-xs text-secondary"><?= htmlspecialchars((string) $proposal['day_of_week']) ?> · <?= htmlspecialchars(substr((string) $proposal['start_time'], 0, 5)) ?>–<?= htmlspecialchars(substr((string) $proposal['end_time'], 0, 5)) ?></p></div><span class="text-xs font-bold text-secondary"><?= count($studentRefs) ?>/<?= (int) $proposal['capacity'] ?></span></div>
                    <p class="mt-3 text-xs text-secondary"><?= $studentRefs ? htmlspecialchars(implode(', ', array_map(static fn(int $id): string => 'Alumno #' . $id, $studentRefs))) : 'Sin asignaciones' ?></p>
                    <form class="mt-3" hx-post="router.php?view=water_cribado&action=toggle_proposal_freeze" hx-target="#main-content"><input type="hidden" name="block_id" value="<?= (int) $proposal['id'] ?>"><input type="hidden" name="freeze" value="<?= (int) $proposal['is_frozen'] === 1 ? 0 : 1 ?>"><button data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 text-xs font-semibold"><?= (int) $proposal['is_frozen'] === 1 ? 'Descongelar' : 'Congelar columna' ?></button></form>
                </article>
            <?php endforeach; ?>
            <?php if (!$proposalBlocks): ?><p class="text-sm text-secondary">No hay bloques de propuesta configurados.</p><?php endif; ?>
        </div>
        <?php if ($proposalExcess): ?><div data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="indicator" class="mt-4 rounded-xl border border-secondary/20 p-3"><h3 class="text-sm font-bold">Incompatibilidades explicables</h3><ul class="mt-2 space-y-1 text-xs"><?php foreach ($proposalExcess as $excess): ?><li><strong>Alumno #<?= (int) $excess['student_id'] ?>:</strong> <?= htmlspecialchars((string) $excess['reject_reason']) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    </section>

    <!-- Days Tabs -->
    <div class="mb-8 flex gap-1 border-b border-secondary/15 px-6">
        <?php foreach ($dayKeys as $dk): ?>
            <?php $isActive = $dk === $activeDay; ?>
            <button onclick="document.getElementById('cribado-day').value='<?= $dk ?>'; document.getElementById('cribado-form').dispatchEvent(new Event('submit', {cancelable: true})); htmx.trigger('#cribado-form', 'submit');" 
                    aria-pressed="<?= $isActive ? 'true' : 'false' ?>"
                    class="rounded-t-xl px-6 py-3 text-sm font-bold transition-colors <?= $isActive ? 'bg-tertiary text-white' : 'text-secondary hover:bg-neutral hover:text-primary' ?>">
                <?= $dk ?>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Kanban Grid -->
    <div class="px-6 overflow-x-auto pb-8 custom-scrollbar">
        <div class="flex gap-4 items-start min-w-max">
            <?php 
            $dayBlocks = $blocksByDayAndTeacher[$activeDay] ?? [];
            $hasAnyBlocks = false;
            foreach ($teachers as $t):
                $tBlocks = $dayBlocks[$t['id']] ?? [];
                if (empty($tBlocks)) continue; // Ocultar profesores sin bloques
                $hasAnyBlocks = true;
                $tColor = $teacherMeta[$t['id']]['color'] ?? '#94a3b8';
                
                // Lighten color for background (simulated using opacity in CSS, or just use the color)
                // The screenshot uses solid bright colors for headers.
                
                // Count students
                $tTotalAssigned = 0;
                foreach ($tBlocks as $b) {
                    $tTotalAssigned += count($b['students']);
                }
            ?>
            <div class="w-[280px] shrink-0 flex flex-col gap-3 kanban-col" data-kanban-column="1" data-teacher-id="<?= $t['id'] ?>" data-teacher-name="<?= htmlspecialchars(mb_strtolower((string) $t['name'])) ?>">
                <!-- Teacher Header Card -->
                <div class="rounded-[1.5rem] p-4 text-white shadow-xs relative overflow-hidden" style="background-color: <?= $tColor ?>;">
                    <div class="absolute top-4 right-4">
                        <div class="w-6 h-6 rounded-full bg-white/20 flex items-center justify-center">
                            <i data-lucide="check" class="w-4 h-4 text-white"></i>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 mb-4">
                        <div class="w-10 h-10 rounded-full border-2 border-white/30 bg-white/20 flex items-center justify-center text-sm font-black tracking-wider">
                            <?= $getInitials($t['name']) ?>
                        </div>
                        <h3 class="font-black text-xl tracking-tight"><?= htmlspecialchars(explode(' ', trim($t['name']))[0]) ?></h3>
                    </div>
                    <div class="flex gap-4 text-xs font-bold text-white/80 mb-1">
                        <span>Mañana</span>
                        <span>Tarde</span>
                    </div>
                    <div class="text-sm font-bold">
                        <?= $tTotalAssigned ?> alumnos
                    </div>
                </div>

                <!-- Blocks List -->
                <div class="flex flex-col gap-3 kanban-cards-container flex-1 min-h-[100px]">
                <?php foreach ($tBlocks as $b): ?>
                    <?php 
                        $assigned = count($b['students']);
                        $cap = $b['capacity'];
                        $isFull = $assigned >= $cap;
                        
                        // Determine label based on time
                        $hour = (int) substr($b['start'], 0, 2);
                        $labelPrefix = $hour < 15 ? 'Mañana' : 'Tarde';
                        $timeLabel = "{$labelPrefix} {$b['start']}-{$b['end']}";
                    ?>
                    <div class="kanban-card relative cursor-grab rounded-2xl border border-secondary/15 bg-surface p-4 shadow-xs transition hover:border-secondary/30 hover:shadow"
                         draggable="true" data-kanban-card="1" data-event-id="<?= $b['id'] ?>" data-teacher-id="<?= $t['id'] ?>">
                        <!-- Icono para gestionar alumnos -->
                        <div class="absolute top-3 right-3 z-10">
                            <a href="router.php?view=water_pool_tetris&week=<?= $weekStartStr ?>&teacher_id=<?= $t['id'] ?>" class="p-1 text-secondary transition-colors hover:text-tertiary" title="Gestionar alumnos">
                                <i data-lucide="users" class="w-4 h-4"></i>
                            </a>
                        </div>
                        <div class="mb-1 flex items-start justify-between">
                            <div class="text-sm font-black text-primary">
                                <?= $timeLabel ?>
                            </div>
                            <div data-ds-component="badge" data-ds-accent="<?= $isFull ? 'success' : 'info' ?>" data-ds-accent-role="badge" class="rounded-md border border-secondary/20 px-2 py-0.5 text-[11px] font-black tracking-wide">
                                <?= $assigned ?>/<?= $cap ?>
                            </div>
                        </div>
                        <div class="mb-2 font-mono text-[11px] font-medium text-secondary">
                            <?= $b['start'] ?>-<?= $b['end'] ?>
                        </div>
                        <div class="text-xs font-bold italic text-secondary/70">
                            Disponibilidad
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (!$hasAnyBlocks): ?>
                <div class="mt-4 flex w-full flex-col items-center justify-center rounded-3xl border-2 border-dashed border-secondary/20 py-12 text-secondary">
                    <p class="font-bold">No hay bloques asignados a profesores este día.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div id="water-screening-commit-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="confirmation" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--confirmation"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="water-screening-commit-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Cribado</p><h3 id="water-screening-commit-title" class="core-pines-modal__title">Confirmar propuesta</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar confirmación">×</button></header><form class="core-pines-modal__form" hx-post="router.php?view=water_cribado&amp;action=commit_sandbox" hx-target="#main-content"><input type="hidden" name="week_date" value="<?= htmlspecialchars($weekStartStr) ?>"><div class="core-pines-modal__body"><p class="text-sm text-primary">La propuesta de la semana se incorporará al calendario operativo.</p></div><footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cancelar</button><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Confirmar propuesta</button></footer></form></section></div></div>

<!-- Hidden form for moving blocks -->
<form id="action-form-move-block" hx-post="router.php?view=water_cribado&action=reassign_cribado_block" hx-target="#main-content" class="hidden">
    <input type="hidden" name="week" value="<?= $weekStartStr ?>">
    <input type="hidden" name="day" value="<?= $activeDay ?>">
    <input type="hidden" name="event_id" id="hm_event_id">
    <input type="hidden" name="new_teacher_id" id="hm_new_teacher_id">
</form>

<script data-fragment-script="water-screening-board">
(function() {
    const viewRoot = document.getElementById('water-screening-root');
    if (!viewRoot || viewRoot.dataset.initialized === '1') return;
    viewRoot.dataset.initialized = '1';
    if (typeof lucide !== 'undefined') lucide.createIcons();
    window.CorePines?.mountModals?.(document);
    viewRoot.querySelector('[data-open-screening-commit="1"]')?.addEventListener('click', () => window.CorePines?.openModal?.('water-screening-commit-modal', { initialFocus: '#water-screening-commit-title' }));

    // Vanilla JS Kanban Logic for Blocks
    const kanbanCards = Array.from(viewRoot.querySelectorAll('[data-kanban-card="1"]'));
    const kanbanColumns = Array.from(viewRoot.querySelectorAll('[data-kanban-column="1"]'));
    const teacherSearch = viewRoot.querySelector('#cribado-teacher-search');
    teacherSearch?.addEventListener('input', () => {
        const query = teacherSearch.value.trim().toLocaleLowerCase('es');
        kanbanColumns.forEach((column) => { column.hidden = query !== '' && !(column.dataset.teacherName || '').includes(query); });
    });
    let draggingCard = null;

    kanbanCards.forEach((card) => {
        card.addEventListener('dragstart', (e) => {
            draggingCard = card;
            setTimeout(() => card.classList.add('opacity-50', 'ring-2', 'ring-tertiary'), 0);
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.getAttribute('data-event-id'));
        });

        card.addEventListener('dragend', () => {
            if(draggingCard) {
                draggingCard.classList.remove('opacity-50', 'ring-2', 'ring-tertiary');
            }
            draggingCard = null;
            kanbanColumns.forEach((col) => col.classList.remove('ring-2', 'ring-tertiary/30', 'bg-neutral'));
        });
    });

    kanbanColumns.forEach((column) => {
        column.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            if (draggingCard && draggingCard.getAttribute('data-teacher-id') !== column.getAttribute('data-teacher-id')) {
                column.classList.add('ring-2', 'ring-tertiary/30', 'bg-neutral');
            }
        });

        column.addEventListener('dragleave', () => {
            column.classList.remove('ring-2', 'ring-tertiary/30', 'bg-neutral');
        });

        column.addEventListener('drop', (e) => {
            e.preventDefault();
            column.classList.remove('ring-2', 'ring-tertiary/30', 'bg-neutral');
            
            if (!draggingCard) return;

            const eventId = draggingCard.getAttribute('data-event-id');
            const sourceTeacherId = draggingCard.getAttribute('data-teacher-id');
            const targetTeacherId = column.getAttribute('data-teacher-id');

            if (sourceTeacherId === targetTeacherId) return;

            // Trigger HTMX form
            document.getElementById('hm_event_id').value = eventId;
            document.getElementById('hm_new_teacher_id').value = targetTeacherId;
            
            // Visual feedback before reload
            const container = column.querySelector('.kanban-cards-container');
            if(container) {
                container.appendChild(draggingCard);
                draggingCard.setAttribute('data-teacher-id', targetTeacherId);
            }

            htmx.trigger('#action-form-move-block', 'submit');
        });
    });

    // Flatpickr setup (la navegación HTMX exige esperar al asset compartido).
    const mountDatepicker = () => {
        const input = document.getElementById('cribado-week-picker');
        if (!input || typeof window.flatpickr !== 'function' || input.dataset.flatpickrMounted === '1') return;
        input.dataset.flatpickrMounted = '1';
        const congestionData = <?= $flatpickrDatesJson ?>;
        window.flatpickr(input, {
            locale: "es",
            altInput: true,
            altFormat: "d/m/Y",
            dateFormat: "Y-m-d",
            defaultDate: "<?= $baseDate->format('Y-m-d') ?>",
            firstDayOfWeek: 1,
            onChange: function(selectedDates, dateStr, instance) {
                if(selectedDates.length > 0) {
                    document.getElementById('cribado-form').dispatchEvent(new Event('submit', {cancelable: true}));
                    htmx.trigger('#cribado-form', 'submit');
                }
            },
            onDayCreate: function(dObj, dStr, fp, dayElem) {
                const dateStr = dayElem.dateObj.toLocaleDateString('en-CA');
                if (congestionData[dateStr]) {
                    const dot = document.createElement("span");
                    dot.className = "fp-color-dot";
                    const color = congestionData[dateStr];
                    if (color === 'red') dot.style.backgroundColor = '#ef4444';
                    else if (color === 'orange') dot.style.backgroundColor = '#f97316';
                    else dot.style.backgroundColor = '#10b981';
                    dayElem.appendChild(dot);
                }
            }
        });
    };
    if (typeof window.flatpickr === 'function') mountDatepicker();
    else if (window.CRMAssetLoader) window.CRMAssetLoader.load('flatpickr').then(mountDatepicker).catch((error) => console.error('[Natación] No se pudo cargar Flatpickr.', error));
})();
</script>
<style>
.fp-color-dot {
    width: 6px; height: 6px; border-radius: 50%;
    position: absolute; bottom: 3px; left: 50%; transform: translateX(-50%);
}
.flatpickr-day { position: relative; }
</style>
