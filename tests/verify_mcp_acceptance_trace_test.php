<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$trace = tempnam(sys_get_temp_dir(), 'nex_mcp_trace_');
if ($trace === false) throw new RuntimeException('No se pudo crear trace temporal.');
$calls = [];
foreach (['initialize:', 'GET:', 'tools/list:', 'resources/list:', 'tools/call:get_platform_context', 'tools/call:get_contract_changes', 'tools/call:resolve_module_recipe', 'tools/call:scaffold_module', 'tools/call:validate_module', 'tools/call:preflight_module_install', 'tools/call:get_module_state', 'tools/call:get_module_diagnostics'] as $entry) {
    [$method, $tool] = explode(':', $entry, 2);
    $calls[] = ['method' => $method, 'tool' => $tool];
}
file_put_contents($trace, json_encode(['format' => 'nexgestion-mcp-smoke-trace/v1', 'result' => 'passed', 'client' => 'codex', 'model' => 'test', 'module_slug' => 'mcp_smoke_test', 'assertions' => [['passed' => true]], 'calls' => $calls], JSON_THROW_ON_ERROR));
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/verify_mcp_acceptance_trace.php') . ' --case=ACC-CRUD --trace=' . escapeshellarg($trace) . ' 2>&1';
$output = [];
$status = 0;
exec($command, $output, $status);
@unlink($trace);
$result = json_decode(implode("\n", $output), true);
if ($status !== 0 || ($result['transport_evidence'] ?? '') !== 'passed' || ($result['certified'] ?? true) !== false) {
    fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    exit(1);
}
/*
 * PARIDAD CON LA MATRIZ. El verificador deriva sus casos de
 * `modules/MCP_DEVELOPER_ACCEPTANCE.md`; aqui se comprueba que acepta TODOS
 * los que la matriz publica y rechaza uno inventado. Antes la lista estaba
 * escrita a mano en tres sitios y anadir un caso en la matriz dejaba al
 * verificador mudo en vez de fallar.
 */
$matrix = (string) file_get_contents($root . '/modules/MCP_DEVELOPER_ACCEPTANCE.md');
preg_match_all('/^\|\s*`(ACC-[A-Z-]+)`\s*\|/m', $matrix, $matrixCases);
$cases = array_values(array_unique($matrixCases[1] ?? []));
if (count($cases) < 10) {
    fwrite(STDERR, 'La matriz de aceptación publica ' . count($cases) . ' casos; se esperaban al menos 10.' . PHP_EOL);
    exit(1);
}
$traceBody = json_encode(['format' => 'nexgestion-mcp-smoke-trace/v1', 'result' => 'passed', 'client' => 'codex', 'model' => 'test', 'module_slug' => 'mcp_smoke_test', 'assertions' => [['passed' => true]], 'calls' => $calls], JSON_THROW_ON_ERROR);
foreach (array_merge($cases, ['ACC-INVENTADO']) as $case) {
    $casePath = tempnam(sys_get_temp_dir(), 'nex_mcp_trace_');
    file_put_contents($casePath, $traceBody);
    $caseOutput = [];
    $caseStatus = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/verify_mcp_acceptance_trace.php') . ' --case=' . escapeshellarg($case) . ' --trace=' . escapeshellarg($casePath) . ' 2>&1', $caseOutput, $caseStatus);
    @unlink($casePath);
    $esperado = $case === 'ACC-INVENTADO' ? 2 : 0;
    if ($caseStatus !== $esperado) {
        fwrite(STDERR, "El verificador devolvió {$caseStatus} para {$case}; se esperaba {$esperado}." . PHP_EOL);
        exit(1);
    }
}

echo "verify_mcp_acceptance_trace_test: OK\n";
