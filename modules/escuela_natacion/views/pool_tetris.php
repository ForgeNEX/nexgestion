<?php
/** @var PDO $pdo */
$weekInput = trim((string) ($_GET['week'] ?? ''));
$teacherFilter = (int) ($_GET['teacher_id'] ?? 0);
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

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
    $teachers = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    
    $stmtMeta = $pdo->query("SELECT user_id, color_hex, specialties_json FROM mod_swim_teacher_meta");
    foreach (($stmtMeta ? $stmtMeta->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $teacherMeta[(int) ($row['user_id'] ?? 0)] = [
            'color' => (string) ($row['color_hex'] ?? '#94a3b8'),
            'specialties' => json_decode($row['specialties_json'] ?: '[]', true) ?: []
        ];
    }
} catch (Throwable $e) { error_log('escuela_natacion pool teachers error: ' . $e->getMessage()); }

$getTeacherName = function($uid) use ($teachers) {
    foreach ($teachers as $t) if ((int)$t['id'] === $uid) return $t['name'];
    return 'Desconocido';
};
$getTeacherColor = function($uid) use ($teacherMeta) {
    return $teacherMeta[$uid]['color'] ?? '#94a3b8';
};
$getTeacherSpecialties = function($uid) use ($teacherMeta) {
    return $teacherMeta[$uid]['specialties'] ?? [];
};

// Build unique specialties list
$uniqueSpecialties = [];
foreach ($teacherMeta as $meta) {
    foreach ($meta['specialties'] as $sp) {
        if (!in_array($sp, $uniqueSpecialties)) {
            $uniqueSpecialties[] = $sp;
        }
    }
}
sort($uniqueSpecialties);

// Assign a stable color to each specialty based on its name hash (for the UI pills)
function getSpecialtyColor($str) {
    $colors = ['#ef4444', '#f97316', '#f59e0b', '#84cc16', '#10b981', '#06b6d4', '#3b82f6', '#8b5cf6', '#d946ef', '#f43f5e'];
    $hash = abs(crc32($str));
    return $colors[$hash % count($colors)];
}

$dayTranslations = ['Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles', 'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo'];

// -- Congestion Data for Flatpickr --
$congestionStart = clone $baseDate;
$congestionStart = $congestionStart->modify('-1 month')->modify('first day of this month');
$congestionEnd = clone $baseDate;
$congestionEnd = $congestionEnd->modify('+2 months')->modify('last day of this month');

$sqlCongestion = "
    SELECT DATE(e.start_at) as cdate, e.description, 
           (SELECT COUNT(*) FROM mod_swim_block_students WHERE calendar_event_id = e.id) as assigned
    FROM core_calendar_events e
    WHERE e.context = 'module' AND e.description LIKE '[[SWIM_MODULE:escuela_natacion]]%'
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
        if (preg_match('/\[\[SWIM_CAPACITY:(\d+)\]\]/i', $r['description'], $m)) $cap = max(1, (int)$m[1]);
        $congestionByDay[$dk]['cap'] += $cap;
        $congestionByDay[$dk]['ass'] += (int)$r['assigned'];
    }
} catch (Throwable $e) { error_log('escuela_natacion pool congestion error: ' . $e->getMessage()); }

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
            WHERE start_at < :end_at AND end_at >= :start_at AND context = 'module' AND description LIKE :swim_marker";
    $params = [':start_at' => $startSql, ':end_at' => $endSql, ':swim_marker' => '[[SWIM_MODULE:escuela_natacion]]%'];
    if ($teacherFilter > 0) {
        $sql .= " AND owner_user_id = :owner_user_id";
        $params[':owner_user_id'] = $teacherFilter;
    }
    $sql .= " ORDER BY start_at ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $startTs = strtotime($row['start_at']);
        
        $capacity = 0;
        if (preg_match('/\[\[SWIM_CAPACITY:(\d+)\]\]/i', $row['description'], $mCap)) {
            $capacity = max(1, (int)$mCap[1]);
        }
        $allowedCats = ['nino'];
        if (preg_match('/\[\[SWIM_ALLOWED:([a-z_,]+)\]\]/i', $row['description'], $mAll)) {
            $allowedCats = explode(',', $mAll[1]);
        }
        
        $blocks[] = [
            'id' => (int)$row['id'],
            'title' => $row['title'],
            'start' => date('H:i', $startTs),
            'end' => date('H:i', strtotime($row['end_at'])),
            'day_name' => $dayTranslations[date('l', $startTs)] ?? date('l', $startTs),
            'date_str' => date('d/m/Y', $startTs),
            'day_date' => date('Y-m-d', $startTs),
            'teacher_id' => (int)$row['owner_user_id'],
            'capacity' => $capacity,
            'allowed' => $allowedCats,
            'students' => []
        ];
        $allEventIds[] = (int)$row['id'];
    }
} catch (Throwable $e) { error_log('escuela_natacion pool blocks error: ' . $e->getMessage()); }

// Cargar Asignaciones y Alumnos
$allStudentsMap = [];
$attendanceHistoryByStudent = [];
try {
    $sqlStudents = "
        SELECT s.*, c.name AS payer_name, u.name AS teacher_name,
               sc.role AS contact_role, sc.contact_name, sc.phone AS contact_phone, sc.email AS contact_email
        FROM mod_swim_students s
        LEFT JOIN clients c ON c.id = s.payer_client_id
        LEFT JOIN users u ON u.id = s.staff_user_id
        LEFT JOIN mod_swim_student_contacts sc ON sc.student_id = s.id AND sc.is_primary = 1
        WHERE s.is_active = 1
    ";
    $stmtStudents = $pdo->query($sqlStudents);
    $allStudents = $stmtStudents ? $stmtStudents->fetchAll(PDO::FETCH_ASSOC) : [];
    
    $studentIds = [];
    foreach ($allStudents as $st) {
        $sid = (int)$st['id'];
        $allStudentsMap[$sid] = $st;
        $studentIds[] = $sid;
    }
    
    // Cargar asistencias para el modal de perfil
    if (!empty($studentIds)) {
        $phAtt = implode(',', array_fill(0, count($studentIds), '?'));
        $historyStmt = $pdo->prepare("
            SELECT student_id, attendance_date, attendance_status, notes
            FROM mod_swim_attendance
            WHERE student_id IN ($phAtt)
            ORDER BY attendance_date DESC, id DESC
        ");
        $historyStmt->execute($studentIds);
        foreach ($historyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $sid = (int)$row['student_id'];
            if (!isset($attendanceHistoryByStudent[$sid])) {
                $attendanceHistoryByStudent[$sid] = [
                    'recent' => [], 'present_30d' => 0, 'missing_30d' => 0, 'justified_30d' => 0,
                ];
            }
            if (count($attendanceHistoryByStudent[$sid]['recent']) < 5) {
                $attendanceHistoryByStudent[$sid]['recent'][] = [
                    'date' => (string)($row['attendance_date'] ?? ''),
                    'status' => (string)($row['attendance_status'] ?? ''),
                    'notes' => (string)($row['notes'] ?? ''),
                ];
            }
            $ts = strtotime((string)($row['attendance_date'] ?? ''));
            if ($ts !== false && $ts >= strtotime('-30 days')) {
                $st = (string)($row['attendance_status'] ?? '');
                if ($st === 'presente') $attendanceHistoryByStudent[$sid]['present_30d']++;
                elseif ($st === 'justificada') $attendanceHistoryByStudent[$sid]['justified_30d']++;
                else $attendanceHistoryByStudent[$sid]['missing_30d']++;
            }
        }
    }
} catch (Throwable $e) { error_log('escuela_natacion pool students error: ' . $e->getMessage()); }

if (!empty($allEventIds)) {
    $ph = implode(',', array_fill(0, count($allEventIds), '?'));
    try {
        $stmtAssign = $pdo->prepare("SELECT calendar_event_id, student_id FROM mod_swim_block_students WHERE calendar_event_id IN ($ph)");
        $stmtAssign->execute($allEventIds);
        foreach ($stmtAssign->fetchAll(PDO::FETCH_ASSOC) as $ar) {
            $eid = (int)$ar['calendar_event_id'];
            $sid = (int)$ar['student_id'];
            if (isset($allStudentsMap[$sid])) {
                foreach ($blocks as $key => $b) {
                    if ($b['id'] === $eid) {
                        $blocks[$key]['students'][] = $allStudentsMap[$sid];
                    }
                }
            }
        }
    } catch (Throwable $e) { error_log('escuela_natacion pool assignments error: ' . $e->getMessage()); }
}

$getInitials = function($f, $l) {
    return mb_strtoupper(mb_substr($f, 0, 1) . mb_substr($l, 0, 1));
};
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Pool Tetris';
    $moduleHeroDescription = 'Gestión operativa de Pool Tetris.';
    ob_start();
?>
    <button type="button" data-open-pool-block="1" class="inline-flex rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Crear bloque</button>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="swim-pool-root" class="mx-auto min-h-[500px] max-w-[1600px] px-4 py-6" data-core-select-engine="native">
    <!-- Header y Filtros -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
        
        <div class="flex items-center gap-3">
            <form id="filter-form" hx-get="router.php?view=natacion_pool_tetris" hx-target="#main-content" class="flex items-center gap-3 bg-surface p-2 rounded-md shadow-xs border border-secondary/20">
                <div class="flex items-center gap-2 px-2">
                    <i data-lucide="calendar" class="w-4 h-4 text-secondary"></i>
                    <input type="text" id="pool-week-picker" name="week" value="<?= $weekStartStr ?>" class="text-sm border-none bg-transparent outline-hidden text-primary font-medium cursor-pointer" readonly placeholder="Seleccionar semana...">
                </div>
                <div class="w-px h-6 bg-secondary/20"></div>
                <div class="flex items-center gap-2 px-2">
                    <i data-lucide="user" class="w-4 h-4 text-secondary"></i>
                    <select name="teacher_id" data-core-select data-core-select-search="false" class="text-sm border-none bg-transparent outline-hidden text-primary font-medium cursor-pointer pr-4" onchange="this.form.requestSubmit()">
                        <option value="0">Todos los profesores</option>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= $t['id'] ?>" <?= $teacherFilter === (int)$t['id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- Barra de Filtros Rápidos (Cliente) -->
    <?php if (!empty($uniqueSpecialties)): ?>
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="text-xs font-bold text-secondary uppercase tracking-wider mr-2">Especialidad:</span>
        <button type="button" data-ds-component="badge" data-ds-accent="primary" data-ds-accent-role="badge" class="specialty-filter active rounded-full border border-secondary/20 px-3 py-1 text-xs font-semibold transition-all shadow-xs" data-filter="all">Todos</button>
        <?php foreach ($uniqueSpecialties as $sp): $spc = getSpecialtyColor($sp); ?>
            <button type="button" class="specialty-filter px-3 py-1 text-xs font-semibold rounded-full border transition-all hover:shadow-md" style="border-color: <?= $spc ?>; color: <?= $spc ?>; background: transparent;" data-filter="<?= htmlspecialchars($sp) ?>" data-color="<?= $spc ?>">
                <?= ucfirst(htmlspecialchars($sp)) ?>
            </button>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? '')); ?><div data-action-feedback="1" data-feedback-type="<?= $feedbackOk ? 'success' : 'error' ?>" data-feedback-message="<?= s($feedbackMessage) ?>" data-ds-component="badge" data-ds-accent="<?= $feedbackOk ? 'success' : 'danger' ?>" data-ds-accent-role="indicator" role="<?= $feedbackOk ? 'status' : 'alert' ?>" class="my-4 rounded-md border px-4 py-3 text-sm"><?= s($feedbackMessage) ?></div><?php endif; ?>

    <!-- Kanban Board Nativo -->
    <div class="overflow-x-auto pb-4 custom-scrollbar mt-4">
        <div class="flex gap-4 h-full items-start min-w-max" id="kanban-board">
            
            <?php if (empty($blocks)): ?>
                <div class="w-full flex items-center justify-center p-12 text-secondary border-2 border-dashed border-secondary/20 rounded-xl">
                    <p class="text-sm font-medium">No hay bloques en esta semana. Selecciona otra fecha o crea uno nuevo.</p>
                </div>
            <?php endif; ?>

            <?php foreach ($blocks as $b): ?>
                <?php 
                    $tColor = $getTeacherColor($b['teacher_id']);
                    $tSpecialties = implode(',', $getTeacherSpecialties($b['teacher_id']));
                    $occupancy = count($b['students']);
                    $isFull = $occupancy >= $b['capacity'];
                ?>
                <!-- Columna = Bloque -->
                <section class="kanban-block-col bg-surface rounded-lg border border-secondary/20 w-80 shrink-0 flex flex-col max-h-[calc(100vh-180px)]" data-kanban-column="1" data-block-id="<?= $b['id'] ?>" data-specialties="<?= htmlspecialchars($tSpecialties) ?>">
                    <!-- Header -->
                    <header class="p-3 border-b border-secondary/10 relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-full h-1" style="background-color: <?= $tColor ?>"></div>
                        <div class="flex justify-between items-start mt-1">
                            <div>
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-secondary"><?= $b['day_name'] ?> <?= substr($b['date_str'], 0, 5) ?></span>
                                    <span class="text-[10px] font-black bg-neutral/30 px-1.5 py-0.5 rounded text-primary"><?= $b['start'] ?> - <?= $b['end'] ?></span>
                                </div>
                                <h3 class="font-display font-bold text-primary text-sm leading-tight"><?= htmlspecialchars($b['title']) ?></h3>
                                <p class="text-xs text-secondary mt-0.5" style="color: <?= $tColor ?>"><?= htmlspecialchars($getTeacherName($b['teacher_id'])) ?></p>
                            </div>
                            <!-- Menu -->
                            <div class="flex flex-col items-end gap-1">
                                <span data-ds-component="badge" data-ds-accent="<?= $isFull ? 'danger' : 'success' ?>" data-ds-accent-role="badge" class="inline-flex rounded-xs border border-secondary/20 px-1.5 py-0.5 label-mono text-[9px]">
                                    <span class="column-counter"><?= $occupancy ?></span> / <?= $b['capacity'] ?>
                                </span>
                                <button type="button" onclick="deleteBlock(<?= $b['id'] ?>)" data-ds-accent="danger" data-ds-accent-role="text" class="p-1 text-secondary transition-colors" title="Eliminar bloque">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </div>
                    </header>

                    <!-- Zona Drop (Alumnos) -->
                    <div class="p-2 flex-1 overflow-y-auto space-y-2 kanban-cards-container custom-scrollbar min-h-[100px] bg-neutral/10">
                        <?php foreach ($b['students'] as $st): ?>
                            <!-- Tarjeta = Alumno -->
<?php
    $category = (string) ($st['category'] ?? 'nino');
    $categoryLabel = $category === 'bebe' ? 'Bebé' : ($category === 'adolescente' ? 'Adolescente' : ($category === 'adulto' ? 'Adulto' : 'Niño'));
    $feeEur = number_format(((int) ($st['monthly_fee_cents'] ?? 0)) / 100, 2, ',', '.');
    $paymentStatus = (string) ($st['payment_status'] ?? 'pendiente');
    
    $sId = (int)$st['id'];
    $hist = $attendanceHistoryByStudent[$sId] ?? ['recent' => [], 'present_30d' => 0, 'missing_30d' => 0, 'justified_30d' => 0];
    $histJson = json_encode($hist, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
?>
                            <article draggable="true" data-kanban-card="1" data-student-id="<?= $st['id'] ?>" data-source-block="<?= $b['id'] ?>" 
                                     onclick="if(event.target.closest('button')) return; openStudentProfile(this)"
                                     data-name="<?= htmlspecialchars(($st['first_name'] ?? '') . ' ' . ($st['last_name'] ?? '')) ?>"
                                     data-age="<?= (int) ($st['age_years'] ?? 0) ?>"
                                     data-category-label="<?= htmlspecialchars($categoryLabel) ?>"
                                     data-payer-name="<?= htmlspecialchars((string) ($st['payer_name'] ?? '---')) ?>"
                                     data-teacher-name="<?= htmlspecialchars((string) ($st['teacher_name'] ?? '---')) ?>"
                                     data-payment-status="<?= htmlspecialchars(ucfirst($paymentStatus)) ?>"
                                     data-monthly-fee="€<?= htmlspecialchars($feeEur) ?>"
                                     data-contact-name="<?= htmlspecialchars((string) (($st['contact_name'] ?? '') !== '' ? $st['contact_name'] : '---')) ?>"
                                     data-contact-phone="<?= htmlspecialchars((string) (($st['contact_phone'] ?? '') !== '' ? $st['contact_phone'] : '---')) ?>"
                                     data-contact-email="<?= htmlspecialchars((string) (($st['contact_email'] ?? '') !== '' ? $st['contact_email'] : '---')) ?>"
                                     data-attendance="<?= htmlspecialchars($histJson) ?>"
                                     class="group cursor-pointer rounded border border-secondary/20 bg-surface p-2 shadow-xs transition-colors hover:border-tertiary/30 active:cursor-grabbing">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2 overflow-hidden">
                                        <div data-ds-component="icon-tile" data-ds-accent="info" data-ds-accent-role="icon" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border border-secondary/20 text-[10px] font-bold">
                                            <?= htmlspecialchars($getInitials($st['first_name'], $st['last_name'])) ?>
                                        </div>
                                        <div>
                                            <p class="text-xs font-semibold text-primary truncate"><?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?></p>
                                            <p class="text-[9px] text-secondary uppercase tracking-wider"><?= htmlspecialchars($st['category']) ?></p>
                                        </div>
                                    </div>
                                    <button type="button" onclick="removeStudent(<?= $st['id'] ?>, <?= $b['id'] ?>)" data-ds-accent="danger" data-ds-accent-role="text" class="p-1 text-secondary opacity-0 transition-opacity group-hover:opacity-100" aria-label="Quitar alumno del bloque">
                                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                    </button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Footer add -->
                    <div class="p-2 border-t border-secondary/10 bg-surface">
                        <button type="button" onclick="openAddStudent(<?= $b['id'] ?>)" class="flex w-full items-center justify-center gap-2 rounded py-1.5 text-xs font-semibold text-tertiary transition-colors hover:bg-neutral" <?= $isFull ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : '' ?>>
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            Añadir alumno
                        </button>
                    </div>
                </section>
            <?php endforeach; ?>

        </div>
    </div>

    <div id="swim-student-profile-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="swim-pool-profile-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Pool Tetris</p><h3 id="swim-pool-profile-title" class="core-pines-modal__title">Perfil del alumno</h3><p class="core-pines-modal__description">Resumen operativo antes de cambiar su encuadre.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar perfil">×</button></header>
                <div class="core-pines-modal__body space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="bg-neutral/30 border border-secondary/10 rounded-md p-4">
                            <p class="label-mono text-[10px] text-secondary mb-1">Alumno</p>
                            <p id="profile-student-name" class="text-xl font-display font-bold text-primary">---</p>
                            <p id="profile-student-meta" class="text-sm text-secondary mt-1">---</p>
                        </div>
                        <div class="bg-neutral/30 border border-secondary/10 rounded-md p-4">
                            <p class="label-mono text-[10px] text-secondary mb-1">Pago</p>
                            <p id="profile-student-payment" class="text-lg font-semibold text-primary">---</p>
                            <p id="profile-student-fee" class="text-sm text-secondary mt-1">---</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-neutral/20 border border-secondary/10 rounded-md p-3">
                            <p class="label-mono text-[10px] text-secondary">Cliente pagador</p>
                            <p id="profile-student-payer" class="text-sm text-primary mt-1">---</p>
                        </div>
                        <div class="bg-neutral/20 border border-secondary/10 rounded-md p-3">
                            <p class="label-mono text-[10px] text-secondary">Profesor</p>
                            <p id="profile-student-teacher" class="text-sm text-primary mt-1">---</p>
                        </div>
                        <div class="bg-neutral/20 border border-secondary/10 rounded-md p-3">
                            <p class="label-mono text-[10px] text-secondary">Tutor</p>
                            <p id="profile-student-contact" class="text-sm text-primary mt-1">---</p>
                            <p id="profile-student-phone" class="text-xs text-secondary mt-1">---</p>
                        </div>
                    </div>

                    <div data-ds-accent="info" class="rounded-md border border-secondary/10 bg-neutral/20 p-4">
                        <p data-ds-accent-role="text" class="mb-2 label-mono text-[10px]">Historial de asistencias</p>
                        <div class="space-y-2 text-sm">
                            <div class="flex items-center justify-between border-b border-secondary/10 pb-2">
                                <span class="text-primary">Presencias últimos 30 días</span>
                                <span id="profile-attendance-present-30d" class="text-secondary">0</span>
                            </div>
                            <div class="flex items-center justify-between border-b border-secondary/10 pb-2">
                                <span class="text-primary">Ausencias últimos 30 días</span>
                                <span id="profile-attendance-missing-30d" class="text-secondary">0</span>
                            </div>
                            <div class="flex items-center justify-between border-b border-secondary/10 pb-2">
                                <span class="text-primary">Justificadas últimos 30 días</span>
                                <span id="profile-attendance-justified-30d" class="text-secondary">0</span>
                            </div>
                            <div>
                                <p class="text-primary mb-1">Últimas asistencias</p>
                                <ul id="profile-attendance-recent" class="space-y-1 text-secondary label-mono text-[10px]">
                                    <li>Sin registros</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cerrar</button></footer>
            </section>
        </div>
    </div>

    <!-- Formularios Ocultos para HTMX -->
    <form id="action-form-move" style="display:none;" hx-post="router.php?view=natacion_pool_tetris&action=move_student_block" hx-target="#main-content">
        <input type="hidden" name="student_id" id="hm_student_id">
        <input type="hidden" name="source_event_id" id="hm_source_event_id">
        <input type="hidden" name="target_event_id" id="hm_target_event_id">
    </form>
    
    <form id="action-form-remove" style="display:none;" hx-post="router.php?view=natacion_pool_tetris&action=unassign_student_block" hx-target="#main-content">
        <input type="hidden" name="student_id" id="hr_student_id">
        <input type="hidden" name="event_id" id="hr_event_id">
    </form>

    <form id="action-form-delete" style="display:none;" hx-post="router.php?view=natacion_pool_tetris&action=delete_pool_block" hx-target="#main-content">
        <input type="hidden" name="event_id" id="hd_event_id">
    </form>

    <div id="modal-add-student" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="swim-pool-add-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Encuadre</p><h3 id="swim-pool-add-title" class="core-pines-modal__title">Añadir alumno</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar alta">×</button></header>
            <form hx-post="router.php?view=natacion_pool_tetris&action=assign_student_block" hx-target="#main-content" hx-on::after-request="window.CorePines?.closeModal('modal-add-student')" data-core-select-engine="native" class="core-pines-modal__form">
                <input type="hidden" name="event_id" id="add-student-event-id" value="">
                <div class="core-pines-modal__body space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-secondary mb-1">Buscar alumno</label>
                        <select name="student_id" data-core-select data-core-select-placeholder="Buscar alumno" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                            <option value="">Seleccione un alumno...</option>
                            <?php foreach ($allStudentsMap as $st): ?>
                                <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?> (<?= $st['category'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cancelar</button><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Confirmar matrícula</button></footer>
            </form>
            </section>
        </div>
    </div>

    <div id="modal-create-block" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="swim-pool-create-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Pool Tetris</p><h3 id="swim-pool-create-title" class="core-pines-modal__title">Crear bloque</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar alta">×</button></header>
            <form hx-post="router.php?view=natacion_pool_tetris&action=create_pool_block" hx-target="#main-content" hx-on::after-request="window.CorePines?.closeModal('modal-create-block')" data-core-select-engine="native" class="core-pines-modal__form">
                <div class="core-pines-modal__body space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-secondary mb-1">Día</label>
                        <input type="text" name="day_date" value="<?= $weekStartStr ?>" data-core-datepicker data-core-datepicker-placeholder="Día" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-secondary mb-1">Título</label>
                        <input type="text" name="title" placeholder="Ej. Natación Infantil" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-secondary mb-1">Profesor</label>
                        <select name="teacher_id" data-core-select data-core-select-placeholder="Buscar profesor" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                            <option value="">Seleccione profesor...</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-secondary mb-1">Hora inicio</label>
                            <input type="text" name="start_time" value="16:00" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Hora inicio" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-secondary mb-1">Duración</label>
                            <select name="duration_min" data-core-select data-core-select-search="false" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                                <option value="20">20 min</option>
                                <option value="30">30 min</option>
                                <option value="40" selected>40 min</option>
                                <option value="60">60 min</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-secondary mb-1">Grupos admitidos</label>
                        <div class="flex flex-wrap gap-2">
                            <label class="flex cursor-pointer items-center gap-1.5 rounded border border-secondary/20 bg-neutral/20 px-2 py-1 text-xs hover:bg-neutral/40"><input type="checkbox" name="allowed_categories[]" value="bebe" class="rounded text-tertiary"> Bebés</label>
                            <label class="flex cursor-pointer items-center gap-1.5 rounded border border-secondary/20 bg-neutral/20 px-2 py-1 text-xs hover:bg-neutral/40"><input type="checkbox" name="allowed_categories[]" value="nino" checked class="rounded text-tertiary"> Niños</label>
                            <label class="flex cursor-pointer items-center gap-1.5 rounded border border-secondary/20 bg-neutral/20 px-2 py-1 text-xs hover:bg-neutral/40"><input type="checkbox" name="allowed_categories[]" value="adolescente" class="rounded text-tertiary"> Adolescentes</label>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-secondary mb-1">Capacidad máxima</label>
                        <input type="number" name="max_students" min="1" max="50" value="4" class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary" required>
                    </div>
                </div>
                <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cancelar</button><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Crear bloque</button></footer>
            </form>
            </section>
        </div>
    </div>

    <div id="swim-pool-confirm-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="confirmation" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--confirmation"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="swim-pool-confirm-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Pool Tetris</p><h3 id="swim-pool-confirm-title" class="core-pines-modal__title">Confirmar operación</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar confirmación">×</button></header><div class="core-pines-modal__body"><p id="swim-pool-confirm-message" class="text-sm text-primary"></p></div><footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cancelar</button><button type="button" id="swim-pool-confirm-action" data-ds-accent="danger" data-ds-accent-role="badge" class="rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold">Confirmar</button></footer></section></div></div>
</div>

<style>
.custom-scrollbar::-webkit-scrollbar { height: 8px; width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background-color: var(--color-secondary, #cbd5e1); border-radius: 20px; opacity: 0.5; }
</style>

<script data-fragment-script="swim-pool-board">
(function() {
const poolRoot = document.getElementById('swim-pool-root');
if (!poolRoot || poolRoot.dataset.initialized === '1') return;
poolRoot.dataset.initialized = '1';
window.CoreSelect?.mount(poolRoot);
window.CorePines?.mountModals?.(document);
document.querySelector('[data-open-pool-block="1"]')?.addEventListener('click', () => {
    window.CorePines?.openModal?.('modal-create-block', { initialFocus: '#swim-pool-create-title' });
    window.CoreSelect?.mount(document.getElementById('modal-create-block'));
});

window.openAddStudent = function(eventId) {
    document.getElementById('add-student-event-id').value = eventId;
    window.CorePines?.openModal?.('modal-add-student', { initialFocus: '#swim-pool-add-title' });
    window.CoreSelect?.mount(document.getElementById('modal-add-student'));
};

let pendingConfirmation = null;
const openConfirmation = (message, action) => {
    const messageNode = document.getElementById('swim-pool-confirm-message');
    if (messageNode) messageNode.textContent = message;
    pendingConfirmation = action;
    window.CorePines?.openModal?.('swim-pool-confirm-modal', { initialFocus: '#swim-pool-confirm-title' });
};
document.getElementById('swim-pool-confirm-action')?.addEventListener('click', () => {
    const action = pendingConfirmation;
    pendingConfirmation = null;
    window.CorePines?.closeModal?.('swim-pool-confirm-modal');
    action?.();
});

window.removeStudent = function(studentId, eventId) {
    openConfirmation('El alumno dejará de estar asignado a este bloque.', () => {
        document.getElementById('hr_student_id').value = studentId;
        document.getElementById('hr_event_id').value = eventId;
        htmx.trigger('#action-form-remove', 'submit');
    });
};

window.deleteBlock = function(eventId) {
    openConfirmation('El bloque se eliminará y sus alumnos quedarán desasignados.', () => {
        document.getElementById('hd_event_id').value = eventId;
        htmx.trigger('#action-form-delete', 'submit');
    });
};

    if (typeof lucide !== 'undefined') lucide.createIcons();

    const kanbanCards = Array.from(poolRoot.querySelectorAll('[data-kanban-card="1"]'));
    const kanbanColumns = Array.from(poolRoot.querySelectorAll('[data-kanban-column="1"]'));
    let draggingCard = null;

    kanbanCards.forEach((card) => {
        card.addEventListener('dragstart', (e) => {
            draggingCard = card;
            setTimeout(() => card.classList.add('opacity-50', 'ring-2', 'ring-tertiary'), 0);
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.getAttribute('data-student-id'));
        });

        card.addEventListener('dragend', () => {
            draggingCard.classList.remove('opacity-50', 'ring-2', 'ring-tertiary');
            draggingCard = null;
            kanbanColumns.forEach((col) => col.classList.remove('ring-2', 'ring-tertiary/30', 'bg-neutral'));
        });
    });

    kanbanColumns.forEach((column) => {
        column.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            if (draggingCard && draggingCard.getAttribute('data-source-block') !== column.getAttribute('data-block-id')) {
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

            const studentId = draggingCard.getAttribute('data-student-id');
            const sourceBlockId = draggingCard.getAttribute('data-source-block');
            const targetBlockId = column.getAttribute('data-block-id');

            if (sourceBlockId === targetBlockId) return;

            // Trigger HTMX form
            document.getElementById('hm_student_id').value = studentId;
            document.getElementById('hm_source_event_id').value = sourceBlockId;
            document.getElementById('hm_target_event_id').value = targetBlockId;
            
            // Visual feedback before reload
            const container = column.querySelector('.kanban-cards-container');
            container.appendChild(draggingCard);
            draggingCard.setAttribute('data-source-block', targetBlockId);

            htmx.trigger('#action-form-move', 'submit');
        });
    });

    // Client-side filtering logic
    const filterBtns = poolRoot.querySelectorAll('.specialty-filter');
    const blockCols = poolRoot.querySelectorAll('.kanban-block-col');

    filterBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            // Update active styling
            filterBtns.forEach(b => {
                b.classList.remove('active', 'text-white', 'shadow-xs');
                b.removeAttribute('data-ds-accent');
                b.removeAttribute('data-ds-accent-role');
                if (b.dataset.filter !== 'all') {
                    b.style.background = 'transparent';
                    b.style.color = b.dataset.color;
                } else {
                    b.style.background = '';
                    b.style.color = '';
                    b.setAttribute('data-ds-accent', 'neutral');
                    b.setAttribute('data-ds-accent-role', 'badge');
                }
            });

            const target = e.currentTarget;
            target.classList.add('active', 'text-white', 'shadow-xs');
            if (target.dataset.filter !== 'all') {
                target.style.background = target.dataset.color;
            } else {
                target.setAttribute('data-ds-accent', 'primary');
                target.setAttribute('data-ds-accent-role', 'badge');
            }

            // Filter columns
            const filterVal = target.dataset.filter;
            blockCols.forEach(col => {
                if (filterVal === 'all') {
                    col.style.display = 'flex';
                } else {
                    const specs = col.getAttribute('data-specialties') || '';
                    if (specs.split(',').includes(filterVal)) {
                        col.style.display = 'flex';
                    } else {
                        col.style.display = 'none';
                    }
                }
            });
        });
    });

    window.openStudentProfile = function(el) {
        const modal = document.getElementById('swim-student-profile-modal');
        if (!modal) return;
        
        const get = (k) => String(el.getAttribute(k) || '---');
        
        document.getElementById('profile-student-name').textContent = get('data-name');
        document.getElementById('profile-student-meta').textContent = get('data-age') + ' años · ' + get('data-category-label');
        document.getElementById('profile-student-payment').textContent = get('data-payment-status');
        document.getElementById('profile-student-fee').textContent = get('data-monthly-fee');
        document.getElementById('profile-student-payer').textContent = get('data-payer-name');
        document.getElementById('profile-student-teacher').textContent = get('data-teacher-name');
        document.getElementById('profile-student-contact').textContent = get('data-contact-name');
        document.getElementById('profile-student-phone').textContent = get('data-contact-phone');
        
        let att = { recent: [], present_30d: 0, missing_30d: 0, justified_30d: 0 };
        try {
            att = JSON.parse(el.getAttribute('data-attendance') || '{}');
        } catch(e) {}
        
        document.getElementById('profile-attendance-present-30d').textContent = att.present_30d || 0;
        document.getElementById('profile-attendance-missing-30d').textContent = att.missing_30d || 0;
        document.getElementById('profile-attendance-justified-30d').textContent = att.justified_30d || 0;
        
        const recentUl = document.getElementById('profile-attendance-recent');
        recentUl.innerHTML = '';
        if (!att.recent || att.recent.length === 0) {
            recentUl.innerHTML = '<li>Sin registros recientes</li>';
        } else {
            att.recent.forEach(r => {
                const li = document.createElement('li');
                const dStr = r.date.split(' ')[0].split('-').reverse().join('/');
                li.innerHTML = '<span class="font-semibold">' + dStr + '</span> - ' + r.status;
                if (r.notes) li.innerHTML += ' <span class="text-secondary/70">(' + r.notes.replace(/[<>]/g, '') + ')</span>';
                recentUl.appendChild(li);
            });
        }
        
        window.CorePines?.openModal?.('swim-student-profile-modal', { initialFocus: '#swim-pool-profile-title' });
    };
})();
</script>

<!-- FLATPICKR JS INIT -->
<style>
.fp-color-dot {
    width: 6px; height: 6px; border-radius: 50%;
    position: absolute; bottom: 3px; left: 50%; transform: translateX(-50%);
}
.flatpickr-day { position: relative; }
</style>
<script data-fragment-script="swim-pool-datepicker">
(() => {
    const congestionData = <?= $flatpickrDatesJson ?>;
    const mount = () => {
        const input = document.getElementById('pool-week-picker');
        if (!input || typeof window.flatpickr !== 'function' || input.dataset.flatpickrMounted === '1') return;
        input.dataset.flatpickrMounted = '1';
        window.flatpickr(input, {
        locale: "es",
        dateFormat: "Y-m-d",
        onChange: function(selectedDates, dateStr, instance) {
            document.getElementById('filter-form').requestSubmit();
        },
        onDayCreate: function(dObj, dStr, fp, dayElem) {
            const dateStr = dayElem.dateObj.getFullYear() + "-" + 
                String(dayElem.dateObj.getMonth() + 1).padStart(2, '0') + "-" + 
                String(dayElem.dateObj.getDate()).padStart(2, '0');
            
            if (congestionData[dateStr]) {
                const dot = document.createElement("span");
                dot.className = "fp-color-dot";
                if (congestionData[dateStr] === 'red') dot.style.backgroundColor = 'var(--ds-semantic-status-danger, #b42318)';
                else if (congestionData[dateStr] === 'orange') dot.style.backgroundColor = 'var(--ds-semantic-status-warning, #b54708)';
                else if (congestionData[dateStr] === 'green') dot.style.backgroundColor = 'var(--ds-semantic-status-success, #067647)';
                
                dayElem.appendChild(dot);
            }
        }
        });
    };
    if (typeof window.flatpickr === 'function') mount();
    else if (window.CRMAssetLoader) window.CRMAssetLoader.load('flatpickr').then(mount).catch((error) => console.error('[Natación] No se pudo cargar Flatpickr.', error));
})();
</script>
