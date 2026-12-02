<?php

declare(strict_types=1);

/** Acceptance coverage for absences calendar, permissions and Core UI contracts. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
$GLOBALS['test_permissions'] = [];
function go_puede_ver(string $viewId, string $permission = 'ver'): bool
{
    return in_array($viewId . '.' . $permission, $GLOBALS['test_permissions'] ?? [], true);
}

require_once $root . '/helpers.php';
set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, (string)$exception . PHP_EOL);
    exit(1);
});
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$_SESSION = [];

$schema = (string)file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$month = date('Y-m');
$start = $month . '-05';
$end = $month . '-08';
$pdo->exec("INSERT INTO go_trabajadores (id, nombre) VALUES (1, 'Alba Ausencias'), (2, 'Bruno Ausencias')");
$insert = $pdo->prepare('INSERT INTO go_ausencias (id, trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas) VALUES (?, ?, ?, ?, ?, ?, ?)');
$insert->execute([1, 1, 'vacaciones', $start, $end, 'Completo', 'Vacaciones de prueba']);
$insert->execute([2, 2, 'permiso', $start, $start, null, 'Permiso de prueba']);

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
        fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    }
};
$render = static function (array $permissions, array $query = []) use ($module, $pdo): string {
    $GLOBALS['test_permissions'] = array_map(
        static fn(string $permission): string => 'obras_ausencias.' . $permission,
        $permissions
    );
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/ausencias.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        fwrite(STDERR, (string)$exception . PHP_EOL);
        exit(2);
    }
    restore_error_handler();
    return (string)ob_get_clean();
};

$all = $render(['ver', 'crear', 'editar', 'eliminar', 'exportar'], ['mes' => $month]);
$assert(str_contains($all, 'Ausencias y calendario')
    && str_contains($all, 'Alba Ausencias') && str_contains($all, 'Bruno Ausencias'), 'El calendario y el listado conservan las ausencias del mes.');
$assert(substr_count($all, 'data-core-kpi-card="1"') === 3
    && str_contains($all, 'Vacaciones (este año)') && str_contains($all, 'De baja hoy')
    && str_contains($all, 'Ausencias en el mes'), 'Los tres KPI mantienen identidad y usan CoreKpiCard.');
$assert(str_contains($all, 'aria-label="Editar ausencia"')
    && str_contains($all, 'aria-label="Eliminar ausencia"'), 'Las acciones de fila tienen nombres accesibles.');
$assert(str_contains($all, 'data-core-pines-modal-root="1"')
    && str_contains($all, 'data-core-pines-modal-dialog="1"')
    && str_contains($all, 'data-core-pines-modal-close="1"'), 'El formulario usa la estructura modal oficial CorePines.');
$assert(str_contains($all, 'router.php?view=obras_ausencias&mes=')
    && str_contains($all, 'hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"')
    && str_contains($all, 'name="trab"'), 'Mes, trabajador y navegación HTMX conservan su contrato.');
$assert(str_contains($all, 'data-ds-accent="info" data-ds-accent-role="text"')
    && str_contains($all, 'data-ds-accent="danger" data-ds-accent-role="text"')
    && str_contains($all, 'data-ds-accent="special" data-ds-accent-role="text"'), 'Las categorías mantienen sus tres tonos por atributos Theme V2.');

$readOnly = $render(['ver'], ['mes' => $month]);
$assert(!str_contains($readOnly, 'onclick="goAusNew()"') && !str_contains($readOnly, "onclick='goAusEdit(")
    && !str_contains($readOnly, 'onclick="goAusDelete(') && !str_contains($readOnly, 'action=aus_export')
    && !str_contains($readOnly, 'data-core-pines-modal-root="1"'), 'El usuario de solo lectura no recibe controles ni overlay de mutación/exportación.');

$createOnly = $render(['ver', 'crear'], ['mes' => $month]);
$assert(str_contains($createOnly, 'onclick="goAusNew()"') && !str_contains($createOnly, "onclick='goAusEdit(")
    && !str_contains($createOnly, 'onclick="goAusDelete('), 'El permiso crear no expone edición ni borrado.');
$editOnly = $render(['ver', 'editar'], ['mes' => $month]);
$assert(!str_contains($editOnly, 'onclick="goAusNew()"') && str_contains($editOnly, "onclick='goAusEdit(")
    && !str_contains($editOnly, 'onclick="goAusDelete('), 'El permiso editar no expone alta ni borrado.');
$deleteOnly = $render(['ver', 'eliminar'], ['mes' => $month]);
$assert(!str_contains($deleteOnly, 'onclick="goAusNew()"') && !str_contains($deleteOnly, "onclick='goAusEdit(")
    && str_contains($deleteOnly, 'onclick="goAusDelete('), 'El permiso eliminar sólo expone el borrado.');
$exportOnly = $render(['ver', 'exportar'], ['mes' => $month]);
$assert(str_contains($exportOnly, 'action=aus_export') && !str_contains($exportOnly, 'onclick="goAusNew()"'), 'La exportación respeta su permiso independiente.');

$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $all . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'El HTML renderizado es parseable.');
$xpath = new DOMXPath($dom);
$assert($xpath->query("//*[@id='go-aus-modal']/*[@data-core-pines-modal-backdrop='1']")->length === 1
    && $xpath->query("//*[@id='go-aus-modal']/*[@class='core-pines-modal__viewport']/section[@role='dialog']")->length === 1
    && $xpath->query("//*[@id='go-aus-modal']//form")->length === 1, 'El modal cumple su DOM canónico sin formularios anidados.');

$source = (string)file_get_contents($module . '/views/ausencias.php');
$assert(str_contains($source, "var action = f.elements.id.value ? 'aus_save' : 'aus_create';")
    && str_contains($source, "goPost(URL + '&action=' + action, new FormData(f)")
    && str_contains($source, "window.CorePines.openModal(modal(), { initialFocus: '[name=\"trabajador_id\"]' })")
    && str_contains($source, 'window.CorePines.closeModal(modal())'), 'Alta/edición mantienen el payload y usan lifecycle CorePines.');
$assert(!preg_match('/\b(?:bg|text|border|ring|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|violet|rose|emerald|red|blue|sky|amber)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La vista no mantiene una paleta física en su markup.');

$createSource = (string)file_get_contents($module . '/actions/aus_create.php');
$saveSource = (string)file_get_contents($module . '/actions/aus_save.php');
$handlerSource = (string)file_get_contents($module . '/actions/_aus_save_handler.php');
$assert(str_contains($createSource, "['obras_ausencias.crear']") && str_contains($createSource, "!== 0")
    && str_contains($saveSource, "['obras_ausencias.editar']") && str_contains($saveSource, '<= 0')
    && str_contains($createSource, '/_aus_save_handler.php') && str_contains($saveSource, '/_aus_save_handler.php'), 'Dispatcher y guards separan alta y edición antes de compartir persistencia.');
$assert(str_contains($handlerSource, 'INSERT INTO go_ausencias') && str_contains($handlerSource, 'UPDATE go_ausencias'), 'La persistencia de ausencias conserva sus escrituras existentes.');

$runSaveHandler = static function (array $payload) use ($module): array {
    $_POST = $payload;
    return require $module . '/actions/_aus_save_handler.php';
};
$newPayload = [
    'id' => '0', 'trabajador_id' => '1', 'tipo' => 'baja', 'fecha_inicio' => $start,
    'fecha_fin' => $end, 'turno' => 'Mañana', 'notas' => 'Alta contractual',
];
$created = $runSaveHandler($newPayload);
$createdRow = $pdo->query("SELECT trabajador_id, tipo, turno, notas FROM go_ausencias WHERE id=" . (int)($created['id'] ?? 0))->fetch();
$assert(($created['ok'] ?? false) === true && ($createdRow['tipo'] ?? '') === 'baja'
    && ($createdRow['turno'] ?? '') === 'Mañana' && ($createdRow['notas'] ?? '') === 'Alta contractual', 'La persistencia compartida crea ausencias conservando el payload.');
$updatePayload = $newPayload;
$updatePayload['id'] = '1';
$updatePayload['tipo'] = 'permiso';
$updatePayload['notas'] = 'Edición contractual';
$updated = $runSaveHandler($updatePayload);
$updatedRow = $pdo->query('SELECT tipo, notas FROM go_ausencias WHERE id=1')->fetch();
$assert(($updated['ok'] ?? false) === true && ($updatedRow['tipo'] ?? '') === 'permiso'
    && ($updatedRow['notas'] ?? '') === 'Edición contractual', 'La persistencia compartida actualiza sólo la ausencia indicada.');

$manifest = json_decode((string)file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_ausencias'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva su catálogo de permisos.');
foreach (['aus_create' => 'obras_ausencias.crear', 'aus_save' => 'obras_ausencias.editar', 'aus_delete' => 'obras_ausencias.eliminar', 'aus_export' => 'obras_ausencias.exportar'] as $actionId => $permission) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_ausencias'
    ));
    $assert(count($matches) === 1 && ($matches[0]['permission'] ?? null) === $permission
        && ($matches[0]['methods'] ?? null) === ($actionId === 'aus_export' ? ['GET', 'POST'] : ['POST']), "{$actionId} declara permiso y método coherentes.");
}

if ($failures !== []) exit(1);
fwrite(STDOUT, "UIX ausencias: OK\n");
