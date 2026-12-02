<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$admin = (string) file_get_contents($root . '/admin.php');
$endpoint = (string) file_get_contents($root . '/actions/usuarios/save_setting.php');
$themes = (string) file_get_contents($root . '/views/configuracion_temas.php');
$catalog = (string) file_get_contents($root . '/views/partials/theme_catalog.php');
$echarts = (string) file_get_contents($root . '/assets/js/core-echarts.js');
$topbar = (string) file_get_contents($root . '/views/topbar_icons.php');
$runtime = (string) file_get_contents($root . '/assets/js/core-theme-runtime.js');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    fwrite(STDOUT, "[PASS] {$message}\n");
};

$assert(str_contains($admin, "assets/js/core-theme-runtime.js"), 'El shell carga la primitive global de tema.');
$assert(str_contains($endpoint, "['theme_runtime'] = \$themeRuntimePayload"), 'El guardado de theme_slug devuelve el payload resuelto de forma aditiva.');
$assert(str_contains($themes, 'window.CoreThemeRuntime.apply(payload.theme_runtime)'), 'El selector local aplica el payload sin recargar el documento.');
$assert(str_contains($catalog, 'window.CoreThemeRuntime.apply(payload.theme_runtime)'), 'El catálogo Theme Studio aplica el payload sin recargar el documento.');
$assert(!str_contains($catalog, 'window.location.reload()'), 'El catálogo no depende de una recarga completa para aplicar el tema.');
$assert(str_contains($echarts, "addEventListener('crm:theme-applied'"), 'Los gráficos canvas se reconstruyen al cambiar el tema.');
$assert(str_contains($topbar, 'data-theme-toggle="1"') && str_contains($topbar, "'counterpart'"), 'La topbar declara un conmutador accesible para la pareja de temas.');
$assert(str_contains($runtime, 'data-theme-toggle-slug') && str_contains($runtime, 'theme_slug') && str_contains($runtime, 'refreshTopbar'), 'CoreThemeRuntime persiste y aplica el modo par sin recarga completa.');
