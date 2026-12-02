<?php
/**
 * Audita los wrappers físicos autogenerados para aliases públicos.
 *
 * Reglas:
 * - Cada alias activo en `public_route_aliases` debe tener dispatcher materializado.
 * - Todo `.nex_public_alias` debe corresponder a un alias activo.
 * - No puede existir ningún dispatcher gestionado bajo namespaces reservados del core.
 * - El `index.php` del wrapper debe inyectar `public_alias` y delegar en `router.php`.
 */

declare(strict_types=1);

$root = dirname(__DIR__);

ob_start();
require_once $root . DIRECTORY_SEPARATOR . 'db.php';
ob_end_clean();

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fwrite(STDERR, "No hay conexion PDO disponible.\n");
    exit(1);
}

$normalizeAlias = static function (string $aliasPath): string {
    $aliasPath = strtolower(trim($aliasPath));
    $aliasPath = str_replace('\\', '/', $aliasPath);
    $aliasPath = trim($aliasPath, '/');
    return preg_replace('#/+#', '/', $aliasPath) ?? '';
};

$reservedRoots = [
    'index.php',
    'router.php',
    'login.php',
    'login',
    'logout.php',
    'portal.php',
    'portal',
    'recuperar',
    'reset',
    'install.php',
    'actions',
    'assets',
    'uploads',
    'modules',
    'themes',
    'vendor',
    'src',
    'views',
    'db',
    'api',
    'admin',
];

$isReserved = static function (string $aliasPath) use ($normalizeAlias, $reservedRoots): bool {
    $aliasPath = $normalizeAlias($aliasPath);
    if ($aliasPath === '') {
        return false;
    }
    $firstSegment = strtolower((string) strtok($aliasPath, '/'));
    return in_array($firstSegment, $reservedRoots, true);
};

$stmt = $pdo->query("
    SELECT alias_path
    FROM public_route_aliases
    WHERE is_enabled = 1
");
$rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$activeAliases = [];
$errors = [];
$warnings = [];

foreach ($rows as $row) {
    $alias = $normalizeAlias((string) ($row['alias_path'] ?? ''));
    if ($alias === '') {
        continue;
    }
    if ($isReserved($alias)) {
        $errors[] = "Alias activo reservado detectado en public_route_aliases ({$alias}).";
        continue;
    }
    $activeAliases[$alias] = true;
}

$managedAliases = [];
$excludedDirs = [
    '.git',
    '.idea',
    '.vscode',
    'modules',
    'vendor',
    'node_modules',
    'uploads',
    'storage',
    'src',
    'views',
    'assets',
    'themes',
    'tmp',
    'cache',
];

$directoryIterator = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
$filterIterator = new RecursiveCallbackFilterIterator(
    $directoryIterator,
    static function (SplFileInfo $current, string $key, RecursiveIterator $iterator) use ($excludedDirs, $root): bool {
        $name = $current->getFilename();
        if ($current->isDir()) {
            if (in_array($name, $excludedDirs, true)) {
                return false;
            }
            $relative = ltrim(str_replace('\\', '/', substr($current->getPathname(), strlen($root))), '/');
            if ($relative !== '' && substr_count($relative, '/') >= 3) {
                return false;
            }
        }
        return true;
    }
);
$iterator = new RecursiveIteratorIterator(
    $filterIterator,
    RecursiveIteratorIterator::LEAVES_ONLY,
    RecursiveIteratorIterator::CATCH_GET_CHILD
);

foreach ($iterator as $fileInfo) {
    if (!$fileInfo->isFile() || $fileInfo->getFilename() !== '.nex_public_alias') {
        continue;
    }

    $markerPath = $fileInfo->getPathname();
    $aliasDir = dirname($markerPath);
    $indexPath = $aliasDir . DIRECTORY_SEPARATOR . 'index.php';
    $relativeDir = ltrim(str_replace('\\', '/', substr($aliasDir, strlen($root))), '/');
    $relativeDir = $normalizeAlias($relativeDir);
    $markerContent = (string) file_get_contents($markerPath);

    $markerAlias = '';
    if (preg_match('/^alias=(.+)$/m', $markerContent, $matches) === 1) {
        $markerAlias = $normalizeAlias((string) ($matches[1] ?? ''));
    }

    $alias = $markerAlias !== '' ? $markerAlias : $relativeDir;
    $managedAliases[$alias] = true;

    if ($alias === '') {
        $errors[] = "{$markerPath}: alias vacio.";
        continue;
    }
    if ($relativeDir !== '' && $alias !== $relativeDir) {
        $errors[] = "{$markerPath}: alias del marcador ({$alias}) no coincide con ruta materializada ({$relativeDir}).";
    }
    if ($isReserved($alias)) {
        $errors[] = "{$markerPath}: dispatcher gestionado dentro de namespace reservado ({$alias}).";
    }
    if (!is_file($indexPath)) {
        $errors[] = "{$markerPath}: falta index.php del dispatcher.";
        continue;
    }

    $indexContent = (string) file_get_contents($indexPath);
    if (!str_contains($indexContent, 'public_alias')) {
        $errors[] = "{$indexPath}: no inyecta public_alias.";
    }
    if (!str_contains($indexContent, 'router.php')) {
        $errors[] = "{$indexPath}: no delega en router.php.";
    }
    if (!isset($activeAliases[$alias])) {
        $warnings[] = "{$markerPath}: dispatcher materializado sin alias activo en BD ({$alias}).";
    }
}

foreach (array_keys($activeAliases) as $alias) {
    if (isset($managedAliases[$alias])) {
        continue;
    }

    $aliasDir = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $alias);
    $markerPath = $aliasDir . DIRECTORY_SEPARATOR . '.nex_public_alias';
    $indexPath = $aliasDir . DIRECTORY_SEPARATOR . 'index.php';

    if (!is_file($markerPath) || !is_file($indexPath)) {
        $errors[] = "Alias activo sin dispatcher materializado ({$alias}).";
    }
}

$summary = [
    'active_aliases' => count($activeAliases),
    'managed_dispatchers' => count($managedAliases),
    'warnings' => count($warnings),
];

if ($errors !== []) {
    fwrite(STDERR, "Public dispatcher audit FAILED\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "ERROR: {$error}\n");
    }
    foreach ($warnings as $warning) {
        fwrite(STDERR, "WARN: {$warning}\n");
    }
    fwrite(STDOUT, "Resumen: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    exit(1);
}

foreach ($warnings as $warning) {
    fwrite(STDERR, "WARN: {$warning}\n");
}

fwrite(STDOUT, "Public dispatcher audit OK: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
exit(0);
