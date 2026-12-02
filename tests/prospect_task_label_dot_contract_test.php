<?php

declare(strict_types=1);

/**
 * CONTRATO: insignia de identidad para `prospect_labels` / `task_labels`.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * Estas dos tablas guardan un color hexadecimal QUE ELIGE EL USUARIO —hay un
 * `<input type="color">` en `views/prospectos_etiquetas.php` y en el modal de
 * etiquetas de `views/tareas.php`— y hasta este lote las tres vistas que las
 * pintan (`views/prospectos.php`, `views/prospectos_etiquetas.php`,
 * `views/tareas.php`) lo escribían crudo en `style="background-color: …"`.
 * Resultado: píldoras de saturación máxima con texto blanco en negrita, el
 * "cuarto dialecto" documentado en `tests/ui_badge_handwritten_guard_test.php`.
 *
 * La corrección NO mapea el color al tono semántico más cercano
 * (`ui_badge_classes()`): eso borraría la elección del usuario si dos
 * etiquetas con colores distintos cayeran en el mismo tono. En su lugar,
 * confina el color a la marca más pequeña —el punto— con
 * `ui_label_dot_classes()` / `ui_label_dot_style()` (helpers.php), que fijan
 * SÓLO la propiedad CSS personalizada `--ui-label-dot-color`, ya validada, y
 * nunca `background-color`/`color` sueltos.
 *
 * Esta prueba cubre lo que pide la tarea y que la guarda (Forma C) no cubre:
 *
 *   1. Un color inválido o vacío que venga de datos no rompe ni pinta nada
 *      raro (cae al valor por defecto, y el resultado sigue siendo un
 *      hexadecimal de 6 dígitos seguro para un atributo `style`).
 *   2. El marcado que genera el JS al filtrar/quitar etiquetas de prospecto
 *      coincide con lo que genera PHP: mismos atributos `data-*`, mismas
 *      clases de estado seleccionado.
 *   3. Las tres vistas reutilizan la primitiva en vez de reinventarla.
 */

require_once dirname(__DIR__) . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. `ui_label_color()`: un valor de datos inválido o vacío no rompe ni
 *    "pinta nada raro" — siempre cae a un hexadecimal de 6 dígitos seguro.
 * ---------------------------------------------------------------------- */

$hexPattern = '/^#[0-9A-F]{6}$/';

$invalidInputs = [
    'vacío' => '',
    'null' => null,
    'espacios' => '   ',
    'sin almohadilla' => '3B82F6',
    'corto (3 dígitos)' => '#FFF',
    'con inyección de atributo' => '#3B82F6; background:url(javascript:alert(1))',
    'con etiqueta HTML' => '<img src=x onerror=alert(1)>',
    'con comillas' => '#3B82F6"><script>alert(1)</script>',
    'no hexadecimal' => '#GGGGGG',
];

foreach ($invalidInputs as $label => $input) {
    $result = ui_label_color($input);
    $assert(
        preg_match($hexPattern, $result) === 1,
        "ui_label_color() con entrada [{$label}] cae a un hexadecimal seguro ({$result})."
    );
}

$assert(
    ui_label_color('#3b82f6') === '#3B82F6',
    'ui_label_color() normaliza un hexadecimal válido en minúsculas a mayúsculas, sin tocarlo de más.'
);
$assert(
    ui_label_color(null, '#2563EB') === '#2563EB',
    'ui_label_color() respeta el valor por defecto que le pasa el sitio (tareas usa #2563EB).'
);
$assert(
    ui_label_color(null, 'no-es-un-hex') === '#3B82F6',
    'ui_label_color() no confía ni en su propio parámetro por defecto: si viene corrupto, cae al azul base.'
);

/* -------------------------------------------------------------------------
 * 2. `ui_label_dot_style()`: nunca escribe `background-color`/`color`
 *    sueltos, sólo la propiedad personalizada, y con un valor ya validado.
 * ---------------------------------------------------------------------- */

foreach ($invalidInputs as $label => $input) {
    $style = ui_label_dot_style($input);
    $assert(
        preg_match('/^--ui-label-dot-color:#[0-9A-F]{6};$/', $style) === 1,
        "ui_label_dot_style() con entrada [{$label}] produce SÓLO la propiedad personalizada, validada ({$style})."
    );
    $assert(
        !str_contains($style, 'background-color')
            && !str_contains($style, 'javascript:')
            && !str_contains($style, '<')
            && !str_contains($style, '"'),
        "ui_label_dot_style() con entrada [{$label}] no deja pasar nada del valor crudo de entrada."
    );
}

/* -------------------------------------------------------------------------
 * 3. `ui_label_dot_classes()`: la forma es la del punto de identidad —sin
 *    relleno propio, con un anillo fijo para que un color pálido de usuario
 *    (amarillo claro, blanco) siga siendo visible sobre el panel.
 * ---------------------------------------------------------------------- */

foreach (['xs', 'sm', 'md', 'lg'] as $size) {
    $classes = ui_label_dot_classes($size);
    $assert(
        !preg_match('/(?<!before:)\bbg-\[/', $classes),
        "ui_label_dot_classes('{$size}'): no pinta ningún fondo propio fuera del punto."
    );
    $assert(
        str_contains($classes, "before:bg-[var(--ui-label-dot-color,"),
        "ui_label_dot_classes('{$size}'): el punto lee la propiedad personalizada de identidad."
    );
    $assert(
        str_contains($classes, 'before:shadow-['),
        "ui_label_dot_classes('{$size}'): el punto lleva un anillo fijo para seguir siendo visible con un color pálido."
    );
    $assert(
        str_contains($classes, 'text-[var(--ds-semantic-content-primary,'),
        "ui_label_dot_classes('{$size}'): el texto es casi negro, no el color de la etiqueta."
    );
}

/* -------------------------------------------------------------------------
 * 4. `ui_render_label_dot()`: escapa el nombre y valida el color.
 * ---------------------------------------------------------------------- */

$hostileName = '</span><img src=x onerror=alert(1)>&"\'';
$rendered = ui_render_label_dot($hostileName, '<script>evil</script>');
$assert(
    !str_contains($rendered, '<img') && str_contains($rendered, '&lt;img'),
    'ui_render_label_dot() escapa un nombre de etiqueta hostil.'
);
$assert(
    preg_match('/style="--ui-label-dot-color:#[0-9A-F]{6};"/', $rendered) === 1,
    'ui_render_label_dot() sólo escribe la propiedad personalizada, validada, en el atributo style.'
);
$assert(
    str_starts_with($rendered, '<span class="') && str_ends_with($rendered, '</span>'),
    'ui_render_label_dot() devuelve un span, igual que ui_render_badge().'
);

/* -------------------------------------------------------------------------
 * 5. Las tres vistas migradas reutilizan la primitiva, no la reinventan.
 * ---------------------------------------------------------------------- */

$root = dirname(__DIR__);
$views = [
    'views/prospectos.php' => (string) file_get_contents($root . '/views/prospectos.php'),
    'views/prospectos_etiquetas.php' => (string) file_get_contents($root . '/views/prospectos_etiquetas.php'),
    'views/tareas.php' => (string) file_get_contents($root . '/views/tareas.php'),
];

foreach ($views as $relative => $source) {
    $assert(
        $source !== '' && (str_contains($source, 'ui_label_dot_classes(') || str_contains($source, 'ui_render_label_dot(')),
        "{$relative} pinta las etiquetas de identidad con la primitiva compartida."
    );
    $assert(
        !preg_match('#style="\s*(?:background-color|color)\s*:\s*<\?php\s+echo\b#i', $source),
        "{$relative} ya no escribe el color de una etiqueta en un atributo style."
    );
}

/* -------------------------------------------------------------------------
 * 6. Servidor y cliente dicen lo mismo: el JS que pinta el estado
 *    "seleccionado" de un filtro de etiqueta usa clases que existen y que
 *    tienen sentido contra el nuevo fondo neutro del chip (no el blanco
 *    saturado de antes).
 * ---------------------------------------------------------------------- */

$prospectosView = $views['views/prospectos.php'];

$assert(
    str_contains($prospectosView, "node.classList.toggle('ring-2', selectedTagFilterIds.has(id))")
        && str_contains($prospectosView, "node.classList.toggle('ring-tertiary/60', selectedTagFilterIds.has(id))"),
    'El JS de selección de filtro usa un anillo de marca, visible sobre el fondo neutro del chip nuevo.'
);
$assert(
    !str_contains($prospectosView, 'ring-white/80'),
    'El JS ya no aplica un anillo blanco: sobre el fondo neutro nuevo sería invisible (era el estado antiguo de la píldora saturada).'
);
$assert(
    str_contains($prospectosView, "document.querySelectorAll('[data-prospect-tag-filter]')")
        && str_contains($prospectosView, "document.querySelectorAll('[data-prospect-tag-remove]')"),
    'El JS sigue enganchando por los mismos atributos data-* que emite PHP: el marcado no cambió de contrato.'
);
$assert(
    preg_match('/<button[^>]*data-prospect-tag-filter="<\?php echo \(int\) \(\$rowLabel\[.id.\] \?\? 0\); \?>"[^>]*>/', $prospectosView) === 1,
    'PHP sigue emitiendo el botón de filtro con el mismo atributo data-prospect-tag-filter que lee el JS.'
);
$assert(
    preg_match('/<button[^>]*data-prospect-tag-remove="<\?php echo \(int\) \(\$rowLabel\[.assignment_id.\] \?\? 0\); \?>"[^>]*data-prospect-tag-id="<\?php echo \(int\) \(\$rowLabel\[.id.\] \?\? 0\); \?>"[^>]*>/', $prospectosView) === 1,
    'PHP sigue emitiendo el botón de quitar con los mismos atributos data-prospect-tag-remove/data-prospect-tag-id que lee el JS.'
);

echo PHP_EOL . ($failures === 0
    ? 'OK: la insignia de identidad de prospect_labels/task_labels cumple lo que declara.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
