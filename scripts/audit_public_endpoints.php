<?php
/**
 * Audita endpoints públicos de módulos y marca riesgos contractuales básicos.
 *
 * Reglas:
 * - Todo modules/<slug>/public/*.php debe estar declarado en manifest.json > public_endpoints.
 * - Todo public_endpoint declarado debe apuntar a un archivo existente.
 * - El archivo debe mostrar control explícito de REQUEST_METHOD.
 * - Si el manifest permite mutaciones (POST/PUT/PATCH/DELETE), el archivo debe exponer
 *   al menos una señal clara de protección:
 *   - Same-Origin para formularios navegador
 *   - firma/HMAC
 *   - API key / bearer / token
 *   - sesión / password / portal autenticado
 * - Si el archivo usa $pdo o helpers core, debe cargar bootstrap suficiente.
 *
 * Salida:
 * - STDERR: errores y avisos
 * - STDOUT: resumen
 * Exit code:
 * - 0 si no hay errores
 * - 1 si hay errores
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$modulesDir = $root . DIRECTORY_SEPARATOR . 'modules';

if (!is_dir($modulesDir)) {
    fwrite(STDERR, "No existe directorio modules/\n");
    exit(1);
}

$publicFiles = [];
$manifestFiles = [];

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($modulesDir, FilesystemIterator::SKIP_DOTS)
);

foreach ($it as $fileInfo) {
    if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
        continue;
    }

    $path = $fileInfo->getPathname();
    $normalized = str_replace('\\', '/', $path);

    if (strtolower($fileInfo->getFilename()) === 'manifest.json') {
        $manifestFiles[] = $path;
        continue;
    }

    if (str_ends_with($normalized, '.php') && str_contains($normalized, '/public/')) {
        $publicFiles[] = $path;
    }
}

sort($manifestFiles);
sort($publicFiles);

$manifestsBySlug = [];
$declaredBySlug = [];
$errors = [];
$warnings = [];

foreach ($manifestFiles as $manifestPath) {
    $moduleDir = dirname($manifestPath);
    $slug = basename($moduleDir);
    $raw = (string) file_get_contents($manifestPath);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $errors[] = "{$manifestPath}: JSON inválido.";
        continue;
    }

    $manifestsBySlug[$slug] = $manifestPath;
    $publicEndpoints = is_array($decoded['public_endpoints'] ?? null) ? $decoded['public_endpoints'] : [];
    $declaredBySlug[$slug] = [];

    foreach ($publicEndpoints as $idx => $entry) {
        if (!is_array($entry)) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] debe ser objeto.";
            continue;
        }

        $file = str_replace('\\', '/', trim((string) ($entry['file'] ?? '')));
        if ($file === '' || !str_starts_with($file, 'public/')) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] file inválido ({$file}).";
            continue;
        }

        $methods = [];
        foreach ((array) ($entry['methods'] ?? []) as $method) {
            $method = strtoupper(trim((string) $method));
            if ($method !== '') {
                $methods[] = $method;
            }
        }
        $methods = array_values(array_unique($methods));
        if ($methods === []) {
            $warnings[] = "{$manifestPath}: public_endpoints[{$idx}] sin methods[] explícito.";
            $methods = ['GET'];
        }

        $declaredBySlug[$slug][$file] = [
            'file' => $file,
            'methods' => $methods,
            'manifest' => $manifestPath,
            'index' => $idx,
        ];

        $absFile = $moduleDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
        if (!is_file($absFile)) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] apunta a archivo inexistente ({$file}).";
        }
    }
}

$signals = [
    'same_origin' => [
        'app_require_same_origin_for_public_write',
        'app_verify_same_origin_request',
    ],
    'signature' => [
        'HTTP_X_WP_SIGNATURE',
        'wp_connector_verify_signature',
        'signature',
        'hash_hmac',
        'hash_equals',
    ],
    'api_key' => [
        'HTTP_X_API_KEY',
        'Authorization',
        'Bearer ',
        'api_key',
    ],
    'session' => [
        '$_SESSION',
        'session_start',
        'password_verify',
        'auth_get_current_user',
        'portal_auth_',
    ],
    'token' => [
        '$_GET[\'token\']',
        '$_POST[\'token\']',
        'token=',
        'oauth',
        'code_verifier',
    ],
];

$collectAuditContent = static function (string $path, int $depth = 0) use (&$collectAuditContent): string {
    if ($depth > 2 || !is_file($path)) {
        return '';
    }

    $content = (string) file_get_contents($path);
    $combined = $content;

    if (preg_match_all("#(?:require|require_once|include|include_once)\s+__DIR__\s*\.\s*'([^']+\.php)'#i", $content, $matches)) {
        foreach ((array) ($matches[1] ?? []) as $relative) {
            $candidate = realpath(dirname($path) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative));
            if (is_string($candidate) && is_file($candidate)) {
                $combined .= "\n" . $collectAuditContent($candidate, $depth + 1);
            }
        }
    }

    return $combined;
};

$summary = [
    'public_files' => count($publicFiles),
    'declared_public_endpoints' => 0,
    'mutating_endpoints' => 0,
];

foreach ($declaredBySlug as $entries) {
    $summary['declared_public_endpoints'] += count($entries);
    foreach ($entries as $entry) {
        if (array_intersect($entry['methods'], ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            $summary['mutating_endpoints']++;
        }
    }
}

foreach ($publicFiles as $publicPath) {
    $normalized = str_replace('\\', '/', $publicPath);
    if (!preg_match('#/modules/([^/]+)/(.+)$#', $normalized, $m)) {
        continue;
    }

    $slug = $m[1];
    $relativePath = $m[2];
    $content = $collectAuditContent($publicPath);
    $manifestPath = $manifestsBySlug[$slug] ?? null;
    $declared = $declaredBySlug[$slug][$relativePath] ?? null;

    if ($manifestPath === null) {
        $errors[] = "{$publicPath}: módulo sin manifest.json detectable.";
        continue;
    }

    if ($declared === null) {
        $errors[] = "{$publicPath}: archivo público sin declarar en manifest.json > public_endpoints.";
        continue;
    }

    $methods = $declared['methods'];
    $hasMutatingMethod = count(array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE'])) > 0;
    $hasRequestMethodCheck = str_contains($content, 'REQUEST_METHOD');
    $usesPdo = preg_match('/(?<![A-Za-z0-9_])\$pdo(?![A-Za-z0-9_])/', $content) === 1;
    $usesHelperFns = str_contains($content, 'app_') || str_contains($content, 's(');
    $loadsDb = str_contains($content, 'db.php');
    $loadsHelpers = str_contains($content, 'helpers.php');
    $loadsModuleHelpers = str_contains($content, 'includes/helpers.php')
        || str_contains($content, 'lib/bootstrap.php')
        || str_contains($content, 'views/_helpers.php')
        || str_contains($content, 'portal_auth.php')
        || str_contains($content, 'config.php');

    if (!$hasRequestMethodCheck) {
        $warnings[] = "{$publicPath}: no muestra control explícito de REQUEST_METHOD en el propio archivo.";
    }

    if (($usesPdo || $usesHelperFns) && !$loadsDb && !$loadsHelpers && !$loadsModuleHelpers) {
        $warnings[] = "{$publicPath}: usa \$pdo/helpers sin bootstrap visible propio; revisar dependencia implícita del router.";
    }

    if ($hasMutatingMethod) {
        $matchedSignals = [];
        foreach ($signals as $signalName => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($content, $needle)) {
                    $matchedSignals[] = $signalName;
                    break;
                }
            }
        }
        $matchedSignals = array_values(array_unique($matchedSignals));

        if ($matchedSignals === []) {
            $errors[] = "{$publicPath}: endpoint con métodos mutantes (" . implode(',', $methods) . ") sin señal visible de protección contractual.";
        } else {
            $hasBrowserSameOrigin = in_array('same_origin', $matchedSignals, true);
            $hasExternalAuth = count(array_intersect($matchedSignals, ['signature', 'api_key', 'token', 'session'])) > 0;
            if (!$hasBrowserSameOrigin && !$hasExternalAuth) {
                $errors[] = "{$publicPath}: muta datos pero no deja claro Same-Origin, firma, token, API key o sesión.";
            }
        }
    }
}

foreach ($declaredBySlug as $slug => $entries) {
    foreach ($entries as $file => $entry) {
        $abs = $modulesDir . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
        if (!is_file($abs)) {
            continue;
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Public endpoint audit FAILED\n");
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

fwrite(STDOUT, "Public endpoint audit OK: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
exit(0);
