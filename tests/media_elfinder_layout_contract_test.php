<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/media_elfinder.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'media-elfinder-page--files') && str_contains($view, 'media-elfinder-card'), 'El modo Archivos declara una página y una tarjeta flex dedicadas al explorador.');
$registrationPosition = strpos($view, 'data-fragment-script="media-elfinder-shell-registration"');
$pagePosition = strpos($view, '<div id="media-elfinder-page"');
$assert($registrationPosition !== false && $pagePosition !== false && $registrationPosition < $pagePosition, 'El factory Alpine de elFinder se registra antes del markup que lo consume.');
$assert(substr_count($view, 'window.mediaElfinderShell = function mediaElfinderShell()') === 1, 'El factory Alpine de elFinder tiene un único registro idempotente.');
$assert(str_contains($view, 'typeof window.mediaElfinderShell === \'function\''), 'El markup usa un fallback seguro si HTMX inicializa Alpine antes del script del fragmento.');
$assert(!str_contains($view, 'x-data="mediaElfinderShell()"'), 'El markup no evalúa un factory global sin namespace que pueda producir ReferenceError.');
$assert(str_contains($view, '#main-content:has(#media-elfinder-page.media-elfinder-page--files) { display: flex; flex-direction: column; min-height: 0; }'), 'La superficie de Medios habilita el eje flex necesario en el contenedor del workspace.');
$assert(str_contains($view, '#media-elfinder-page.media-elfinder-page--files > .media-elfinder-card { flex: 1 1 auto; min-height: 0; }'), 'La tarjeta del explorador ocupa el espacio restante de la página.');
$assert(str_contains($view, '.media-elfinder-shell--full { height: auto; min-height: 0; flex: 1 1 auto;'), 'El shell normal no queda limitado a una altura fija de viewport.');
$assert(str_contains($view, 'media-elfinder-card overflow-hidden flex flex-col w-full min-h-0'), 'La tarjeta conserva una columna flex con altura mínima controlable.');
$assert(!str_contains($view, 'class="flex items-center justify-between border-b border-secondary/10 bg-neutral/30 w-full shrink-0"\n             class='), 'La cabecera no conserva atributos class duplicados.');
$assert(substr_count($view, "frame.style.removeProperty('height')") >= 2 && substr_count($view, "target.style.removeProperty('height')") >= 1 && substr_count($view, "parent.style.removeProperty('height')") >= 1, 'Alpine libera cualquier altura inline y deja que el flex del host gobierne el iframe.');
$assert(!str_contains($view, "frame.style.height = '520px'") && !str_contains($view, "parent.style.height = '520px'"), 'El lifecycle no vuelve a bloquear el explorador en un fallback de 520px.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
