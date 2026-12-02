<?php
declare(strict_types=1);

$opts = getopt('', ['path::', 'top::', 'min-loc::', 'out::', 'files::', 'ui-contract']);
$baseDir = realpath(__DIR__ . '/../../') ?: getcwd();
$scanPath = isset($opts['path']) ? (string)$opts['path'] : '.';
$top = isset($opts['top']) ? max(1, (int)$opts['top']) : 30;
$minLoc = isset($opts['min-loc']) ? max(1, (int)$opts['min-loc']) : 200;
$outBase = isset($opts['out']) ? (string)$opts['out'] : 'storage/reports/refactor-audit';
$uiContractEnabled = array_key_exists('ui-contract', $opts);
$requestedFiles = isset($opts['files'])
    ? array_values(array_filter(array_map('trim', explode(',', (string) $opts['files']))))
    : [];

$target = realpath($baseDir . DIRECTORY_SEPARATOR . $scanPath);
if ($target === false || !is_dir($target)) {
    fwrite(STDERR, "Ruta invalida: {$scanPath}\n");
    exit(1);
}

$excludedSegments = [
    DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR,
    DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR,
    DIRECTORY_SEPARATOR . 'node_modules' . DIRECTORY_SEPARATOR,
    DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR,
    // Copia de construccion: los mismos modulos otra vez, y ademas con arboles
    // sin permiso de lectura.
    DIRECTORY_SEPARATOR . 'docker' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR,
];

$files = [];
if ($requestedFiles !== []) {
    foreach ($requestedFiles as $requestedFile) {
        $path = realpath($baseDir . DIRECTORY_SEPARATOR . $requestedFile);
        if ($path === false || !is_file($path) || strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
            fwrite(STDERR, "Archivo PHP invalido: {$requestedFile}\n");
            continue;
        }
        if (strpos($path, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
            fwrite(STDERR, "Archivo fuera del proyecto: {$requestedFile}\n");
            continue;
        }
        $files[] = analyzePhpFile($path, $baseDir, $uiContractEnabled);
    }
} else {
    // PODAR ANTES DE DESCENDER. El filtro por segmentos de mas abajo llega
    // tarde: para entonces el iterador ya ha entrado en el directorio, y con
    // un arbol sin permiso de lectura -`docker/build/modules/...`- la
    // auditoria entera moria con una UnexpectedValueException sin analizar ni
    // un fichero. Se poda aqui, y CATCH_GET_CHILD cubre lo que aparezca luego.
    $recorrido = new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $entrada) use ($excludedSegments): bool {
            $ruta = $entrada->getPathname() . DIRECTORY_SEPARATOR;
            foreach ($excludedSegments as $segmento) {
                if (strpos($ruta, $segmento) !== false) {
                    return false;
                }
            }

            return !$entrada->isDir() || $entrada->isReadable();
        }
    );
    $rii = new RecursiveIteratorIterator(
        $recorrido,
        RecursiveIteratorIterator::LEAVES_ONLY,
        RecursiveIteratorIterator::CATCH_GET_CHILD
    );

    foreach ($rii as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }

        $path = $file->getPathname();
        $skip = false;
        foreach ($excludedSegments as $segment) {
            if (strpos($path, $segment) !== false) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }

        $files[] = analyzePhpFile($path, $baseDir, $uiContractEnabled);
    }
}

$files = array_values(array_filter($files, static fn(array $f): bool => $f['loc'] >= $minLoc));
usort($files, static fn(array $a, array $b): int => $b['priority_score'] <=> $a['priority_score']);
$topFiles = array_slice($files, 0, $top);

$outDir = dirname($outBase);
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

file_put_contents($outBase . '.json', json_encode([
    'generated_at' => date('c'),
    'base_dir' => $baseDir,
    'scan_path' => $scanPath,
    'requested_files' => $requestedFiles,
    'min_loc' => $minLoc,
    'top' => $top,
    'ui_contract_enabled' => $uiContractEnabled,
    'results' => $topFiles,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

file_put_contents($outBase . '.md', renderMarkdownReport($topFiles, $scanPath, $minLoc, $top, $uiContractEnabled));

echo "Audit generado:\n";
echo "- {$outBase}.md\n";
echo "- {$outBase}.json\n";

function analyzePhpFile(string $filePath, string $baseDir, bool $uiContractEnabled): array
{
    $code = (string)file_get_contents($filePath);
    $loc = substr_count($code, "\n") + 1;
    $tokens = token_get_all($code);

    $functionLines = [];
    $functionCount = 0;
    $pendingFunctionStart = null;
    $functionStartLine = null;
    $functionBraceDepth = 0;
    $latestLine = 1;

    foreach ($tokens as $token) {
        if (is_array($token)) {
            $latestLine = $token[2];
            if ($token[0] === T_FUNCTION) {
                $functionCount++;
                $pendingFunctionStart = $latestLine;
            }
            continue;
        }

        if ($token === '{') {
            if ($pendingFunctionStart !== null && $functionStartLine === null) {
                $functionStartLine = $pendingFunctionStart;
                $functionBraceDepth = 1;
                $pendingFunctionStart = null;
            } elseif ($functionStartLine !== null) {
                $functionBraceDepth++;
            }
            continue;
        }

        if ($token === '}' && $functionStartLine !== null) {
            $functionBraceDepth--;
            if ($functionBraceDepth <= 0) {
                $functionLines[] = max(1, $latestLine - $functionStartLine + 1);
                $functionStartLine = null;
                $functionBraceDepth = 0;
            }
        }
    }

    $maxFunctionLoc = !empty($functionLines) ? max($functionLines) : 0;

    $riskFlags = [];
    if (preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b/i', $code)) {
        $riskFlags[] = 'sql_inline';
    }
    if (preg_match('/\b\$GLOBALS\b|\bglobal\s+\$/i', $code)) {
        $riskFlags[] = 'global_state';
    }
    if (preg_match('/\b(include|require)(_once)?\s*\(/i', $code)) {
        $riskFlags[] = 'runtime_includes';
    }
    if (preg_match('/\becho\s+["\"]/i', $code) && strpos($filePath, DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR) === false) {
        $riskFlags[] = 'html_mixed_outside_views';
    }

    $sizeKb = round((float)filesize($filePath) / 1024, 2);

    $priorityScore = (int)round(
        ($loc / 30)
        + ($functionCount * 1.5)
        + ($maxFunctionLoc / 20)
        + (count($riskFlags) * 8)
        + ($sizeKb / 10)
    );

    $result = [
        'path' => ltrim(str_replace($baseDir, '', $filePath), DIRECTORY_SEPARATOR),
        'loc' => $loc,
        'size_kb' => $sizeKb,
        'functions' => $functionCount,
        'max_function_loc' => $maxFunctionLoc,
        'risk_flags' => $riskFlags,
        'priority_score' => $priorityScore,
        'suggested_splits' => suggestSplits($filePath, $riskFlags),
    ];

    if ($uiContractEnabled) {
        $result['ui_contract'] = analyzeUiContract($code);
    }

    return $result;
}

function analyzeUiContract(string $code): array
{
    preg_match_all('/<select\\b[^>]*>/is', $code, $selectMatches);
    preg_match_all('/<input\\b[^>]*type\\s*=\\s*["\\\']file["\\\'][^>]*>/is', $code, $fileMatches);

    $selects = $selectMatches[0] ?? [];
    $fileInputs = $fileMatches[0] ?? [];
    $selectsWithCore = count(array_filter($selects, static fn(string $tag): bool => stripos($tag, 'data-core-select') !== false));
    $filesWithCore = count(array_filter($fileInputs, static fn(string $tag): bool => stripos($tag, 'data-core-filepond') !== false));

    return [
        'table_partials' => [
            'toolbar' => substr_count($code, 'core_table_toolbar.php'),
            'filters' => substr_count($code, 'core_table_filters_panel.php'),
            'columns' => substr_count($code, 'core_table_columns_panel.php'),
            'footer' => substr_count($code, 'core_table_footer.php'),
        ],
        'dashboard_layouts' => substr_count($code, 'data-ds-component="dashboard-layout"'),
        'layout_items' => substr_count($code, 'data-layout-item='),
        'htmx_attributes' => substr_count($code, 'hx-'),
        'inline_scripts' => substr_count($code, '<script'),
        'inline_styles' => substr_count($code, '<style'),
        'local_htmx_listeners' => substr_count($code, "addEventListener('htmx:") + substr_count($code, 'addEventListener("htmx:'),
        'selects' => count($selects),
        'selects_with_core_select' => $selectsWithCore,
        'file_inputs' => count($fileInputs),
        'file_inputs_with_core_filepond' => $filesWithCore,
        'declared_assets' => substr_count($code, 'data-core-assets'),
    ];
}

function suggestSplits(string $filePath, array $riskFlags): array
{
    $splits = [];

    if (strpos($filePath, DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR) !== false) {
        $splits[] = 'extraer consultas SQL a Repository';
        $splits[] = 'mover validaciones y reglas a Service';
        $splits[] = 'partir bloques UI en partials';
    } else {
        $splits[] = 'extraer helpers puros y utilidades';
        $splits[] = 'separar servicios por caso de uso';
    }

    if (in_array('sql_inline', $riskFlags, true)) {
        $splits[] = 'centralizar SQL en capa Infrastructure/Repository';
    }
    if (in_array('global_state', $riskFlags, true)) {
        $splits[] = 'introducir contexto explicito en vez de globales';
    }

    return array_values(array_unique($splits));
}

function renderMarkdownReport(array $files, string $scanPath, int $minLoc, int $top, bool $uiContractEnabled): string
{
    $lines = [];
    $lines[] = '# Refactor Audit';
    $lines[] = '';
    $lines[] = '- Fecha: ' . date('Y-m-d H:i:s');
    $lines[] = '- Ruta: `' . $scanPath . '`';
    $lines[] = '- Filtro LOC minimo: `' . $minLoc . '`';
    $lines[] = '- Top: `' . $top . '`';
    $lines[] = '';
    $lines[] = '## Ranking';
    $lines[] = '';
    $lines[] = '| # | Archivo | LOC | Funciones | Max Func LOC | Flags | Score |';
    $lines[] = '|---|---|---:|---:|---:|---|---:|';

    foreach ($files as $i => $f) {
        $flags = !empty($f['risk_flags']) ? implode(', ', $f['risk_flags']) : '-';
        $lines[] = sprintf(
            '| %d | `%s` | %d | %d | %d | %s | %d |',
            $i + 1,
            $f['path'],
            $f['loc'],
            $f['functions'],
            $f['max_function_loc'],
            $flags,
            $f['priority_score']
        );
    }

    $lines[] = '';
    $lines[] = '## Recomendacion';
    $lines[] = '';
    $lines[] = 'Empezar por los 3 primeros del ranking y aplicar extraccion incremental (helpers -> repository -> service -> partials).';

    if ($uiContractEnabled) {
        $lines[] = '';
        $lines[] = '## Señales de contrato UI';
        $lines[] = '';
        $lines[] = '| Archivo | Tabla (T/F/C/P) | Layout | HTMX | Scripts | Select Core | FilePond | Listeners HTMX |';
        $lines[] = '|---|---:|---:|---:|---:|---:|---:|---:|';

        foreach ($files as $file) {
            $ui = $file['ui_contract'] ?? null;
            if (!is_array($ui)) {
                continue;
            }
            $table = $ui['table_partials'] ?? [];
            $lines[] = sprintf(
                '| `%s` | %d/%d/%d/%d | %d/%d | %d | %d | %d/%d | %d/%d | %d |',
                $file['path'],
                (int) ($table['toolbar'] ?? 0),
                (int) ($table['filters'] ?? 0),
                (int) ($table['columns'] ?? 0),
                (int) ($table['footer'] ?? 0),
                (int) ($ui['dashboard_layouts'] ?? 0),
                (int) ($ui['layout_items'] ?? 0),
                (int) ($ui['htmx_attributes'] ?? 0),
                (int) ($ui['inline_scripts'] ?? 0),
                (int) ($ui['selects_with_core_select'] ?? 0),
                (int) ($ui['selects'] ?? 0),
                (int) ($ui['file_inputs_with_core_filepond'] ?? 0),
                (int) ($ui['file_inputs'] ?? 0),
                (int) ($ui['local_htmx_listeners'] ?? 0)
            );
        }
    }

    return implode("\n", $lines) . "\n";
}
