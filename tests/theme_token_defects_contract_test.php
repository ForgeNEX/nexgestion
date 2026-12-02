<?php

declare(strict_types=1);

/**
 * Contrato de comportamiento para los tres defectos de tokens detectados en
 * referencias/comparativa-shadcn.html: superficies grises colapsadas, dos
 * colores de foco conviviendo y un borde de campo heredando un token de
 * texto. Verifica sobre los VALORES RESUELTOS de Nexo Foundation (el único
 * tema instalado), no sobre cadenas de código.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Themes\ThemeManager;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$manager = new ThemeManager(__DIR__ . '/../themes');
$theme = $manager->resolveTheme('nexo-foundation');
$assert(($theme['slug'] ?? '') === 'nexo-foundation', 'Se resuelve la receta clara Nexo Foundation.');

$tokens = is_array($theme['resolved']['tokens'] ?? null) ? $theme['resolved']['tokens'] : [];

$readPath = static function (array $doc, string $path) {
    $value = $doc;
    foreach (explode('.', $path) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return null;
        }
        $value = $value[$segment];
    }
    return $value;
};

$hexToRgb = static function (?string $value): ?array {
    if (!is_string($value) || preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', trim($value), $m) !== 1) {
        return null;
    }
    $hex = $m[1];
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
};

$rgbaToRgb = static function (?string $value): ?array {
    if (!is_string($value) || preg_match('/rgba?\(\s*([0-9]+)\s*,\s*([0-9]+)\s*,\s*([0-9]+)/i', $value, $m) !== 1) {
        return null;
    }
    return [(int) $m[1], (int) $m[2], (int) $m[3]];
};

// ---------------------------------------------------------------------
// Defecto 1: superficies grises colapsadas al mismo valor.
// ---------------------------------------------------------------------
$canvas = $readPath($tokens, 'semantic.surface.canvas');
$sunken = $readPath($tokens, 'semantic.surface.sunken');
$selected = $readPath($tokens, 'semantic.surface.selected');
$card = $readPath($tokens, 'semantic.surface.card');
$actionSecondary = $readPath($tokens, 'semantic.action.secondary');

$assert(
    count(array_unique([$canvas, $sunken, $selected, $card])) === 4,
    "surface.canvas ({$canvas}), surface.sunken ({$sunken}), surface.selected ({$selected}) y surface.card ({$card}) son cuatro valores distintos."
);
$assert(
    $actionSecondary !== $card,
    "action.secondary ({$actionSecondary}) no coincide con surface.card ({$card}); el botón secondary deja de confundirse con una tarjeta."
);

// sunken debe ser un paso MÁS recesado (más oscuro) que canvas, no un tono
// desconectado de la escala.
$canvasRgb = $hexToRgb($canvas);
$sunkenRgb = $hexToRgb($sunken);
if ($canvasRgb !== null && $sunkenRgb !== null) {
    $canvasSum = array_sum($canvasRgb);
    $sunkenSum = array_sum($sunkenRgb);
    $assert($sunkenSum < $canvasSum, "surface.sunken ({$sunken}) es más recesado que surface.canvas ({$canvas}).");
}

// ---------------------------------------------------------------------
// Defecto 2: dos colores de foco conviviendo (botones vs campos).
// ---------------------------------------------------------------------
$brandColor = $readPath($tokens, 'primitive.colors.tertiary');
$actionFocus = $readPath($tokens, 'semantic.action.focus');
$shadowFocus = $readPath($tokens, 'primitive.shadow.focus');
$inputFocusShadow = $readPath($tokens, 'component.input.focusShadow');

$assert($actionFocus === $brandColor, "semantic.action.focus ({$actionFocus}) es el mismo color de marca que primitive.colors.tertiary ({$brandColor}), el que consumen las utilidades ring-tertiary de los botones.");

$brandRgb = $hexToRgb($brandColor);
$shadowRgb = $rgbaToRgb($shadowFocus);
$assert(
    $brandRgb !== null && $shadowRgb !== null && $brandRgb === $shadowRgb,
    "primitive.shadow.focus ({$shadowFocus}) usa el mismo RGB que el color de marca ({$brandColor}); un solo color de foco declarado."
);
$assert($inputFocusShadow === $shadowFocus, "component.input.focusShadow hereda directamente primitive.shadow.focus, sin un segundo valor propio.");

// ---------------------------------------------------------------------
// Defecto 3: el borde de campo no puede ser un token de contenido/texto.
// ---------------------------------------------------------------------
$borderDefault = $readPath($tokens, 'semantic.border.default');
$borderSubtle = $readPath($tokens, 'semantic.border.subtle');
$contentPrimary = $readPath($tokens, 'semantic.content.primary');
$contentSecondary = $readPath($tokens, 'semantic.content.secondary');

$assert(
    $borderDefault !== $contentPrimary && $borderDefault !== $contentSecondary,
    "semantic.border.default ({$borderDefault}) no coincide con ningún token de contenido/texto (primary {$contentPrimary}, secondary {$contentSecondary})."
);
$assert($borderSubtle !== $borderDefault, "semantic.border.subtle ({$borderSubtle}) y semantic.border.default ({$borderDefault}) mantienen una relación con sentido (no son el mismo valor).");

// ---------------------------------------------------------------------
// Defecto 4: el borde del campo es el UNICO identificador del control, y
// WCAG 1.4.11 le exige 3:1. `semantic.border.default` es decorativo -en este
// tema #C7D1DE, 1.54:1 sobre la tarjeta-, asi que el campo sale de
// `semantic.border.strong`, y con el los dos bordes de CoreSelect que lo
// heredan. Se mide sobre las dos superficies en las que aparece un campo.
//
// El color que pinta el navegador lo mide
// `ui_field_handwritten_border_contrast_render_test.js`; esto fija el TOKEN,
// que es lo que un tema nuevo puede volver a bajar sin tocar una sola regla.
// ---------------------------------------------------------------------
$luminancia = static function (array $rgb): float {
    $canales = array_map(static function (int $c): float {
        $s = $c / 255;
        return $s <= 0.04045 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
    }, $rgb);
    return (0.2126 * $canales[0]) + (0.7152 * $canales[1]) + (0.0722 * $canales[2]);
};
$contraste = static function (?string $a, ?string $b) use ($hexToRgb, $luminancia): ?float {
    $ra = $hexToRgb($a);
    $rb = $hexToRgb($b);
    if ($ra === null || $rb === null) {
        return null;
    }
    $la = $luminancia($ra);
    $lb = $luminancia($rb);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
};

$MINIMO_CONTORNO = 3.0;
$superficies = [
    'surface.card' => $readPath($tokens, 'semantic.surface.card'),
    'surface.sunken' => $readPath($tokens, 'semantic.surface.sunken'),
];
$contornos = [
    'component.input.border' => $readPath($tokens, 'component.input.border'),
    'component.select.triggerBorder' => $readPath($tokens, 'component.select.triggerBorder'),
    'component.select.searchBorder' => $readPath($tokens, 'component.select.searchBorder'),
    // Los otros dos CONTORNOS DE CONTROL del sistema. No referencian
    // `component.input.border`, asi que no heredaron el escalon junto con
    // `select`, y se quedaron en 1.54:1 sobre la tarjeta -medido en
    // navegador-. Entran por el mismo motivo: en la eleccion en tarjeta el
    // control es el `<label>` entero y su borde lo delimita; en el campo de
    // etiquetas, el envoltorio que genera Tagify ES el campo que el usuario
    // ve y toca.
    'component.choice.border' => $readPath($tokens, 'component.choice.border'),
    'component.tagInput.border' => $readPath($tokens, 'component.tagInput.border'),
];

foreach ($contornos as $ruta => $valor) {
    foreach ($superficies as $nombreSuperficie => $superficie) {
        $ratio = $contraste($valor, $superficie);
        $assert(
            $ratio !== null && $ratio >= $MINIMO_CONTORNO,
            sprintf(
                '%s (%s) llega a %s:1 sobre %s (%s); WCAG 1.4.11 exige %s:1 al contorno de un control.',
                $ruta,
                (string) $valor,
                $ratio === null ? 'sin medida' : number_format($ratio, 2),
                $nombreSuperficie,
                (string) $superficie,
                number_format($MINIMO_CONTORNO, 1)
            )
        );
    }
}

$borderStrong = $readPath($tokens, 'semantic.border.strong');
$assert(
    is_string($borderStrong) && $borderStrong !== $borderDefault,
    "semantic.border.strong ({$borderStrong}) existe y es un escalón distinto de border.default ({$borderDefault}): uno es decorativo y el otro vinculante."
);
$assert(
    $contornos['component.input.border'] === $borderStrong,
    'El borde del campo sale de semantic.border.strong, no de un literal suelto ni de border.default.'
);

// ---------------------------------------------------------------------
// LO QUE NO ENTRA EN EL ESCALON, Y POR QUE - fijado para que la exclusion
// sea falsable en vez de una opinion escrita en un commit.
//
// `component.tagInput.dropdownBorder` es el borde del desplegable de
// sugerencias: un PANEL FLOTANTE portalizado a `document.body`, con
// superficie elevada y sombra propias, anunciado como `listbox`. WCAG
// 1.4.11 exige 3:1 al contorno de un COMPONENTE que sea su unico
// identificador; un panel no lo es -sus opciones se identifican por el
// texto y por el fondo de hover/seleccion-. Es el analogo exacto de
// `component.select.menuBorder`, que 60407e3 dejo igual cuando subio el
// disparador y el buscador del mismo componente.
//
// Lo que se fija, entonces, no es un valor: es que los dos desplegables del
// sistema sigan compartiendo UN SOLO borde de panel. Si manana uno sube y
// el otro no, esto se pone rojo y hay que decidirlo a proposito.
// ---------------------------------------------------------------------
$dropdownBorder = $readPath($tokens, 'component.tagInput.dropdownBorder');
$menuBorder = $readPath($tokens, 'component.select.menuBorder');
$assert(
    is_string($dropdownBorder) && $dropdownBorder === $menuBorder,
    sprintf(
        'Los dos desplegables comparten borde de panel: tagInput.dropdownBorder (%s) y select.menuBorder (%s).'
            . ' Es el borde de un panel flotante y no el contorno de un control, y por eso queda fuera del escalon strong (%s).',
        (string) $dropdownBorder,
        (string) $menuBorder,
        (string) $borderStrong
    )
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
