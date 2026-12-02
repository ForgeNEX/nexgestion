<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/vendor/autoload.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "escuela_natacion_uix_v2_render_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$moduleRoot = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active')");
$pdo->exec("CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL, lifecycle_stage TEXT NOT NULL DEFAULT 'cliente')");
$pdo->exec("CREATE TABLE core_calendar_events (id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT, title TEXT, description TEXT, location TEXT, start_at TEXT, end_at TEXT, all_day INTEGER, color TEXT, status TEXT, owner_user_id INTEGER, context TEXT, context_id INTEGER, notify_policy TEXT, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE tasks (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, description TEXT, status TEXT, priority TEXT, start_at TEXT, due_at TEXT, prospect_id INTEGER, client_id INTEGER, created_by_user_id INTEGER)");
$pdo->exec("CREATE TABLE task_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INTEGER, user_id INTEGER, assignment_source TEXT, UNIQUE(task_id, user_id))");

$migrationFiles = array_merge(
    [$moduleRoot . '/db/install.sqlite.sql'],
    glob($moduleRoot . '/db/migrations/sqlite/*.sql') ?: []
);
foreach ($migrationFiles as $migrationFile) {
    $pdo->exec((string) file_get_contents($migrationFile));
}

$pdo->exec("INSERT INTO users (id, name, status) VALUES (1, 'Profesor de prueba', 'active')");
$pdo->exec("INSERT INTO clients (id, name, lifecycle_stage) VALUES (1, 'Cliente de prueba', 'cliente')");

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$renderedViews = [];
foreach ($manifest['views'] ?? [] as $view) {
    $id = (string) ($view['id'] ?? '');
    $viewFile = $moduleRoot . '/views/' . (string) ($view['file'] ?? '');
    $_GET = [];
    $_POST = [];
    unset($module_action_result, $moduleHeroActionsHtml);
    ob_start();
    try {
        include $viewFile;
        $html = (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw new RuntimeException("Falló el render UIX de {$id}: {$error->getMessage()}", 0, $error);
    }
    if (trim($html) === '') {
        throw new RuntimeException("La vista {$id} no renderizó HTML.");
    }
    if (preg_match('/<script\s+[^>]*src=/i', $html) === 1) {
        throw new RuntimeException("La vista {$id} inyectó un script externo en el fragmento HTMX.");
    }
    $renderedViews[$id] = $html;
    echo "[PASS] {$id} renderiza su fragmento UIX V2.\n";
}

echo "escuela_natacion_uix_v2_render_test: OK\n";
$renderTarget = trim((string) getenv('SWIM_UIX_RENDER_VIEW'));
if ($renderTarget !== '' && isset($renderedViews[$renderTarget])) {
    echo "__HTML__\n" . $renderedViews[$renderTarget];
}
