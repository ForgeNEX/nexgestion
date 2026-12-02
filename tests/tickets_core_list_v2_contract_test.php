<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = (string) file_get_contents($root . '/views/tickets.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(preg_match("/new ListDefinition\\(\\s*'tickets'/", $source) === 1, 'Tickets declara una definición CoreList completa.');
$assert(str_contains($source, "contractVersion: 'v2'"), 'Tickets usa el contrato v2.');
$assert(str_contains($source, 'new ListState(') && str_contains($source, 'new ListResult('), 'Tickets separa estado y resultado.');
$assert(str_contains($source, "include __DIR__ . '/partials/core_list_complete.php';"), 'Tickets delega el chrome al compositor canónico.');
$assert(!str_contains($source, 'core_table_toolbar.php') && !str_contains($source, 'core_table_footer.php'), 'Tickets no conserva chrome manual v1.');
$assert(!str_contains($source, 'ticketsSearchTimer') && !str_contains($source, 'applyGridSort') && !str_contains($source, 'tickets-page-btn'), 'Tickets elimina búsqueda, orden y paginación locales.');
$assert(str_contains($source, 'data-bulk-ticket-action') && str_contains($source, 'tickets-bulk-select-all'), 'Tickets conserva selección y acciones masivas del dominio.');
$assert(str_contains($source, 'tickets-bulk-select-filtered') && str_contains($source, "scope:'filtered'"), 'Tickets permite actuar sobre resultados filtrados mediante el contrato de alcance.');
$assert(str_contains($source, 'data-core-list-bulk-select') && str_contains($source, 'data-core-list-bulk-total'), 'Tickets declara la selección masiva mediante atributos CoreList reutilizables.');
$assert(str_contains($source, "new ListColumn('seleccion', 'Selección'") && str_contains($source, 'configurable: false'), 'La columna de selección de Tickets es estructural y no puede ocultarse con preferencias de columnas.');
$assert(str_contains($source, 'data-ticket-tags-btn') && str_contains($source, 'data-core-hover-card="1"'), 'Tickets conserva etiquetas y Hover Card de remitentes.');
$assert(str_contains($source, 'tag_ids') && str_contains($source, 'ticket_tag_assignments'), 'El filtro de etiquetas se ejecuta en servidor.');
$assert(str_contains($source, ':q_subject') && str_contains($source, ':q_guest_name') && str_contains($source, ':q_client_name'), 'La búsqueda usa marcadores PDO portables.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
