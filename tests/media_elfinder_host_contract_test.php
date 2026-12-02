<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$host = (string) file_get_contents($root . '/elfinder_host.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($host, '$url = app_path($path);') && str_contains($host, "'build='"), 'Los assets dinámicos de elFinder usan rutas root-relative versionadas del CRM.');
$assert(str_contains($host, "if (!str_starts_with(\$url, '/'))") && str_contains($host, "'/' . ltrim(\$url, '/')"), 'El host normaliza la ruta para que elFinder nunca la resuelva bajo su directorio /assets/vendor/elfinder/.');
$assert(!str_contains($host, '$_SERVER[\'HTTP_HOST\']') && !str_contains($host, '$_SERVER[\'HTTPS\']'), 'El host no fabrica URLs de assets con cabeceras del backend/proxy.');
$assert(str_contains($host, '$efAbsUrl(\'assets/css/elfinder-theme.css\')'), 'El override de elFinder conserva la ruta same-origin mediante el helper común.');
$assert(str_contains($host, '$efAbsUrl(\'assets/vendor/elfinder-material-theme/css/theme.min.css\')'), 'El tema Material conserva la ruta same-origin mediante el helper común.');
$assert(str_contains($host, 'id="elfinder-material-theme"') && str_contains($host, 'id="elfinder-crm-override"'), 'El tema Material y el override CRM se cargan como hojas same-origin antes de inicializar elFinder.');
$assert(!str_contains($host, 'cssurls:') && !str_contains($host, 'fm.changeTheme('), 'El host no delega CSS root-relative al resolvedor interno de elFinder.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
