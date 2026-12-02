<?php
/** Verifies the non-sensitive transport evidence emitted by the MCP smoke runner. */
declare(strict_types=1);

$arguments = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z-]+)=(.+)$/', $argument, $matches) === 1) $arguments[$matches[1]] = $matches[2];
}
$case = strtoupper(trim((string) ($arguments['case'] ?? '')));
$tracePath = (string) ($arguments['trace'] ?? '');
/*
 * LOS CASOS SALEN DE LA MATRIZ, no de una copia. Estaban escritos a mano aqui
 * y otra vez en la prueba de contrato, con la tabla de
 * `modules/MCP_DEVELOPER_ACCEPTANCE.md` como tercera copia: anadir un caso
 * exigia acordarse de los tres sitios, y el que se olvidara quedaba mudo en
 * vez de fallar. La matriz es el documento que el piloto lee, asi que manda.
 */
$matrixPath = dirname(__DIR__) . '/modules/MCP_DEVELOPER_ACCEPTANCE.md';
$matrix = is_file($matrixPath) ? (string) file_get_contents($matrixPath) : '';
preg_match_all('/^\|\s*`(ACC-[A-Z-]+)`\s*\|/m', $matrix, $matrixCases);
$cases = array_values(array_unique($matrixCases[1] ?? []));
if ($cases === []) {
    fwrite(STDERR, "No se pudo leer la matriz de aceptación: modules/MCP_DEVELOPER_ACCEPTANCE.md\n");
    exit(1);
}
if (!in_array($case, $cases, true) || $tracePath === '' || !is_file($tracePath)) {
    fwrite(STDERR, "Uso: php scripts/verify_mcp_acceptance_trace.php --case=ACC-CRUD --trace=./mcp-smoke.json\n");
    exit(2);
}
$trace = json_decode((string) file_get_contents($tracePath), true);
if (!is_array($trace)) {
    fwrite(STDERR, "La traza de aceptación no es JSON válido.\n");
    exit(1);
}
$errors = [];
if (($trace['format'] ?? '') !== 'nexgestion-mcp-smoke-trace/v1') $errors[] = 'Formato de traza no reconocido.';
if (($trace['result'] ?? '') !== 'passed') $errors[] = 'El smoke no terminó en passed.';
if (!in_array($trace['client'] ?? '', ['codex', 'claude-code', 'vscode'], true)) $errors[] = 'La traza no identifica un piloto MCP permitido.';
if (!is_string($trace['module_slug'] ?? null) || $trace['module_slug'] === '') $errors[] = 'La traza no identifica el módulo de smoke.';
foreach ((array) ($trace['assertions'] ?? []) as $assertion) if (!is_array($assertion) || ($assertion['passed'] ?? false) !== true) $errors[] = 'Hay una aserción de smoke fallida o incompleta.';
$calls = [];
foreach ((array) ($trace['calls'] ?? []) as $call) {
    if (is_array($call)) $calls[(string) ($call['method'] ?? '') . ':' . (string) ($call['tool'] ?? '')] = true;
}
foreach (['initialize:', 'GET:', 'tools/list:', 'resources/list:', 'tools/call:get_platform_context', 'tools/call:get_contract_changes', 'tools/call:resolve_module_recipe', 'tools/call:scaffold_module', 'tools/call:validate_module', 'tools/call:preflight_module_install', 'tools/call:get_module_state', 'tools/call:get_module_diagnostics'] as $required) {
    if (!isset($calls[$required])) $errors[] = "Falta evidencia de {$required}.";
}
if ($errors !== []) {
    fwrite(STDERR, implode(PHP_EOL, array_values(array_unique($errors))) . PHP_EOL);
    exit(1);
}
echo json_encode([
    'case' => $case,
    'client' => $trace['client'],
    'model' => $trace['model'] ?? 'unspecified',
    'module_slug' => $trace['module_slug'],
    'transport_evidence' => 'passed',
    'manual_visual_evidence_required' => true,
    'certified' => false,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
