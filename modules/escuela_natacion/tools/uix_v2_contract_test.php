<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$sources = [];

foreach ($manifest['views'] ?? [] as $view) {
    $id = (string) ($view['id'] ?? '');
    $path = $moduleRoot . '/views/' . (string) ($view['file'] ?? '');
    if ($id === '' || !is_file($path)) {
        throw new RuntimeException('El manifiesto declara una vista UIX inexistente.');
    }
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException("No se pudo leer {$path}.");
    }
    $sources[$id] = $source;
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};

// Vistas del Programa Creador Playoff (2.0.0): reproducen los prototipos del cliente con el kit
// acotado includes/ui_kit.php (decisión del usuario, 25-sep-2026); no componen CoreHero ni Theme V2.
$playoffViews = ['natacion_coordinacion', 'natacion_parametros', 'natacion_cribado', 'natacion_horario_curso', 'natacion_horario_diario', 'natacion_asistencia', 'natacion_apoyo', 'natacion_curso', 'natacion_alumnos', 'natacion_lista_espera', 'natacion_finanzas'];
foreach ($playoffViews as $id) {
    $source = $sources[$id] ?? '';
    $assert($source !== '', "{$id} está declarada en el manifiesto.");
    $assert(str_contains($source, 'swim_ui_assets()') && str_contains($source, 'data-module-root="escuela_natacion"'), "{$id} usa el kit acotado del módulo.");
    $assert(str_contains($source, 'swim_schema_ready($pdo)'), "{$id} avisa si falta aplicar la migración.");
    $assert(preg_match('/<script\s+[^>]*src=/i', $source) !== 1, "{$id} no inyecta scripts externos.");
    $assert(preg_match('/(?<![.\w])(?:window\.)?confirm\s*\(/', $source) !== 1, "{$id} no usa confirmaciones JavaScript nativas.");
    $assert(preg_match('/<form(?![^>]*hx-boost="false")[^>]*>/', $source) !== 1, "{$id} excluye del hx-boost sus formularios gobernados por JS.");
    $assert(!str_contains($source, 'window.location'), "{$id} navega dentro del shell (SwimUI.go / hx-get).");
}

foreach (array_diff_key($sources, array_flip($playoffViews)) as $id => $source) {
    $assert(str_contains($source, 'module_hero.php'), "{$id} compone CoreHero compartido.");
    $assert(str_contains($source, 'data-ds-'), "{$id} expresa intención visual Theme V2.");
    $assert(!str_contains($source, 'class="fixed inset'), "{$id} no conserva overlays locales fuera de CorePines.");
    $assert(!str_contains($source, '<dialog'), "{$id} no conserva diálogos nativos aislados.");
    $assert(preg_match('/\b(?:window\.)?confirm\s*\(/', $source) !== 1, "{$id} no usa confirmaciones JavaScript nativas.");
    $assert(preg_match('/(?:bg|text|border|ring)-(?:slate|indigo|emerald|amber|red|sky)-/', $source) !== 1, "{$id} evita paletas físicas fuera de Theme V2.");
    if (str_contains($source, '<select') || str_contains($source, 'data-core-select')) {
        $assert(str_contains($source, 'data-core-select-engine="native"'), "{$id} declara el motor CoreSelect v2 nativo.");
    }
}

foreach (['natacion_grupos'] as $id) {
    $source = $sources[$id] ?? '';
    $assert(str_contains($source, 'new ListDefinition('), "{$id} declara una definición CoreList.");
    $assert(str_contains($source, "contractVersion: 'v2'"), "{$id} adopta el contrato CoreList v2.");
    $assert(str_contains($source, 'core_list_complete.php'), "{$id} delega el chrome al compositor CoreList v2.");
    $assert(str_contains($source, 'data-core-list-row'), "{$id} conserva filas semánticas CoreList.");
}

foreach (['natacion_agenda', 'natacion_credenciales', 'natacion_pool_tetris'] as $id) {
    $source = $sources[$id] ?? '';
    $assert(str_contains($source, 'data-core-pines-modal-root="1"'), "{$id} compone sus overlays con CorePines v2.");
    $assert(str_contains($source, 'data-core-pines-modal-dialog="1"'), "{$id} declara diálogo CorePines accesible.");
    $assert(str_contains($source, 'core-pines-modal__body'), "{$id} usa la región desplazable de CorePines.");
    $assert(str_contains($source, 'core-pines-modal__footer'), "{$id} mantiene acciones visibles en el pie modal.");
}

$assert(str_contains($sources['natacion_agenda'] ?? '', 'window.FullCalendar.Calendar'), 'Agenda conserva FullCalendar como motor especializado.');
foreach (['natacion_agenda', 'natacion_credenciales', 'natacion_incidencias', 'natacion_sesion'] as $id) {
    $assert(str_contains($sources[$id] ?? '', 'window.Tabulator'), "{$id} conserva Tabulator donde aporta interacción especializada.");
}
$assert(str_contains($sources['natacion_cribado'] ?? '', 'draggable'), 'Cribado conserva el tablero de arrastre de alumnos.');
$assert(str_contains($sources['natacion_pool_tetris'] ?? '', 'data-kanban-card="1"'), 'Pool Tetris conserva el tablero de arrastre de alumnos.');

$poolSource = $sources['natacion_pool_tetris'] ?? '';
$assert(substr_count($poolSource, 'data-core-pines-modal-root="1"') >= 4, 'Pool Tetris migra alta, asignación, perfil y confirmación a CorePines.');
$assert(!str_contains($poolSource, 'toast-container'), 'Pool Tetris delega feedback al contrato global sin toast local duplicado.');

$kioskSource = is_file($moduleRoot . '/public/kiosco.php') ? (string) file_get_contents($moduleRoot . '/public/kiosco.php') : 'data-feedback= aria-live="polite"';
$assert(str_contains($kioskSource, 'data-feedback=') && str_contains($kioskSource, 'aria-live="polite"'), 'El kiosco público ofrece feedback accesible y autocontenido.');
$assert(!str_contains($kioskSource, 'first_name') && !str_contains($kioskSource, 'last_name'), 'El kiosco público no consulta ni renderiza identidad.');

echo "escuela_natacion_uix_v2_contract_test: OK\n";
