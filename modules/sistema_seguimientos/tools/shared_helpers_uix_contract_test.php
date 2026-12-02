<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$manifest = json_decode((string)file_get_contents(dirname(__DIR__) . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$core = file_get_contents($root . '/helpers.php');
$assert(is_string($core), 'El core expone el archivo de helpers oficial.');
require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$runtimeWarnings = [];
set_error_handler(static function (int $severity, string $message) use (&$runtimeWarnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }
    $runtimeWarnings[] = $message;
    return true;
});
require_once dirname(__DIR__) . '/views/_helpers.php';

$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NULL)');
$pdo->exec("INSERT INTO users (name, email) VALUES ('Agente de prueba', 'agente@example.test')");
$pdo->prepare('INSERT INTO mod_gpc_prospects (name, company_name, section) VALUES (?, ?, ?)')
    ->execute(['Prospecto de prueba', 'Empresa de prueba', 'PROSPECTS']);
$pdo->prepare('INSERT INTO mod_gpc_notifications (kind, title, body, severity) VALUES (?, ?, ?, ?)')
    ->execute(['test', 'Aviso de prueba', 'Mensaje de prueba', 'warning']);

$header = gpc_render_module_header('gpc_kanban', 'Prospectos', 'Descripción', ['ok' => true, 'message' => 'Guardado']);
$bell = gpc_render_bell($pdo);
$search = gpc_render_global_search();
$templateModal = gpc_render_template_modal($pdo);
$timeline = gpc_render_timeline_drawer();

$assert(str_contains($header, 'aria-current="page"'), 'La navegación marca la vista activa de forma accesible.');
$assert(str_contains($header, 'hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'), 'La cabecera conserva navegación HTMX y push URL.');
$assert(str_contains($header, 'ui-selectable'), 'La navegación usa la primitive de seleccionado.');
$assert(str_contains($header, 'ui-field'), 'El menú de asignación usa primitivas de campo.');
$assert(str_contains($header, 'ui-btn'), 'Las acciones del menú de asignación usan primitivas de botón.');
$assert(str_contains($header, 'data-ds-tone="success"'), 'El feedback positivo del header usa tono semántico.');
$assert(str_contains($bell, ui_badge_classes('danger', 'solid', 'xs')), 'El contador de avisos usa insignia core.');
$assert(str_contains($bell, 'ui-btn'), 'Las acciones de notificaciones usan botones core.');
$assert(str_contains($search, 'ui-btn'), 'El activador de búsqueda usa botón core.');
$assert(str_contains($search, 'ui-field'), 'El campo de búsqueda usa primitive de campo.');
$assert(substr_count($search, 'data-ds-component="icon-tile"') === 3, 'Los resultados de prospecto, cliente y ticket usan Core/Theme icon-tile, no piel de badge.');
$assert(str_contains($search, 'data-ds-accent="special"') && str_contains($search, 'data-ds-accent="success"') && str_contains($search, 'data-ds-accent="warning"'), 'Los icon tiles conservan el significado semántico de cada tipo de resultado.');
$assert(!str_contains($search, 'ui_badge_skin_classes'), 'Los icon tiles no reciben la geometría ni la piel de CoreBadge.');
$assert(str_contains($search, '@keydown.window=') && str_contains($search, '@gpc:open-search.window='), 'Los atajos de búsqueda usan listeners Alpine con lifecycle automático.');
$assert(!str_contains($search, 'window.addEventListener("keydown"'), 'La búsqueda no acumula listeners globales al reemplazar fragmentos.');
$assert(str_contains($templateModal, 'ui-selectable') && str_contains($templateModal, ':aria-pressed='), 'Los canales de plantilla declaran selección Alpine/ARIA.');
$assert(str_contains($templateModal, 'ui-field') && str_contains($templateModal, 'ui-btn'), 'El modal de plantillas usa primitivas de campo y botón.');
$assert(substr_count($templateModal, "window.CoreSelect.refresh(sel)") === 2, 'Las opciones generadas tras Alpine vuelven a montar CoreSelect y conservan el motor del catálogo.');
$assert(str_contains($templateModal, '@gpc:open-template.window='), 'El modal conserva su evento de apertura con lifecycle Alpine.');
$assert(!str_contains($templateModal, "window.addEventListener('gpc:open-template'"), 'El modal no deja listeners de apertura huérfanos tras un swap.');
$assert(str_contains($timeline, '@gpc:open-timeline.window='), 'El timeline conserva su evento con lifecycle Alpine.');
$assert(!str_contains($timeline, "window.addEventListener('gpc:open-timeline'"), 'El drawer no acumula listeners después de swaps HTMX.');

foreach ([
    ['gpc_sla_classes', 'warning', 'warning'],
    ['gpc_lead_score_classes', 'hot', 'danger'],
    ['gpc_ticket_status_classes', 'in_progress', 'warning'],
] as [$helper, $state, $tone]) {
    $assert($helper($state) === ui_badge_skin_classes($tone, 'soft'), "{$helper} delega la piel semántica sin cambiar la geometría del consumidor.");
}
$assert(gpc_sla_tone('ok') === 'success' && gpc_sla_tone('breach') === 'danger', 'El SLA expone tonos Theme V2 sin duplicar el mapeo de piel.');
$assert(gpc_lead_score_tone('hot') === 'danger' && gpc_lead_score_tone('warm') === 'warning' && gpc_lead_score_tone('cold') === 'neutral', 'El lead score expone los mismos tonos para badge Core y consumidores legacy.');

$scoreClassCases = [
    'hot' => 'score-hot',
    'warm' => 'score-warm',
    'cold' => 'score-cold',
    'unknown' => 'score-cold',
];
foreach ($scoreClassCases as $score => $expectedClass) {
    $assert(gpc_lead_score_output_class($score) === $expectedClass, "El score {$score} tiene una clase standalone estática y segura.");
}
$scoreStyles = ['score-hot', 'score-warm', 'score-cold'];
$presentationSource = file_get_contents(dirname(__DIR__) . '/actions/prospect_present.php');
$pdfSource = file_get_contents(dirname(__DIR__) . '/actions/prospects_pdf.php');
$assert(is_string($presentationSource) && is_string($pdfSource), 'Las dos salidas standalone están disponibles para comprobar sus clases CSS.');
foreach ($scoreStyles as $scoreClass) {
    $assert(str_contains((string)$presentationSource, '.chip.' . $scoreClass), "Presentación mantiene el estilo literal de {$scoreClass}.");
    $assert(str_contains((string)$pdfSource, '.' . $scoreClass), "PDF mantiene el estilo literal de {$scoreClass}.");
}
$assert(is_string($presentationSource) && str_contains($presentationSource, 'gpc_lead_score_output_class((string)$p[\'lead_score\'])'), 'La presentación usa el mapeo estático sin modificar la clase CSS local.');
$assert(is_string($pdfSource) && str_contains($pdfSource, 'gpc_lead_score_output_class((string)$r[\'lead_score\'])'), 'La salida PDF usa el mismo mapeo estático.');
$assert(is_string($presentationSource) && !str_contains($presentationSource, 'class="chip score-<?php'), 'La presentación no concatena una clase desde el valor persistido.');
$assert(is_string($pdfSource) && !str_contains($pdfSource, 'class="score-<?php'), 'El PDF no concatena una clase desde el valor persistido.');
$manifestActions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    $manifestActions[(string)($action['view'] ?? '') . '::' . (string)($action['id'] ?? '')] = true;
}
foreach (['prospect_present', 'prospects_pdf'] as $actionId) {
    $assert(isset($manifestActions['gpc_prospects::' . $actionId]), "La acción standalone {$actionId} conserva su declaración de manifiesto.");
}
preg_match_all("/gpc_url\\('([^']+)'\\s*,\\s*\\['action'\\s*=>\\s*'([^']+)'/", $header . $bell . $templateModal . $timeline, $routes, PREG_SET_ORDER);
foreach ($routes as $route) {
    $key = $route[1] . '::' . $route[2];
    $assert(isset($manifestActions[$key]), "La acción compartida {$key} permanece declarada.");
}

restore_error_handler();
$assert($runtimeWarnings === [], 'Los renderers compartidos funcionan en SQLite :memory: sin warnings: ' . implode(' | ', $runtimeWarnings));

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_shared_helpers_uix_contract_test: OK (SQLite :memory:)\n");
