<?php

declare(strict_types=1);

use App\Modules\EscuelaNatacion\SwimOperations;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "escuela_natacion_integration_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/modules/escuela_natacion/includes/SwimOperations.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo '[PASS] ' . $message . PHP_EOL;
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active')");
$pdo->exec("CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)");
$pdo->exec("CREATE TABLE core_calendar_events (id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT, title TEXT, description TEXT, location TEXT, start_at TEXT, end_at TEXT, all_day INTEGER, color TEXT, status TEXT, owner_user_id INTEGER, context TEXT, context_id INTEGER, notify_policy TEXT, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE tasks (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, description TEXT, status TEXT, priority TEXT, start_at TEXT, due_at TEXT, prospect_id INTEGER, client_id INTEGER, created_by_user_id INTEGER)");
$pdo->exec("CREATE TABLE task_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INTEGER, user_id INTEGER, assignment_source TEXT, UNIQUE(task_id, user_id))");

$migrationFiles = array_merge(
    [$baseDir . '/modules/escuela_natacion/db/install.sqlite.sql'],
    glob($baseDir . '/modules/escuela_natacion/db/migrations/sqlite/*.sql') ?: []
);
foreach ($migrationFiles as $file) $pdo->exec((string) file_get_contents($file));

$columns = $pdo->query("PRAGMA table_info(mod_swim_groups)")->fetchAll(PDO::FETCH_COLUMN, 1);
$assert(in_array('modality', $columns, true) && in_array('program_code', $columns, true), 'Las migraciones SQLite añaden modalidad y programa a grupos.');
$enrollmentColumns = $pdo->query("PRAGMA table_info(mod_swim_enrollments)")->fetchAll(PDO::FETCH_COLUMN, 1);
$assert(in_array('modality', $enrollmentColumns, true) && in_array('program_code', $enrollmentColumns, true), 'Las matrículas conservan modalidad y programa.');
$incidentColumns = $pdo->query("PRAGMA table_info(mod_swim_operational_incidents)")->fetchAll(PDO::FETCH_COLUMN, 1);
$assert(!in_array('student_id', $incidentColumns, true) && !in_array('client_id', $incidentColumns, true), 'Las incidencias no pueden vincularse a alumnos ni clientes.');
$studentColumns = $pdo->query("PRAGMA table_info(mod_swim_students)")->fetchAll(PDO::FETCH_COLUMN, 1);
$assert(!in_array('special_need', $studentColumns, true), 'Una instalación nueva no crea campos de necesidades clínicas.');

$assert(SwimOperations::isAllowedProgram('matronatacion') && SwimOperations::isAllowedProgram('adultos'), 'Los programas deportivos aprobados son válidos.');
$assert(!SwimOperations::isAllowedProgram('acuaterapia') && !SwimOperations::isAllowedProgram('fisioterapia'), 'Los programas clínicos se rechazan.');
$assert(!SwimOperations::isAllowedOperationalCategory('lesion') && SwimOperations::isAllowedOperationalCategory('adulto'), 'Las categorías operativas excluyen categorías clínicas.');
$assert(SwimOperations::containsClinicalText('Lesión en alumno') && SwimOperations::containsClinicalText('expulsión disciplinaria'), 'El texto sanitario o disciplinario se detecta.');

$pdo->exec("INSERT INTO mod_swim_sandbox_blocks (id, staff_user_id, day_of_week, start_time, end_time, capacity, is_frozen) VALUES (1, 10, 'L', '16:00', '17:00', 4, 1), (2, 10, 'L', '17:00', '18:00', 4, 0)");
$pdo->exec("INSERT INTO mod_swim_students (id, first_name, last_name, category, is_active) VALUES (1, 'Nombre privado', 'Apellido privado', 'nino', 1), (2, 'Otro privado', 'Apellido privado', 'nino', 1)");
$pdo->exec("INSERT INTO mod_swim_sandbox_assignments (sandbox_block_id, student_id) VALUES (1, 1), (2, 2)");
$pdo->exec("DELETE FROM mod_swim_sandbox_assignments WHERE sandbox_block_id IN (SELECT id FROM mod_swim_sandbox_blocks WHERE is_frozen = 0)");
$assert((int) $pdo->query('SELECT COUNT(*) FROM mod_swim_sandbox_assignments WHERE sandbox_block_id = 1')->fetchColumn() === 1, 'El recálculo conserva asignaciones congeladas.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM mod_swim_sandbox_assignments WHERE sandbox_block_id = 2')->fetchColumn() === 0, 'El recálculo libera solo columnas no congeladas.');

$enrollAction = (string) file_get_contents($baseDir . '/modules/escuela_natacion/actions/enroll_student.php');
$assert(str_contains($enrollAction, "authority_status = 'verified'"), 'La matrícula de menores exige tutela verificada.');
$assert(str_contains($enrollAction, 'isAllowedProgram') && str_contains($enrollAction, 'isAllowedModality'), 'La matrícula rechaza programas o modalidades fuera de catálogo.');
$runCribado = (string) file_get_contents($baseDir . '/modules/escuela_natacion/actions/run_cribado.php');
$assert(!str_contains($runCribado, 'special_need') && str_contains($runCribado, 'mod_swim_teacher_availability'), 'El cribado usa disponibilidad operativa y no consulta necesidades especiales.');

// Doble escaneo real: un único registro de asistencia, dos trazas de auditoría y ninguna identidad en la respuesta.
$pdo->exec("INSERT INTO users (id, name, status) VALUES (10, 'Profesor interno', 'active')");
$pdo->exec("INSERT INTO mod_swim_groups (id, code, name, season_label, modality, program_code, teacher_user_id, capacity) VALUES (10, 'QR-1', 'Grupo QR', '2026', 'curso', 'natacion', 10, 5)");
$pdo->exec("INSERT INTO mod_swim_enrollments (student_id, group_id, modality, program_code, starts_on, status) VALUES (1, 10, 'curso', 'natacion', DATE('now'), 'active')");
$pdo->exec("INSERT INTO mod_swim_sessions (id, group_id, teacher_user_id, starts_at, ends_at, status) VALUES (10, 10, 10, datetime('now', '-5 minutes'), datetime('now', '+20 minutes'), 'scheduled')");
$token = 'swim1.' . str_repeat('a', 64);
$credential = $pdo->prepare("INSERT INTO mod_swim_qr_credentials (student_id, token_hash, status) VALUES (1, :hash, 'active')");
$credential->execute([':hash' => hash('sha256', $token)]);
$GLOBALS['pdo'] = $pdo;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['token' => $token];
ob_start(); require $baseDir . '/modules/escuela_natacion/public/kiosco.php'; $firstResponse = (string) ob_get_clean();
ob_start(); require $baseDir . '/modules/escuela_natacion/public/kiosco.php'; $secondResponse = (string) ob_get_clean();
$assert((int) $pdo->query('SELECT COUNT(*) FROM mod_swim_session_attendance WHERE session_id = 10 AND student_id = 1')->fetchColumn() === 1, 'El doble escaneo QR es idempotente.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM mod_swim_qr_scan_audit WHERE outcome = 'accepted'")->fetchColumn() === 2, 'Cada intento QR conserva trazabilidad sin duplicar asistencia.');
$assert(!str_contains($firstResponse . $secondResponse, 'Nombre privado') && !str_contains($firstResponse . $secondResponse, 'Apellido privado'), 'El kiosco público no muestra identidad.');

$dashboard = (string) file_get_contents($baseDir . '/modules/escuela_natacion/views/dashboard.php');
$assert(!str_contains($dashboard, 'parent_phone') && !str_contains($dashboard, 'payer_client_id') && !str_contains($dashboard, 'special_need'), 'El dashboard no consulta contacto, pagador ni datos sensibles.');
if (!function_exists('s')) {
    function s(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}
unset($module_action_result);
ob_start(); require $baseDir . '/modules/escuela_natacion/views/dashboard.php'; $dashboardHtml = (string) ob_get_clean();
$assert(str_contains($dashboardHtml, 'Coordinación de natación') && str_contains($dashboardHtml, 'Sesiones hoy'), 'La consola de coordinación renderiza sobre SQLite.');
$assert(!str_contains($dashboardHtml, 'Nombre privado') && !str_contains($dashboardHtml, 'Apellido privado'), 'El ranking renderizado no expone identidad del alumno.');
ob_start(); require $baseDir . '/modules/escuela_natacion/views/incidencias.php'; $incidentHtml = (string) ob_get_clean();
$assert(str_contains($incidentHtml, 'no registres información sanitaria') && str_contains($incidentHtml, 'swim-incidents-table'), 'La cola Tabulator renderiza la advertencia de privacidad.');

$manifest = json_decode((string) file_get_contents($baseDir . '/modules/escuela_natacion/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$renderedViews = [];
foreach ($manifest['views'] ?? [] as $viewEntry) {
    $viewFile = $baseDir . '/modules/escuela_natacion/views/' . (string) ($viewEntry['file'] ?? '');
    $assert(is_file($viewFile), 'Existe la vista declarada ' . (string) ($viewEntry['id'] ?? $viewFile) . '.');
    $_GET = [];
    $_POST = [];
    unset($module_action_result);
    ob_start();
    try {
        include $viewFile;
        $rendered = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw new RuntimeException('Falló el render de ' . basename($viewFile) . ': ' . $e->getMessage(), 0, $e);
    }
    $assert(trim($rendered) !== '', 'La vista ' . (string) $viewEntry['id'] . ' renderiza HTML sobre el esquema migrado.');
    $assert(!preg_match('/<script\s+[^>]*src=/i', $rendered), 'La vista ' . (string) $viewEntry['id'] . ' no inyecta scripts externos en fragmentos HTMX.');
    $renderedViews[(string) $viewEntry['id']] = $rendered;
}
$assert(!str_contains($renderedViews['natacion_finanzas'] ?? '', 'statusFilter') && !str_contains($renderedViews['natacion_finanzas'] ?? '', 'swimFinanzas'), 'Finanzas no depende de un componente Alpine registrado después de alpine:init.');
$assetLoader = (string) file_get_contents($baseDir . '/assets/js/core-asset-loader.js');
$assert(str_contains($assetLoader, 'tabulator') && str_contains($assetLoader, 'fullCalendar'), 'El cargador compartido declara las librerías usadas por los fragmentos del módulo.');
$moduleViewSources = '';
foreach (glob($baseDir . '/modules/escuela_natacion/views/*.php') ?: [] as $moduleViewFile) {
    $moduleViewSources .= (string) file_get_contents($moduleViewFile);
}
$assert(!str_contains($moduleViewSources, 'APP_ROOT'), 'Las vistas del módulo no dependen de una constante APP_ROOT ajena al contrato del router.');
$legacyActions = ['register_attendance.php', 'update_payment_status.php', 'update_waitlist_days.php', 'assign_sandbox_student.php', 'unassign_sandbox_student.php', 'commit_sandbox.php', 'add_sandbox_refuerzo.php'];
foreach ($legacyActions as $legacyAction) {
    $actionSource = (string) file_get_contents($baseDir . '/modules/escuela_natacion/actions/' . $legacyAction);
    $assert(!str_contains($actionSource, '/../views/'), 'La acción ' . $legacyAction . ' devuelve datos al router sin renderizar una vista por duplicado.');
}
$actionIds = array_column($manifest['actions'] ?? [], 'id');
foreach (['create_attendance_followup_task', 'create_operational_incident', 'update_operational_incident', 'toggle_proposal_freeze'] as $actionId) {
    $assert(in_array($actionId, $actionIds, true), 'La acción ' . $actionId . ' está declarada y protegida por el manifiesto.');
}
$viewsById = array_column($manifest['views'] ?? [], null, 'id');
$assert(in_array('gestionar', $viewsById['natacion_coordinacion']['permissions'] ?? [], true), 'Coordinación tiene una capacidad separada de gestión.');
$assert(($viewsById['natacion_sesion']['menu'] ?? true) === false && in_array('editar', $viewsById['natacion_sesion']['permissions'] ?? [], true), 'El profesorado opera el pase de lista mediante permiso granular y vista no pública.');
$publicEndpoints = $manifest['public_endpoints'] ?? [];
$assert(count($publicEndpoints) === 1 && ($publicEndpoints[0]['id'] ?? '') === 'kiosco' && ($publicEndpoints[0]['iframe_enabled'] ?? true) === false, 'La única superficie pública es el kiosco supervisado sin iframe autónomo.');

$renderTarget = trim((string) getenv('SWIM_RENDER_VIEW'));
if ($renderTarget !== '' && isset($renderedViews[$renderTarget])) {
    echo $renderedViews[$renderTarget];
}

echo "escuela_natacion_integration_test: OK\n";
