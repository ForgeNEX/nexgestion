<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/generate_mcp_developer_openapi.php') . ' --check 2>&1';
$output = [];
$status = 0;
exec($command, $output, $status);
if ($status !== 0 || !str_contains(implode("\n", $output), 'MCP OpenAPI generation check: OK')) {
    fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    exit(1);
}
echo "generate_mcp_developer_openapi_test: OK\n";
