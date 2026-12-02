<?php
/** @var PDO $pdo */
$today = new DateTimeImmutable('today');
$weekInput = trim((string) ($_GET['week'] ?? ''));
try {
    $weekAnchor = $weekInput !== '' ? new DateTimeImmutable($weekInput) : $today;
} catch (Throwable) {
    $weekAnchor = $today;
}
$weekStart = $weekAnchor->modify('monday this week');
$weekEnd = $weekStart->modify('+7 days');
$teacherFilter = max(0, (int) ($_GET['teacher_id'] ?? 0));
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$teachers = $groups = $availabilityRows = $events = [];
try {
    $teachers = $pdo->query("SELECT u.id, u.name, tm.color_hex FROM users u INNER JOIN mod_water_teacher_meta tm ON tm.user_id = u.id AND tm.is_pool_enabled = 1 WHERE u.status = 'active' ORDER BY u.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $groups = $pdo->query("SELECT g.id, g.name, g.code FROM mod_water_groups g WHERE g.status = 'active' ORDER BY g.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $availabilityStmt = $pdo->prepare("SELECT a.*, u.name AS teacher_name, tm.color_hex FROM mod_water_teacher_availability a INNER JOIN users u ON u.id = a.user_id LEFT JOIN mod_water_teacher_meta tm ON tm.user_id = a.user_id WHERE a.is_active = 1 AND a.valid_from < :week_end AND (a.valid_until IS NULL OR a.valid_until >= :week_start) ORDER BY u.name, a.day_of_week, a.start_time");
    $availabilityStmt->execute([':week_start' => $weekStart->format('Y-m-d'), ':week_end' => $weekEnd->format('Y-m-d')]);
    $availabilityRows = $availabilityStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($availabilityRows as $row) {
        $dayDate = $weekStart->modify('+' . max(0, ((int) $row['day_of_week']) - 1) . ' days');
        $day = $dayDate->format('Y-m-d');
        if ($day < (string) $row['valid_from'] || ((string) ($row['valid_until'] ?? '') !== '' && $day > (string) $row['valid_until'])) continue;
        $color = trim((string) ($row['color_hex'] ?? ''));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#2563eb';
        $events[] = ['id' => 'water-availability-' . (int) $row['id'] . '-' . $day, 'start' => $day . ' ' . substr((string) $row['start_time'], 0, 8), 'end' => $day . ' ' . substr((string) $row['end_time'], 0, 8), 'display' => 'background', 'backgroundColor' => $color . '22', 'borderColor' => 'transparent'];
    }
    $sql = "SELECT se.id, se.starts_at, se.ends_at, se.status, g.id AS group_id, g.name AS group_name, g.code AS group_code, g.capacity, COALESCE(se.teacher_user_id, g.teacher_user_id) AS teacher_user_id, u.name AS teacher_name, tm.color_hex, COUNT(DISTINCT e.id) AS enrolled_count, COUNT(DISTINCT a.id) AS attendance_count, SUM(CASE WHEN a.attendance_status = 'falta' THEN 1 ELSE 0 END) AS absence_count FROM mod_water_sessions se INNER JOIN mod_water_groups g ON g.id = se.group_id LEFT JOIN users u ON u.id = COALESCE(se.teacher_user_id, g.teacher_user_id) LEFT JOIN mod_water_teacher_meta tm ON tm.user_id = COALESCE(se.teacher_user_id, g.teacher_user_id) LEFT JOIN mod_water_enrollments e ON e.group_id = g.id AND e.status = 'active' AND e.starts_on <= DATE(se.starts_at) AND (e.ends_on IS NULL OR e.ends_on >= DATE(se.starts_at)) LEFT JOIN mod_water_session_attendance a ON a.session_id = se.id WHERE se.starts_at >= :start_at AND se.starts_at < :end_at";
    $params = [':start_at' => $weekStart->format('Y-m-d H:i:s'), ':end_at' => $weekEnd->format('Y-m-d H:i:s')];
    if ($teacherFilter > 0) { $sql .= ' AND COALESCE(se.teacher_user_id, g.teacher_user_id) = :teacher_id'; $params[':teacher_id'] = $teacherFilter; }
    $sql .= ' GROUP BY se.id, se.starts_at, se.ends_at, se.status, g.id, g.name, g.code, g.capacity, se.teacher_user_id, g.teacher_user_id, u.name, tm.color_hex ORDER BY se.starts_at ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $color = trim((string) ($row['color_hex'] ?? ''));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#2563eb';
        $events[] = [
            'id' => 'water-session-' . (int) $row['id'],
            'title' => (string) $row['group_name'],
            'start' => (string) $row['starts_at'], 'end' => (string) $row['ends_at'],
            'backgroundColor' => $color, 'borderColor' => $color,
            'extendedProps' => [
                'session_id' => (int) $row['id'], 'group_id' => (int) $row['group_id'], 'group_code' => (string) $row['group_code'],
                'teacher' => (string) ($row['teacher_name'] ?? 'Sin profesor'), 'capacity' => (int) $row['capacity'],
                'enrolled' => (int) $row['enrolled_count'], 'attendance' => (int) $row['attendance_count'],
                'absences' => (int) ($row['absence_count'] ?? 0), 'status' => (string) $row['status'],
            ],
        ];
    }
} catch (Throwable $e) { error_log('school_water agenda view error: ' . $e->getMessage()); }
$calendarPayload = json_encode($events, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
$previousWeek = $weekStart->modify('-7 days')->format('Y-m-d');
$nextWeek = $weekStart->modify('+7 days')->format('Y-m-d');
$moduleHeroTitle = 'Agenda semanal';
$moduleHeroDescription = 'Sesiones materializadas por profesor. Las tarjetas muestran solo datos operativos del grupo.';
require __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="water-agenda-root" class="mt-5 space-y-4" data-core-select-engine="native">
    <?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? ($feedbackOk ? 'Guardado correctamente.' : 'Error'))); ?><div data-action-feedback="1" data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($feedbackMessage); ?>" data-ds-component="badge" data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>" aria-live="<?php echo $feedbackOk ? 'polite' : 'assertive'; ?>" class="rounded-md border px-4 py-3 text-sm"><?php echo s($feedbackMessage); ?></div><?php endif; ?>
    <form class="flex flex-col gap-3 rounded-lg border border-secondary/15 bg-surface p-4 md:flex-row md:items-end" hx-get="router.php?view=water_agenda" hx-target="#main-content">
        <label class="grid gap-1 text-sm text-primary"><span>Semana de inicio</span><input type="date" name="week" value="<?php echo s($weekStart->format('Y-m-d')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2" onchange="this.form.requestSubmit()"></label>
        <label class="grid gap-1 text-sm text-primary md:min-w-64"><span>Profesor</span><select name="teacher_id" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2" onchange="this.form.requestSubmit()"><option value="0">Todos los profesores</option><?php foreach ($teachers as $teacher): ?><option value="<?php echo (int) $teacher['id']; ?>"<?php echo $teacherFilter === (int) $teacher['id'] ? ' selected' : ''; ?>><?php echo s((string) $teacher['name']); ?></option><?php endforeach; ?></select></label>
        <div class="flex gap-2 md:ml-auto"><a hx-get="router.php?view=water_agenda&amp;week=<?php echo s($previousWeek); ?>&amp;teacher_id=<?php echo $teacherFilter; ?>" hx-target="#main-content" class="rounded-md border border-secondary/20 px-3 py-2 text-sm font-semibold text-primary" href="router.php?view=water_agenda&amp;week=<?php echo s($previousWeek); ?>&amp;teacher_id=<?php echo $teacherFilter; ?>">Anterior</a><a hx-get="router.php?view=water_agenda&amp;week=<?php echo s($nextWeek); ?>&amp;teacher_id=<?php echo $teacherFilter; ?>" hx-target="#main-content" class="rounded-md border border-secondary/20 px-3 py-2 text-sm font-semibold text-primary" href="router.php?view=water_agenda&amp;week=<?php echo s($nextWeek); ?>&amp;teacher_id=<?php echo $teacherFilter; ?>">Siguiente</a></div>
    </form>
    <section class="rounded-lg border border-secondary/15 bg-surface p-4"><h3 class="font-semibold text-primary">Crear sesión desde agenda</h3><p class="mt-1 text-sm text-secondary">La creación valida horario del grupo, disponibilidad vigente y agenda del profesor.</p><form class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-5" hx-post="router.php?view=water_agenda&amp;action=create_session_from_agenda" hx-target="#main-content"><label class="grid gap-1 text-sm text-primary md:col-span-2"><span>Grupo</span><select required name="group_id" data-core-select><option value="">Seleccionar</option><?php foreach ($groups as $group): ?><option value="<?php echo (int) $group['id']; ?>"><?php echo s((string) $group['name'] . ' (' . (string) $group['code'] . ')'); ?></option><?php endforeach; ?></select></label><label class="grid gap-1 text-sm text-primary"><span>Fecha</span><input required type="date" name="session_date" value="<?php echo s($weekStart->format('Y-m-d')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><label class="grid gap-1 text-sm text-primary"><span>Inicio</span><input required type="time" name="start_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><label class="grid gap-1 text-sm text-primary"><span>Fin</span><input required type="time" name="end_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><div class="md:col-span-5"><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Crear sesión</button></div></form></section>
    <details class="rounded-lg border border-secondary/15 bg-surface p-4"><summary class="cursor-pointer font-semibold text-primary">Registrar disponibilidad docente</summary><p class="mt-2 text-sm text-secondary">Una sesión nueva debe quedar completamente dentro de una franja registrada. Las bandas tenues del calendario muestran estas franjas.</p><form class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-3" hx-post="router.php?view=water_agenda&amp;action=add_teacher_availability" hx-target="#main-content"><label class="grid gap-1 text-sm text-primary"><span>Profesor</span><select required name="teacher_user_id" data-core-select><option value="">Seleccionar</option><?php foreach ($teachers as $teacher): ?><option value="<?php echo (int) $teacher['id']; ?>"><?php echo s((string) $teacher['name']); ?></option><?php endforeach; ?></select></label><label class="grid gap-1 text-sm text-primary"><span>Día</span><select required name="day_of_week" data-core-select><option value="">Seleccionar</option><option value="1">Lunes</option><option value="2">Martes</option><option value="3">Miércoles</option><option value="4">Jueves</option><option value="5">Viernes</option><option value="6">Sábado</option></select></label><label class="grid gap-1 text-sm text-primary"><span>Desde</span><input required type="time" name="start_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><label class="grid gap-1 text-sm text-primary"><span>Hasta</span><input required type="time" name="end_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><label class="grid gap-1 text-sm text-primary"><span>Vigente desde</span><input required type="date" name="valid_from" value="<?php echo s($weekStart->format('Y-m-d')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><label class="grid gap-1 text-sm text-primary"><span>Vigente hasta (opcional)</span><input type="date" name="valid_until" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"></label><div class="flex items-end"><button class="w-full rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Guardar franja</button></div></form></details>
    <section class="rounded-lg border border-secondary/15 bg-surface p-4"><h3 class="font-semibold text-primary">Franjas vigentes</h3><p class="mt-1 text-sm text-secondary">La retirada es reversible y se bloquea si deja una sesión futura sin cobertura.</p><div id="water-availability-table" class="mt-4"></div></section>
    <section class="rounded-lg border border-secondary/15 bg-surface p-3 md:p-5" aria-label="Calendario semanal de sesiones"><div id="water-week-calendar" class="min-h-[680px]"></div></section>
    <p class="text-sm text-secondary">Una falta automática puede corregirse desde Grupos y sesiones. No se muestran nombres, contactos ni información de tutela en la agenda.</p>
</div>
<div id="water-session-dialog" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="water-session-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Sesión</p><h3 id="water-session-title" class="core-pines-modal__title"></h3><p class="core-pines-modal__description">Cobertura, asistencia y profesor asignado.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar detalle de sesión">×</button></header>
            <div class="core-pines-modal__body space-y-4"><dl class="grid grid-cols-2 gap-3 text-sm"><div><dt class="text-secondary">Profesor</dt><dd id="water-session-teacher" class="font-semibold"></dd></div><div><dt class="text-secondary">Grupo</dt><dd id="water-session-code" class="font-semibold"></dd></div><div><dt class="text-secondary">Plazas</dt><dd id="water-session-capacity" class="font-semibold"></dd></div><div><dt class="text-secondary">Asistencia registrada</dt><dd id="water-session-attendance" class="font-semibold"></dd></div><div><dt class="text-secondary">Faltas</dt><dd id="water-session-absences" class="font-semibold"></dd></div><div><dt class="text-secondary">Estado</dt><dd id="water-session-status" class="font-semibold"></dd></div></dl><form data-core-select-engine="native" class="grid gap-2 rounded-md border border-secondary/15 p-3" hx-post="router.php?view=water_agenda&amp;action=reassign_session_teacher" hx-target="#main-content"><input id="water-session-id" type="hidden" name="session_id"><label class="grid gap-1 text-sm text-primary"><span>Reasignar profesor</span><select required name="teacher_user_id" data-core-select><option value="">Seleccionar</option><?php foreach ($teachers as $teacher): ?><option value="<?php echo (int) $teacher['id']; ?>"><?php echo s((string) $teacher['name']); ?></option><?php endforeach; ?></select></label><button class="justify-self-start rounded-md border border-secondary/20 px-3 py-2 text-sm font-semibold">Reasignar sesión</button></form></div>
            <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cerrar</button><button type="button" id="water-open-groups" class="rounded-md border border-secondary/20 px-4 py-2 font-semibold text-primary">Abrir grupos y sesiones</button><button type="button" id="water-open-roster" class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Pasar lista</button></footer>
        </section>
    </div>
</div>
<div id="water-availability-retire-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="confirmation" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--confirmation">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="water-availability-retire-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Natación · Disponibilidad</p><h3 id="water-availability-retire-title" class="core-pines-modal__title">Retirar franja</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar confirmación">×</button></header>
            <form class="core-pines-modal__form" hx-post="router.php?view=water_agenda&amp;action=deactivate_teacher_availability" hx-target="#main-content">
                <input id="water-availability-retire-id" type="hidden" name="availability_id">
                <div class="core-pines-modal__body"><p class="text-sm text-primary">La franja se retirará. La operación se bloqueará automáticamente si deja una sesión futura sin cobertura.</p></div>
                <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-secondary">Cancelar</button><button type="submit" data-ds-accent="danger" data-ds-accent-role="badge" class="rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold">Retirar franja</button></footer>
            </form>
        </section>
    </div>
</div>
<script data-fragment-script="water-agenda-calendar">
(() => {
    const root = document.getElementById('water-agenda-root');
    const calendarEl = document.getElementById('water-week-calendar');
    const dialog = document.getElementById('water-session-dialog');
    const retireModal = document.getElementById('water-availability-retire-modal');
    const retireInput = document.getElementById('water-availability-retire-id');
    if (!root || !calendarEl || root.dataset.mounted === 'true') return;
    const mount = () => {
    if (!root.isConnected || root.dataset.mounted === 'true') return;
    root.dataset.mounted = 'true';
    const setText = (id, value) => { const node = document.getElementById(id); if (node) node.textContent = String(value || ''); };
    const closeSession = () => window.CorePines?.closeModal?.('water-session-dialog');
    window.CorePines?.mountModals?.(document);
    window.CoreSelect?.mount(root);
    if (dialog) window.CoreSelect?.mount(dialog);
    document.getElementById('water-open-groups')?.addEventListener('click', () => {
        closeSession();
        if (window.htmx) window.htmx.ajax('GET', 'router.php?view=water_grupos', { target: '#main-content', swap: 'innerHTML' });
    });
    document.getElementById('water-open-roster')?.addEventListener('click', () => { const sessionId = document.getElementById('water-session-id')?.value || ''; if (!sessionId || !window.htmx) return; closeSession(); window.htmx.ajax('GET', `router.php?view=water_sesion&session_id=${encodeURIComponent(sessionId)}`, { target: '#main-content', swap: 'innerHTML' }); });
    const calendar = new window.FullCalendar.Calendar(calendarEl, {
        locale: 'es', initialDate: <?php echo json_encode($weekStart->format('Y-m-d')); ?>,
        initialView: window.matchMedia('(max-width: 767px)').matches ? 'timeGridDay' : 'timeGridWeek',
        height: 'auto', headerToolbar: false, allDaySlot: false, slotMinTime: '07:00:00', slotMaxTime: '22:00:00', nowIndicator: true,
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false }, events: <?php echo $calendarPayload; ?>,
        eventClick(info) { info.jsEvent.preventDefault(); const p = info.event.extendedProps || {}; if (!p.session_id) return; setText('water-session-title', info.event.title); setText('water-session-teacher', p.teacher); setText('water-session-code', p.group_code); setText('water-session-capacity', `${p.enrolled || 0} de ${p.capacity || 0}`); setText('water-session-attendance', p.attendance || 0); setText('water-session-absences', p.absences || 0); setText('water-session-status', p.status || ''); const sessionInput = document.getElementById('water-session-id'); if (sessionInput) sessionInput.value = String(p.session_id || ''); window.CorePines?.openModal?.('water-session-dialog', { initialFocus: '#water-session-title' }); }
    });
    calendar.render();
    const availabilityData = <?php echo json_encode(array_map(static function (array $row): array { return ['id' => (int) $row['id'], 'teacher' => (string) $row['teacher_name'], 'day' => [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado'][(int) $row['day_of_week']] ?? '', 'hours' => substr((string) $row['start_time'], 0, 5) . ' - ' . substr((string) $row['end_time'], 0, 5), 'valid_from' => (string) $row['valid_from'], 'valid_until' => (string) (($row['valid_until'] ?? '') ?: 'Sin fecha')]; }, $availabilityRows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]'; ?>;
    const availabilityTableEl = document.getElementById('water-availability-table');
    if (availabilityTableEl && window.Tabulator) {
        new window.Tabulator(availabilityTableEl, { data: availabilityData, layout: 'fitColumns', responsiveLayout: 'collapse', placeholder: 'No hay franjas vigentes para esta semana.', columns: [
            { title: 'Profesor', field: 'teacher', minWidth: 180 }, { title: 'Día', field: 'day', width: 120 }, { title: 'Horario', field: 'hours', width: 130 }, { title: 'Desde', field: 'valid_from', width: 130 }, { title: 'Hasta', field: 'valid_until', width: 130 },
            { title: '', field: 'id', width: 110, headerSort: false, formatter: () => '<button type="button" data-ds-accent="danger" data-ds-accent-role="text" class="water-remove-availability rounded-md border border-secondary/20 px-2 py-1 text-xs font-semibold">Retirar</button>', cellClick: (event, cell) => { if (retireInput) retireInput.value = String(cell.getValue() || ''); if (retireModal) window.CorePines?.openModal?.('water-availability-retire-modal', { initialFocus: '#water-availability-retire-title' }); } }
        ] });
    }
    };
    if (window.FullCalendar?.Calendar && window.Tabulator) mount();
    else if (window.CRMAssetLoader) Promise.all([window.CRMAssetLoader.load('fullCalendar'), window.CRMAssetLoader.load('tabulator')]).then(mount).catch((error) => console.error('No se pudo cargar la agenda de natación.', error));
})();
</script>
