<?php
declare(strict_types=1);

/**
 * CRMUI-040 — densidad operativa de CoreList v2.
 *
 * Aserciones medibles sobre la geometría centralizada en
 * assets/css/theme-runtime-v2.css y src/Themes/ThemeSchema.php, y sobre la
 * ausencia de anchos mínimos que fuercen scroll horizontal antes de 1280px
 * en las vistas migradas. No sustituye la comprobación manual en navegador
 * a 1600/1280/1024/390px en claro y oscuro (ver PROMPTS/arquitectura/
 * CONTRATO_CORE_LIST.md).
 */

$root = dirname(__DIR__);
$theme = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$schema = (string) file_get_contents($root . '/src/Themes/ThemeSchema.php');
$footer = (string) file_get_contents($root . '/views/partials/core_table_footer.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

// --- Fuente única del alto de fila (48px) y su consumo como min-height. ---
$assert(
    str_contains($schema, "'rowHeight' => '48px'"),
    'ThemeSchema declara component.table.rowHeight = 48px como fuente única del alto de fila.'
);
$assert(
    str_contains($theme, 'min-height: var(--ds-component-table-rowheight);'),
    'El token de alto de fila se aplica como min-height en "#main-content tbody tr".'
);

// --- Geometría de cabecera y celda (padding) para toda tabla CoreList v2. ---
$assert(
    str_contains($theme, '[data-core-list-contract="v2"] [data-ds-component="core-table"] th')
        && str_contains($theme, 'padding: 0.75rem 1rem !important;'),
    'Cabecera v2: 40px de alto (padding 0.75rem/1rem, py-3 px-4).'
);
$assert(
    str_contains($theme, '[data-core-list-contract="v2"] [data-ds-component="core-table"] td')
        && str_contains($theme, 'padding: 0.875rem 1rem !important;'),
    'Fila v2: padding 0.875rem/1rem (py-3.5 px-4) que, combinado con el min-height de 48px, fija la fila objetivo.'
);

// --- Escala tipográfica de tabla: cabecera 11px, cuerpo 12px, título 14px/600, descripción 12px. ---
$assert(
    str_contains($theme, 'font-size: 11px;')
        && str_contains($theme, 'text-transform: uppercase;')
        && str_contains($theme, 'letter-spacing: 0.05em;')
        && str_contains($theme, 'font-weight: 600;'),
    'Cabecera: 11px, versalitas, tracking-wider (0.05em) y peso 600.'
);
$assert(
    (bool) preg_match(
        '/\[data-core-list-contract="v2"\]\s*\[data-ds-component="core-table"\]\s*td\s*\{\s*padding:\s*0\.875rem 1rem !important;\s*font-size:\s*0\.75rem;/',
        $theme
    ),
    'Cuerpo de celda v2: 12px (0.75rem) como base tipográfica de la fila.'
);
$assert(
    (bool) preg_match(
        '/\[data-core-list-cell="primary"\]\s*\{\s*font-size:\s*0\.875rem;\s*font-weight:\s*600;/',
        $theme
    ),
    'Título de fila (celda compuesta "meta"): 14px, peso 600.'
);
$assert(
    (bool) preg_match(
        '/\[data-core-list-cell="secondary"\]\s*\{\s*font-size:\s*0\.75rem;/',
        $theme
    ),
    'Descripción de fila (celda compuesta "meta"): 12px.'
);

// --- Celda compuesta reutilizable en toda tabla v2 (no sólo en modo columns). ---
$assert(
    str_contains($theme, '[data-core-list-contract="v2"] [data-core-list-cell="meta"]')
        && str_contains($theme, '[data-core-list-contract="v2"] [data-core-list-cell="badges"]'),
    'La receta de celda compuesta (meta/badges) está disponible en cualquier tabla v2, no sólo en el modo columns.'
);

// --- Acciones operativas visibles: hover/foco mejoran el contexto, no revelan la capacidad. ---
$assert(
    (bool) preg_match(
        '/\[data-core-list\]\s*\[data-core-list-column="actions"\]\s*>\s*div,\s*\n[^\n]*\[data-core-list-column="acciones"\]\s*>\s*div,[^}]*\{[^}]*opacity:\s*1 !important;[^}]*visibility:\s*visible !important;/s',
        $theme
    )
        && (bool) preg_match(
            '/\[data-core-list-column="actions"\]\s*>\s*div\s*:is\(a, button\):not\(:disabled\),\s*\n[^\n]*\[data-core-list-column="acciones"\]\s*>\s*div\s*:is\(a, button\):not\(:disabled\),[^}]*\{[^}]*opacity:\s*1 !important;[^}]*visibility:\s*visible !important;/s',
            $theme
        ),
    'Las acciones CoreList, incluidas las columnas legacy "acciones", permanecen visibles en reposo; hover/foco sólo refuerzan las acciones activas y no eliminan la señal disabled.'
);

// --- Identificadores y fecha/hora: monoespaciada, con la hora en 11px. ---
$assert(
    (bool) preg_match(
        '/\[data-core-list-cell="identifier"\]\s*\{\s*font-family:\s*var\(--font-label,[^;]*\);\s*font-variant-numeric:\s*tabular-nums;/',
        $theme
    ),
    'Identificador aislado: monoespaciada y numérico tabular.'
);
$assert(
    str_contains($theme, '[data-core-list-cell="meta"][data-core-list-cell-variant="datetime"]'),
    'Existe la variante "datetime" de la celda compuesta para fecha + hora.'
);
$assert(
    (bool) preg_match(
        '/\[data-core-list-cell="meta"\]\[data-core-list-cell-variant="datetime"\]\s*\[data-core-list-cell="secondary"\]\s*\{\s*font-size:\s*0\.6875rem;/',
        $theme
    ),
    'La hora (secondary de la variante datetime) se presenta en 11px (0.6875rem).'
);

// --- Chips de estado compactos (px-2 py-0.5, 11px, peso 700) dentro de una tabla v2. ---
$assert(
    (bool) preg_match(
        '/\.font-semibold\.label-mono\.uppercase,\s*\n[^\n]*\.pp-status-pill\s*\{\s*min-width:\s*0 !important;\s*padding:\s*0\.125rem 0\.5rem !important;\s*font-size:\s*11px !important;\s*font-weight:\s*700 !important;/',
        $theme
    ),
    'Los chips de estado dentro de una tabla v2 quedan a px-2 py-0.5, 11px y peso 700 sin importar el tamaño Tailwind que pase el dominio.'
);

// --- Pie de tabla compacto (12px, versalitas) y controles de toolbar 30-34px en escritorio. ---
$assert(
    str_contains($footer, 'text-xs font-semibold uppercase tracking-wide text-secondary'),
    'El pie de tabla ("MOSTRANDO x-y DE N" y "por página") usa 12px en versalitas.'
);
$assert(
    (bool) preg_match('/@media \(min-width: 1024px\) \{[^}]*data-core-list-search[^}]*height: 2\.125rem !important;/s', $theme),
    'El buscador de la toolbar mide 34px (2.125rem) en escritorio.'
);
$assert(
    str_contains($theme, 'data-core-list-control="filters"')
        && str_contains($theme, 'height: 2rem !important;')
        && str_contains($theme, 'padding-inline: 0.75rem !important;'),
    'Los disparadores de Filtros/Orden/Columnas/Restablecer y el pie de tabla miden 32px (2rem) en escritorio, dentro del rango 30-34px.'
);

// --- Ausencia de min-w fijo que fuerce scroll antes de 1280px en las listas v2 migradas. ---
// Presupuesto conservador de ancho útil a 1280px con el rail persistente, el
// padding del lienzo y la tarjeta de CoreList (ver CONTRATO_CORE_SHELL.md):
// 1280 - 56 (rail) - 64 (padding lienzo 32px x2) ~= 1160px, con margen de
// seguridad se fija en 1180px. Una tabla por encima de ese presupuesto debe
// llevar el marcador "CRMUI-040" en un comentario inmediatamente anterior
// que explique por qué no cabe (excepción declarada, nunca silenciosa).
$widthBudget = 1180;
$migratedListFiles = [
    'views/tickets.php',
    'views/notas.php',
    'views/tareas.php',
    'views/extracciones.php',
    'views/whiteboards.php',
    'views/usuarios.php',
    'views/booking_panel.php',
    'views/propuestas_presupuestos.php',
    'views/formularios/submissions.php',
    'views/formularios/manage.php',
    'views/partials/gestion_facturacion.php',
    'views/partials/gestion_gastos.php',
    'views/partials/knowledge/_books_table.php',
];

$widthViolationsWithoutJustification = [];
$tableClassDeclarationsFound = 0;
foreach ($migratedListFiles as $relativePath) {
    $path = $root . '/' . $relativePath;
    $source = (string) file_get_contents($path);
    if (preg_match_all('/(.{0,320})\$coreListTableClass\s*=\s*\'([^\']*)\';/s', $source, $matches, PREG_SET_ORDER) === false) {
        continue;
    }
    foreach ($matches as $match) {
        $tableClassDeclarationsFound++;
        $precedingContext = $match[1];
        $classValue = $match[2];
        if (preg_match('/min-w-\[(\d+)px\]/', $classValue, $widthMatch) !== 1) {
            continue; // Sin min-w fijo: no puede forzar scroll por sí mismo.
        }
        $declaredWidth = (int) $widthMatch[1];
        if ($declaredWidth <= $widthBudget) {
            continue;
        }
        if (str_contains($precedingContext, 'CRMUI-040')) {
            continue; // Excepción declarada y explicada junto al bloque.
        }
        $widthViolationsWithoutJustification[] = $relativePath . ' (min-w-[' . $declaredWidth . 'px])';
    }
}
$assert($tableClassDeclarationsFound > 0, 'La comprobación de anchura localiza declaraciones $coreListTableClass en las vistas migradas.');
$assert(
    $widthViolationsWithoutJustification === [],
    'Ninguna tabla v2 migrada supera el presupuesto de 1180px sin una excepción CRMUI-040 documentada. Violaciones: '
        . ($widthViolationsWithoutJustification === [] ? 'ninguna' : implode(', ', $widthViolationsWithoutJustification))
);

// Pizarras usa el patrón alternativo "min-w fijo sólo por debajo de lg (1024px)",
// que también satisface el requisito duro a 1280px sin declarar min-w-[Npx] > 1180.
$whiteboardsSource = (string) file_get_contents($root . '/views/whiteboards.php');
$assert(
    str_contains($whiteboardsSource, "'wb-table min-w-[920px] lg:min-w-0'"),
    'Pizarras retira su min-w fijo a partir de 1024px (lg:min-w-0), sin scroll forzado a 1280px.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
