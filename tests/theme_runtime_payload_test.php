<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Themes\ThemeManager;

$manager = new ThemeManager(__DIR__ . '/../themes');
$theme = $manager->resolveTheme('nexo-foundation');
$payload = $manager->buildRuntimePayload($theme, 'user');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    fwrite(STDOUT, "[PASS] {$message}\n");
};

$assert(($payload['slug'] ?? '') === 'nexo-foundation', 'El payload identifica el tema resuelto.');
$assert(($payload['attributes']['data-ds-v2'] ?? '') === '1', 'El payload activa Theme V2 para un tema nativo.');
$assert(($payload['attributes']['data-ds-layout-mode'] ?? '') === 'user', 'El payload conserva el modo de layout del usuario.');
$assert(($payload['attributes']['data-ds-card'] ?? '') === 'elevated', 'El payload transporta las recetas visuales del tema.');
$assert(($payload['attributes']['data-ds-layout-shell'] ?? '') === 'framed-workspace', 'Foundation activa el marco solo mediante su receta de shell.');
$assert(str_contains((string) ($payload['css'] ?? ''), '--ds-semantic-surface-canvas:'), 'El payload incluye el CSS compilado completo.');
$assert(($payload['variables']['--color-primary'] ?? '') !== '', 'El payload mantiene las variables legacy compatibles.');
$assert(($payload['variables']['--sidebar-clickup-bg'] ?? '') === '#172B4D', 'El payload incluye la piel del sidebar ClickUp.');
$assert(preg_match('/theme-fonts-local\\.css\\?v=\\d+$/', (string) ($payload['fontsHref'] ?? '')) === 1, 'El payload versiona la hoja de fuentes locales.');
$assert(($payload['appearance'] ?? '') === 'light', 'El payload publica la apariencia del navegador.');
$assert(preg_match('/^#[0-9a-f]{6}$/i', (string) ($payload['browserColor'] ?? '')) === 1, 'El color del navegador queda validado.');
$assert(preg_match('/^#[0-9a-f]{6}$/i', (string) ($payload['logoColor'] ?? '')) === 1, 'El color del logotipo queda resuelto junto al tema.');

$darkPayload = $manager->buildRuntimePayload($manager->resolveTheme('nexo-foundation-dark'), 'theme');
$assert(($darkPayload['slug'] ?? '') === 'nexo-foundation-dark', 'El payload resuelve la receta oscura Foundation.');
$assert(($darkPayload['appearance'] ?? '') === 'dark', 'El payload oscuro publica apariencia dark.');
$assert(($darkPayload['attributes']['data-ds-appearance'] ?? '') === 'dark', 'El payload oscuro actualiza el atributo de apariencia.');
$assert(($darkPayload['attributes']['data-ds-layout-shell'] ?? '') === 'framed-workspace', 'La pareja oscura conserva la misma geometría del marco.');
$assert(
    ($darkPayload['browserColor'] ?? '') !== ($payload['browserColor'] ?? ''),
    'La receta oscura publica un color de navegador distinto a la clara.'
);

foreach ($manager->getThemes() as $installedTheme) {
    $installedPayload = $manager->buildRuntimePayload($installedTheme, 'theme');
    $assert(
        json_encode($installedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !== false,
        'El payload runtime es serializable para ' . (string) ($installedTheme['slug'] ?? 'tema-desconocido') . '.'
    );
}
