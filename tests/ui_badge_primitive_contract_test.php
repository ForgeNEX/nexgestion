<?php

declare(strict_types=1);

/**
 * CONTRATO DE LA PRIMITIVA DE INSIGNIA.
 *
 * Comprueba lo que cada variante DECLARA, no cómo está escrita por dentro:
 *
 *   - `dot`   no rellena, no dibuja borde y no fuerza mayúsculas; el color vive
 *             sólo en el punto (`before:bg-…`).
 *   - `soft`  usa superficie, borde y texto de estado, los tres del mismo tono.
 *   - `solid` rellena con el color de estado y escribe en blanco.
 *   - un tono desconocido cae a `neutral` sin romper, y lo mismo un estado de
 *     dominio que no está en la escala.
 *   - la firma anterior —matices de Tailwind— sigue funcionando, porque hay
 *     ~78 sitios que ya llamaban así y no se han tocado.
 *
 * Ningún color se compara contra un literal hexadecimal suelto: se exige que
 * salga de un token `--ds-semantic-*`, que es justo lo que este lote arregla.
 */

require_once dirname(__DIR__) . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$tones = ['neutral', 'info', 'success', 'warning', 'danger', 'special'];

/* -------------------------------------------------------------------------
 * 1. Variante de PUNTO: sin relleno, sin borde, color sólo en el punto.
 * ---------------------------------------------------------------------- */

foreach ($tones as $tone) {
    $classes = ui_badge_classes($tone, 'dot', 'sm');

    $assert(
        !preg_match('/(?<!before:)\bbg-\[/', $classes),
        "dot/{$tone}: no pinta ningún fondo propio."
    );
    $assert(
        !preg_match('/\bborder\b/', $classes),
        "dot/{$tone}: no dibuja borde."
    );
    $assert(
        !preg_match('/(?<!before:)\brounded-(?:xs|sm|md|lg|full)\b/', $classes),
        "dot/{$tone}: sin relleno no necesita radio, y no lo declara."
    );
    $assert(
        !str_contains($classes, 'uppercase'),
        "dot/{$tone}: no fuerza mayúsculas; el texto es el que escribe el dominio."
    );
    $assert(
        !str_contains($classes, 'label-mono'),
        "dot/{$tone}: usa la tipografía del texto, no la mono de etiqueta."
    );
    $assert(
        str_contains($classes, "before:content-['']") && str_contains($classes, 'before:rounded-full'),
        "dot/{$tone}: el punto existe y es redondo."
    );
    $assert(
        preg_match('/before:bg-\[var\(--ds-semantic-[a-z-]+/', $classes) === 1,
        "dot/{$tone}: el color del punto sale de un token del tema."
    );
    $assert(
        str_contains($classes, 'text-[var(--ds-semantic-content-primary,#101828)]'),
        "dot/{$tone}: el texto es el contenido casi negro, no el color de estado."
    );
}

// El punto de cada tono es DISTINTO: si dos tonos pintan el mismo punto, la
// insignia deja de informar.
$dots = [];
foreach ($tones as $tone) {
    preg_match('/before:bg-\[[^\]]+\]/', ui_badge_classes($tone, 'dot', 'sm'), $match);
    $dots[$tone] = $match[0] ?? '';
}
$assert(
    count(array_unique($dots)) === count($tones),
    'Cada tono pinta un punto distinto (' . count(array_unique($dots)) . '/' . count($tones) . ').'
);

/* -------------------------------------------------------------------------
 * 2. Variante SUAVE: superficie, borde y texto del mismo tono, todo por token.
 * ---------------------------------------------------------------------- */

$softTokenMap = [
    'info' => 'status-info',
    'success' => 'status-success',
    'warning' => 'status-warning',
    'danger' => 'status-danger',
    'special' => 'status-special',
];

foreach ($softTokenMap as $tone => $tokenBase) {
    $classes = ui_badge_classes($tone, 'soft', 'sm');
    $assert(
        str_contains($classes, "bg-[var(--ds-semantic-{$tokenBase}-surface,"),
        "soft/{$tone}: el fondo es la superficie de estado del tema."
    );
    $assert(
        str_contains($classes, "border-[var(--ds-semantic-{$tokenBase}-border,"),
        "soft/{$tone}: el borde es el borde de estado del tema."
    );
    $assert(
        str_contains($classes, "text-[var(--ds-semantic-{$tokenBase},"),
        "soft/{$tone}: el texto es el color de estado del tema."
    );
    $assert(
        !preg_match('/\bbg-(?:emerald|amber|red|blue|indigo|sky|slate|rose|teal|fuchsia|gray|violet|purple)-\d/', $classes),
        "soft/{$tone}: no queda ningún matiz de la paleta de Tailwind."
    );
}

$neutralSoft = ui_badge_classes('neutral', 'soft', 'sm');
$assert(
    str_contains($neutralSoft, 'bg-[var(--ds-semantic-surface-sunken,')
        && str_contains($neutralSoft, 'text-[var(--ds-semantic-content-secondary,')
        && str_contains($neutralSoft, 'border-[var(--ds-semantic-border-subtle,'),
    'soft/neutral: sin color de estado, usa superficie hundida, contenido secundario y borde sutil.'
);

/* -------------------------------------------------------------------------
 * 3. Variante SÓLIDA.
 * ---------------------------------------------------------------------- */

foreach ($tones as $tone) {
    $classes = ui_badge_classes($tone, 'solid', 'sm');
    $assert(
        preg_match('/bg-\[var\(--ds-semantic-[a-z-]+/', $classes) === 1 && str_contains($classes, 'text-white'),
        "solid/{$tone}: rellena con el color del tema y escribe en blanco."
    );
}

/* -------------------------------------------------------------------------
 * 4. Lo desconocido cae a neutro y no rompe.
 * ---------------------------------------------------------------------- */

$assert(
    ui_badge_classes('no-existe', 'dot', 'sm') === ui_badge_classes('neutral', 'dot', 'sm'),
    'Un tono desconocido cae a neutro.'
);
$assert(
    ui_badge_classes('success', 'no-existe', 'sm') === ui_badge_classes('success', 'soft', 'sm'),
    'Una variante desconocida cae a `soft`, que es la que tenían los sitios antiguos.'
);
$assert(
    ui_badge_classes('success', 'soft', 'no-existe') === ui_badge_classes('success', 'soft', 'sm'),
    'Un tamaño desconocido cae a `sm`.'
);
$assert(
    ui_badge_state_tone('tarea', 'un_paso_a_medida') === 'neutral',
    'Un estado que no está en la escala cae a neutro: es una respuesta legítima, no un hueco.'
);
$assert(
    ui_badge_state_tone('dominio_inventado', 'lo_que_sea') === 'neutral',
    'Un dominio desconocido cae a neutro.'
);
$assert(
    ui_badge_state_classes('dominio_inventado', 'lo_que_sea') === ui_badge_classes('neutral', 'dot', 'sm'),
    'ui_badge_state_classes() usa la variante de punto por defecto y cae a neutro.'
);

/* -------------------------------------------------------------------------
 * 5. Compatibilidad hacia atrás: los ~78 sitios que ya llamaban a la
 *    primitiva con matices de Tailwind siguen funcionando.
 * ---------------------------------------------------------------------- */

$legacy = [
    'slate' => 'neutral', 'gray' => 'neutral',
    'emerald' => 'success', 'teal' => 'success',
    'amber' => 'warning',
    'red' => 'danger', 'rose' => 'danger',
    'blue' => 'info', 'sky' => 'info', 'indigo' => 'info',
    'fuchsia' => 'special',
];
foreach ($legacy as $hue => $tone) {
    $assert(
        ui_badge_classes($hue, 'soft', 'sm') === ui_badge_classes($tone, 'soft', 'sm'),
        "El matiz heredado `{$hue}` resuelve al tono `{$tone}`."
    );
}
$assert(
    ui_badge_classes() === ui_badge_classes('slate', 'soft', 'sm', false),
    'La llamada sin argumentos sigue devolviendo lo mismo que antes del lote.'
);
$assert(
    str_contains(ui_badge_classes('slate', 'soft', 'sm'), 'label-mono')
        && str_contains(ui_badge_classes('slate', 'soft', 'sm'), 'uppercase')
        && str_contains(ui_badge_classes('slate', 'soft', 'sm'), 'rounded-md')
        && str_contains(ui_badge_classes('slate', 'soft', 'sm'), 'px-2 py-0.5'),
    'La geometría de `soft` no cambia: los sitios antiguos se ven igual, sólo cambia de dónde sale el color.'
);
$assert(
    str_contains(ui_badge_classes('slate', 'soft', 'sm', true), 'rounded-full'),
    'El cuarto argumento sigue pidiendo píldora completa.'
);

/* -------------------------------------------------------------------------
 * 6. La escala de estado cubre los 19 estados del dominio.
 * ---------------------------------------------------------------------- */

$expectedScale = [
    'prospecto' => [
        'nuevo' => 'neutral',
        'contactado' => 'info',
        'calificado' => 'success',
        'descartado' => 'danger',
        'convertido' => 'special',
    ],
    'ticket' => [
        'open' => 'info',
        'answered_customer' => 'warning',
        'answered_staff' => 'info',
        'closed' => 'neutral',
    ],
    'ticket_priority' => [
        'low' => 'neutral',
        'normal' => 'neutral',
        'high' => 'warning',
        'urgent' => 'danger',
    ],
    'tarea' => [
        'por_hacer' => 'neutral',
        'en_progreso' => 'info',
        'review' => 'warning',
        'realizada' => 'success',
    ],
    'cliente_insight' => [
        'overdue_task' => 'danger',
        'health_low' => 'danger',
        'due_24h' => 'warning',
        'no_contact_14d' => 'warning',
        'health_mid' => 'neutral',
        'health_high' => 'success',
    ],
];

$declaredStates = 0;
foreach ($expectedScale as $domain => $states) {
    foreach ($states as $state => $tone) {
        $declaredStates++;
        $assert(
            ui_badge_state_tone($domain, $state) === $tone,
            "Escala {$domain}.{$state} => {$tone}."
        );
    }
}
$assert($declaredStates === 23, "La escala fija los 23 estados del dominio ({$declaredStates}).");

// Un estado neutro es una respuesta legítima: se exige que la escala los tenga.
$neutralStates = 0;
foreach (ui_badge_state_scale() as $states) {
    foreach ($states as $tone) {
        if ($tone === 'neutral') {
            $neutralStates++;
        }
    }
}
$assert($neutralStates >= 4, "La escala usa el neutro de verdad ({$neutralStates} estados sin color).");

/*
 * LOS DOS TONOS DE SUPERFICIE INVERSA.
 *
 * `inverse` y `accent` no son estados del dominio -por eso la escala de estado
 * no los usa- sino la piel de una superficie oscura: el editor de documentos,
 * que pintaba sus insignias con `rgba(249,115,22,…)` y `#fdba74` escritos en
 * el `<style>` de la vista. Se exige que salgan de tokens del tema y que
 * conserven EXACTAMENTE el color que tenian, que es la condicion con la que se
 * tokenizo esa superficie.
 */
foreach (['inverse', 'accent'] as $tonoInverso) {
    $assert(ui_badge_tone($tonoInverso) === $tonoInverso, "El tono {$tonoInverso} existe en la tabla y no cae a neutral.");
    $piel = ui_badge_skin_classes($tonoInverso, 'soft');
    $assert(
        str_contains($piel, 'var(--ds-semantic-inverse-'),
        "El tono {$tonoInverso} toma su color de los tokens de la superficie inversa, no de un literal suelto."
    );
}
$assert(
    str_contains(ui_badge_skin_classes('accent', 'soft'), '#FDBA74')
        && str_contains(ui_badge_skin_classes('accent', 'soft'), 'rgba(249,115,22,0.14)'),
    'El respaldo del tono accent conserva el color exacto que el editor ya tenia: fuera del tema compilado no hay variable que resolver.'
);
$esquemaTema = (string) file_get_contents(dirname(__DIR__) . '/src/Themes/ThemeSchema.php');
$assert(
    str_contains($esquemaTema, "'inverse' => [") && str_contains($esquemaTema, "'accent_content' => '#FDBA74'"),
    'La superficie inversa esta declarada en ThemeSchema: si no, un tema publicado no podria cambiarla.'
);

// Todo tono declarado en la escala existe en la tabla de tonos.
$knownTones = array_keys(ui_badge_tone_classes());
$unknown = [];
foreach (ui_badge_state_scale() as $domain => $states) {
    foreach ($states as $state => $tone) {
        if (!in_array($tone, $knownTones, true)) {
            $unknown[] = $domain . '.' . $state . ' => ' . $tone;
        }
    }
}
$assert($unknown === [], 'Ningún estado apunta a un tono que no existe.' . ($unknown === [] ? '' : ' ' . implode(', ', $unknown)));

/* -------------------------------------------------------------------------
 * 7. ui_render_badge() sigue emitiendo un span escapado.
 * ---------------------------------------------------------------------- */

$rendered = ui_render_badge('Tarea <vencida>', 'danger', 'dot', 'sm');
$assert(
    str_starts_with($rendered, '<span class="') && str_ends_with($rendered, '</span>'),
    'ui_render_badge() sigue devolviendo un span.'
);
$assert(
    str_contains($rendered, 'Tarea &lt;vencida&gt;'),
    'ui_render_badge() sigue escapando la etiqueta.'
);
$assert(
    str_contains($rendered, 'before:bg-['),
    'ui_render_badge() con la variante de punto no necesita marcado extra: el punto es un ::before.'
);

/* -------------------------------------------------------------------------
 * 8. Las clases que emite la primitiva existen en el CSS compilado.
 *
 * Tailwind 4 extrae leyendo el fichero fuente. Si alguien vuelve a componer
 * una clase por interpolación, la utilidad deja de generarse y la insignia se
 * queda sin color SIN NINGÚN ERROR. Esta comprobación es la que lo caza.
 * ---------------------------------------------------------------------- */

$compiled = (string) @file_get_contents(dirname(__DIR__) . '/assets/css/compiled.css');
$assert($compiled !== '', 'assets/css/compiled.css existe (npm run css:build).');

if ($compiled !== '') {
    $missing = [];
    foreach ($tones as $tone) {
        foreach (['dot', 'soft', 'solid'] as $variant) {
            foreach (explode(' ', ui_badge_classes($tone, $variant, 'sm')) as $class) {
                if ($class === '' || !str_contains($class, '[')) {
                    continue;
                }
                $escaped = preg_replace('/([\[\]().,#:\'\/])/', '\\\\$1', $class);
                if (!str_contains($compiled, (string) $escaped)) {
                    $missing[] = $class;
                }
            }
        }
    }
    $missing = array_values(array_unique($missing));
    $assert(
        $missing === [],
        'Todas las utilidades con valor arbitrario de la primitiva están en compiled.css.'
            . ($missing === [] ? '' : ' Faltan: ' . implode(', ', $missing))
    );
}

echo PHP_EOL . ($failures === 0
    ? 'OK: la primitiva de insignia cumple lo que declara.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
