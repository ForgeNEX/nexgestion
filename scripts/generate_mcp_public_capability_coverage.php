<?php
/** Generates the versioned public-capability coverage baseline. */
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/config.php';
require_once $root . '/src/Modulos/Developer/PublicCapabilityCoverageCatalog.php';

use App\Modulos\Developer\PublicCapabilityCoverageCatalog;
use App\Modulos\Developer\PublicContractCatalog;

$mode = $argv[1] ?? '--check';
if (!in_array($mode, ['--check', '--write'], true)) {
    fwrite(STDERR, "Uso: php scripts/generate_mcp_public_capability_coverage.php --check|--write [--path <baseline>]\n");
    exit(2);
}
$pathArgument = $argv[2] ?? null;
if ($pathArgument !== null && ($argv[2] ?? '') !== '--path' || $pathArgument === '--path' && !is_string($argv[3] ?? null)) {
    fwrite(STDERR, "Uso: php scripts/generate_mcp_public_capability_coverage.php --check|--write [--path <baseline>]\n");
    exit(2);
}
$path = $pathArgument === '--path' ? (string) $argv[3] : $root . '/api/mcp-public-capability-coverage.json';
$source = is_file($path) ? file_get_contents($path) : false;
$previous = is_string($source) ? json_decode($source, true) : null;
if ($previous !== null && !is_array($previous)) {
    fwrite(STDERR, "El baseline de cobertura MCP no es JSON válido.\n");
    exit(1);
}

$contracts = [];
foreach ((new PublicContractCatalog())->all() as $contract) {
    $schema = $contract['definition'] ?? [];
    $contracts[(string) $contract['id']] = [
        'version' => (string) $contract['version'],
        'resource_uri' => (string) $contract['resource_uri'],
        'schema_sha256' => hash('sha256', json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
    ];
}
ksort($contracts, SORT_STRING);
$changes = is_array($previous['semantic_changes'] ?? null) ? $previous['semantic_changes'] : [];
foreach ((array) ($previous['contracts'] ?? []) as $id => $old) {
    if (!isset($contracts[$id]) || !is_array($old)) continue;
    if (($old['schema_sha256'] ?? '') === $contracts[$id]['schema_sha256']) continue;
    if (($old['version'] ?? '') === $contracts[$id]['version']) {
        fwrite(STDERR, "El schema público {$id} cambió sin incrementar su versión.\n");
        exit(1);
    }
    $changes[] = ['contract' => $id, 'from_version' => $old['version'], 'to_version' => $contracts[$id]['version'], 'from_schema_sha256' => $old['schema_sha256'], 'to_schema_sha256' => $contracts[$id]['schema_sha256']];
}
$coverage = PublicCapabilityCoverageCatalog::all();
$document = [
    'format' => 'nexgestion-mcp-public-capability-coverage/v1',
    'contracts' => $contracts,
    'coverage' => $coverage,
    'semantic_changes' => $changes,
    'fingerprint' => hash('sha256', json_encode(['contracts' => $contracts, 'coverage' => $coverage], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
];
$encoded = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
if ($mode === '--check') {
    if ($source !== $encoded) {
        fwrite(STDERR, "Cobertura MCP desactualizada; ejecute php scripts/generate_mcp_public_capability_coverage.php --write\n");
        exit(1);
    }
    fwrite(STDOUT, "MCP public capability coverage check: OK\n");
    exit(0);
}
if (file_put_contents($path, $encoded) === false) {
    fwrite(STDERR, "No se pudo escribir el baseline de cobertura MCP.\n");
    exit(1);
}
fwrite(STDOUT, "MCP public capability coverage regenerated: api/mcp-public-capability-coverage.json\n");
