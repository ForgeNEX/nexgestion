<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$view = (string) file_get_contents($baseDir . '/views/tickets_view.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$tagsStart = strpos($view, 'const renderTagChips = function()');
$tagsEnd = $tagsStart !== false ? strpos($view, 'renderContactActions();', $tagsStart) : false;
$tagsBlock = ($tagsStart !== false && $tagsEnd !== false)
    ? substr($view, $tagsStart, $tagsEnd - $tagsStart)
    : '';

$assert(!str_contains($view, 'id="ticket-detail-tags-popover"'), 'El detalle de Tickets no conserva el popover local de etiquetas.');
$assert(str_contains($view, 'CorePines.openAssignmentPicker({'), 'El detalle de Tickets usa AssignmentPicker para etiquetas.');
$assert(str_contains($view, "title: 'Etiquetas del ticket'"), 'El título del selector lo declara el dominio.');
$assert(str_contains($view, 'closeOnToggle: false'), 'El detalle conserva alternancia múltiple sin reabrir el selector.');
$assert(str_contains($view, "postAction('assign_tag'") && str_contains($view, "postAction('unassign_tag'"), 'Las mutaciones existentes de etiquetas se conservan.');
$assert(str_contains($view, 'normalizeTagColor'), 'Los colores de etiquetas se normalizan antes de llegar a estilos inline.');
$assert($tagsBlock !== '' && !str_contains($tagsBlock, 'innerHTML'), 'El render de chips no interpola etiquetas como HTML.');
$assert($tagsBlock !== '' && str_contains($tagsBlock, 'label.textContent = String(tag.name'), 'El nombre de etiqueta se proyecta como texto.');
$assert(!str_contains($tagsBlock, 'tagsPopover') && !str_contains($tagsBlock, 'tagsPopoverList'), 'El bloque de etiquetas no depende de nodos de popover local.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
