<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/generate_mcp_public_capability_coverage.php') . ' --check 2>&1';
$output = [];
$status = 0;
exec($command, $output, $status);
$document = json_decode((string) file_get_contents($root . '/api/mcp-public-capability-coverage.json'), true);
$failures = [];
if ($status !== 0 || !str_contains(implode("\n", $output), 'coverage check: OK')) $failures[] = 'La cobertura generada debe estar sincronizada con propietarios y schemas públicos.';
if (($document['format'] ?? '') !== 'nexgestion-mcp-public-capability-coverage/v1' || !preg_match('/^[a-f0-9]{64}$/', (string) ($document['fingerprint'] ?? ''))) $failures[] = 'El catálogo de cobertura debe ser versionado y tener fingerprint.';
$seen = [];
foreach ((array) ($document['coverage'] ?? []) as $entry) {
    $capability = (string) ($entry['capability'] ?? '');
    if ($capability === '' || isset($seen[$capability])) $failures[] = 'Cada capacidad pública debe tener una fila única de cobertura.';
    $seen[$capability] = true;
    foreach (['contract', 'resource_uri', 'rule', 'fixture', 'validator'] as $field) {
        if (!is_string($entry[$field] ?? null) || trim($entry[$field]) === '') $failures[] = "La capacidad {$capability} deja vacía la columna {$field}.";
    }
    if (!is_array($entry['recipes'] ?? null) || $entry['recipes'] === []) $failures[] = "La capacidad {$capability} no está ligada a una receta.";
    foreach (['fixture', 'validator'] as $field) if (is_string($entry[$field] ?? null) && !is_file($root . '/' . $entry[$field])) $failures[] = "La capacidad {$capability} referencia {$field} inexistente.";
}
$temporary = tempnam(sys_get_temp_dir(), 'nex_mcp_coverage_');
if ($temporary === false) {
    $failures[] = 'No se pudo preparar el baseline temporal de compatibilidad.';
} else {
    $stale = $document;
    $stale['contracts']['module.assets']['schema_sha256'] = str_repeat('0', 64);
    file_put_contents($temporary, json_encode($stale, JSON_THROW_ON_ERROR));
    $rejectedOutput = [];
    $rejectedStatus = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/generate_mcp_public_capability_coverage.php') . ' --write --path ' . escapeshellarg($temporary) . ' 2>&1', $rejectedOutput, $rejectedStatus);
    @unlink($temporary);
    if ($rejectedStatus === 0 || !str_contains(implode("\n", $rejectedOutput), 'module.assets cambió sin incrementar su versión')) $failures[] = 'El baseline rechaza un schema modificado sin nueva versión del descriptor.';
}
if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, array_unique($failures)) . PHP_EOL);
    exit(1);
}
echo "mcp_public_capability_coverage_test: OK\n";
