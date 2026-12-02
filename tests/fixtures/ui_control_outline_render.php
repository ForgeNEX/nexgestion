<?php

declare(strict_types=1);

/**
 * Fixture de los CONTORNOS DE CONTROL que NO son un `<input>` de texto:
 * la ELECCION en tarjeta (`.core-pines-choice` / `.core-form-choice`) y el
 * campo de ETIQUETAS de Tagify.
 *
 * POR QUE HACE FALTA OTRA FIXTURE Y NO VALE LA DE LOS CAMPOS A MANO.
 * `ui_field_handwritten_render.php` extrae etiquetas `<input>/<select>/
 * <textarea>` y las mide contra `component.input.border`. Estos dos controles
 * no pasan por ahi:
 *
 *  - La eleccion en tarjeta es un `<label>` cuya CAJA es el control -es
 *    clicable entera y su `:has(input:checked)` cambia el borde-. La regla
 *    global de campo la excluye expresamente (`:not([type=checkbox])`), y su
 *    borde sale de `--ds-component-choice-border`.
 *  - Tagify SUSTITUYE el `<input>` por un `<tags>` generado en tiempo de
 *    ejecucion. Medir el `<input>` fuente mediria algo que el usuario no ve;
 *    lo que se ve es el envoltorio, y su borde sale de
 *    `--ds-component-taginput-border` a traves de `--tags-border-color`.
 *
 * QUE SE RINDE, Y POR QUE ES REAL:
 *
 *  - Las elecciones son las CUATRO etiquetas literales del panel de
 *    accesibilidad de `admin.php`, extraidas del fichero, mas las dos
 *    variantes que emite el partial `views/partials/core_form_choice.php`
 *    ejecutado de verdad.
 *  - Los campos de etiquetas son los `<input>` fuente REALES de
 *    `views/prospectos.php` (sin migrar) y `views/partials/clientes/lista.php`
 *    (migrado a la primitiva), sobre los que se monta el Tagify vendorizado y
 *    `assets/js/core-tagify.js` -el mismo motor que monta la aplicacion-.
 *    Se rinden los DOS a proposito: Tagify COPIA la clase del input fuente a
 *    su envoltorio, asi que un migrado y uno sin migrar pueden no acabar en el
 *    mismo sitio, y eso hay que verlo.
 *
 * CADA CONTROL SE RINDE DOS VECES, sobre `surface.card` y sobre
 * `surface.sunken`: WCAG 1.4.11 mide el contorno contra lo que tiene al lado y
 * los dos controles aparecen sobre las dos superficies del CRM.
 *
 * Argumento 1: `page` para el documento completo; vacio emite solo el
 * fragmento.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/helpers.php';

$escape = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

// --- ELECCIONES -----------------------------------------------------------

$adminSource = (string) file_get_contents($baseDir . '/admin.php');
$elecciones = [];
if (preg_match_all('~<label class="core-pines-choice">.*?</label>~s', $adminSource, $m, PREG_OFFSET_CAPTURE) > 0) {
    foreach ($m[0] as [$html, $offset]) {
        $elecciones[] = [
            'origen' => 'admin.php:' . (substr_count(substr($adminSource, 0, $offset), "\n") + 1),
            'clase' => 'core-pines-choice',
            'html' => $html,
        ];
    }
}
if ($elecciones === []) {
    fwrite(STDERR, "No se extrajo ninguna eleccion literal de admin.php\n");
    exit(1);
}

foreach (['compact', 'card'] as $variante) {
    ob_start();
    $coreFormChoice = [
        'type' => 'checkbox',
        'name' => 'fixture_' . $variante,
        'label' => 'Opcion ' . $variante,
        'description' => 'Descripcion de la eleccion',
        'variant' => $variante,
    ];
    require $baseDir . '/views/partials/core_form_choice.php';
    $elecciones[] = [
        'origen' => 'views/partials/core_form_choice.php:' . $variante,
        'clase' => 'core-form-choice',
        'html' => (string) ob_get_clean(),
    ];
}

// --- CAMPOS DE ETIQUETAS (Tagify) ----------------------------------------

$extraerInput = static function (string $vista, string $id) use ($baseDir): array {
    $source = (string) file_get_contents($baseDir . '/' . $vista);
    // LAS ISLAS PHP SE ENMASCARAN ANTES DE EMPAREJAR. Una isla dentro del
    // atributo `class` trae su propia marca de cierre, y un `[^>]*` ingenuo corta la
    // etiqueta por la mitad -medido: el input de `clientes/lista.php` salia sin
    // su comilla de cierre-. Se sustituye cada isla por relleno de la MISMA
    // longitud, se empareja sobre la copia enmascarada y se recorta del
    // original por desplazamiento, asi que el trozo recuperado es literal.
    $mascara = (string) preg_replace_callback(
        '~<\?(?:php|=).*?\?>~s',
        static fn (array $m): string => str_repeat("\x01", strlen($m[0])),
        $source
    );
    if (preg_match('~<input[^>]*id="' . preg_quote($id, '~') . '"[^>]*>~', $mascara, $mm, PREG_OFFSET_CAPTURE) !== 1) {
        fwrite(STDERR, "No se encontro el input {$id} en {$vista}\n");
        exit(1);
    }
    $tag = substr($source, $mm[0][1], strlen($mm[0][0]));
    // La vista puede escribir una isla PHP dentro del atributo `class`
    // (una llamada a `ui_field_classes()` incrustada). Se EVALUA con las
    // mismas
    // helpers que usa la vista: copiar el resultado a mano dejaria la fixture
    // libre de divergir de la primitiva.
    if (str_contains($tag, '<?php')) {
        ob_start();
        eval('?>' . $tag);
        $tag = (string) ob_get_clean();
    }
    return [
        'origen' => $vista . ':' . (substr_count(substr($source, 0, $mm[0][1]), "\n") + 1),
        'tag' => $tag,
        'id' => $id,
    ];
};

$etiquetados = [
    $extraerInput('views/prospectos.php', 'prospect-representative-tags'),
    $extraerInput('views/partials/clientes/lista.php', 'client-representative-tags'),
];

// --- MONTAJE --------------------------------------------------------------

$bloque = static function (string $superficie) use ($elecciones, $etiquetados, $escape): string {
    $html = '<div data-superficie="' . $superficie . '" style="background:var(--ds-semantic-surface-'
        . $superficie . ');padding:16px">';
    foreach ($elecciones as $i => $eleccion) {
        $html .= '<div style="margin:8px 0" data-control="choice" data-origen="'
            . $escape($eleccion['origen']) . '">' . $eleccion['html'] . '</div>';
    }
    foreach ($etiquetados as $i => $campo) {
        // El `id` original se reemplaza por uno unico por superficie: el mismo
        // input se rinde dos veces y un `id` repetido dejaria a Tagify montando
        // solo el primero.
        $tag = (string) preg_replace('~\bid="[^"]*"~', 'id="tagify-' . $superficie . '-' . $i . '"', $campo['tag'], 1);
        $html .= '<div style="margin:8px 0" data-control="taginput" data-origen="'
            . $escape($campo['origen']) . '">' . $tag . '</div>';
    }
    return $html . '</div>';
};

$fragment = $bloque('card') . $bloque('sunken');

if ((string) ($argv[1] ?? '') !== 'page') {
    echo $fragment;
    return;
}

require_once $baseDir . '/src/Themes/ThemeSchema.php';
require_once $baseDir . '/src/Themes/ThemeResolver.php';
require_once $baseDir . '/src/Themes/ThemeCompiler.php';
$themeDefinition = json_decode((string) file_get_contents($baseDir . '/themes/nexo-foundation.json'), true);
$resolvedTheme = (new \App\Themes\ThemeResolver())->resolve(is_array($themeDefinition) ? $themeDefinition : []);
$themeCss = (new \App\Themes\ThemeCompiler())->compileCss($resolvedTheme['tokens'], ':root');

$links = '';
foreach ([
    'assets/vendor/tagify/tagify.css',
    'assets/css/core-pines.css',
    'assets/css/compiled.css',
    'assets/css/theme-runtime-v2.css',
    'assets/css/crm-compact-base.css',
] as $sheet) {
    $links .= '<link rel="stylesheet" href="file://' . $baseDir . '/' . $sheet . '">' . "\n";
}

$scripts = '';
foreach (['assets/vendor/tagify/tagify.min.js', 'assets/js/core-tagify.js'] as $script) {
    $scripts .= '<script src="file://' . $baseDir . '/' . $script . '"></script>' . "\n";
}

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;background:var(--color-neutral)}</style>' . "\n"
    . '</head><body class="admin-workspace"><div id="main-content">' . $fragment . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>' . "\n"
    . $scripts
    . '<script>document.querySelectorAll(\'[data-control="taginput"] > input\').forEach(function (el) {'
    . 'window.CoreTagify.initInput(el, { whitelist: ["Ana Gomez", "Luis Diaz"] });'
    . '});</script>' . "\n"
    . '</body></html>';
