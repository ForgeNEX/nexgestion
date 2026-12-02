<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$view = (string) file_get_contents($baseDir . '/views/tickets.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$tagsStart = strpos($view, 'const renderTagChips=');
$tagsEnd = $tagsStart !== false ? strpos($view, 'const tm=document.getElementById', $tagsStart) : false;
$tagsBlock = ($tagsStart !== false && $tagsEnd !== false)
    ? substr($view, $tagsStart, $tagsEnd - $tagsStart)
    : '';

$assert(!str_contains($view, 'id="ticket-tags-popover"'), 'El listado de Tickets no conserva el popover local de etiquetas.');
$assert(!str_contains($view, 'ticket-tags-popover-list'), 'El listado de Tickets no conserva la lista local del popover.');
$assert(str_contains($view, 'openTicketTagsPicker'), 'El listado declara apertura propia hacia la primitive.');
$assert(str_contains($view, 'window.CorePines.openAssignmentPicker({'), 'El listado usa AssignmentPicker para etiquetas.');
$assert(str_contains($view, "title:'Etiquetas del ticket'"), 'El título del selector lo declara Tickets.');
$assert(str_contains($view, "emptyMessage:'No hay etiquetas disponibles.'"), 'El listado declara estado vacío para catálogos sin etiquetas.');
$assert(str_contains($view, 'closeOnToggle:false'), 'El listado conserva alternancia múltiple sin reabrir.');
$assert(str_contains($view, "postAction('assign_tag'") && str_contains($view, "postAction('unassign_tag'"), 'Las mutaciones existentes de etiquetas se conservan.');
$assert(str_contains($view, 'normalizeTagColor'), 'Los colores de etiquetas se normalizan antes de llegar a estilos inline.');
$assert($tagsBlock !== '' && !str_contains($tagsBlock, 'tagsPopover') && !str_contains($tagsBlock, 'renderTagsPopover'), 'El bloque de etiquetas no depende del estado local del popover eliminado.');
$assert($tagsBlock !== '' && !str_contains($tagsBlock, 'row.innerHTML'), 'El selector de etiquetas no interpola nombres como HTML.');
$assert($tagsBlock !== '' && str_contains($tagsBlock, "label.textContent=String(tag.name"), 'Los chips proyectan el nombre de etiqueta como texto.');
$assert(!str_contains($view, 'currentTagsPopover'), 'El cierre global no referencia el popover eliminado.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
