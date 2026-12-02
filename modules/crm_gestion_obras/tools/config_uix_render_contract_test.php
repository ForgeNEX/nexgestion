<?php

declare(strict_types=1);

/** Render, permission and UI contract for the three configuration tabs. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
$GLOBALS['test_permissions'] = [];
function go_puede_ver(string $viewId, string $permission = 'ver'): bool
{
    return in_array($viewId . '.' . $permission, $GLOBALS['test_permissions'] ?? [], true);
}

require_once $root . '/helpers.php';
set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, (string) $exception . PHP_EOL);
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

$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (string $permission, string $tab, ?array $flash = null) use ($module): string {
    $GLOBALS['test_permissions'] = ['obras_config.ver', 'obras_config.' . $permission];
    $_GET = ['tab' => $tab];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = $flash;
    ob_start();
    try {
        include $module . '/views/config.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        fwrite(STDERR, (string) $exception . PHP_EOL);
        exit(2);
    }
    return (string) ob_get_clean();
};

$editable = [
    'empresa' => $render('gestionar', 'empresa'),
    'parametros' => $render('gestionar', 'parametros'),
    'marca' => $render('gestionar', 'marca'),
];
$withErrors = $render('gestionar', 'empresa', [
    'errors' => ['nombre' => 'El nombre de empresa es obligatorio.'],
    'old' => ['nombre' => 'Empresa de prueba'],
]);
$readOnly = [
    'empresa' => $render('solo_ver', 'empresa'),
    'parametros' => $render('solo_ver', 'parametros'),
    'marca' => $render('solo_ver', 'marca'),
];
$assert(str_contains($editable['empresa'], 'name="nombre"')
    && str_contains($editable['empresa'], 'name="logo_url"'), 'La pestaña empresa conserva sus campos.');
$assert(str_contains($editable['parametros'], 'name="gg_pct"')
    && str_contains($editable['parametros'], 'name="dias_alerta"')
    && str_contains($editable['parametros'], 'name="portal_demo" value="0"')
    && str_contains($editable['parametros'], 'name="portal_demo" value="1"'), 'La pestaña parámetros conserva valores y payload del checkbox.');
$assert(str_contains($editable['marca'], 'name="condiciones_comerciales"')
    && str_contains($editable['marca'], 'name="textos_legales"')
    && str_contains($editable['marca'], 'x-text="cond ||')
    && str_contains($editable['marca'], 'x-text="legal ||'), 'La marca conserva sus campos y preview reactivo del PDF.');
$assert(str_contains($withErrors, 'value="Empresa de prueba"')
    && str_contains($withErrors, 'El nombre de empresa es obligatorio.'), 'La respuesta de validación conserva el valor previo y su error inline.');
foreach (['empresa' => 'cfg_empresa_save', 'parametros' => 'cfg_params_save', 'marca' => 'cfg_marca_save'] as $tab => $action) {
    $assert(str_contains($editable[$tab], 'hx-post="router.php?view=obras_config&action=' . $action . '&tab=' . $tab . '"')
        && str_contains($editable[$tab], 'hx-target="#main-content" hx-swap="innerHTML"'), "{$tab} conserva ruta POST y swap HTMX.");
    $assert(str_contains($editable[$tab], '<button type="submit" class="ui-btn '), "{$tab} usa el botón primitivo del core.");
    $assert(!str_contains($readOnly[$tab], '<button type="submit"')
        && str_contains($readOnly[$tab], '<fieldset disabled'), "{$tab} es de solo lectura sin permiso gestionar.");
}
$assert(substr_count($editable['empresa'], 'hx-push-url="true"') === 3
    && str_contains($editable['empresa'], 'router.php?view=obras_config&amp;tab=parametros')
    && str_contains($editable['empresa'], 'router.php?view=obras_config&amp;tab=marca'), 'Las tres pestañas preservan navegación y URL push.');
$assert(str_contains($editable['marca'], 'font-family:\'Segoe UI\',Arial,sans-serif;color:#0f172a')
    && str_contains($editable['marca'], 'background:#6366f1'), 'Los colores propios de la muestra documental siguen intactos.');
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $item): bool => ($item['id'] ?? '') === 'obras_config'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'gestionar'], 'La vista mantiene sus permisos declarados.');
foreach (['cfg_empresa_save', 'cfg_params_save', 'cfg_marca_save'] as $actionId) {
    $actions = array_values(array_filter($manifest['actions'] ?? [], static fn(array $item): bool => ($item['id'] ?? '') === $actionId));
    $assert(count($actions) === 1 && ($actions[0]['permission'] ?? null) === 'obras_config.gestionar'
        && ($actions[0]['methods'] ?? null) === ['POST'], "{$actionId} mantiene permiso y método.");
}

$source = (string) file_get_contents($module . '/views/config.php');
$previewStart = strpos($source, '<!-- Vista previa del membrete PDF');
$assert($previewStart !== false, 'El bloque de preview documental está delimitado.');
$shell = substr($source, 0, $previewStart);
$assert(!preg_match('/(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|violet|rose|emerald|red|blue|sky|amber|teal|fuchsia)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $shell), 'La piel de aplicación fuera de la muestra PDF no fija colores Tailwind.');

fwrite(STDOUT, "UIX config/permisos: OK\n");
