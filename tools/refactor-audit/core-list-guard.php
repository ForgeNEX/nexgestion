<?php
declare(strict_types=1);

$options = getopt('', ['files:', 'require-v2', 'require-columns-surface:']);
$baseDir = realpath(__DIR__ . '/../../') ?: getcwd();
$requestedFiles = array_values(array_filter(array_map('trim', explode(',', (string) ($options['files'] ?? '')))));
$requireV2 = array_key_exists('require-v2', $options);
$requiredColumnsSurfaces = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) ($options['require-columns-surface'] ?? ''))
)));

if ($requestedFiles === []) {
    fwrite(STDERR, "Uso: php tools/refactor-audit/core-list-guard.php --files=views/tickets.php,... [--require-v2] [--require-columns-surface=surface-id]\n");
    exit(1);
}

$findListDefinitionBlock = static function (string $code, string $surfaceId): ?string {
    $pattern = '/new\s+ListDefinition\s*\(\s*[\'"]' . preg_quote($surfaceId, '/') . '[\'"]/';
    if (preg_match($pattern, $code, $match, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }

    $start = (int) $match[0][1];
    $include = strpos($code, 'core_list_complete.php', $start);
    if ($include === false) {
        return substr($code, $start);
    }

    return substr($code, $start, $include - $start);
};

$failures = 0;
foreach ($requestedFiles as $requestedFile) {
    $fileFailures = 0;
    $path = realpath($baseDir . DIRECTORY_SEPARATOR . $requestedFile);
    if ($path === false || !is_file($path) || strpos($path, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
        fwrite(STDERR, "[FAIL] Archivo invalido: {$requestedFile}\n");
        $failures++;
        continue;
    }

    $code = (string) file_get_contents($path);
    foreach ($requiredColumnsSurfaces as $surfaceId) {
        $surfaceBlock = $findListDefinitionBlock($code, $surfaceId);
        if ($surfaceBlock === null) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: no declara la superficie CoreList '{$surfaceId}'.\n");
            $failures++;
            $fileFailures++;
            continue;
        }

        if (preg_match('/contractVersion\s*:\s*[\'"]v2[\'"]/', $surfaceBlock) !== 1) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: la superficie '{$surfaceId}' debe declarar contractVersion v2.\n");
            $failures++;
            $fileFailures++;
        }
        if (preg_match('/\$coreListRowsMode\s*=\s*[\'"]columns[\'"]\s*;/', $surfaceBlock) !== 1) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: la superficie '{$surfaceId}' debe declarar el modo columns de CoreList.\n");
            $failures++;
            $fileFailures++;
        }
        if (preg_match('/\$coreListRowsHtml\s*=/', $surfaceBlock) === 1) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: la superficie '{$surfaceId}' no puede entregar filas HTML locales en modo columns.\n");
            $failures++;
            $fileFailures++;
        }
    }

    if ($fileFailures > 0) {
        continue;
    }

    $declaresV2 = preg_match('/contractVersion\s*:\s*[\'\"]v2[\'\"]|data-core-list-contract="v2"|[\'\"]data-core-list-contract[\'\"]\s*=>\s*[\'\"]v2[\'\"]/', $code) === 1;
    if ($requireV2 && !$declaresV2) {
        fwrite(STDERR, "[FAIL] {$requestedFile}: debe declarar el contrato completo CoreList v2.\n");
        $failures++;
        continue;
    }

    if ($declaresV2) {
        $requiredParts = [
            'ListDefinition' => 'definición',
            'ListState' => 'estado',
            'ListResult' => 'resultado',
            'core_list_complete.php' => 'compositor',
        ];
        $missingParts = [];
        foreach ($requiredParts as $needle => $label) {
            if (!str_contains($code, $needle)) {
                $missingParts[] = $label;
            }
        }
        if ($missingParts !== []) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: contrato completo incompleto; falta " . implode(', ', $missingParts) . ".\n");
            $failures++;
            continue;
        }

        $localChromePartials = [
            'core_list_surface.php',
            'core_table_toolbar.php',
            'core_table_filters_panel.php',
            'core_table_filters_popover.php',
            'core_table_columns_panel.php',
            'core_table_footer.php',
        ];
        $localChrome = array_values(array_filter(
            $localChromePartials,
            static fn(string $partial): bool => str_contains($code, $partial)
        ));
        $hasScopedNonListLegacyChrome = preg_match(
            '/\/\/ core-list-v1-chrome: non-list-modes\s*\?>\s*<\?php if \(\$(?:modo|mode) !== \'lista\'\):/',
            $code
        ) === 1;
        if ($localChrome !== [] && !$hasScopedNonListLegacyChrome) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: CoreList v2 no admite chrome local (" . implode(', ', $localChrome) . ").\n");
            $failures++;
            continue;
        }

        echo "[PASS] {$requestedFile}: contrato CoreList v2 completo" . ($hasScopedNonListLegacyChrome ? ' (chrome v1 acotado a modos no tabla)' : '') . ".\n";
        continue;
    }

    preg_match_all('/data-core-list="([^"]+)"|[\'\"]data-core-list[\'\"]\s*=>\s*[\'\"]([^\'\"]+)[\'\"]/', $code, $roots);
    $rootNames = array_filter(array_merge($roots[1] ?? [], $roots[2] ?? []));
    if ($rootNames === []) {
        fwrite(STDERR, "[FAIL] {$requestedFile}: falta data-core-list.\n");
        $failures++;
        continue;
    }

    preg_match_all('/data-core-list-toggle="([^"]+)"/', $code, $toggles);
    preg_match_all('/data-core-list-panel="([^"]+)"|[\'\"]data-core-list-panel[\'\"]\s*=>\s*[\'\"]([^\'\"]+)[\'\"]/', $code, $panels);
    $panelNames = array_flip(array_filter(array_merge($panels[1] ?? [], $panels[2] ?? [])));
    foreach (array_unique($toggles[1] ?? []) as $toggle) {
        if (!isset($panelNames[$toggle])) {
            fwrite(STDERR, "[FAIL] {$requestedFile}: el toggle '{$toggle}' no tiene panel CoreList.\n");
            $failures++;
            $fileFailures++;
        }
    }

    preg_match_all('/<(?:th|td)\b[^>]*\bdata-(?:grid|pp)-col=/is', $code, $legacyColumnTags);
    preg_match_all('/<(?:th|td)\b[^>]*\bdata-core-list-column=/is', $code, $coreColumnTags);
    $legacyColumns = count($legacyColumnTags[0] ?? []);
    $coreColumns = count($coreColumnTags[0] ?? []);
    $usesLegacyColumnAdapter = $coreColumns === 0
        && preg_match('/data-core-list-contract="v1"|[\'\"]data-core-list-contract[\'\"]\s*=>\s*[\'\"]v1[\'\"]/', $code) === 1
        && substr_count($code, 'data-core-list-column-toggle=') > 0;
    if ($legacyColumns > 0 && $coreColumns < $legacyColumns && !$usesLegacyColumnAdapter) {
        fwrite(STDERR, "[FAIL] {$requestedFile}: faltan marcas data-core-list-column ({$coreColumns}/{$legacyColumns}).\n");
        $failures++;
        $fileFailures++;
    }

    if ($legacyColumns > 0 && substr_count($code, 'data-core-list-column-toggle=') === 0) {
        fwrite(STDERR, "[FAIL] {$requestedFile}: faltan toggles de columna CoreList.\n");
        $failures++;
        $fileFailures++;
    }

    if ($fileFailures === 0) {
        echo "[PASS] {$requestedFile}: contrato CoreList valido.\n";
    }
}

exit($failures > 0 ? 1 : 0);
