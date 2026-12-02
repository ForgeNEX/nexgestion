<?php
/**
 * Sirve el manifest JSON del tema elFinder Material - Dark Blue
 * La cssurls apunta a los assets locales del servidor.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

$cssUrl = app_path('assets/vendor/elfinder-material-theme/css/theme.min.css');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: max-age=86400');
echo json_encode([
    'name'        => 'Material Dark Blue',
    'cssurls'     => $cssUrl,
    'author'      => 'Róbert Kelčák',
    'license'     => 'MIT',
    'description' => 'Material Design theme for elFinder',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
