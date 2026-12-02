<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$view = (string) file_get_contents($baseDir . '/views/corechat.php');
$script = (string) file_get_contents($baseDir . '/assets/js/corechat-shell.js');
$css = (string) file_get_contents($baseDir . '/assets/css/corechat.css');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, "'is-publication-root': isPublicationRoot(message)"), 'La vista identifica visualmente la publicación original.');
$assert(str_contains($view, "'is-reply': !isPublicationRoot(message)"), 'La vista separa las respuestas del OP.');
$assert(str_contains($view, 'Publicación original'), 'La publicación original expone una etiqueta de jerarquía.');
$assert(str_contains($script, 'isPublicationRoot: function'), 'El shell determina el OP mediante la secuencia raíz del topic.');
$assert(str_contains($css, '.corechat-message-card.is-publication-root'), 'El OP tiene una superficie tintada propia.');
$assert(str_contains($css, '.corechat-message-card.is-reply'), 'Las respuestas tienen una superficie neutra y diferenciada.');
$assert(str_contains($css, '.corechat-message-card.is-own:not(.is-publication-root)'), 'El estilo de mensaje propio no anula el fondo del OP.');
$assert(str_contains($css, '--corechat-message-accent'), 'El color de autor se transmite como token visual sin fijar el fondo de cada mensaje.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
