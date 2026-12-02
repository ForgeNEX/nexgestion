<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script debe ejecutarse por CLI.\n");
    exit(1);
}

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    fwrite(STDERR, "No se pudo resolver la raiz del proyecto.\n");
    exit(1);
}

$requestedRoots = array_slice($argv, 1);
$scanRoots = [];
if ($requestedRoots === []) {
    $scanRoots = [
        $root . DIRECTORY_SEPARATOR . 'views',
        $root . DIRECTORY_SEPARATOR . 'modules',
    ];
} else {
    foreach ($requestedRoots as $requestedRoot) {
        $resolved = realpath($root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $requestedRoot));
        if ($resolved !== false) {
            $scanRoots[] = $resolved;
        }
    }
}

$allowedExtensions = ['php'];
$patterns = [
    'datalist' => '/<datalist\b/i',
    'input_list' => '/<input\b[^>]*\blist="/i',
    'select_plain' => '/<select\b(?![^>]*\bdata-core-select\b)[^>]*>/i',
    'textual_enum_input' => '/<input\b[^>]*type="text"[^>]*name="(?:category|status|priority|group|role|tipo|estado)"/i',
];

$results = [];

foreach ($scanRoots as $scanRoot) {
    if (!is_dir($scanRoot)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scanRoot, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
            continue;
        }

        $extension = strtolower((string) $fileInfo->getExtension());
        if (!in_array($extension, $allowedExtensions, true)) {
            continue;
        }

        $path = $fileInfo->getPathname();
        $relativePath = str_replace($root . DIRECTORY_SEPARATOR, '', $path);
        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            continue;
        }

        foreach ($lines as $lineNumber => $line) {
            foreach ($patterns as $patternKey => $pattern) {
                if (preg_match($pattern, $line) !== 1) {
                    continue;
                }

                $results[$patternKey][] = [
                    'file' => str_replace(DIRECTORY_SEPARATOR, '/', $relativePath),
                    'line' => $lineNumber + 1,
                    'code' => trim($line),
                ];
            }
        }
    }
}

foreach ($patterns as $patternKey => $_pattern) {
    $matches = $results[$patternKey] ?? [];
    echo "## {$patternKey} (" . count($matches) . ")\n";
    foreach ($matches as $match) {
        echo $match['file'] . ':' . $match['line'] . ' ' . $match['code'] . "\n";
    }
    echo "\n";
}
