<?php
require_once dirname(__DIR__) . '/includes/SwimOperations.php';

use App\Modules\EscuelaNatacion\SwimOperations;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$groupSearch = trim((string) ($_GET['q'] ?? ''));
$groups = $teachers = $students = $sessions = $guardians = [];
try {
    $groups = $pdo->query("SELECT g.*, u.name AS teacher_name, COUNT(e.id) AS enrolled_count FROM mod_swim_groups g LEFT JOIN users u ON u.id = g.teacher_user_id LEFT JOIN mod_swim_enrollments e ON e.group_id = g.id AND e.status = 'active' GROUP BY g.id ORDER BY g.season_label DESC, g.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $teachers = $pdo->query("SELECT u.id, u.name FROM users u INNER JOIN mod_swim_teacher_meta tm ON tm.user_id = u.id AND tm.is_pool_enabled = 1 WHERE u.status = 'active' ORDER BY u.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $students = $pdo->query("SELECT s.id, s.first_name, s.last_name, s.age_years FROM mod_swim_students s WHERE s.is_active = 1 AND (s.age_years >= 18 OR EXISTS (SELECT 1 FROM mod_swim_student_guardians sg WHERE sg.student_id = s.id AND sg.authority_status = 'verified')) ORDER BY s.last_name, s.first_name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $sessions = $pdo->query("SELECT se.id, se.starts_at, g.name AS group_name FROM mod_swim_sessions se INNER JOIN mod_swim_groups g ON g.id = se.group_id WHERE se.status = 'scheduled' AND se.starts_at >= CURRENT_TIMESTAMP ORDER BY se.starts_at ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $guardians = $pdo->query("SELECT sg.id, s.first_name, s.last_name, c.name AS payer_name FROM mod_swim_student_guardians sg INNER JOIN mod_swim_students s ON s.id = sg.student_id LEFT JOIN clients c ON c.id = sg.guardian_client_id WHERE sg.authority_status = 'pending' ORDER BY sg.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { error_log('escuela_natacion grupos view error: ' . $e->getMessage()); }
$moduleHeroTitle = 'Grupos y sesiones';
$moduleHeroDescription = 'Horarios semanales, matrículas y asistencia por sesión. La tutela de menores se verifica antes de matricular.';
require __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-5 mt-5" data-core-select-engine="native">
    <?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? ($feedbackOk ? 'Guardado correctamente.' : 'Error'))); ?><div data-action-feedback="1" data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($feedbackMessage); ?>" data-ds-component="badge" data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>" class="rounded-md border px-4 py-3 text-sm"><?php echo s($feedbackMessage); ?></div><?php endif; ?>
    <details class="rounded-lg border border-secondary/15 bg-surface p-4" open><summary class="cursor-pointer font-semibold text-primary">Crear grupo y horario semanal</summary><form class="grid grid-cols-1 gap-3 pt-4 md:grid-cols-3" hx-post="router.php?view=natacion_grupos&action=create_group" hx-target="#main-content"><input required name="code" maxlength="64" pattern="[A-Za-z0-9_-]{2,64}" placeholder="Código" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><input required name="name" maxlength="160" placeholder="Nombre del grupo" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><input required name="season_label" maxlength="80" value="<?php echo s(date('Y')); ?>" placeholder="Temporada" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><select required name="modality" data-core-select data-core-select-search="false" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><?php foreach (SwimOperations::MODALITIES as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select><select required name="program_code" data-core-select data-core-select-search="false" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><?php foreach (SwimOperations::PROGRAMS as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select><select required name="teacher_user_id" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Profesor</option><?php foreach ($teachers as $teacher): ?><option value="<?php echo (int) $teacher['id']; ?>"><?php echo s((string) $teacher['name']); ?></option><?php endforeach; ?></select><input required type="number" min="1" max="50" name="capacity" value="8" placeholder="Capacidad" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><select required name="day_of_week" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Día</option><option value="1">Lunes</option><option value="2">Martes</option><option value="3">Miércoles</option><option value="4">Jueves</option><option value="5">Viernes</option><option value="6">Sábado</option></select><input required type="time" name="start_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><input required type="time" name="end_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><input required type="date" name="valid_from" value="<?php echo s(date('Y-m-d')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Crear grupo</button></form><p class="mt-3 text-xs text-secondary">Solo programas deportivos no clínicos. No registres diagnósticos, lesiones ni tratamientos.</p></details>
    <section class="grid gap-4 lg:grid-cols-3">
        <form class="rounded-lg border border-secondary/15 bg-surface p-4 space-y-3" hx-post="router.php?view=natacion_grupos&action=enroll_student" hx-target="#main-content"><h3 class="font-semibold text-primary">Matricular alumno</h3><select required name="student_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Alumno con tutela válida</option><?php foreach ($students as $student): ?><option value="<?php echo (int) $student['id']; ?>"><?php echo s(trim((string) $student['first_name'] . ' ' . $student['last_name']) . ' · ' . (int) $student['age_years'] . ' años'); ?></option><?php endforeach; ?></select><select required name="group_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Grupo</option><?php foreach ($groups as $group): ?><option value="<?php echo (int) $group['id']; ?>"><?php echo s((string) $group['name']); ?></option><?php endforeach; ?></select><input type="date" name="starts_on" value="<?php echo s(date('Y-m-d')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Matricular</button></form>
        <form class="rounded-lg border border-secondary/15 bg-surface p-4 space-y-3" hx-post="router.php?view=natacion_grupos&action=create_session" hx-target="#main-content"><h3 class="font-semibold text-primary">Materializar sesión</h3><select required name="group_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Grupo</option><?php foreach ($groups as $group): ?><option value="<?php echo (int) $group['id']; ?>"><?php echo s((string) $group['name']); ?></option><?php endforeach; ?></select><input required type="date" name="session_date" value="<?php echo s(date('Y-m-d')); ?>" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><div class="grid grid-cols-2 gap-2"><input required type="time" name="start_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><input required type="time" name="end_time" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></div><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Crear sesión</button></form>
        <form class="rounded-lg border border-secondary/15 bg-surface p-4 space-y-3" hx-post="router.php?view=natacion_grupos&action=register_session_attendance" hx-target="#main-content"><h3 class="font-semibold text-primary">Asistencia de sesión</h3><select required name="session_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Sesión futura</option><?php foreach ($sessions as $session): ?><option value="<?php echo (int) $session['id']; ?>"><?php echo s((string) $session['group_name'] . ' · ' . (string) $session['starts_at']); ?></option><?php endforeach; ?></select><select required name="student_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Alumno</option><?php foreach ($students as $student): ?><option value="<?php echo (int) $student['id']; ?>"><?php echo s(trim((string) $student['first_name'] . ' ' . $student['last_name'])); ?></option><?php endforeach; ?></select><select required name="attendance_status" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="presente">Presente</option><option value="falta">Falta</option><option value="justificada">Justificada</option><option value="tarde">Tarde</option></select><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white">Registrar asistencia</button></form>
    </section>
    <?php if ($guardians): ?><section data-ds-accent="warning" class="rounded-lg border border-secondary/20 bg-surface p-4"><h3 data-ds-accent-role="text" class="font-semibold">Tutelas pendientes</h3><p class="mt-1 text-sm text-secondary">Verifica solo después de revisar documentación y facultades del representante. Esta acción queda auditada.</p><div class="mt-3 space-y-2"><?php foreach ($guardians as $guardian): ?><form class="flex flex-wrap items-center justify-between gap-2 rounded border border-secondary/10 px-3 py-2" hx-post="router.php?view=natacion_grupos&action=verify_guardian" hx-target="#main-content"><span class="text-sm text-primary"><?php echo s(trim((string) $guardian['first_name'] . ' ' . $guardian['last_name']) . ' · pagador: ' . ((string) ($guardian['payer_name'] ?? 'sin vincular'))); ?></span><input type="hidden" name="guardian_id" value="<?php echo (int) $guardian['id']; ?>"><button data-ds-accent-role="text" class="rounded-md border border-secondary/20 px-3 py-1 text-xs font-semibold" hx-confirm="Confirma que has comprobado la tutela y la representación legal.">Verificar tutela</button></form><?php endforeach; ?></div></section><?php endif; ?>
    <?php ob_start(); ?>
        <?php foreach ($groups as $group): ?>
            <?php $statusAccent = (string) ($group['status'] ?? '') === 'active' ? 'success' : 'neutral'; ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) $group['id']; ?>" class="border-t border-secondary/10">
                <td data-core-list-column="group" class="px-3 py-3 font-semibold text-primary"><?php echo s((string) $group['name']); ?><div class="label-mono text-[10px] text-secondary"><?php echo s((string) $group['code']); ?> · <?php echo s((string) $group['season_label']); ?></div></td>
                <td data-core-list-column="program" class="px-3 py-3 text-primary"><?php echo s(SwimOperations::PROGRAMS[(string) ($group['program_code'] ?? '')] ?? 'Programa no válido'); ?><div class="label-mono text-[10px] text-secondary"><?php echo s(SwimOperations::MODALITIES[(string) ($group['modality'] ?? '')] ?? '—'); ?></div></td>
                <td data-core-list-column="teacher" class="px-3 py-3 text-primary"><?php echo s((string) ($group['teacher_name'] ?? 'Sin profesor')); ?></td>
                <td data-core-list-column="capacity" class="px-3 py-3 text-center text-primary"><?php echo (int) $group['enrolled_count']; ?> / <?php echo (int) $group['capacity']; ?></td>
                <td data-core-list-column="status" class="px-3 py-3"><span data-ds-component="badge" data-ds-accent="<?php echo s($statusAccent); ?>" data-ds-accent-role="badge" class="inline-flex rounded-full border border-secondary/20 px-2 py-1 text-xs"><?php echo s((string) $group['status']); ?></span></td>
            </tr>
        <?php endforeach; ?>
    <?php
    $coreListRowsHtml = trim((string) ob_get_clean());
    $coreListDefinition = new ListDefinition(
        'natacion-groups',
        'Grupos de natación',
        [
            new ListColumn('group', 'Grupo', static fn(array $row): string => ''),
            new ListColumn('program', 'Programa', static fn(array $row): string => ''),
            new ListColumn('teacher', 'Profesor', static fn(array $row): string => ''),
            new ListColumn('capacity', 'Plazas', static fn(array $row): string => '', align: 'center'),
            new ListColumn('status', 'Estado', static fn(array $row): string => ''),
        ],
        search: ListSearch::client('q', 'Buscar grupo, código o profesor', ['group', 'program', 'teacher']),
        sort: ListSort::disabled('La temporada y el nombre definen el orden operativo.'),
        pagination: ListPagination::disabled('El catálogo muestra todos los grupos autorizados.'),
        navigation: new ListNavigation('router.php?view=natacion_grupos', 'admin.php?view=natacion_grupos'),
        surface: new ListSurface('natacion-groups', 'natacion:grupos:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: $groupSearch);
    $coreListResult = new ListResult($groups, count($groups), 'No hay grupos creados todavía.');
    $coreListTableClass = 'min-w-[760px] w-full text-left border-collapse';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
</div>
<script data-fragment-script="swim-groups-controls">window.CoreSelect?.mount(document.getElementById('main-content') || document);</script>
