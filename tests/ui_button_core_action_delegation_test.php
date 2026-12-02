<?php

declare(strict_types=1);

/**
 * UN SOLO ORIGEN PARA LA PIEL DEL BOTÓN.
 *
 * ---------------------------------------------------------------------------
 * QUÉ DEMUESTRA
 * ---------------------------------------------------------------------------
 * Que CoreAction (`views/partials/core_action.php`) y `ui_button_classes()`
 * (`helpers.php`) NO son dos pieles: que un botón declarado por CoreAction con
 * una variante y un tamaño sale con EXACTAMENTE la misma cadena de clases que
 * el marcado que llama a la primitiva con la variante y el tamaño equivalentes.
 *
 * Es la prueba que fija la decisión del lote: la primitiva manda sobre la piel;
 * CoreAction sigue siendo la fachada declarativa -lista blanca de elemento y de
 * `type`, bloqueo de `href` ejecutable, escapado, composición de icono y
 * etiqueta- y delega la piel en ella.
 *
 * Antes de este lote fallaba de raíz: CoreAction no emitía NINGUNA clase de la
 * primitiva; emitía `core-action--*` y su piel vivía en `assets/css/core-pines.css`,
 * una hoja escrita a mano que Tailwind no lee. Las dos cascadas ya habían
 * divergido -tipografía de cuerpo 14/600 frente a display en versalitas, y un
 * escalón de 36 px que la escala de dos alturas retiró-.
 *
 * ---------------------------------------------------------------------------
 * QUÉ NO DEMUESTRA
 * ---------------------------------------------------------------------------
 * No dice que CoreAction sobre. Las garantías que sí son suyas -escapado,
 * listas blancas, `href` seguro- las cubre `tests/core_form_contract_test.php`
 * y aquí sólo se comprueba que siguen presentes junto a la piel delegada.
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

$render = static function (array $definition) use ($root): string {
    $coreAction = $definition;
    ob_start();
    include $root . '/views/partials/core_action.php';
    return (string) ob_get_clean();
};

/** El valor del primer atributo `class` del marcado devuelto. */
$classAttribute = static function (string $html): string {
    return preg_match('/\bclass="([^"]*)"/', $html, $m) === 1 ? $m[1] : '';
};

/** Fichas ordenadas, para comparar conjuntos sin depender del orden. */
$tokens = static function (string $classValue): array {
    $units = array_values(array_filter(explode(' ', trim((string) preg_replace('/\s+/', ' ', $classValue)))));
    sort($units);
    return $units;
};

/* -------------------------------------------------------------------------
 * 1. EL MAPA DE TAMAÑOS: dos alturas, no tres.
 *
 * `compact` valía 36 px cuando CoreAction tenía piel propia. Ese escalón NO
 * existe en la escala de la primitiva y este lote lo retira.
 * ---------------------------------------------------------------------- */

$sizeMap = ['default' => ['md', false], 'compact' => ['sm', false], 'icon' => ['md', true]];
$variants = ['primary', 'secondary', 'danger', 'ghost'];

$assert(
    array_keys(ui_button_heights()) === ['sm', 'md'],
    'La escala de la primitiva son DOS alturas: ' . json_encode(ui_button_heights()) . '.'
);

/* -------------------------------------------------------------------------
 * 2. MISMA VARIANTE + MISMO TAMAÑO => MISMA PIEL.
 * ---------------------------------------------------------------------- */

foreach ($variants as $variant) {
    foreach ($sizeMap as $coreSize => [$primitiveSize, $iconOnly]) {
        $html = $render([
            'label' => 'Guardar',
            'variant' => $variant,
            'size' => $coreSize,
        ]);
        $emitted = $tokens($classAttribute($html));
        $expected = $tokens(ui_button_classes($variant, $primitiveSize, $iconOnly));

        $missing = array_values(array_diff($expected, $emitted));
        $assert(
            $missing === [],
            "CoreAction {$variant}/{$coreSize} emite la piel completa de la primitiva {$variant}/{$primitiveSize}"
                . ($iconOnly ? ' (sólo icono)' : '')
                . ($missing === [] ? '.' : '. Faltan: ' . implode(' ', $missing)),
        );

        // Lo que CoreAction añade sobre la piel son GANCHOS, no piel: el nombre
        // estable de la acción y el de su variante y tamaño. Ninguna clase más.
        $extra = array_values(array_diff($emitted, $expected));
        sort($extra);
        $hooks = ['core-action', 'core-action--' . $variant, 'core-action--' . $coreSize];
        sort($hooks);
        $assert(
            $extra === $hooks,
            "CoreAction {$variant}/{$coreSize} no añade NINGUNA clase visual propia; sólo los ganchos "
                . implode(' ', $hooks) . '. Sobran: ' . implode(' ', array_diff($extra, $hooks)),
        );
    }
}

/* -------------------------------------------------------------------------
 * 3. LA PIEL YA NO SE ESCRIBE EN LA HOJA A MANO.
 *
 * `assets/css/core-pines.css` no pasa por Tailwind: no está en ningún `@source`
 * de `assets/css/src/app.css` y `admin.php` la enlaza suelta. Mientras pintara
 * `.core-action*`, cambiar la primitiva no cambiaba CoreAction.
 * ---------------------------------------------------------------------- */

$pines = (string) file_get_contents($root . '/assets/css/core-pines.css');
$pinesRules = (string) preg_replace('#/\*.*?\*/#s', '', $pines);

$assert(
    !preg_match('/(^|[\s,])\.core-action[\s,{:.\[]/m', $pinesRules),
    'core-pines.css ya no declara ninguna regla `.core-action*`: la piel de CoreAction sale entera de la primitiva.'
);

$appCss = (string) file_get_contents($root . '/assets/css/src/app.css');
$assert(
    !str_contains($appCss, '@source "../../../assets/css'),
    'La hoja escrita a mano sigue fuera del alcance de Tailwind, así que `@apply` NO es una vía para delegar desde CSS.'
);

/* -------------------------------------------------------------------------
 * 4. LO QUE ES DE CORE ACTION SIGUE SIENDO DE CORE ACTION.
 * ---------------------------------------------------------------------- */

$guarded = $render([
    'element' => 'a',
    'label' => 'Enlace <peligroso>',
    'href' => 'javascript:alert(1)',
    'variant' => 'inventada',
    'size' => 'gigante',
    'attributes' => ['class' => 'bg-red-500', 'style' => 'display:none', 'hx-get' => '/x'],
]);
$assert(str_contains($guarded, 'href="#"'), 'CoreAction sigue bloqueando el `href` con esquema ejecutable.');
$assert(str_contains($guarded, 'Enlace &lt;peligroso&gt;'), 'CoreAction sigue escapando la etiqueta.');
$assert(
    !str_contains($guarded, 'bg-red-500') && !str_contains($guarded, 'display:none'),
    'CoreAction sigue bloqueando clases y estilos locales del consumidor.'
);
$assert(str_contains($guarded, 'hx-get="/x"'), 'CoreAction sigue conservando los atributos funcionales.');
$assert(
    str_contains($guarded, 'core-action--secondary') && str_contains($guarded, 'core-action--default'),
    'Un valor desconocido cae a la variante discreta y al tamaño por defecto, no a la acción principal.'
);
$assert(
    $tokens($classAttribute($guarded)) === $tokens(
        'core-action core-action--secondary core-action--default ' . ui_button_classes('secondary', 'md')
    ),
    'Incluso al caer al valor por defecto, la piel es exactamente la de la primitiva.'
);

$iconOnlyHtml = $render(['label' => 'Cerrar', 'icon' => 'x', 'size' => 'icon']);
$assert(
    str_contains($iconOnlyHtml, 'core-action__label sr-only') && str_contains($iconOnlyHtml, 'data-core-icon="x"'),
    'El tamaño de sólo icono conserva la etiqueta accesible y compone el icono; eso es composición, no piel.'
);

echo PHP_EOL . ($failures === 0
    ? 'OK: CoreAction y la primitiva producen la MISMA piel; CoreAction sólo añade sus ganchos.' . PHP_EOL
    : "FALLOS: {$failures}" . PHP_EOL);

exit($failures === 0 ? 0 : 1);
