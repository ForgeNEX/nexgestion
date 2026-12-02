<?php

declare(strict_types=1);

/**
 * UN BOTÓN DE LA PRIMITIVA QUE SE OCULTA CON `hidden` NO SE VE.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * Es un fallo que NO da ningún error: no rompe el JavaScript, no aparece en la
 * consola y no revienta el marcado. Simplemente el botón se queda en pantalla
 * cuando debería desaparecer, y sólo se nota mirando.
 *
 * La primitiva declaraba la caja en línea flexible como UTILIDAD. En el CSS
 * compilado las utilidades de display se emiten en un orden fijo y la que
 * oculta va ANTES; ambas tienen la misma especificidad, así que ganaba la de la
 * primitiva y el botón quedaba SIEMPRE VISIBLE. La fase 2 dejó nueve botones
 * fuera de la migración por esto, con el diagnóstico correcto: el fallo es de la
 * primitiva.
 *
 * ---------------------------------------------------------------------------
 * CÓMO SE ARREGLÓ, Y QUÉ VÍAS SE DESCARTARON
 * ---------------------------------------------------------------------------
 * ARREGLO: `ui-btn` es una clase de COMPONENTE declarada en
 * `assets/css/src/app.css` dentro de `@layer components`. Las utilidades viven
 * en `@layer utilities`, una capa POSTERIOR, y una capa posterior gana siempre a
 * la anterior sin importar el orden de emisión ni la especificidad. El display
 * del botón pasa a ser un valor por defecto de componente que cualquier utilidad
 * del consumidor puede sustituir, que es la semántica que se espera.
 *
 * DESCARTADA 1 — redeclarar la clase que oculta al final del CSS. Ganaría por
 * orden a la de la primitiva, pero también a `lg:flex`, `md:flex` y compañía,
 * que se emiten antes por vivir en consultas de medios. Rompería todos los
 * pares «oculto abajo, visible a partir de cierto ancho», que en este CRM
 * existen (el rail de `admin.php` los usa). Con `!important` es peor.
 *
 * DESCARTADA 2 — subirle la especificidad a la ocultación desde la propia
 * cadena de la primitiva, con una variante arbitraria del tipo «si además lleva
 * la clase que oculta, ocúltalo». Arregla el caso plano y rompe el contrario:
 * un botón `oculto abajo / visible arriba` quedaría oculto SIEMPRE, porque la
 * regla de especificidad elevada también gana a la variante por ancho.
 *
 * DESCARTADA 3 — no declarar display y confiar en el del elemento. El botón
 * nativo no es flexible, así que el icono y la etiqueta perderían la
 * alineación y el hueco que la primitiva declara.
 *
 * ---------------------------------------------------------------------------
 * QUÉ COMPRUEBA
 * ---------------------------------------------------------------------------
 * Resuelve la cascada de `display` sobre el CSS compilado REAL, con las reglas
 * del navegador -orden de capa, luego especificidad, luego orden de emisión- y
 * exige el resultado visible en cuatro escenarios.
 */

$root = dirname(__DIR__);
require_once $root . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$compiled = (string) file_get_contents($root . '/assets/css/compiled.css');
$assert($compiled !== '', 'assets/css/compiled.css existe y tiene contenido.');

/* -------------------------------------------------------------------------
 * Un resolvedor de `display` acotado al caso que importa.
 *
 * Recorre el CSS compilado quedándose SÓLO con las reglas cuyo selector es una
 * única clase y que declaran `display`. Registra de cada una: la capa en la que
 * vive, la anchura mínima de la consulta de medios que la envuelve (0 si no hay)
 * y su posición. Con eso basta para reproducir la decisión del navegador en este
 * caso, porque todas esas reglas tienen la misma especificidad (0,1,0).
 * ---------------------------------------------------------------------- */

/** Nombre de clase que hay detrás de un selector escapado de Tailwind. */
$unescape = static function (string $selector): string {
    return str_replace('\\', '', $selector);
};

/**
 * @return list<array{class:string,display:string,layer:int,minWidth:float,order:int}>
 */
$collectDisplayRules = static function (string $css) use ($unescape): array {
    $rules = [];
    $length = strlen($css);
    $layerOrder = [];
    $stack = [];          // pila de contextos abiertos
    $buffer = '';
    $order = 0;

    for ($i = 0; $i < $length; $i++) {
        $char = $css[$i];
        if ($char === '{') {
            $prelude = trim($buffer);
            $buffer = '';
            if (str_starts_with($prelude, '@layer ')) {
                $name = trim(substr($prelude, 7));
                if (!isset($layerOrder[$name])) {
                    $layerOrder[$name] = count($layerOrder) + 1;
                }
                $stack[] = ['kind' => 'layer', 'layer' => $layerOrder[$name]];
                continue;
            }
            if (str_starts_with($prelude, '@media')) {
                $minWidth = preg_match('/min-width:\s*([\d.]+)rem/', $prelude, $m) === 1
                    ? (float) $m[1] * 16
                    : 0.0;
                $stack[] = ['kind' => 'media', 'minWidth' => $minWidth];
                continue;
            }
            if (str_starts_with($prelude, '@')) {
                $stack[] = ['kind' => 'other'];
                continue;
            }
            $stack[] = ['kind' => 'rule', 'selector' => $prelude];
            continue;
        }
        if ($char === '}') {
            $frame = array_pop($stack);
            if (($frame['kind'] ?? '') === 'rule') {
                $declarations = $buffer;
                $selector = (string) ($frame['selector'] ?? '');
                if (
                    preg_match('/(?:^|[;{])\s*display:\s*([a-z-]+)/i', $declarations, $displayMatch) === 1
                    && preg_match('/^\.((?:\\\\.|[^\s,.:>+~\[])+)$/', $selector, $classMatch) === 1
                ) {
                    $layer = 0;
                    $minWidth = 0.0;
                    foreach ($stack as $frameBelow) {
                        if (($frameBelow['kind'] ?? '') === 'layer') {
                            $layer = (int) $frameBelow['layer'];
                        }
                        if (($frameBelow['kind'] ?? '') === 'media') {
                            $minWidth = max($minWidth, (float) $frameBelow['minWidth']);
                        }
                    }
                    $rules[] = [
                        'class' => $unescape($classMatch[1]),
                        'display' => strtolower($displayMatch[1]),
                        // Lo NO estratificado gana a cualquier capa: se le da el número más alto.
                        'layer' => $layer === 0 ? PHP_INT_MAX : $layer,
                        'minWidth' => $minWidth,
                        'order' => $order++,
                    ];
                }
            }
            $buffer = '';
            continue;
        }
        $buffer .= $char;
    }

    return $rules;
};

$displayRules = $collectDisplayRules($compiled);
$assert(count($displayRules) > 10, 'El resolvedor encuentra reglas de display en el CSS compilado (' . count($displayRules) . ').');

/**
 * `display` efectivo de un elemento con estas clases a esta anchura de viewport.
 */
$resolveDisplay = static function (array $classes, float $viewportPx) use ($displayRules): ?string {
    $winner = null;
    foreach ($displayRules as $rule) {
        if (!in_array($rule['class'], $classes, true)) {
            continue;
        }
        if ($rule['minWidth'] > $viewportPx) {
            continue;
        }
        if (
            $winner === null
            || $rule['layer'] > $winner['layer']
            || ($rule['layer'] === $winner['layer'] && $rule['order'] > $winner['order'])
        ) {
            $winner = $rule;
        }
    }
    return $winner === null ? null : $winner['display'];
};

/* -------------------------------------------------------------------------
 * 1. EL CASO QUE DEJÓ NUEVE BOTONES FUERA.
 * ---------------------------------------------------------------------- */

$primitive = explode(' ', ui_button_classes('secondary', 'md'));

$assert(
    $resolveDisplay($primitive, 1440) === 'inline-flex',
    'Un botón de la primitiva, sin más clases, es una caja en línea flexible (obtenido: '
        . var_export($resolveDisplay($primitive, 1440), true) . ').'
);

$hiddenButton = array_merge($primitive, ['hidden']);
$assert(
    $resolveDisplay($hiddenButton, 1440) === 'none',
    'UN BOTÓN DE LA PRIMITIVA CON `hidden` NO SE VE (obtenido: '
        . var_export($resolveDisplay($hiddenButton, 1440), true) . ').'
);

/* -------------------------------------------------------------------------
 * 2. Y el arreglo no rompe el par por anchura, que es lo que rompían las vías
 *    descartadas. `admin.php` tiene botones así en el rail.
 * ---------------------------------------------------------------------- */

$responsiveButton = array_merge($primitive, ['hidden', 'lg:flex']);
$assert(
    $resolveDisplay($responsiveButton, 800) === 'none',
    'Un botón `oculto abajo / visible arriba` sigue oculto en pantalla estrecha (obtenido: '
        . var_export($resolveDisplay($responsiveButton, 800), true) . ').'
);
$assert(
    $resolveDisplay($responsiveButton, 1440) === 'flex',
    'Y sigue apareciendo en pantalla ancha (obtenido: '
        . var_export($resolveDisplay($responsiveButton, 1440), true) . ').'
);

$inverseButton = array_merge($primitive, ['md:hidden']);
$assert(
    $resolveDisplay($inverseButton, 1440) === 'none',
    'El caso contrario -visible abajo, oculto arriba- también funciona (obtenido: '
        . var_export($resolveDisplay($inverseButton, 1440), true) . ').'
);

/* -------------------------------------------------------------------------
 * 3. LA CAUSA SIGUE AHÍ: no se arregló cambiando el orden de emisión.
 *
 * Esta comprobación documenta por qué la vía «que sea una utilidad» no vale:
 * en el CSS compilado la utilidad que oculta se emite ANTES que la de caja en
 * línea flexible, así que una primitiva basada en utilidades perdería.
 * ---------------------------------------------------------------------- */

$hiddenAt = strpos($compiled, '.hidden{');
$inlineFlexAt = strpos($compiled, '.inline-flex{');
$assert(
    $hiddenAt !== false && $inlineFlexAt !== false && $hiddenAt < $inlineFlexAt,
    'La causa original sigue presente en el CSS compilado y por eso la primitiva no puede declarar el display como utilidad.'
);

$assert(
    !in_array('inline-flex', $primitive, true) && in_array('ui-btn', $primitive, true),
    'La primitiva declara su display mediante la clase de componente `ui-btn`, no mediante la utilidad.'
);

$appCss = (string) file_get_contents($root . '/assets/css/src/app.css');
$componentsBlock = strpos($appCss, '@layer components {');
$uiBtn = strpos($appCss, '.ui-btn {');
$assert(
    $componentsBlock !== false && $uiBtn !== false && $uiBtn > $componentsBlock,
    '`ui-btn` se declara dentro de `@layer components` en la entrada de Tailwind.'
);

echo PHP_EOL . ($failures === 0
    ? 'OK: la primitiva se puede ocultar, y sigue respetando las utilidades de display por anchura.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
