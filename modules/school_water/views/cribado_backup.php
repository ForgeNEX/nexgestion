<?php
/** @var PDO $pdo */
if (($_GET['action'] ?? '') === 'move_block' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $eventId = (int)($_POST['event_id'] ?? 0);
    $newTeacherId = (int)($_POST['new_teacher_id'] ?? 0);
    if ($eventId > 0 && $newTeacherId > 0) {
        $stmt = $pdo->prepare("UPDATE core_calendar_events SET owner_user_id = ? WHERE id = ? AND context = 'module'");
        $stmt->execute([$newTeacherId, $eventId]);
    }
}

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
} catch (Throwable $e) {}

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
$stmtC = $pdo->prepare($sqlCongestion);
$stmtC->execute([':cstart' => $congestionStart->format('Y-m-d 00:00:00'), ':cend' => $congestionEnd->format('Y-m-d 23:59:59')]);
$congestionByDay = [];
foreach ($stmtC->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $dk = $r['cdate'];
    if (!isset($congestionByDay[$dk])) $congestionByDay[$dk] = ['cap' => 0, 'ass' => 0];
    $cap = 0;
    if (preg_match('/\[\[WATER_CAPACITY:(\d+)\]\]/i', $r['description'], $m)) {
        $cap = max(1, (int)$m[1]);
    }
    $congestionByDay[$dk]['cap'] += $cap;
    $congestionByDay[$dk]['ass'] += (int)$r['assigned'];
}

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
} catch (Throwable $e) {}

// Count pendientes (Actives not in any block globally)
$pendientesCount = 0;
try {
    $stmtP = $pdo->query("SELECT COUNT(*) FROM mod_water_students s LEFT JOIN mod_water_block_students bs ON s.id = bs.student_id WHERE s.is_active = 1 AND bs.id IS NULL");
    if ($stmtP) {
        $pendientesCount = (int) $stmtP->fetchColumn();
    }
} catch (Throwable $e) {}

// Cargar Asignaciones para conteo
$allStudentsMap = [];
try {
    $stmtStudents = $pdo->query("SELECT id FROM mod_water_students WHERE is_active = 1");
    $allStudents = $stmtStudents ? $stmtStudents->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($allStudents as $st) {
        $allStudentsMap[(int)$st['id']] = $st;
    }
} catch (Throwable $e) {}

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
    } catch (Throwable $e) {}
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

<div class="max-w-[1500px] mx-auto bg-white min-h-screen pt-4 pb-12">
    <!-- Breadcrumb Header -->
    <div class="px-6 mb-4 flex items-center text-sm">
        <span class="font-bold text-slate-800 bg-slate-900 text-white px-3 py-1 rounded-full text-xs">Pre-horario curso</span>
        <i data-lucide="arrow-right" class="w-3 h-3 text-slate-400 mx-2"></i>
        <span class="text-slate-400 font-medium bg-slate-100 px-3 py-1 rounded-full text-xs">Horario curso (<?= $pendientesCount ?> pend.)</span>
    </div>

    <div class="px-6 border-b border-slate-200 pb-4 mb-4">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-6">
            <div class="flex flex-wrap items-center gap-6">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2">
                        Pre-horario curso <span class="text-slate-300 mx-1">&middot;</span> Cribado
                    </h1>
                    <p class="text-xs text-slate-500 mt-1">Bloques de disponibilidad — sin hora definitiva</p>
                </div>

                <!-- Date Picker & Form -->
                <form id="cribado-form" hx-get="router.php?view=water_cribado" hx-target="#main-content" class="flex items-center gap-3">
                    <input type="hidden" name="day" id="cribado-day" value="<?= $activeDay ?>">
                    <div class="relative">
                        <input type="text" id="cribado-week-picker" name="week" value="<?= $weekStartStr ?>" 
                               class="w-40 pl-4 pr-10 py-2 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-lg shadow-xs focus:ring-2 focus:ring-slate-900 focus:border-slate-900 outline-hidden cursor-pointer" 
                               readonly placeholder="Seleccionar semana...">
                        <i data-lucide="calendar" class="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    </div>
                </form>

                <!-- Stats -->
                <div class="flex items-center gap-6">
                    <div class="flex flex-col items-center">
                        <span class="text-2xl font-black text-slate-900 leading-none"><?= $pendientesCount ?></span>
                        <span class="text-[10px] text-slate-500 uppercase font-bold mt-1 tracking-wide">Pendientes</span>
                    </div>
                    <div class="flex flex-col items-center">
                        <span class="text-2xl font-black text-slate-900 leading-none"><?= $assignedActiveDayCount ?></span>
                        <span class="text-[10px] text-slate-500 uppercase font-bold mt-1 tracking-wide">Encuadrados hoy</span>
                    </div>
                    <div class="flex flex-col items-center">
                        <span class="text-2xl font-black text-slate-900 leading-none"><?= $activeTeachersCount ?></span>
                        <span class="text-[10px] text-slate-500 uppercase font-bold mt-1 tracking-wide">Profesores</span>
                    </div>
                    <div class="flex flex-col items-center">
                        <span class="text-2xl font-black text-slate-900 leading-none">0</span>
                        <span class="text-[10px] text-slate-500 uppercase font-bold mt-1 tracking-wide">Ausentes</span>
                    </div>
                </div>
            </div>

            <!-- Search & Filters -->
            <div class="flex items-center gap-3">
                <div class="relative">
                    <input type="text" placeholder="Buscar alu" class="w-48 pl-4 pr-3 py-2 text-sm bg-white border border-slate-300 rounded-full shadow-xs focus:ring-2 focus:ring-slate-900 focus:border-slate-900 outline-hidden">
                </div>
                <select class="pl-4 pr-8 py-2 text-sm bg-white border border-slate-300 rounded-full shadow-xs focus:ring-2 focus:ring-slate-900 focus:border-slate-900 outline-hidden font-medium text-slate-700">
                    <option>Todas las categorías</option>
                </select>
            </div>
        </div>

        <!-- Secondary Actions & Time Blocks -->
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <button class="bg-[#059669] hover:bg-[#047857] text-white px-4 py-2 rounded-full text-sm font-bold shadow-xs transition-colors">
                Exportar
            </button>
            <button class="bg-[#1e1b4b] hover:bg-[#312e81] text-white px-4 py-2 rounded-full text-sm font-bold shadow-xs flex items-center gap-2 transition-colors">
                <i data-lucide="plus" class="w-4 h-4"></i> Profesor
            </button>
            
            <div class="w-px h-6 bg-slate-200 mx-2"></div>
            
            <?php foreach ($timeBlocks as $tb): ?>
                <button class="bg-[#111827] hover:bg-[#1f2937] text-white px-4 py-1.5 rounded-full text-xs font-bold transition-colors">
                    <?= $tb['label'] ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Days Tabs -->
    <div class="px-6 mb-8 border-b border-slate-200 flex gap-1">
        <?php foreach ($dayKeys as $dk): ?>
            <?php $isActive = $dk === $activeDay; ?>
            <button onclick="document.getElementById('cribado-day').value='<?= $dk ?>'; document.getElementById('cribado-form').dispatchEvent(new Event('submit', {cancelable: true})); htmx.trigger('#cribado-form', 'submit');" 
                    class="px-6 py-3 text-sm font-bold rounded-t-xl transition-colors <?= $isActive ? 'bg-[#111827] text-white' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-50' ?>">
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
            <div class="w-[280px] shrink-0 flex flex-col gap-3 kanban-col" data-kanban-column="1" data-teacher-id="<?= $t['id'] ?>">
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
                        $badgeBg = $isFull ? 'bg-emerald-100 text-emerald-800' : 'bg-emerald-50 text-emerald-700';
                        
                        // Determine label based on time
                        $hour = (int) substr($b['start'], 0, 2);
                        $labelPrefix = $hour < 15 ? 'Mañana' : 'Tarde';
                        $timeLabel = "{$labelPrefix} {$b['start']}-{$b['end']}";
                    ?>
                    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs hover:border-slate-300 hover:shadow transition-all cursor-grab relative kanban-card" 
                         draggable="true" data-kanban-card="1" data-event-id="<?= $b['id'] ?>" data-teacher-id="<?= $t['id'] ?>">
                        <!-- Icono para gestionar alumnos -->
                        <div class="absolute top-3 right-3 z-10">
                            <a href="router.php?view=water_pool_tetris&week=<?= $weekStartStr ?>&teacher_id=<?= $t['id'] ?>" class="text-slate-400 hover:text-indigo-600 transition-colors p-1" title="Gestionar Alumnos">
                                <i data-lucide="users" class="w-4 h-4"></i>
                            </a>
                        </div>
                        <div class="flex justify-between items-start mb-1">
                            <div class="font-black text-slate-800 text-sm">
                                <?= $timeLabel ?>
                            </div>
                            <div class="<?= $badgeBg ?> px-2 py-0.5 rounded-md text-[11px] font-black tracking-wide">
                                <?= $assigned ?>/<?= $cap ?>
                            </div>
                        </div>
                        <div class="text-[11px] text-slate-400 font-medium font-mono mb-2">
                            <?= $b['start'] ?>-<?= $b['end'] ?>
                        </div>
                        <div class="text-xs text-slate-300 font-bold italic">
                            Disponibilidad
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (!$hasAnyBlocks): ?>
                <div class="w-full py-12 flex flex-col items-center justify-center text-slate-400 border-2 border-dashed border-slate-200 rounded-3xl mt-4">
                    <i data-lucide="calendar-x" class="w-12 h-12 mb-3 text-slate-300"></i>
                    <p class="font-bold">No hay bloques asignados a profesores este día.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Hidden form for moving blocks -->
<form id="action-form-move-block" hx-post="router.php?view=water_cribado&action=move_block" hx-target="#main-content" class="hidden">
    <input type="hidden" name="week" value="<?= $weekStartStr ?>">
    <input type="hidden" name="day" value="<?= $activeDay ?>">
    <input type="hidden" name="event_id" id="hm_event_id">
    <input type="hidden" name="new_teacher_id" id="hm_new_teacher_id">
</form>

<script>
(function() {
    if (typeof lucide !== 'undefined') lucide.createIcons();

    // Vanilla JS Kanban Logic for Blocks
    const kanbanCards = Array.from(document.querySelectorAll('[data-kanban-card="1"]'));
    const kanbanColumns = Array.from(document.querySelectorAll('[data-kanban-column="1"]'));
    let draggingCard = null;

    kanbanCards.forEach((card) => {
        card.addEventListener('dragstart', (e) => {
            draggingCard = card;
            setTimeout(() => card.classList.add('opacity-50', 'ring-2', 'ring-indigo-500'), 0);
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.getAttribute('data-event-id'));
        });

        card.addEventListener('dragend', () => {
            if(draggingCard) {
                draggingCard.classList.remove('opacity-50', 'ring-2', 'ring-indigo-500');
            }
            draggingCard = null;
            kanbanColumns.forEach((col) => col.classList.remove('ring-2', 'ring-indigo-300', 'bg-indigo-50'));
        });
    });

    kanbanColumns.forEach((column) => {
        column.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            if (draggingCard && draggingCard.getAttribute('data-teacher-id') !== column.getAttribute('data-teacher-id')) {
                column.classList.add('ring-2', 'ring-indigo-300', 'bg-indigo-50');
            }
        });

        column.addEventListener('dragleave', () => {
            column.classList.remove('ring-2', 'ring-indigo-300', 'bg-indigo-50');
        });

        column.addEventListener('drop', (e) => {
            e.preventDefault();
            column.classList.remove('ring-2', 'ring-indigo-300', 'bg-indigo-50');
            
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

    // Flatpickr setup
    if (typeof flatpickr !== 'undefined') {
        const congestionData = <?= $flatpickrDatesJson ?>;
        flatpickr("#cribado-week-picker", {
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
    }
})();
</script>
<style>
.fp-color-dot {
    width: 6px; height: 6px; border-radius: 50%;
    position: absolute; bottom: 3px; left: 50%; transform: translateX(-50%);
}
.flatpickr-day { position: relative; }
</style>
