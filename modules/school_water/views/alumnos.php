<?php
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
$search = trim((string) ($_GET['q'] ?? ''));

$students = [];
$clients = [];
$teachers = [];
$attendanceHistoryByStudent = [];

try {
    $clientsStmt = $pdo->query("SELECT id, name FROM clients WHERE lifecycle_stage = 'cliente' ORDER BY name ASC LIMIT 400");
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $clients = [];
}

try {
    $teachersStmt = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC");
    $teachers = $teachersStmt ? $teachersStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $teachers = [];
}

try {
    $sql = "
        SELECT s.*, c.name AS payer_name, u.name AS teacher_name,
               sc.role AS contact_role, sc.contact_name, sc.phone AS contact_phone, sc.email AS contact_email
        FROM mod_water_students s
        LEFT JOIN clients c ON c.id = s.payer_client_id
        LEFT JOIN users u ON u.id = s.staff_user_id
        LEFT JOIN mod_water_student_contacts sc ON sc.student_id = s.id AND sc.is_primary = 1
    ";
    $params = [];
    if ($search !== '') {
        $sql .= " WHERE (LOWER(s.first_name) LIKE LOWER(:q) OR LOWER(s.last_name) LIKE LOWER(:q) OR LOWER(COALESCE(c.name, '')) LIKE LOWER(:q))";
        $params[':q'] = '%' . $search . '%';
    }
    $sql .= " ORDER BY s.id DESC LIMIT 300";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $students = [];
}

if (!empty($students)) {
    $studentIds = array_values(array_filter(array_map(static function (array $row): int {
        return (int) ($row['id'] ?? 0);
    }, $students), static function (int $id): bool {
        return $id > 0;
    }));
    if (!empty($studentIds)) {
        try {
            $ph = implode(',', array_fill(0, count($studentIds), '?'));
            $historyStmt = $pdo->prepare("
                SELECT student_id, attendance_date, attendance_status, notes
                FROM mod_water_attendance
                WHERE student_id IN ($ph)
                ORDER BY attendance_date DESC, id DESC
            ");
            $historyStmt->execute($studentIds);
            $rows = $historyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                $sid = (int) ($row['student_id'] ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                if (!isset($attendanceHistoryByStudent[$sid])) {
                    $attendanceHistoryByStudent[$sid] = [
                        'recent' => [],
                        'present_30d' => 0,
                        'missing_30d' => 0,
                        'justified_30d' => 0,
                    ];
                }
                if (count($attendanceHistoryByStudent[$sid]['recent']) < 5) {
                    $attendanceHistoryByStudent[$sid]['recent'][] = [
                        'date' => (string) ($row['attendance_date'] ?? ''),
                        'status' => (string) ($row['attendance_status'] ?? ''),
                        'notes' => (string) ($row['notes'] ?? ''),
                    ];
                }
                $ts = strtotime((string) ($row['attendance_date'] ?? ''));
                if ($ts !== false && $ts >= strtotime('-30 days')) {
                    $st = (string) ($row['attendance_status'] ?? '');
                    if ($st === 'presente') {
                        $attendanceHistoryByStudent[$sid]['present_30d']++;
                    } elseif ($st === 'justificada') {
                        $attendanceHistoryByStudent[$sid]['justified_30d']++;
                    } else {
                        $attendanceHistoryByStudent[$sid]['missing_30d']++;
                    }
                }
            }
        } catch (Throwable $e) {
            $attendanceHistoryByStudent = [];
        }
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Alumnos';
    $moduleHeroDescription = 'Gestión operativa de Alumnos.';
    ob_start();
?>
    <button type="button" id="water-student-new" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white transition hover:brightness-110">Nuevo alumno</button>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="water-students-root" class="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500" data-core-select-engine="native">
    <?php if ($flash): ?>
        <?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? ($feedbackOk ? 'Guardado correctamente.' : 'Error'))); ?>
        <div data-action-feedback="1" data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($feedbackMessage); ?>" data-ds-component="badge" data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>" aria-live="<?php echo $feedbackOk ? 'polite' : 'assertive'; ?>" class="rounded-md border px-4 py-3 text-sm"><?php echo s($feedbackMessage); ?></div>
    <?php endif; ?>

    <?php ob_start(); ?>
                    <?php foreach ($students as $s): ?>
                        <?php
                        $category = (string) ($s['category'] ?? 'nino');
                        $categoryLabel = $category === 'bebe' ? 'Bebé' : ($category === 'adolescente' ? 'Adolescente' : ($category === 'adulto' ? 'Adulto' : 'Niño'));
                        $feeEur = number_format(((int) ($s['monthly_fee_cents'] ?? 0)) / 100, 2, ',', '.');
                        $paymentStatus = (string) ($s['payment_status'] ?? 'pendiente');
                        $paymentAccent = 'warning';
                        if ($paymentStatus === 'pagado') {
                            $paymentAccent = 'success';
                        } elseif ($paymentStatus === 'fallido') {
                            $paymentAccent = 'danger';
                        }
                        ?>
                        <?php
                        $sid = (int) ($s['id'] ?? 0);
                        $hist = $attendanceHistoryByStudent[$sid] ?? ['recent' => [], 'present_30d' => 0, 'missing_30d' => 0, 'justified_30d' => 0];
                        $histJson = json_encode($hist, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        if (!is_string($histJson)) {
                            $histJson = '{}';
                        }
                        ?>
                        <tr
                            class="cursor-pointer hover:bg-neutral/20 transition-colors"
                            data-core-list-row
                            data-core-list-row-key="<?php echo $sid; ?>"
                            data-student-row="1"
                            data-student-id="<?php echo $sid; ?>"
                            data-name="<?php echo s(trim((string) (($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')))); ?>"
                            data-age="<?php echo (int) ($s['age_years'] ?? 0); ?>"
                            data-category-label="<?php echo s($categoryLabel); ?>"
                            data-payer-name="<?php echo s((string) ($s['payer_name'] ?? '---')); ?>"
                            data-teacher-name="<?php echo s((string) ($s['teacher_name'] ?? '---')); ?>"
                            data-payment-status="<?php echo s(ucfirst($paymentStatus)); ?>"
                            data-monthly-fee="€<?php echo s($feeEur); ?>"
                            data-contact-name="<?php echo s((string) (($s['contact_name'] ?? '') !== '' ? $s['contact_name'] : '---')); ?>"
                            data-contact-phone="<?php echo s((string) (($s['contact_phone'] ?? '') !== '' ? $s['contact_phone'] : '---')); ?>"
                            data-contact-email="<?php echo s((string) (($s['contact_email'] ?? '') !== '' ? $s['contact_email'] : '---')); ?>"
                            data-attendance="<?php echo s($histJson); ?>"
                        >
                            <td data-core-list-column="name" class="px-3 py-3 font-semibold text-primary"><?php echo s(trim((string) (($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')))); ?></td>
                            <td data-core-list-column="age" class="px-3 py-3 text-primary"><?php echo (int) ($s['age_years'] ?? 0); ?></td>
                            <td data-core-list-column="level" class="px-3 py-3 text-primary"><?php echo s($categoryLabel); ?></td>
                            <td data-core-list-column="payer" class="px-3 py-3 text-primary"><?php echo s((string) ($s['payer_name'] ?? '---')); ?></td>
                            <td data-core-list-column="guardian" class="px-3 py-3 text-primary"><?php echo s((string) (($s['contact_name'] ?? '') !== '' ? $s['contact_name'] : '---')); ?></td>
                            <td data-core-list-column="phone" class="px-3 py-3 text-primary"><?php echo s((string) (($s['contact_phone'] ?? '') !== '' ? $s['contact_phone'] : '---')); ?></td>
                            <td data-core-list-column="teacher" class="px-3 py-3 text-primary"><?php echo s((string) ($s['teacher_name'] ?? '---')); ?></td>
                            <td data-core-list-column="payment" class="px-3 py-3 text-primary">
                                <span data-ds-component="badge" data-ds-accent="<?php echo s($paymentAccent); ?>" data-ds-accent-role="badge" class="inline-flex items-center rounded-full border border-secondary/20 px-2.5 py-1 text-xs font-semibold">
                                    <?php echo s(ucfirst($paymentStatus)); ?>
                                </span>
                            </td>
                            <td data-core-list-column="fee" class="px-3 py-3 text-right font-semibold text-primary">€<?php echo s($feeEur); ?></td>
                            <td data-core-list-column="actions" class="px-3 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        class="water-student-edit rounded border border-secondary/20 px-2 py-1 label-mono text-[9px] text-primary"
                                        data-id="<?php echo (int) ($s['id'] ?? 0); ?>"
                                        data-first-name="<?php echo s((string) ($s['first_name'] ?? '')); ?>"
                                        data-last-name="<?php echo s((string) ($s['last_name'] ?? '')); ?>"
                                        data-age-years="<?php echo (int) ($s['age_years'] ?? 0); ?>"
                                        data-category="<?php echo s((string) ($s['category'] ?? 'nino')); ?>"
                                        data-payer-client-id="<?php echo (int) ($s['payer_client_id'] ?? 0); ?>"
                                        data-staff-user-id="<?php echo (int) ($s['staff_user_id'] ?? 0); ?>"
                                        data-payment-status="<?php echo s((string) ($s['payment_status'] ?? 'pendiente')); ?>"
                                        data-monthly-fee-eur="<?php echo s((string) number_format(((int) ($s['monthly_fee_cents'] ?? 0)) / 100, 2, '.', '')); ?>"
                                        data-contact-role="<?php echo s((string) ($s['contact_role'] ?? 'tutor')); ?>"
                                        data-contact-name="<?php echo s((string) ($s['contact_name'] ?? '')); ?>"
                                        data-contact-phone="<?php echo s((string) ($s['contact_phone'] ?? '')); ?>"
                                        data-contact-email="<?php echo s((string) ($s['contact_email'] ?? '')); ?>"
                                    >Editar</button>
                                    <form hx-post="router.php?view=water_alumnos&action=delete_student" hx-target="#main-content" hx-confirm="¿Eliminar alumno?">
                                        <input type="hidden" name="id" value="<?php echo (int) ($s['id'] ?? 0); ?>">
                                        <button type="submit" data-ds-accent="danger" data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 label-mono text-[9px]">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
    <?php
    $coreListRowsHtml = trim((string) ob_get_clean());
    $coreListDefinition = new ListDefinition(
        'water-students',
        'Alumnos',
        [
            new ListColumn('name', 'Nombre', static fn(array $row): string => ''),
            new ListColumn('age', 'Edad', static fn(array $row): string => ''),
            new ListColumn('level', 'Nivel', static fn(array $row): string => ''),
            new ListColumn('payer', 'Cliente pagador', static fn(array $row): string => ''),
            new ListColumn('guardian', 'Tutor', static fn(array $row): string => ''),
            new ListColumn('phone', 'Teléfono', static fn(array $row): string => ''),
            new ListColumn('teacher', 'Profesor (staff)', static fn(array $row): string => ''),
            new ListColumn('payment', 'Estado pago', static fn(array $row): string => ''),
            new ListColumn('fee', 'Mensualidad', static fn(array $row): string => '', align: 'right'),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        search: ListSearch::server('q', 'Buscar por nombre o cliente pagador', ['student.name', 'payer.name']),
        sort: ListSort::disabled('El identificador descendente define el orden operativo.'),
        pagination: ListPagination::disabled('La consulta de dominio limita el resultado a 300 alumnos.'),
        navigation: new ListNavigation('router.php?view=water_alumnos', 'admin.php?view=water_alumnos'),
        surface: new ListSurface('water-students', 'water:alumnos:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: $search);
    $coreListResult = new ListResult($students, count($students), 'Sin alumnos todavía.');
    $coreListTableClass = 'min-w-[1280px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>

    <div id="water-student-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="water-student-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="core-pines-modal__eyebrow">Natación · Alumnos</p><h3 id="water-student-modal-title" class="core-pines-modal__title">Alumno</h3><p class="core-pines-modal__description">Datos operativos, facturación y contacto principal.</p></div>
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar alumno">×</button>
                </header>
                <form id="water-student-form" hx-post="router.php?view=water_alumnos&action=create_student" hx-target="#main-content" hx-swap="innerHTML" hx-on::after-request="window.CorePines?.closeModal('water-student-modal')" data-core-select-engine="native" class="core-pines-modal__form">
                    <input type="hidden" name="id" id="water-student-id">
                    <div class="core-pines-modal__body grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <div class="xl:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-2">Nombre</label>
                        <input type="text" name="first_name" id="water-student-first-name" required class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div class="xl:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-2">Apellidos</label>
                        <input type="text" name="last_name" id="water-student-last-name" required class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Edad</label>
                        <input type="number" name="age_years" id="water-student-age-years" min="0" max="99" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Nivel</label>
                        <select name="category" id="water-student-category" data-core-select data-core-select-search="false" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="bebe">Bebé</option>
                            <option value="nino">Niño</option>
                            <option value="adolescente">Adolescente</option>
                            <option value="adulto">Adulto</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-2">Cliente pagador</label>
                        <select name="payer_client_id" id="water-student-payer-client-id" data-core-select data-core-select-placeholder="Buscar cliente pagador" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="0">Seleccionar...</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo (int) ($c['id'] ?? 0); ?>"><?php echo s((string) ($c['name'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-2">Profesor (staff)</label>
                        <select name="staff_user_id" id="water-student-staff-user-id" data-core-select data-core-select-placeholder="Buscar profesor" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="0">Seleccionar...</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?php echo (int) ($t['id'] ?? 0); ?>"><?php echo s((string) ($t['name'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Estado pago</label>
                        <select name="payment_status" id="water-student-payment-status" data-core-select data-core-select-search="false" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="pagado">Pagado</option>
                            <option value="pendiente">Pendiente</option>
                            <option value="fallido">Fallido</option>
                        </select>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Mensualidad (EUR)</label>
                        <input type="number" name="monthly_fee_eur" id="water-student-monthly-fee-eur" min="0" step="0.01" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div class="md:col-span-2 xl:col-span-4 mt-1 border-t border-secondary/10 pt-4">
                        <p class="label-mono text-[10px] text-secondary mb-3">Contacto tutor</p>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Rol</label>
                        <select name="contact_role" id="water-student-contact-role" data-core-select data-core-select-search="false" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="padre">Padre</option>
                            <option value="madre">Madre</option>
                            <option value="tutor" selected>Tutor</option>
                            <option value="propio">Propio</option>
                            <option value="otro">Otro</option>
                        </select>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Nombre contacto</label>
                        <input type="text" name="contact_name" id="water-student-contact-name" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Teléfono</label>
                        <input type="text" name="contact_phone" id="water-student-contact-phone" data-core-mask="phone_es" inputmode="tel" autocomplete="tel" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Email</label>
                        <input type="email" name="contact_email" id="water-student-contact-email" data-core-mask="email_sanitize" autocomplete="email" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    </div>
                    <div class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="rounded-md border border-secondary/20 px-5 py-2.5 label-mono text-[10px] text-secondary transition hover:text-primary">Cancelar</button>
                        <button type="submit" class="rounded-md bg-tertiary px-5 py-2.5 text-sm font-bold text-white">Guardar</button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <div id="water-student-profile-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="water-student-profile-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="core-pines-modal__eyebrow">Natación · Seguimiento</p><h3 id="water-student-profile-title" class="core-pines-modal__title">Perfil del alumno</h3><p class="core-pines-modal__description">Resumen operativo y asistencia reciente.</p></div>
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar perfil del alumno">×</button>
                </header>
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
                        <div class="flex flex-wrap gap-2 mb-3">
                            <form hx-post="router.php?view=water_alumnos&action=register_attendance" hx-target="#main-content">
                                <input type="hidden" name="student_id" id="attendance-student-id-presente" value="">
                                <input type="hidden" name="attendance_status" value="presente">
                                <button type="submit" data-ds-accent="success" data-ds-accent-role="badge" class="rounded border border-secondary/20 px-2.5 py-1 label-mono text-[9px]">Presente hoy</button>
                            </form>
                            <form hx-post="router.php?view=water_alumnos&action=register_attendance" hx-target="#main-content">
                                <input type="hidden" name="student_id" id="attendance-student-id-falta" value="">
                                <input type="hidden" name="attendance_status" value="falta">
                                <button type="submit" data-ds-accent="danger" data-ds-accent-role="badge" class="rounded border border-secondary/20 px-2.5 py-1 label-mono text-[9px]">Falta hoy</button>
                            </form>
                            <form hx-post="router.php?view=water_alumnos&action=register_attendance" hx-target="#main-content">
                                <input type="hidden" name="student_id" id="attendance-student-id-justificada" value="">
                                <input type="hidden" name="attendance_status" value="justificada">
                                <button type="submit" data-ds-accent="warning" data-ds-accent-role="badge" class="rounded border border-secondary/20 px-2.5 py-1 label-mono text-[9px]">Justificada hoy</button>
                            </form>
                        </div>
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
</div>
<script data-fragment-script="water-students-manager">
(() => {
    const root = document.getElementById('water-students-root');
    const modal = document.getElementById('water-student-modal');
    const form = document.getElementById('water-student-form');
    if (!root || !modal || !form || root.dataset.managerInitialized === '1') return;
    root.dataset.managerInitialized = '1';

    const title = document.getElementById('water-student-modal-title');
    const openNewBtn = document.getElementById('water-student-new');

    const idInput = document.getElementById('water-student-id');
    const firstNameInput = document.getElementById('water-student-first-name');
    const lastNameInput = document.getElementById('water-student-last-name');
    const ageYearsInput = document.getElementById('water-student-age-years');
    const categoryInput = document.getElementById('water-student-category');
    const payerClientInput = document.getElementById('water-student-payer-client-id');
    const staffUserInput = document.getElementById('water-student-staff-user-id');
    const paymentStatusInput = document.getElementById('water-student-payment-status');
    const monthlyFeeInput = document.getElementById('water-student-monthly-fee-eur');
    const contactRoleInput = document.getElementById('water-student-contact-role');
    const contactNameInput = document.getElementById('water-student-contact-name');
    const contactPhoneInput = document.getElementById('water-student-contact-phone');
    const contactEmailInput = document.getElementById('water-student-contact-email');

    const setSelectValue = (control, value) => {
        if (!control) return;
        if (window.CoreSelect?.setValue) {
            window.CoreSelect.setValue(control, value, { disableEvent: true });
        } else {
            control.value = value;
        }
    };
    const openModal = () => {
        window.CorePines?.mountModals?.(document);
        if (window.CorePines?.openModal) {
            window.CorePines.openModal('water-student-modal', { initialFocus: '#water-student-first-name' });
        } else {
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
        }
    };

    const resetForm = () => {
        if (idInput) idInput.value = '';
        if (firstNameInput) firstNameInput.value = '';
        if (lastNameInput) lastNameInput.value = '';
        if (ageYearsInput) ageYearsInput.value = '';
        setSelectValue(categoryInput, 'nino');
        setSelectValue(payerClientInput, '0');
        setSelectValue(staffUserInput, '0');
        setSelectValue(paymentStatusInput, 'pendiente');
        if (monthlyFeeInput) monthlyFeeInput.value = '';
        setSelectValue(contactRoleInput, 'tutor');
        if (contactNameInput) contactNameInput.value = '';
        if (contactPhoneInput) contactPhoneInput.value = '';
        if (contactEmailInput) contactEmailInput.value = '';
    };

    const openCreate = () => {
        resetForm();
        if (title) title.textContent = 'Nuevo alumno';
        form.setAttribute('hx-post', 'router.php?view=water_alumnos&action=create_student');
        window.htmx?.process?.(form);
        openModal();
        window.CoreSelect?.mount(form);
        window.CoreMask?.mount(form);
    };

    const openEdit = (button) => {
        resetForm();
        if (title) title.textContent = 'Editar alumno';
        form.setAttribute('hx-post', 'router.php?view=water_alumnos&action=update_student');
        window.htmx?.process?.(form);
        if (idInput) idInput.value = String(button.getAttribute('data-id') || '');
        if (firstNameInput) firstNameInput.value = String(button.getAttribute('data-first-name') || '');
        if (lastNameInput) lastNameInput.value = String(button.getAttribute('data-last-name') || '');
        if (ageYearsInput) ageYearsInput.value = String(button.getAttribute('data-age-years') || '');
        setSelectValue(categoryInput, String(button.getAttribute('data-category') || 'nino'));
        setSelectValue(payerClientInput, String(button.getAttribute('data-payer-client-id') || '0'));
        setSelectValue(staffUserInput, String(button.getAttribute('data-staff-user-id') || '0'));
        setSelectValue(paymentStatusInput, String(button.getAttribute('data-payment-status') || 'pendiente'));
        if (monthlyFeeInput) monthlyFeeInput.value = String(button.getAttribute('data-monthly-fee-eur') || '');
        setSelectValue(contactRoleInput, String(button.getAttribute('data-contact-role') || 'tutor'));
        if (contactNameInput) contactNameInput.value = String(button.getAttribute('data-contact-name') || '');
        if (contactPhoneInput) contactPhoneInput.value = String(button.getAttribute('data-contact-phone') || '');
        if (contactEmailInput) contactEmailInput.value = String(button.getAttribute('data-contact-email') || '');
        openModal();
        window.CoreSelect?.sync(form);
        window.CoreMask?.mount(form);
    };

    window.CorePines?.mountModals?.(document);
    window.CoreSelect?.mount(root);
    openNewBtn?.addEventListener('click', openCreate);

    root.querySelectorAll('.water-student-edit').forEach((button) => {
        button.addEventListener('click', () => openEdit(button));
    });
})();

(() => {
    const root = document.getElementById('water-students-root');
    const profileModal = document.getElementById('water-student-profile-modal');
    if (!root || !profileModal) return;
    const open = () => {
        window.CorePines?.mountModals?.(document);
        if (window.CorePines?.openModal) {
            window.CorePines.openModal('water-student-profile-modal', { initialFocus: '#water-student-profile-title' });
        } else {
            profileModal.hidden = false;
            profileModal.setAttribute('aria-hidden', 'false');
        }
    };

    const nameEl = document.getElementById('profile-student-name');
    const metaEl = document.getElementById('profile-student-meta');
    const paymentEl = document.getElementById('profile-student-payment');
    const feeEl = document.getElementById('profile-student-fee');
    const payerEl = document.getElementById('profile-student-payer');
    const teacherEl = document.getElementById('profile-student-teacher');
    const contactEl = document.getElementById('profile-student-contact');
    const phoneEl = document.getElementById('profile-student-phone');
    const attPresentEl = document.getElementById('profile-attendance-present-30d');
    const attMissingEl = document.getElementById('profile-attendance-missing-30d');
    const attJustifiedEl = document.getElementById('profile-attendance-justified-30d');
    const attRecentEl = document.getElementById('profile-attendance-recent');
    const attStudentIdPresente = document.getElementById('attendance-student-id-presente');
    const attStudentIdFalta = document.getElementById('attendance-student-id-falta');
    const attStudentIdJustificada = document.getElementById('attendance-student-id-justificada');
    const esc = (value) => String(value || '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch] || ch));

    const fill = (row) => {
        const get = (k) => String(row.getAttribute(k) || '---');
        if (nameEl) nameEl.textContent = get('data-name');
        if (metaEl) metaEl.textContent = `${get('data-age')} años · ${get('data-category-label')}`;
        if (paymentEl) paymentEl.textContent = get('data-payment-status');
        if (feeEl) feeEl.textContent = `Mensualidad: ${get('data-monthly-fee')}`;
        if (payerEl) payerEl.textContent = get('data-payer-name');
        if (teacherEl) teacherEl.textContent = get('data-teacher-name');
        if (contactEl) contactEl.textContent = get('data-contact-name');
        if (phoneEl) phoneEl.textContent = `${get('data-contact-phone')} · ${get('data-contact-email')}`;

        const sid = get('data-student-id');
        if (attStudentIdPresente) attStudentIdPresente.value = sid;
        if (attStudentIdFalta) attStudentIdFalta.value = sid;
        if (attStudentIdJustificada) attStudentIdJustificada.value = sid;

        let att = { recent: [], present_30d: 0, missing_30d: 0, justified_30d: 0 };
        try {
            const parsed = JSON.parse(String(row.getAttribute('data-attendance') || '{}'));
            if (parsed && typeof parsed === 'object') {
                att = parsed;
            }
        } catch (error) {}
        if (attPresentEl) attPresentEl.textContent = String(att.present_30d || 0);
        if (attMissingEl) attMissingEl.textContent = String(att.missing_30d || 0);
        if (attJustifiedEl) attJustifiedEl.textContent = String(att.justified_30d || 0);
        if (attRecentEl) {
            const recent = Array.isArray(att.recent) ? att.recent : [];
            if (!recent.length) {
                attRecentEl.innerHTML = '<li>Sin registros</li>';
            } else {
                attRecentEl.innerHTML = recent.map((r) => {
                    const date = esc((r && r.date) || '');
                    const status = esc((r && r.status) || '');
                    const notes = esc((r && r.notes) || '');
                    return `<li>${date} · ${status}${notes ? ' · ' + notes : ''}</li>`;
                }).join('');
            }
        }
    };

    root.querySelectorAll('[data-student-row="1"]').forEach((row) => {
        row.addEventListener('click', (event) => {
            const target = event.target;
            if (target instanceof Element && target.closest('button, form, a, input, select, textarea, summary')) {
                return;
            }
            fill(row);
            open();
        });
    });
})();
</script>
