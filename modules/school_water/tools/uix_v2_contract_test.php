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

foreach ($sources as $id => $source) {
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

foreach (['water_alumnos', 'water_grupos'] as $id) {
    $source = $sources[$id] ?? '';
    $assert(str_contains($source, 'new ListDefinition('), "{$id} declara una definición CoreList.");
    $assert(str_contains($source, "contractVersion: 'v2'"), "{$id} adopta el contrato CoreList v2.");
    $assert(str_contains($source, 'core_list_complete.php'), "{$id} delega el chrome al compositor CoreList v2.");
    $assert(str_contains($source, 'data-core-list-row'), "{$id} conserva filas semánticas CoreList.");
}

foreach (['water_agenda', 'water_alumnos', 'water_credenciales', 'water_cribado', 'water_pool_tetris'] as $id) {
    $source = $sources[$id] ?? '';
    $assert(str_contains($source, 'data-core-pines-modal-root="1"'), "{$id} compone sus overlays con CorePines v2.");
    $assert(str_contains($source, 'data-core-pines-modal-dialog="1"'), "{$id} declara diálogo CorePines accesible.");
    $assert(str_contains($source, 'core-pines-modal__body'), "{$id} usa la región desplazable de CorePines.");
    $assert(str_contains($source, 'core-pines-modal__footer'), "{$id} mantiene acciones visibles en el pie modal.");
}

$assert(str_contains($sources['water_agenda'] ?? '', 'window.FullCalendar.Calendar'), 'Agenda conserva FullCalendar como motor especializado.');
foreach (['water_coordinacion', 'water_agenda', 'water_credenciales', 'water_incidencias', 'water_lista_espera', 'water_finanzas', 'water_sesion'] as $id) {
    $assert(str_contains($sources[$id] ?? '', 'window.Tabulator'), "{$id} conserva Tabulator donde aporta interacción especializada.");
}
$assert(str_contains($sources['water_cribado'] ?? '', 'data-kanban-card="1"'), 'Cribado conserva el tablero de arrastre de bloques.');
$assert(str_contains($sources['water_pool_tetris'] ?? '', 'data-kanban-card="1"'), 'Pool Tetris conserva el tablero de arrastre de alumnos.');

$poolSource = $sources['water_pool_tetris'] ?? '';
$assert(substr_count($poolSource, 'data-core-pines-modal-root="1"') >= 4, 'Pool Tetris migra alta, asignación, perfil y confirmación a CorePines.');
$assert(!str_contains($poolSource, 'toast-container'), 'Pool Tetris delega feedback al contrato global sin toast local duplicado.');

$kioskSource = (string) file_get_contents($moduleRoot . '/public/kiosco.php');
$assert(str_contains($kioskSource, 'data-feedback=') && str_contains($kioskSource, 'aria-live="polite"'), 'El kiosco público ofrece feedback accesible y autocontenido.');
$assert(!str_contains($kioskSource, 'first_name') && !str_contains($kioskSource, 'last_name'), 'El kiosco público no consulta ni renderiza identidad.');

echo "school_water_uix_v2_contract_test: OK\n";
