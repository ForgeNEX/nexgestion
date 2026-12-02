<?php

declare(strict_types=1);

/**
 * Contrato de contadores del sidebar ClickUp — ClickupSidebarCatalog::loadMetrics().
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5 y §7).
 *
 * Reproduce el fallo reportado por el usuario: el sidebar mostraba Calendario,
 * Agenda, Notas y Formularios sin número aunque tuvieran datos. El diagnóstico
 * encontró que loadMetrics() declaraba TRECE vistas en el literal $kpis_reales
 * pero sólo ONCE llegaban a poblar su 'v2' -el valor que
 * ClickupSidebarCatalog::buildContextSections() copia a $entry['_panel_count'],
 * lo único que views/partials/sidebar_clickup_panel.php pinta-. 'notas' tenía
 * consulta de recientes pero nunca de total; 'calendario' no tenía ninguna de
 * las dos.
 *
 * Este archivo comprueba dos cosas:
 * 1. Con SQLite en memoria y filas reales, 'notas' y 'calendario' llegan con
 *    su total real tanto en kpis_reales['v2'] como en el _panel_count que
 *    recibe el panel.
 * 2. Estáticamente, que TODA vista declarada en el literal $kpis_reales tiene
 *    en algún punto de loadMetrics() una asignación real a su 'v2'. Esta es
 *    la comprobación que habría detectado el desajuste de trece declaradas
 *    contra once pobladas antes de que llegara a producción: una vista nueva
 *    que se declare sin consulta vuelve a fallar este test, no un sidebar
 *    silencioso en producción.
 */

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "clickup_sidebar_metrics_completeness_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

define('DB_DRIVER', 'sqlite');

if (!function_exists('table_exists')) {
    function table_exists(PDO $pdo, string $driver, string $table): bool
    {
        if (strtolower($driver) !== 'sqlite') {
            return false;
        }
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
        $stmt->execute([':table' => $table]);
        return (bool) $stmt->fetchColumn();
    }
}

if (!function_exists('column_exists')) {
    function column_exists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        if (strtolower($driver) !== 'sqlite') {
            return false;
        }
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        if (!$stmt) {
            return false;
        }
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (strtolower((string) ($row['name'] ?? '')) === strtolower($column)) {
                return true;
            }
        }
        return false;
    }
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/src/UI/ClickupSidebarCatalog.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. Comprobación estática: toda vista declarada en $kpis_reales tiene una
 *    asignación real a su 'v2' en el cuerpo de loadMetrics(). Es la
 *    comprobación que habría evitado el fallo original.
 * ---------------------------------------------------------------------- */
$source = (string) file_get_contents($baseDir . '/src/UI/ClickupSidebarCatalog.php');
$declBlockStart = strpos($source, '$kpis_reales = [');
$declBlockEnd = $declBlockStart !== false ? strpos($source, '];', $declBlockStart) : false;
$assert(
    $declBlockStart !== false && $declBlockEnd !== false,
    'El literal de declaración $kpis_reales = [...] existe y es localizable en el código fuente.'
);

$declaredViews = [];
if ($declBlockStart !== false && $declBlockEnd !== false) {
    $declBlock = substr($source, $declBlockStart, $declBlockEnd - $declBlockStart);
    preg_match_all("/'([a-z0-9_]+)'\\s*=>\\s*\\['v1'/", $declBlock, $matches);
    $declaredViews = $matches[1] ?? [];
}
$assert(
    count($declaredViews) >= 10,
    'Se detectan por regex las vistas declaradas en el literal $kpis_reales (encontradas: ' . count($declaredViews) . ').'
);
$assert(in_array('notas', $declaredViews, true), "La vista 'notas' está entre las declaradas (si esto falla, el propio detector está mal calibrado).");
$assert(in_array('calendario', $declaredViews, true), "La vista 'calendario' está entre las declaradas (si esto falla, el propio detector está mal calibrado).");

$bodyAfterDeclaration = $declBlockEnd !== false ? substr($source, $declBlockEnd) : $source;
foreach ($declaredViews as $viewId) {
    $needle = "\$kpis_reales['{$viewId}']['v2'] =";
    $assert(
        str_contains($bodyAfterDeclaration, $needle),
        "La vista declarada '{$viewId}' tiene, en algún punto de loadMetrics(), una consulta real que asigna \$kpis_reales['{$viewId}']['v2']."
    );
}

/* -------------------------------------------------------------------------
 * 2. SQLite en memoria: con filas reales, 'notas' y 'calendario' llegan con
 *    su total real, tanto en kpis_reales['v2'] como en el _panel_count que
 *    pinta views/partials/sidebar_clickup_panel.php.
 * ---------------------------------------------------------------------- */
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE core_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    content TEXT NOT NULL DEFAULT "",
    created_at TEXT,
    updated_at TEXT
)');
foreach (['Primera nota', 'Segunda nota', 'Tercera nota'] as $noteTitle) {
    $pdo->prepare('INSERT INTO core_notes (title, content, created_at, updated_at) VALUES (:title, \'\', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
        ->execute([':title' => $noteTitle]);
}

$pdo->exec('CREATE TABLE core_calendar_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_type TEXT NOT NULL DEFAULT "event",
    title TEXT NOT NULL,
    description TEXT,
    location TEXT,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    all_day INTEGER NOT NULL DEFAULT 0,
    color TEXT,
    status TEXT,
    client_id INTEGER,
    prospect_id INTEGER,
    owner_user_id INTEGER,
    context TEXT,
    context_id INTEGER
)');
// Fechas relativas a "hoy" -no a "esta semana"-: Calendario cuenta lo que
// sigue vigente desde hoy en adelante (incluido hoy, sin límite superior),
// no una ventana semanal. Ver tests/clickup_sidebar_metrics_unified_totals_test.php
// para la cobertura completa de ese contrato (hoy incluido, sin tope
// superior); aquí sólo se comprueba que la asignación real a 'v2' excluye lo
// ya terminado y cuenta lo vigente, que es lo que esta prueba de
// completitud necesita para no dar un falso positivo con v2 siempre en 0.
$today = new DateTimeImmutable('today');
$todayEvent = $today->setTime(10, 0);
$pastEvent = $today->modify('-3 days')->setTime(10, 0);
$eventStmt = $pdo->prepare('INSERT INTO core_calendar_events (title, start_at, end_at, owner_user_id) VALUES (:title, :start_at, :end_at, 0)');
$eventStmt->execute([
    ':title' => 'Evento de hoy',
    ':start_at' => $todayEvent->format('Y-m-d H:i:s'),
    ':end_at' => $todayEvent->modify('+1 hour')->format('Y-m-d H:i:s'),
]);
$eventStmt->execute([
    ':title' => 'Evento ya terminado',
    ':start_at' => $pastEvent->format('Y-m-d H:i:s'),
    ':end_at' => $pastEvent->modify('+1 hour')->format('Y-m-d H:i:s'),
]);

$metrics = \App\UI\ClickupSidebarCatalog::loadMetrics($pdo, 1, null);

$assert(
    ($metrics['kpis_reales']['notas']['v2'] ?? null) === 3,
    "loadMetrics() devuelve el total real de core_notes en kpis_reales['notas']['v2']. Obtenido: " . var_export($metrics['kpis_reales']['notas']['v2'] ?? null, true) . '.'
);
$assert(
    ($metrics['kpis_reales']['calendario']['v2'] ?? null) === 1,
    "loadMetrics() cuenta en kpis_reales['calendario']['v2'] los eventos de core_calendar_events vigentes desde hoy en adelante, excluyendo los ya terminados. Obtenido: " . var_export($metrics['kpis_reales']['calendario']['v2'] ?? null, true) . '.'
);

$panelEntries = [
    ['view' => 'notas', 'title' => 'Notas', 'url' => ''],
    ['view' => 'calendario', 'title' => 'Calendario', 'url' => ''],
];
$sections = \App\UI\ClickupSidebarCatalog::buildContextSections([], $panelEntries, [], $metrics['kpis_reales'], $metrics['sidebar_badges']);
$itemsByView = [];
foreach ($sections as $section) {
    foreach ($section['items'] as $item) {
        $itemsByView[(string) ($item['view'] ?? '')] = $item;
    }
}
$assert(
    array_key_exists('notas', $itemsByView) && $itemsByView['notas']['_panel_count'] === 3,
    "El panel recibe _panel_count = 3 para 'notas' -lo que el usuario ve pintado junto al botón, no sólo el dato crudo-. Obtenido: " . var_export($itemsByView['notas']['_panel_count'] ?? null, true) . '.'
);
$assert(
    array_key_exists('calendario', $itemsByView) && $itemsByView['calendario']['_panel_count'] === 1,
    "El panel recibe _panel_count = 1 para 'calendario'. Obtenido: " . var_export($itemsByView['calendario']['_panel_count'] ?? null, true) . '.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
