<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/audit_mcp_public_contracts.php') . ' 2>&1';
$output = [];
$status = 0;
exec($command, $output, $status);
if ($status !== 0 || !str_contains(implode("\n", $output), 'MCP public contract audit OK')) {
    fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    exit(1);
}
echo "audit_mcp_public_contracts_test: OK\n";
