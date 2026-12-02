<?php
declare(strict_types=1);

$options = getopt('', ['files:']);
$baseDir = realpath(__DIR__ . '/../../') ?: getcwd();
$requestedFiles = array_values(array_filter(array_map('trim', explode(',', (string) ($options['files'] ?? '')))));

if ($requestedFiles === []) {
    fwrite(STDERR, "Uso: php tools/refactor-audit/core-form-guard.php --files=views/perfil.php,...\n");
    exit(1);
}

$visualUtilityPattern = '/(?:^|\s)(?:bg-[\w\[\/.-]+|border(?:-[\w\[\/.-]+)?|rounded(?:-[\w\[\/.-]+)?|p[xy]?-[\w\[\/.-]+|h-[\w\[\/.-]+|text-(?:xs|sm|base|lg|xl)|focus:[\w\[\/:-]+)/';
$canonicalControlPattern = '/\b(?:core-form-control|core-pines-modal__input|core-form-choice__control)\b/';
$canonicalActionPattern = '/\b(?:core-action|core-pines-modal__(?:primary|secondary|danger)-action|core-pines-modal__close)\b/';
$failures = 0;

foreach ($requestedFiles as $requestedFile) {
    $path = realpath($baseDir . DIRECTORY_SEPARATOR . $requestedFile);
    if ($path === false || !is_file($path) || strpos($path, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
        fwrite(STDERR, "[FAIL] Archivo invalido: {$requestedFile}\n");
        $failures++;
        continue;
    }

    $code = (string) file_get_contents($path);
    $fileFailures = 0;
    preg_match_all('/<(input|select|textarea)\b([^>]*)>/is', $code, $controls, PREG_SET_ORDER);
    foreach ($controls as $control) {
        $tag = strtolower((string) ($control[1] ?? ''));
        $attributes = (string) ($control[2] ?? '');
        if ($tag === 'input' && preg_match('/\btype\s*=\s*([\'\"])hidden\1/i', $attributes) === 1) {
            continue;
        }
        if (preg_match('/\bclass\s*=\s*([\'\"])(.*?)\1/is', $attributes, $classMatch) !== 1) {
            continue;
        }
        $classes = (string) ($classMatch[2] ?? '');
        if (preg_match($canonicalControlPattern, $classes) === 1 || preg_match($visualUtilityPattern, $classes) !== 1) {
            continue;
        }
        fwrite(STDERR, "[FAIL] {$requestedFile}: {$tag} combina utilidades visuales locales; usar CoreForm/CoreChoice o un alias contractual.\n");
        $failures++;
        $fileFailures++;
    }

    preg_match_all('/<(button|a)\b([^>]*)>/is', $code, $actions, PREG_SET_ORDER);
    foreach ($actions as $action) {
        $tag = strtolower((string) ($action[1] ?? ''));
        $attributes = (string) ($action[2] ?? '');
        if ($tag === 'button' && preg_match('/\btype\s*=\s*([\'\"])(?:button|submit|reset)\1/i', $attributes) !== 1) {
            continue;
        }
        if (preg_match('/\bclass\s*=\s*([\'\"])(.*?)\1/is', $attributes, $classMatch) !== 1) {
            continue;
        }
        $classes = (string) ($classMatch[2] ?? '');
        if (preg_match($canonicalActionPattern, $classes) === 1 || preg_match($visualUtilityPattern, $classes) !== 1) {
            continue;
        }
        fwrite(STDERR, "[FAIL] {$requestedFile}: {$tag} combina utilidades visuales locales; usar CoreAction o un alias contractual.\n");
        $failures++;
        $fileFailures++;
    }

    if ($fileFailures === 0) {
        echo "[PASS] {$requestedFile}: no introduce controles ni acciones visuales fuera del contrato CoreForm.\n";
    }
}

exit($failures > 0 ? 1 : 0);
