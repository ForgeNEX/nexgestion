<?php
declare(strict_types=1);

$source = (string) file_get_contents(dirname(__DIR__) . '/modules/MCP_DEVELOPER_ACCEPTANCE.md');
$failures = [];
foreach (['ACC-CRUD', 'ACC-DASHBOARD', 'ACC-CLIENT-PANEL', 'ACC-PROSPECT-PANEL', 'ACC-RELATION', 'ACC-CALENDAR', 'ACC-MEDIA', 'ACC-MODULE-API', 'ACC-MIGRATION', 'ACC-DEPENDENCY', 'ACC-PACKAGE'] as $case) {
    if (!str_contains($source, $case)) $failures[] = "Falta el caso de aceptación {$case}.";
}
foreach (['Tool trace JSON-RPC', 'verify_mcp_acceptance_trace.php', 'Codex', 'Claude Code', 'VS Code', 'MCP no recibe ZIPs ni puede ejecutar ese lifecycle'] as $requirement) {
    if (!str_contains($source, $requirement)) $failures[] = "La guía de aceptación no exige {$requirement}.";
}
if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_developer_acceptance_contract_test: OK\n";
