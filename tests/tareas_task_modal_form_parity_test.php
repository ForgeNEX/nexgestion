<?php

declare(strict_types=1);

/**
 * EL FORMULARIO DE NUEVA TAREA SIGUE ENVIANDO LO MISMO.
 *
 * ---------------------------------------------------------------------------
 * POR QUE EXISTE
 * ---------------------------------------------------------------------------
 * El campo de formulario es la superficie mas facil de romper del proyecto: si
 * una migracion de piel toca un `name`, el formulario deja de enviar lo que
 * enviaba y NADIE lo nota hasta que un usuario pierde un dato. Y no es solo el
 * `name`: `id` sostiene la etiqueta accesible y todo el JavaScript que
 * selecciona por identificador; `multiple`, `size`, `list`, `required` y
 * `type` deciden que se envia y como; `data-core-select`, `data-core-datepicker`
 * y los `hx-*` son los ganchos de los que cuelgan CoreSelect, el calendario y
 * HTMX; y el ORDEN DEL DOM es el orden de tabulacion.
 *
 * Esta prueba fija la FIRMA FUNCIONAL COMPLETA del formulario: por cada
 * control, en orden de DOM, su etiqueta y todos los atributos que deciden
 * comportamiento -mas la lista de `value` de cada `option` con su marca de
 * seleccionado-. Deliberadamente NO incluye `class`: la piel es justo lo que
 * el lote cambia, y una prueba que la fijara impediria migrar.
 *
 * ---------------------------------------------------------------------------
 * DE DONDE SALE EL CANON
 * ---------------------------------------------------------------------------
 * Del arbol EN HEAD, antes de tocar una sola clase, renderizando el modal real
 * con la misma fixture que usan las pruebas de navegador. Despues de migrar el
 * piloto la firma volvio a extraerse y salio identica: cero diferencias. Ese
 * volcado es el que esta escrito abajo.
 *
 * QUE SE HACE SI ESTA PRUEBA FALLA. Si el cambio era intencionado -se anade un
 * campo, se retira otro-, se actualiza el canon EN EL MISMO COMMIT que lo
 * provoca y se explica ahi. Si no lo era, es un dano funcional y hay que
 * deshacerlo.
 *
 * ---------------------------------------------------------------------------
 * QUE NO PUEDE VER
 * ---------------------------------------------------------------------------
 * Los campos que el JavaScript del modal crea en ejecucion -las opciones que
 * CoreSelect duplica, las etiquetas nuevas que se anaden sin recargar-. Esta
 * prueba mira el marcado que el servidor emite, que es el unico que una
 * migracion de piel puede romper.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$fixture = $baseDir . '/tests/fixtures/tareas_task_modal_render.php';
$assert(is_file($fixture), 'La fixture del modal de nueva tarea existe.');

$fragment = (string) shell_exec('php ' . escapeshellarg($fixture) . ' "" con-grupos');
$assert($fragment !== '', 'La fixture renderiza el modal real de views/tareas.php.');

$document = new DOMDocument();
libxml_use_internal_errors(true);
$document->loadHTML(
    '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $fragment . '</body></html>',
    LIBXML_NOERROR | LIBXML_NOWARNING
);
libxml_clear_errors();
$xpath = new DOMXPath($document);

$form = $xpath->query('//form[@id="task-modal-form"]')->item(0);
$assert($form instanceof DOMElement, 'El formulario `#task-modal-form` sigue en su sitio.');
if (!$form instanceof DOMElement) {
    echo 'Failures: ' . $failures . PHP_EOL;
    exit(1);
}

/** Atributos que deciden QUE se envia y COMO se comporta. `class` no esta. */
$funcionales = [
    'name', 'id', 'type', 'value', 'required', 'multiple', 'size', 'rows',
    'pattern', 'min', 'max', 'step', 'accept', 'list', 'autocomplete',
    'placeholder', 'maxlength', 'disabled', 'readonly', 'checked', 'selected',
];

$firma = [];
foreach ($xpath->query('.//input|.//select|.//textarea|.//button', $form) as $element) {
    if (!$element instanceof DOMElement) {
        continue;
    }
    $row = ['<' . $element->nodeName];
    $attributes = [];
    foreach ($element->attributes as $attribute) {
        $name = $attribute->nodeName;
        if (
            in_array($name, $funcionales, true)
            || str_starts_with($name, 'data-')
            || str_starts_with($name, 'hx-')
            || str_starts_with($name, 'x-')
            || str_starts_with($name, '@')
            || str_starts_with($name, ':')
            || str_starts_with($name, 'aria-')
        ) {
            $attributes[$name] = $attribute->nodeValue;
        }
    }
    ksort($attributes);
    foreach ($attributes as $key => $value) {
        $row[] = $key . '=' . $value;
    }
    if ($element->nodeName === 'select') {
        $options = [];
        foreach ($xpath->query('./option', $element) as $option) {
            $options[] = $option->getAttribute('value') . ($option->hasAttribute('selected') ? '*' : '');
        }
        $row[] = 'options=[' . implode(',', $options) . ']';
    }
    $firma[] = implode(' ', $row);
}

/**
 * CANON extraido del arbol en HEAD, antes de migrar el piloto.
 */
$canon = <<<'FIRMA'
<input id=task-id name=id type=hidden
<input id=task-category-id name=category_id type=hidden value=0
<input id=task-title name=title required= type=text
<input id=task-description name=description type=hidden value=
<input id=task-description-json type=hidden value=
<textarea id=task-description-fallback placeholder=Describe la tarea... rows=4
<input id=task-media-id name=media_id type=hidden
<button id=task-media-pick type=button
<button id=task-media-clear type=button
<select data-core-select= data-core-select-placeholder=Tipo de tarea id=task-kind name=task_kind options=[standard,project]
<select data-core-select= data-core-select-engine=native id=task-status name=status options=[por_hacer,en_progreso,realizada]
<select data-core-select= data-core-select-placeholder=Prioridad id=task-priority name=priority options=[baja,media*,alta]
<input data-core-datepicker= data-core-datepicker-alt-format=d/m/Y H:i data-core-datepicker-compact=true data-core-datepicker-enable-time=true data-core-datepicker-placeholder=Inicio data-core-datepicker-presets=now,+1h,+1d,clear data-core-datepicker-value-format=Y-m-d\TH:i id=task-start-at name=start_at type=text
<input data-core-datepicker= data-core-datepicker-alt-format=d/m/Y H:i data-core-datepicker-compact=true data-core-datepicker-enable-time=true data-core-datepicker-placeholder=Vence data-core-datepicker-presets=+1h,+1d,+7d,clear data-core-datepicker-value-format=Y-m-d\TH:i id=task-due-at name=due_at type=text
<select data-core-select= data-core-select-placeholder=Recordatorios id=task-reminder-policy name=reminder_policy options=[inherit,custom,none]
<input id=task-reminder-windows name=reminder_windows placeholder=1d,1h,30m type=text
<input id=task-reminder-targets-search placeholder=Buscar y añadir destinatarios... type=text
<select id=task-reminder-targets multiple=multiple name=reminder_targets[] options=[assignees,creator,client_staff]
<input id=task-prospect-id name=prospect_id type=hidden
<input id=task-related-prospect-name name=related_prospect_name type=hidden
<input autocomplete=off id=task-prospect-search list=task-prospect-suggestions placeholder=Buscar o escribir lead... type=text
<input id=task-client-id name=client_id type=hidden
<input id=task-related-client-name name=related_client_name type=hidden
<input autocomplete=off id=task-client-search list=task-client-suggestions placeholder=Buscar o escribir cliente... type=text
<input id=task-label-search placeholder=Buscar y añadir etiquetas... type=text
<select id=task-label-ids multiple=multiple name=label_ids[] options=[1,2]
<button id=task-open-labels-from-task type=button
<input id=task-assignee-search placeholder=Buscar y añadir staff... type=text
<select id=task-assignee-ids multiple=multiple name=assignee_ids[] options=[1,2]
<select data-core-select= data-core-select-engine=native id=task-group-ids multiple=multiple name=group_ids[] size=4 options=[1]
<input id=task-new-labels name=new_labels type=hidden value=
<button id=task-modal-cancel type=button
<button id=task-submit-button type=submit
FIRMA;

$esperado = array_values(array_filter(explode("\n", $canon), static fn (string $l): bool => trim($l) !== ''));

$assert(
    count($firma) === count($esperado),
    'El formulario conserva sus ' . count($esperado) . ' controles (obtenidos: ' . count($firma) . ').'
);

$maximo = max(count($firma), count($esperado));
$diferencias = [];
for ($i = 0; $i < $maximo; $i++) {
    $a = $esperado[$i] ?? '(no habia control en esta posicion)';
    $b = $firma[$i] ?? '(falta el control de esta posicion)';
    if ($a !== $b) {
        $diferencias[] = '#' . ($i + 1) . PHP_EOL . '      antes: ' . $a . PHP_EOL . '      ahora: ' . $b;
    }
}

$assert(
    $diferencias === [],
    'LA FIRMA FUNCIONAL DEL FORMULARIO NO CAMBIA: mismos controles, mismos atributos, mismo orden de DOM.'
        . ($diferencias === [] ? '' : PHP_EOL . '   ' . implode(PHP_EOL . '   ', array_slice($diferencias, 0, 12))
            . (count($diferencias) > 12 ? PHP_EOL . '   ...' . (count($diferencias) - 12) . ' mas' : '')),
);

/*
 * Una prueba que solo compara puede quedar satisfecha con un formulario vacio:
 * se exige ademas que los `name` que el backend lee sigan presentes. Salen de
 * `actions/` y del `create` de tareas, no de esta prueba.
 */
$nombres = [];
foreach ($firma as $linea) {
    if (preg_match('/(?:^| )name=([^ ]+)/', $linea, $m) === 1) {
        $nombres[] = $m[1];
    }
}
foreach (['title', 'description', 'task_kind', 'status', 'priority', 'start_at', 'due_at', 'label_ids[]', 'assignee_ids[]', 'group_ids[]', 'client_id', 'prospect_id'] as $obligatorio) {
    $assert(in_array($obligatorio, $nombres, true), 'El formulario sigue enviando `' . $obligatorio . '`.');
}

echo $failures === 0
    ? 'OK: ' . count($firma) . ' controles, firma funcional identica a la de HEAD.' . PHP_EOL
    : 'Failures: ' . $failures . PHP_EOL;
exit($failures === 0 ? 0 : 1);
