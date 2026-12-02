<?php

declare(strict_types=1);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$view = (string) file_get_contents(dirname(__DIR__) . '/views/apps.php');
$asset = dirname(__DIR__) . '/assets/images/hermes-agent.png';
$downloadUrl = 'https://hermes-agent.nousresearch.com/#downloads';

$assert(is_file($asset), 'Hermes Agent usa un asset local del CRM.');
$assert(str_contains($view, "assets/images/hermes-agent.png"), 'La vista referencia el asset local de Hermes Agent.');
$assert(str_contains($view, 'Agentes de IA'), 'La vista separa la categoría de agentes de IA.');
$assert(str_contains($view, 'Hermes Agent'), 'La vista identifica Hermes Agent.');
$assert(substr_count($view, $downloadUrl) === 3, 'Hermes Agent expone las tres descargas oficiales.');
$assert(str_contains($view, 'Descargar Windows') && str_contains($view, 'Descargar Linux') && str_contains($view, 'Descargar macOS'), 'La vista etiqueta cada plataforma.');
$assert(str_contains($view, 'id="nexgestion-app-heading"') && str_contains($view, 'id="hermes-agent-heading"'), 'Cada programa tiene un panel identificado.');
$assert(str_contains($view, 'border-l-blue-600') && str_contains($view, 'border-l-rose-600'), 'Cada panel tiene un borde de acento propio.');
foreach (['data-lucide="monitor"', 'data-lucide="terminal"', 'data-lucide="command"', 'data-lucide="smartphone"'] as $icon) {
    $assert(str_contains($view, $icon), 'Las descargas usan iconos de plataforma.');
}

fwrite(STDOUT, "OK apps AI agents contract\n");
