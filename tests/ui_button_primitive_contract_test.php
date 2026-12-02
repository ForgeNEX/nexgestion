<?php

declare(strict_types=1);

/**
 * CONTRATO DE LA PRIMITIVA DE BOTÓN.
 *
 * Comprueba lo que cada variante y cada tamaño DECLARAN, no cómo están escritos
 * por dentro:
 *
 *   - la escala de altura tiene DOS peldaños y sólo dos: 40 px (`md`, la altura
 *     de control del CRM) y 32 px (`sm`, la fila densa);
 *   - `primary` pinta fondo, texto y borde con los tokens
 *     `--ds-component-button-primary-*`, y cada uno lleva un segundo escalón de
 *     respaldo porque `--ds-*` sólo existe con Theme V2 activo;
 *   - un botón de icono conserva la altura de su tamaño y se vuelve cuadrado;
 *   - una variante desconocida cae a `secondary` (la discreta) y un tamaño
 *     desconocido cae a `md`, sin romper;
 *   - ninguna cadena usa un matiz de la paleta de Tailwind ni `bg-tertiary`;
 *   - todas las utilidades con valor arbitrario existen en `compiled.css`.
 *
 * Esta última es la comprobación importante: Tailwind 4 extrae leyendo el TEXTO
 * del fichero, así que una clase compuesta por interpolación deja el botón sin
 * piel SIN NINGÚN error visible.
 */

require_once dirname(__DIR__) . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$variants = ['primary', 'secondary', 'danger', 'ghost'];
$sizes = ['sm', 'md'];

/* -------------------------------------------------------------------------
 * 1. La escala de altura: dos peldaños, y los que dice.
 * ---------------------------------------------------------------------- */

$heights = ui_button_heights();

$assert(
    $heights === ['sm' => 32, 'md' => 40],
    'La escala declara exactamente dos alturas: sm=32px y md=40px (' . json_encode($heights) . ').'
);

// `h-8` y `h-10` son la traducción a Tailwind de esos 32 y 40 px: la escala de
// espaciado de la 4 vale 0.25rem, así que `h-N` mide N*4 px.
$heightClass = [];
foreach ($sizes as $size) {
    preg_match('/\bh-(\d+)\b/', ui_button_classes('primary', $size), $match);
    $heightClass[$size] = isset($match[1]) ? ((int) $match[1]) * 4 : 0;
}
$assert(
    $heightClass === $heights,
    'La clase de altura de cada tamaño vale lo que declara ui_button_heights() (' . json_encode($heightClass) . ').'
);

$assert(
    count($heights) === 2,
    'La escala no se ha ensanchado: sigue teniendo dos tamaños (' . count($heights) . ').'
);

/* -------------------------------------------------------------------------
 * 2. Geometría: cada tamaño declara altura y relleno horizontal, y sólo uno.
 * ---------------------------------------------------------------------- */

foreach ($sizes as $size) {
    $classes = ui_button_classes('primary', $size);
    $assert(
        preg_match_all('/\bh-\d+\b/', $classes) === 1,
        "{$size}: declara UNA sola altura."
    );
    $assert(
        preg_match_all('/\bpx-\d+\b/', $classes) === 1,
        "{$size}: declara UN solo relleno horizontal."
    );
    $assert(
        !preg_match('/\bpy-[\d.]+\b/', $classes),
        "{$size}: la altura la fija `h-*`, no un relleno vertical que la deje al azar."
    );
    $assert(
        str_contains($classes, 'ui-btn') && str_contains($classes, 'items-center') && str_contains($classes, 'justify-center'),
        "{$size}: el contenido va centrado en la caja."
    );
    // El DISPLAY no es una utilidad, y no por gusto: en el CSS compilado la
    // utilidad que oculta se emite ANTES que la de caja en línea flexible, con
    // la misma especificidad, así que un botón con `hidden` quedaba SIEMPRE
    // VISIBLE. `ui-btn` vive en `@layer components`, una capa anterior a las
    // utilidades, y por eso cualquier utilidad de display del consumidor manda.
    // Lo comprueba resolviendo la cascada `tests/ui_button_hidden_cascade_test.php`.
    $assert(
        !in_array('inline-flex', explode(' ', $classes), true),
        "{$size}: el display sale de la clase de componente, no de una utilidad que pierde contra `hidden`."
    );
    $assert(
        str_contains($classes, 'rounded-[var(--ds-component-button-primary-radius,6px)]'),
        "{$size}: el radio sale del token del tema."
    );
}

/* -------------------------------------------------------------------------
 * 3. Botón de icono: mismo alto, cuadrado, sin relleno horizontal.
 * ---------------------------------------------------------------------- */

foreach ($sizes as $size) {
    $icon = ui_button_classes('primary', $size, true);
    $text = ui_button_classes('primary', $size, false);
    preg_match('/\bh-(\d+)\b/', $icon, $h);
    preg_match('/\bw-(\d+)\b/', $icon, $w);
    $assert(
        isset($h[1], $w[1]) && $h[1] === $w[1],
        "icon/{$size}: es cuadrado (h-{$h[1]} / w-" . ($w[1] ?? '?') . ')'
    );
    $assert(
        ((int) ($h[1] ?? 0)) * 4 === $heights[$size],
        "icon/{$size}: conserva la altura del tamaño, así que queda a ras del botón de texto de al lado."
    );
    $assert(
        !preg_match('/\bpx-\d+\b/', $icon),
        "icon/{$size}: sin relleno horizontal; el cuadrado lo fija el ancho."
    );
    $assert(
        $icon !== $text,
        "icon/{$size}: la variante de icono no es la de texto."
    );
}

/* -------------------------------------------------------------------------
 * 4. La variante primaria pinta con los tokens de botón del tema.
 * ---------------------------------------------------------------------- */

$primary = ui_button_classes('primary', 'md');

foreach ([
    ['fondo', 'bg-[var(--ds-component-button-primary-background,'],
    ['texto', 'text-[var(--ds-component-button-primary-content,'],
    ['borde', 'border-[var(--ds-component-button-primary-border,'],
    ['hover', 'hover:bg-[var(--ds-component-button-primary-backgroundhover,'],
] as [$role, $needle]) {
    $assert(
        str_contains($primary, $needle),
        "primary: el {$role} sale del token component.button.primary del tema."
    );
}

// Doble respaldo: `--ds-*` sólo se emite con Theme V2 activo (admin.php sólo
// llama a compileThemeCss() si $theme_v2_active). Sin el segundo escalón, un
// tema legacy perdería el color que hoy pinta `bg-tertiary`.
$assert(
    str_contains($primary, 'bg-[var(--ds-component-button-primary-background,var(--color-tertiary,#FF6A00))]'),
    'primary: el fondo cae a --color-tertiary antes que a un literal, así que un tema legacy sigue mandando.'
);
$assert(
    str_contains($primary, 'border-[var(--ds-component-button-primary-border,var(--color-tertiary,#FF6A00))]'),
    'primary: el borde cae a --color-tertiary antes que a un literal.'
);

// Y esos tokens existen de verdad en el esquema de temas.
$schema = (string) file_get_contents(dirname(__DIR__) . '/src/Themes/ThemeSchema.php');
$assert(
    str_contains($schema, "'button' => [")
        && str_contains($schema, "'backgroundHover' => '{semantic.action.primary_hover}'"),
    'ThemeSchema declara component.button.primary, así que el tema puede mandar sobre el botón.'
);

/* -------------------------------------------------------------------------
 * 4 bis. Y las OTRAS TRES variantes pintan igual de bien.
 *
 * La fase 1 sólo migró la primaria y sólo comprobó la primaria. Al migrar
 * secundarios, discretos y destructivos, cada una de las tres pasa a pintar
 * cientos de controles, así que cada una necesita el mismo contrato: el color
 * sale del token del tema, con el mismo doble respaldo, y el segundo escalón
 * conserva el color que la vista pintaba a mano antes del lote.
 * ---------------------------------------------------------------------- */

$secondary = ui_button_classes('secondary', 'md');
foreach ([
    ['fondo', 'bg-[var(--ds-component-button-secondary-background,'],
    ['texto', 'text-[var(--ds-component-button-secondary-content,'],
    ['borde', 'border-[var(--ds-component-button-secondary-border,'],
    ['hover', 'hover:bg-[var(--ds-component-button-secondary-backgroundhover,'],
] as [$role, $needle]) {
    $assert(
        str_contains($secondary, $needle),
        "secondary: el {$role} sale del token component.button.secondary del tema."
    );
}
$assert(
    str_contains($secondary, 'var(--color-surface,#FFFFFF)')
        && str_contains($secondary, 'var(--color-primary,#17191C)'),
    'secondary: cae a --color-surface y --color-primary antes que a un literal, que es el par que pintaban a mano las 235 cadenas distintas del lote.'
);

$danger = ui_button_classes('danger', 'md');
foreach ([
    ['fondo', 'bg-[var(--ds-component-button-danger-background,'],
    ['texto', 'text-[var(--ds-component-button-danger-content,'],
    ['borde', 'border-[var(--ds-component-button-danger-border,'],
] as [$role, $needle]) {
    $assert(
        str_contains($danger, $needle),
        "danger: el {$role} sale del token component.button.danger del tema."
    );
}
$assert(
    str_contains($danger, 'var(--ds-semantic-action-destructive,#B42318)'),
    'danger: cae al token semántico de acción destructiva antes que a un literal.'
);

$ghost = ui_button_classes('ghost', 'md');
$assert(
    str_contains($ghost, 'bg-transparent') && str_contains($ghost, 'border-transparent'),
    'ghost: no pinta fondo ni borde en reposo; por eso es la variante discreta.'
);
$assert(
    str_contains($ghost, 'text-[var(--ds-semantic-content-secondary,')
        && str_contains($ghost, 'hover:text-[var(--ds-semantic-content-primary,'),
    'ghost: el contenido sale del token semántico y el hover lo levanta, que es exactamente el par `text-secondary hover:text-primary` que se escribía a mano.'
);

$assert(
    str_contains($schema, "'secondary' => [")
        && str_contains($schema, "'danger' => [")
        && str_contains($schema, "'background' => '{semantic.action.destructive}'"),
    'ThemeSchema declara component.button.secondary y component.button.danger, así que el tema manda también sobre las variantes nuevas.'
);

/* -------------------------------------------------------------------------
 * 4 ter. Las cuatro variantes son LAS MISMAS que declara CoreAction.
 *
 * Mientras existan los dos caminos, el mínimo exigible es que no describan
 * vocabularios distintos: si alguien añade una quinta variante en un lado y no
 * en el otro, esta prueba lo dice antes de que se note en pantalla.
 * ---------------------------------------------------------------------- */

$coreAction = (string) file_get_contents(dirname(__DIR__) . '/views/partials/core_action.php');
preg_match('/in_array\(\\$variantCandidate, \\[([^\\]]*)\\]/', $coreAction, $coreVariants);
$declaredByCoreAction = [];
if (isset($coreVariants[1])) {
    preg_match_all("/'([a-z]+)'/", $coreVariants[1], $names);
    $declaredByCoreAction = $names[1] ?? [];
}
sort($declaredByCoreAction);
$declaredByPrimitive = array_keys(ui_button_variant_classes());
sort($declaredByPrimitive);
$assert(
    $declaredByCoreAction !== [] && $declaredByCoreAction === $declaredByPrimitive,
    'CoreAction y ui_button_classes() declaran EXACTAMENTE las mismas variantes ('
        . implode(', ', $declaredByPrimitive) . ' frente a ' . implode(', ', $declaredByCoreAction) . ').'
);

/* -------------------------------------------------------------------------
 * 5. Ninguna cadena reintroduce el dialecto que este lote retira.
 * ---------------------------------------------------------------------- */

$hues = 'slate|gray|grey|zinc|neutral|stone|red|orange|amber|yellow|lime|green|'
    . 'emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';

foreach ($variants as $variant) {
    foreach ($sizes as $size) {
        foreach ([false, true] as $iconOnly) {
            $classes = ui_button_classes($variant, $size, $iconOnly);
            $assert(
                !preg_match('#\b(?:bg|text|border)-(?:' . $hues . ')-\d{2,3}\b#', $classes),
                "{$variant}/{$size}: no usa ningún matiz de la paleta de Tailwind."
            );
            $assert(
                !preg_match('#\bbg-tertiary\b#', $classes),
                "{$variant}/{$size}: no usa `bg-tertiary`, que es lo que la guarda prohíbe escribir a mano."
            );
            $assert(
                !str_contains($classes, "'") && !str_contains($classes, '"'),
                "{$variant}/{$size}: la cadena no lleva comillas, así que se puede emitir dentro de una cadena de JavaScript."
            );
        }
    }
}

/* -------------------------------------------------------------------------
 * 6. Las cuatro variantes se distinguen entre sí.
 * ---------------------------------------------------------------------- */

$backgrounds = [];
foreach ($variants as $variant) {
    preg_match('/(?<!hover:)\bbg-[^\s]+/', ui_button_classes($variant, 'md'), $match);
    $backgrounds[$variant] = $match[0] ?? '';
}
$assert(
    count(array_unique($backgrounds)) === count($variants),
    'Cada variante pinta un fondo distinto (' . count(array_unique($backgrounds)) . '/' . count($variants) . ').'
);

/* -------------------------------------------------------------------------
 * 7. Lo desconocido cae a algo seguro y no rompe.
 * ---------------------------------------------------------------------- */

$assert(
    ui_button_classes('no-existe', 'md') === ui_button_classes('secondary', 'md'),
    'Una variante desconocida cae a `secondary`: un valor mal escrito no puede convertir un botón cualquiera en la acción principal.'
);
$assert(
    ui_button_classes('primary', 'no-existe') === ui_button_classes('primary', 'md'),
    'Un tamaño desconocido cae a `md`.'
);
$assert(
    ui_button_classes('PRIMARY', 'MD') === ui_button_classes('primary', 'md'),
    'La variante y el tamaño no distinguen mayúsculas.'
);
$assert(
    ui_button_classes() === ui_button_classes('primary', 'md', false),
    'La llamada sin argumentos devuelve el botón primario de tamaño de control.'
);
$assert(
    ui_button_variant('lo-que-sea') === 'secondary' && ui_button_size('lo-que-sea') === 'md',
    'Los normalizadores caen donde dice el contrato.'
);
$assert(
    trim(ui_button_classes('ghost', 'sm', true)) !== '' && !str_contains(ui_button_classes('ghost', 'sm', true), '  '),
    'Ninguna combinación devuelve una cadena vacía ni con dobles espacios.'
);

/* -------------------------------------------------------------------------
 * 8. Las clases existen de verdad en el CSS compilado.
 *
 * `label-mono` NO es una utilidad de Tailwind: se define en el <style> de
 * admin.php, igual que ya ocurría con `ui_badge_classes()`. Se comprueba allí.
 * ---------------------------------------------------------------------- */

$compiled = (string) @file_get_contents(dirname(__DIR__) . '/assets/css/compiled.css');
$assert($compiled !== '', 'assets/css/compiled.css existe (npm run css:build).');

if ($compiled !== '') {
    $missing = [];
    foreach ($variants as $variant) {
        foreach ($sizes as $size) {
            foreach ([false, true] as $iconOnly) {
                foreach (explode(' ', ui_button_classes($variant, $size, $iconOnly)) as $class) {
                    if ($class === '' || $class === 'label-mono') {
                        continue;
                    }
                    $escaped = preg_replace('/([\[\]().,#:\'\/])/', '\\\\$1', $class);
                    if (!str_contains($compiled, (string) $escaped)) {
                        $missing[] = $class;
                    }
                }
            }
        }
    }
    $missing = array_values(array_unique($missing));
    $assert(
        $missing === [],
        'Todas las utilidades de la primitiva están en compiled.css.'
            . ($missing === [] ? '' : ' Faltan: ' . implode(', ', $missing))
    );
}

$admin = (string) @file_get_contents(dirname(__DIR__) . '/admin.php');
$assert(
    str_contains($admin, '.label-mono {'),
    'admin.php sigue definiendo `.label-mono`, que es la tipografía del tamaño `sm` y no la genera Tailwind.'
);

echo PHP_EOL . ($failures === 0
    ? 'OK: la primitiva de botón cumple lo que declara.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
