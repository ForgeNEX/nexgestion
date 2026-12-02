<?php
/**
 * Bloquea nuevas escrituras de datos operativos dentro del árbol de código de
 * un módulo. Esas rutas se sustituyen al promover/actualizar un ZIP.
 *
 * Uso: php scripts/audit_module_storage_paths.php
 */

$root = dirname(__DIR__);
$modulesDir = $root . '/modules';
$violations = [];

$patterns = [
    '/(?:dirname\(__DIR__(?:,\s*\d+)?\)|__DIR__)\s*\.\s*[\'\"][^\'\"]*\/(?:storage|uploads)(?:\/|[\'\"])/i',
    '/modules\/[a-z0-9_-]+\/(?:storage|uploads)(?:\/|[\'\"])/i',
];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($modulesDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (str_contains($relative, '/db/seed.preview.php')) {
        continue;
    }
    $contents = (string) file_get_contents($file->getPathname());
    foreach (preg_split('/\R/', $contents) ?: [] as $index => $line) {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line) === 1) {
                $violations[] = $relative . ':' . ($index + 1) . ' ' . trim($line);
                break;
            }
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Module storage audit failed. Use app_module_upload_dir() or app_media(); module code must not write to its own storage/uploads.\n");
    fwrite(STDERR, implode("\n", $violations) . "\n");
    exit(1);
}

echo "Module storage audit OK\n";
