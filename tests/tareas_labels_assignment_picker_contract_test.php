<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$view = (string) file_get_contents($baseDir . '/views/tareas.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$labelsStart = strpos($view, 'const openTaskLabelsPicker =');
$labelsEnd = $labelsStart !== false ? strpos($view, 'const fillViewPanel =', $labelsStart) : false;
$labelsBlock = ($labelsStart !== false && $labelsEnd !== false)
    ? substr($view, $labelsStart, $labelsEnd - $labelsStart)
    : '';

$assert(!str_contains($view, 'id="task-labels-assign-popover"'), 'Tareas no conserva el popover local de etiquetas.');
$assert(!str_contains($view, 'task-labels-assign-list'), 'Tareas no conserva la lista local del popover.');
$assert(str_contains($view, 'openTaskLabelsPicker'), 'Tareas declara apertura propia hacia la primitive.');
$assert(str_contains($view, 'window.CorePines.openAssignmentPicker({'), 'Tareas usa AssignmentPicker para etiquetas.');
$assert(str_contains($view, "title: 'Etiquetas de la tarea'"), 'El título del selector lo declara Tareas.');
$assert(str_contains($view, "emptyMessage: 'No hay etiquetas disponibles.'"), 'Tareas declara estado vacío para catálogos sin etiquetas.');
$assert(str_contains($view, 'closeOnToggle: false'), 'Tareas conserva alternancia múltiple sin reabrir por contrato de primitive.');
$assert(str_contains($view, "postTaskLabelAction('assign_label'") && str_contains($view, "postTaskLabelAction('unassign_label'"), 'Las mutaciones existentes de etiquetas se conservan.');
$assert(str_contains($view, 'normalizeTaskLabelColor'), 'Los colores de etiquetas se normalizan antes de llegar al selector.');
$assert($labelsBlock !== '' && !str_contains($labelsBlock, 'labelsAssignPopover') && !str_contains($labelsBlock, 'renderLabelsAssignList'), 'El bloque de etiquetas no depende del estado local del popover eliminado.');
$assert($labelsBlock !== '' && !str_contains($labelsBlock, 'row.innerHTML'), 'El selector de etiquetas no interpola nombres como HTML.');
$assert($labelsBlock !== '' && str_contains($labelsBlock, "label: String(label.name || 'Etiqueta')"), 'Los nombres de etiqueta llegan al primitive como texto.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
