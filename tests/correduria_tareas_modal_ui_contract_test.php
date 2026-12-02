<?php

declare(strict_types=1);

$source = (string) file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_tareas.php');
$list = (string) file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/tareas.php');
$action = (string) file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/task_save.php');
$failures = [];

$expectedPrimitives = [
    "ui_field_classes('text', 'sm')" => 3,
    "ui_field_classes('textarea', 'sm')" => 1,
    "ui_field_classes('select', 'sm')" => 6,
    "ui_button_classes('danger', 'sm')" => 1,
    "ui_button_classes('secondary', 'sm')" => 1,
    "ui_button_classes('primary', 'sm')" => 1,
];
foreach ($expectedPrimitives as $primitive => $expected) {
    $actual = substr_count($source, $primitive);
    if ($actual !== $expected) $failures[] = "{$primitive}: {$actual} usos, se esperaban {$expected}.";
}

$fields = [
    'title', 'description', 'task_type', 'priority', 'status',
    'due_date', 'due_time', 'recurrence', 'assigned_to', 'client_id',
];
foreach ($fields as $field) {
    if (!preg_match('/(?:name="' . preg_quote($field, '/') . '"|name="' . preg_quote($field, '/') . '"[^>]*class="cs-task-input \\<\\?=)/', $source)) {
        $failures[] = "Falta el campo {$field} dentro del formulario compartido.";
    }
}

foreach ([
    'name="task_type" data-core-select',
    'name="priority" data-core-select',
    'name="status" data-core-select',
    'name="recurrence" data-core-select',
    'name="assigned_to" data-core-select data-core-select-search="true"',
    'name="client_id" data-core-select data-core-select-search="true"',
    'window.CoreSelect.setValue(el, el.value)',
    "trigger.setAttribute('aria-invalid', 'true')",
    "trigger.classList.add('border-red-400', 'ring-2', 'ring-red-100')",
    "trigger.classList.remove('border-red-400', 'ring-2', 'ring-red-100')",
    "var ACTION = function (a) { return 'router.php?view=correduria_calendario&action=' + a; }",
    "csPost(ACTION('task_save'), new FormData(e.target)",
    'id="cs-task-delete-btn" class="hidden <?= htmlspecialchars(ui_button_classes(\'danger\', \'sm\'), ENT_QUOTES) ?>"',
    'data-cs-task-close class="<?= htmlspecialchars(ui_button_classes(\'secondary\', \'sm\'), ENT_QUOTES) ?>"',
    'type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'sm\'), ENT_QUOTES) ?>"',
    "csPost(ACTION('task_delete'), { id: id }",
    "csReload(region())",
] as $contract) {
    if (!str_contains($source, $contract)) $failures[] = "Falta el contrato CoreSelect/modal: {$contract}";
}

foreach ([
    "['id']", "\$_POST['assigned_to']", "\$_POST['client_id']", "'due_date'", "'due_time'",
    "'task_type'", "'priority'", "'status'", "'recurrence'", "'errors' => \$errors",
] as $contract) {
    if (!str_contains($action, $contract)) $failures[] = "task_save no conserva contrato esperado: {$contract}";
}

foreach (['cs-task-bulk-status', 'cs-task-bulk-priority', 'cs-task-bulk-assign'] as $id) {
    if (!preg_match('/<select id="' . preg_quote($id, '/') . '" data-core-select[^>]*ui_field_classes\(\x27select\x27, \x27sm\x27, \x27auto\x27\)/', $list)) {
        $failures[] = "La acción masiva {$id} debe declarar CoreSelect y select/sm/auto.";
    }
}
if (!str_contains($list, "window.CoreSelect.setValue(e.target, '')")) {
    $failures[] = 'La acción masiva no resincroniza el trigger tras limpiar el select fuente.';
}
if (!preg_match('/<input type="date" name="d".{0,250}ui_field_classes\(\x27text\x27, \x27sm\x27, \x27auto\x27\)/s', $list)) {
    $failures[] = 'El filtro de fecha del listado debe conservar name/type y adoptar text/sm/auto.';
}

if (str_contains($source, 'cs-task-input w-full rounded-lg border')) {
    $failures[] = 'El modal conserva controles sin la primitiva oficial ui_field_classes().';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: los diez campos del modal usan la variante oficial y conservan CoreSelect, payload, validación y acción.\n";
