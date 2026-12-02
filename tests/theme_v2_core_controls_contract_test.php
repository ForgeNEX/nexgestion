<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$schema = (string) file_get_contents($root . '/src/Themes/ThemeSchema.php');
$runtime = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$pines = (string) file_get_contents($root . '/assets/css/core-pines.css');
$filepond = (string) file_get_contents($root . '/assets/css/core-filepond.css');
$foundation = (string) file_get_contents($root . '/themes/nexo-foundation.json');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($schema, "'choice' => [") && str_contains($schema, "'select' => ["), 'Theme V2 declara contratos de choice y select.');
$assert(str_contains($foundation, '"choice"') && str_contains($foundation, '"select"'), 'Nexo Foundation concreta los controles nuevos.');
// El puente puede escribirse con la clase suelta o agrupada en un `:is()`
// -asi quedo choice en `f9a60f7`-. La asercion pedia la forma suelta y por
// eso llevaba semanas en rojo con el puente puesto. Lo que importa es que la
// clase cuelgue de la raiz de Theme V2, no como se escriba el selector.
$conectado = static function (string $css, string $clase): bool {
    return (bool) preg_match('/html\[data-ds-v2="1"\][^{}]*\B' . preg_quote($clase, '/') . '\b/', $css);
};
$assert(
    $conectado($runtime, '.core-pines-choice') && $conectado($runtime, '.core-select-pines'),
    'Theme V2 conecta choice y CoreSelect PineUI fuera del main-content.'
);
$assert(str_contains($pines, '.core-pines-choice') && str_contains($pines, 'accent-color: var(--core-pines-choice-accent)'), 'CorePines conserva checkbox/radio nativos con piel temática.');
$assert(str_contains($pines, '--core-select-menu-background') && str_contains($pines, '--core-select-option-selected-border'), 'CoreSelect consume variables semánticas para trigger, menú y opción activa.');
$assert(!str_contains($pines, 'rgba(30, 184, 168, .14)'), 'CoreSelect no conserva el fondo teal físico heredado.');
$assert(str_contains($schema, "'tabs' => [") && str_contains($schema, "'menu' => [") && str_contains($schema, "'hoverCard' => [") && str_contains($schema, "'rating' => ["), 'Theme V2 declara interacciones CorePines como contratos temables.');
$assert(str_contains($foundation, '"tabs"') && str_contains($foundation, '"menu"') && str_contains($foundation, '"hoverCard"') && str_contains($foundation, '"rating"'), 'Nexo Foundation concreta tabs, menú, hover card y rating.');
$assert(str_contains($runtime, 'html[data-ds-v2="1"] .core-pines-tabs') && str_contains($runtime, 'html[data-ds-v2="1"] .core-pines-context-menu') && str_contains($runtime, 'html[data-ds-v2="1"] .core-pines-hover-card'), 'Theme V2 inyecta tokens en overlays y tabs portalizados.');
$assert(str_contains($runtime, 'html[data-ds-v2="1"] .core-pines-tooltip-trigger') && str_contains($runtime, '[data-pines-rating-group="1"]'), 'Theme V2 cubre trigger de ayuda y rating.');
$assert(str_contains($pines, '--core-pines-tabs-active-background') && str_contains($pines, '--core-pines-menu-background') && str_contains($pines, '--core-pines-hover-card-background'), 'CorePines consume variables locales para tabs y overlays ligeros.');
$assert(!str_contains($pines, 'rgb(250, 204, 21)'), 'Rating no conserva el amarillo físico heredado.');
$assert(str_contains($schema, "'datepicker' => [") && str_contains($schema, "'filepond' => [") && str_contains($schema, "'slideover' => [") && str_contains($schema, "'floatingView' => ["), 'Theme V2 declara Datepicker, FilePond y overlays de herramienta.');
$assert(str_contains($foundation, '"datepicker"') && str_contains($foundation, '"filepond"') && str_contains($foundation, '"slideover"') && str_contains($foundation, '"floatingView"'), 'Nexo Foundation concreta las primitives de TVC-300.');
$assert(str_contains($runtime, '--core-filepond-background') && str_contains($runtime, '--ds-component-datepicker-background') && str_contains($runtime, '--ds-component-slideover-background') && str_contains($runtime, '--core-floating-background'), 'Theme V2 alcanza Datepicker, FilePond, Slideover y Floating View.');
$assert(str_contains($runtime, '--ds-component-datepicker-selected') && str_contains($runtime, '--ds-component-datepicker-hover') && str_contains($runtime, '--ds-component-menu-hoverbackground'), 'Datepicker y menú contextual consumen sus propios estados de componente.');
$assert(str_contains($runtime, '--core-filepond-inverse') && str_contains($runtime, '--ds-component-filepond-radius') && str_contains($runtime, '--ds-component-filepond-shadow'), 'El bridge de FilePond cubre contenido, radio y profundidad del componente.');
$assert(str_contains($filepond, 'var(--filepond-accent)') && str_contains($filepond, 'var(--filepond-inverse)') && !str_contains($filepond, 'linear-gradient(180deg, rgba(15, 118, 110, 0.96)'), 'CoreFilePond no conserva estados activos físicos cuando Theme V2 está disponible.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
