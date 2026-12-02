<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$pines = (string) file_get_contents($root . '/assets/js/core-pines.js');
$css = (string) file_get_contents($root . '/assets/css/core-pines.css');
$theme = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$clients = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$prospects = (string) file_get_contents($root . '/views/prospectos.php');
$tasks = (string) file_get_contents($root . '/views/tareas.php');
$tickets = (string) file_get_contents($root . '/views/tickets.php');
$ticketDetail = (string) file_get_contents($root . '/views/tickets_view.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($pines, 'openAssignmentPicker: openAssignmentPicker')
        && str_contains($pines, 'closeAssignmentPicker: closeAssignmentPicker'),
    'CorePines publica el selector de asignación como primitive reutilizable.'
);
$assert(
    str_contains($pines, 'ASSIGNMENT_PICKER_ROOT_ID')
        && str_contains($pines, 'assignmentPickerReturnFocus')
        && str_contains($pines, 'isSafeAssignmentPickerColor'),
    'El runtime centraliza portal, retorno de foco y validación de color.'
);
$assert(
    str_contains($pines, 'event.key === "ArrowDown"')
        && str_contains($pines, 'if (closeAssignmentPicker())'),
    'El selector cubre navegación por teclado y Escape sin cerrar un modal subyacente.'
);
$assert(
    str_contains($css, '.core-pines-assignment-picker__item')
        && str_contains($css, '.core-pines-assignment-picker__item:focus-visible'),
    'La piel y foco visible del selector pertenecen a CorePines.'
);
$assert(
    str_contains($theme, 'html[data-ds-v2="1"] .core-pines-assignment-picker')
        && str_contains($theme, '.core-pines-assignment-picker__panel'),
    'Theme V2 inyecta tokens también en el portal del selector.'
);
$assert(
    str_contains($clients, 'CorePines?.openAssignmentPicker')
        && str_contains($clients, "postClientAction('assign_tag'")
        && str_contains($clients, "postClientAction('remove_tag'")
        && !str_contains($clients, 'clients-tag-assign-popover'),
    'Clientes delega la interacción y conserva los endpoints de etiquetas del dominio.'
);
$assert(
    str_contains($prospects, 'CorePines?.openAssignmentPicker')
        && str_contains($prospects, "postProspectAction('assign_label'")
        && str_contains($prospects, "postProspectAction('remove_label'")
        && !str_contains($prospects, 'prospects-tag-assign-popover'),
    'Prospectos delega la interacción y conserva los endpoints de etiquetas del dominio.'
);
$assert(
    str_contains($tasks, 'window.CorePines.openAssignmentPicker({')
        && str_contains($tasks, "postTaskLabelAction('assign_label'")
        && str_contains($tasks, "postTaskLabelAction('unassign_label'")
        && !str_contains($tasks, 'id="task-labels-assign-popover"'),
    'Tareas delega etiquetas por fila y conserva endpoints del dominio.'
);
$assert(
    str_contains($tickets, 'window.CorePines.openAssignmentPicker({')
        && str_contains($tickets, "postAction('assign_tag'")
        && str_contains($tickets, "postAction('unassign_tag'")
        && !str_contains($tickets, 'id="ticket-tags-popover"'),
    'Tickets listado delega etiquetas por fila y conserva endpoints del dominio.'
);
$assert(
    str_contains($ticketDetail, 'window.CorePines.openAssignmentPicker({')
        && str_contains($ticketDetail, "postAction('assign_tag'")
        && str_contains($ticketDetail, "postAction('unassign_tag'")
        && !str_contains($ticketDetail, 'id="ticket-detail-tags-popover"'),
    'Tickets detalle delega etiquetas de ficha y conserva endpoints del dominio.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
