<?php
/**
 * Audita aliases públicos declarados por módulos.
 *
 * Reglas:
 * - No puede haber dos módulos declarando el mismo alias_path.
 * - Un módulo no puede reclamar aliases reservados por el core.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$modulesDir = $root . DIRECTORY_SEPARATOR . 'modules';

if (!is_dir($modulesDir)) {
    fwrite(STDERR, "No existe directorio modules/\n");
    exit(1);
}

$reservedAliases = [
    'api',
    'api/v1',
    'api/docs.php',
    'api/guide.php',
    'api/openapi.php',
    'admin',
    'login',
    'logout',
    'portal',
    'reset',
    'recuperar',
];

$manifestFiles = glob($modulesDir . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'manifest.json') ?: [];
sort($manifestFiles, SORT_STRING);

$errors = [];
$summary = [
    'manifests' => count($manifestFiles),
    'aliases' => 0,
];
$ownersByAlias = [];

foreach ($manifestFiles as $manifestPath) {
    $moduleDir = dirname($manifestPath);
    $fallbackSlug = basename($moduleDir);
    $decoded = json_decode((string) file_get_contents($manifestPath), true);
    if (!is_array($decoded)) {
        $errors[] = "{$manifestPath}: JSON inválido.";
        continue;
    }

    $slug = strtolower(trim((string) ($decoded['slug'] ?? $fallbackSlug)));
    $publicEndpoints = is_array($decoded['public_endpoints'] ?? null) ? $decoded['public_endpoints'] : [];
    foreach ($publicEndpoints as $idx => $endpoint) {
        if (!is_array($endpoint)) {
            continue;
        }
        $alias = strtolower(trim((string) ($endpoint['suggested_alias'] ?? '')));
        $alias = trim(str_replace('\\', '/', $alias), '/');
        if ($alias === '') {
            continue;
        }

        $summary['aliases']++;

        if (in_array($alias, $reservedAliases, true)) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] usa alias reservado del core ({$alias}).";
        }

        if (isset($ownersByAlias[$alias]) && $ownersByAlias[$alias] !== $slug) {
            $errors[] = "{$manifestPath}: alias duplicado ({$alias}) ya declarado por módulo {$ownersByAlias[$alias]}.";
            continue;
        }
        $ownersByAlias[$alias] = $slug;
    }
}

$apiV1BridgePath = $root . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1' . DIRECTORY_SEPARATOR . 'index.php';
if (!is_file($apiV1BridgePath)) {
    $errors[] = "api/v1/index.php: falta puente de compatibilidad hacia la API core.";
} else {
    $bridgeContent = (string) file_get_contents($apiV1BridgePath);
    if (!str_contains($bridgeContent, "__DIR__ . '/../index.php'")) {
        $errors[] = "api/v1/index.php: debe delegar directamente en api/index.php.";
    }
    if (str_contains($bridgeContent, '$_GET[\'public_alias\']') || str_contains($bridgeContent, '$_GET["public_alias"]')) {
        $errors[] = "api/v1/index.php: no puede seguir actuando como alias público modular.";
    }
    if (str_contains($bridgeContent, "/router.php") || str_contains($bridgeContent, "'../router.php'") || str_contains($bridgeContent, '"../router.php"')) {
        $errors[] = "api/v1/index.php: no puede delegar en router.php.";
    }
}

$apiV1AliasMarkerPath = $root . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1' . DIRECTORY_SEPARATOR . '.nex_public_alias';
if (is_file($apiV1AliasMarkerPath)) {
    $errors[] = "api/v1/.nex_public_alias: no debe existir en un namespace reservado del core.";
}

if ($errors !== []) {
    fwrite(STDERR, "Public alias audit FAILED\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "ERROR: {$error}\n");
    }
    fwrite(STDOUT, "Resumen: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    exit(1);
}

fwrite(STDOUT, "Public alias audit OK: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
exit(0);
