<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sourceRoots = ['actions', 'api', 'assets', 'modules', 'modules_lab', 'src', 'views'];
$sourceFiles = [$root . '/admin.php', $root . '/router.php'];
$excludedSegments = [
    DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR,
    DIRECTORY_SEPARATOR . 'graphify-out' . DIRECTORY_SEPARATOR,
    DIRECTORY_SEPARATOR . 'node_modules' . DIRECTORY_SEPARATOR,
    DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR,
];
$allowedExtensions = ['css', 'html', 'htm', 'js', 'mjs', 'cjs', 'php', 'scss', 'twig'];

foreach ($sourceRoots as $sourceRoot) {
    $directory = $root . '/' . $sourceRoot;
    if (!is_dir($directory)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || !in_array(strtolower($file->getExtension()), $allowedExtensions, true)) {
            continue;
        }
        $path = $file->getPathname();
        if (str_ends_with($path, '.bundle.js') || str_ends_with($path, '.min.js')) {
            continue;
        }
        foreach ($excludedSegments as $segment) {
            if (str_contains($path, $segment)) {
                continue 2;
            }
        }
        $sourceFiles[] = $path;
    }
}

$legacyAttributes = [
    'coreSelectNative',
    'data-core-select-native',
    'data-core-select-multiple',
    'data-core-select-compact',
    'data-core-select-dropbox-wrapper',
    'data-core-select-clear',
    'data-core-select-min-search',
    'data-core-select-search="0"',
];
$retiredTokens = [
    'Virtual' . 'Select',
    'vscomp',
    'core-vselect',
    'vs-combo',
    'assets/vendor/' . 'virtual-select',
];
$violations = [];

foreach (array_values(array_unique($sourceFiles)) as $path) {
    $source = (string) file_get_contents($path);
    $relative = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);
    foreach ($retiredTokens as $token) {
        if (stripos($source, $token) !== false) {
            $violations[] = $relative . ': referencia retirada ' . $token;
        }
    }
    foreach ($legacyAttributes as $attribute) {
        if (str_contains($source, $attribute)) {
            $violations[] = $relative . ': atributo descatalogado ' . $attribute;
        }
    }
    foreach (preg_split('/\R/', $source) ?: [] as $lineNumber => $line) {
        $lineWithoutCoreCalls = preg_replace(
            '/(?:window\.)?Core(?:Select|Datepicker)(?:\.|\?\.)(?:getValue|setValue|setOptions)\s*\(/',
            '',
            $line
        ) ?? $line;
        if (
            preg_match('/(?:\.|\?\.)(?:setValue|setOptions)\s*\(/', $lineWithoutCoreCalls) === 1
        ) {
            $violations[] = $relative . ':' . ($lineNumber + 1) . ': API directa setValue/setOptions sobre consumidor';
        }
        if (preg_match('/\b(?:[A-Za-z_$][A-Za-z0-9_$]*Select|select|field|fields\.[A-Za-z0-9_$]+)(?:\.|\?\.)getValue\s*\(/', $lineWithoutCoreCalls) === 1) {
            $violations[] = $relative . ':' . ($lineNumber + 1) . ': API directa getValue sobre selector';
        }
    }
}

$erpArchitecture = (string) file_get_contents($root . '/PROMPTS/arquitectura/erp_modular_arquitectura.md');
if (str_contains($erpArchitecture, 'Virtual Select')) {
    $violations[] = 'PROMPTS/arquitectura/erp_modular_arquitectura.md: recomendación arquitectónica retirada';
}
if (is_dir($root . '/assets/vendor/virtual-select')) {
    $violations[] = 'assets/vendor/virtual-select: directorio retirado todavía presente';
}

if ($violations !== []) {
    fwrite(STDERR, implode(PHP_EOL, $violations) . PHP_EOL);
    exit(1);
}

echo "core_select_legacy_guard_test: OK\n";
