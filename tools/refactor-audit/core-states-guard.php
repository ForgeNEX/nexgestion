<?php
declare(strict_types=1);

$options = getopt('', ['surface:', 'require-error']);
$baseDir = realpath(__DIR__ . '/../../') ?: getcwd();

$normalizeOptionValues = static function (mixed $value): array {
    if ($value === false || $value === null) {
        return [];
    }
    $values = is_array($value) ? $value : [$value];
    $normalized = [];
    foreach ($values as $entry) {
        foreach (explode(',', (string) $entry) as $item) {
            $item = trim($item);
            if ($item !== '') {
                $normalized[] = $item;
            }
        }
    }

    return $normalized;
};

$requestedSurfaces = $normalizeOptionValues($options['surface'] ?? null);
$requireErrorForCustomSurfaces = array_key_exists('require-error', $options);

if ($requestedSurfaces === []) {
    fwrite(STDERR, "Uso: php tools/refactor-audit/core-states-guard.php --surface=prospectos-list,clientes-list\n");
    fwrite(STDERR, "Tambien admite fixtures como --surface=fixture-id:tests/fixtures/core_states_guard/valid.php [--require-error].\n");
    exit(1);
}

$adoptedSurfaces = [
    'prospectos-list' => [
        'file' => 'views/prospectos.php',
        'require_error' => true,
        'required_markers' => [
            "include __DIR__ . '/partials/core_state.php';",
            'data-prospects-list-error',
            'prospects-grid-empty-by-columns',
        ],
    ],
    'clientes-list' => [
        'file' => 'views/partials/clientes/lista.php',
        'require_error' => false,
        'required_markers' => [
            "include __DIR__ . '/../core_state.php';",
            'clients-grid-empty-by-columns',
        ],
    ],
];

$sharedPartialPath = realpath($baseDir . '/views/partials/core_state.php');
$failures = 0;

$reportFailure = static function (string $message) use (&$failures): void {
    fwrite(STDERR, "[FAIL] {$message}\n");
    $failures++;
};

$resolvePath = static function (string $relativePath) use ($baseDir): ?string {
    $path = realpath($baseDir . DIRECTORY_SEPARATOR . ltrim($relativePath, DIRECTORY_SEPARATOR));
    if ($path === false || !is_file($path)) {
        return null;
    }
    if ($path !== $baseDir && strpos($path, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
        return null;
    }

    return $path;
};

$hasKind = static function (string $code, string $kind): bool {
    return preg_match('/[\'"]kind[\'"]\s*=>[^\n;\]]*[\'"]' . preg_quote($kind, '/') . '[\'"]/', $code) === 1;
};

if ($sharedPartialPath === false || !is_file($sharedPartialPath)) {
    $reportFailure('Falta views/partials/core_state.php.');
} else {
    $partial = (string) file_get_contents($sharedPartialPath);
    $partialChecks = [
        "if (!in_array(\$kind, ['empty', 'no_results', 'error'], true))" => 'kind debe limitarse a empty/no_results/error',
        "'data-core-state' => '1'" => 'data-core-state',
        "'data-core-state-kind' => \$kind" => 'data-core-state-kind',
        "'data-core-state-region' => \$region" => 'data-core-state-region',
        "'data-ds-component' => 'state'" => 'data-ds-component=state',
        "\$defaultRole = \$kind === 'error' ? 'alert' : 'status'" => 'roles ARIA por kind',
        "\$kind === 'error' ? 'assertive' : 'polite'" => 'aria-live por kind',
        'data-ds-accent-role="icon"' => 'icon tile temable',
    ];
    foreach ($partialChecks as $needle => $label) {
        if (!str_contains($partial, $needle)) {
            $reportFailure("core_state.php no cumple el contrato mínimo: {$label}.");
        }
    }

    if ($failures === 0) {
        echo "[PASS] CoreStates partial expone contrato mínimo empty/no_results/error.\n";
    }
}

$forbiddenLocalStatePatterns = [
    'w-12 h-12 bg-neutral rounded-md flex items-center justify-center' => 'estado vacío local con utilidades físicas',
    'w-12 h-12 bg-red-500/10 rounded-md' => 'estado de error local con utilidades físicas',
    '<p class="label-mono text-[10px] text-secondary">No hay registros visibles con los filtros de columnas.</p>' => 'estado inline local de columnas ocultas',
];

foreach ($requestedSurfaces as $surfaceSpec) {
    $surfaceId = $surfaceSpec;
    $relativeFile = null;
    $requireError = false;
    $requiredMarkers = [];

    if (isset($adoptedSurfaces[$surfaceSpec])) {
        $surface = $adoptedSurfaces[$surfaceSpec];
        $relativeFile = $surface['file'];
        $requireError = (bool) $surface['require_error'];
        $requiredMarkers = $surface['required_markers'];
    } elseif (str_contains($surfaceSpec, ':')) {
        [$surfaceId, $relativeFile] = array_map('trim', explode(':', $surfaceSpec, 2));
        $requireError = $requireErrorForCustomSurfaces;
        if ($surfaceId === '' || $relativeFile === '') {
            $reportFailure("Superficie CoreStates inválida: {$surfaceSpec}.");
            continue;
        }
    } else {
        $reportFailure("Superficie CoreStates desconocida: {$surfaceSpec}.");
        continue;
    }

    $path = $resolvePath((string) $relativeFile);
    if ($path === null) {
        $reportFailure("{$surfaceId}: archivo inválido o fuera del repositorio: {$relativeFile}.");
        continue;
    }

    $code = (string) file_get_contents($path);
    $surfaceFailuresBefore = $failures;

    if (!str_contains($code, 'core_state.php')) {
        $reportFailure("{$surfaceId}: debe delegar estados de bloque en core_state.php.");
    }
    foreach (['empty', 'no_results'] as $kind) {
        if (!$hasKind($code, $kind)) {
            $reportFailure("{$surfaceId}: falta declarar kind {$kind} en la superficie adoptada.");
        }
    }
    if ($requireError && !$hasKind($code, 'error')) {
        $reportFailure("{$surfaceId}: falta declarar kind error en la superficie adoptada.");
    }

    foreach ($requiredMarkers as $marker) {
        if (!str_contains($code, $marker)) {
            $reportFailure("{$surfaceId}: falta marcador requerido {$marker}.");
        }
    }

    foreach ($forbiddenLocalStatePatterns as $pattern => $label) {
        if (str_contains($code, $pattern)) {
            $reportFailure("{$surfaceId}: conserva {$label}; usar CoreStates.");
        }
    }

    if ($failures === $surfaceFailuresBefore) {
        echo "[PASS] {$surfaceId}: superficie CoreStates adoptada válida.\n";
    }
}

exit($failures > 0 ? 1 : 0);
