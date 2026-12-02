<?php
declare(strict_types=1);

/**
 * Opt-in smoke for a real staging tenant. It never runs unless the operator
 * supplies an explicit URL, developer token and mutation acknowledgement.
 * The created module remains validated in modules_custom; installation and
 * activation deliberately belong to the tenant's authenticated Modules UI.
 */

$baseUrl = rtrim(trim((string) getenv('MCP_DEVELOPER_SMOKE_BASE_URL')), '/');
$token = trim((string) getenv('MCP_DEVELOPER_SMOKE_TOKEN'));
if ($baseUrl === '' || $token === '' || getenv('MCP_DEVELOPER_SMOKE_ALLOW_MUTATION') !== '1') {
    fwrite(STDERR, "Uso: MCP_DEVELOPER_SMOKE_BASE_URL=https://tenant.example MCP_DEVELOPER_SMOKE_TOKEN=crm_... MCP_DEVELOPER_SMOKE_ALLOW_MUTATION=1 php scripts/mcp_developer_smoke.php\n");
    exit(2);
}
if (!preg_match('#^https?://#i', $baseUrl)) {
    fwrite(STDERR, "MCP_DEVELOPER_SMOKE_BASE_URL debe ser una URL http(s).\n");
    exit(2);
}

$endpoint = $baseUrl . '/api/v1/mcp/developer';
$requestedProtocolVersion = trim((string) (getenv('MCP_DEVELOPER_SMOKE_PROTOCOL_VERSION') ?: '2025-11-25'));
$negotiatedProtocolVersion = '';
$failures = [];
$trace = ['format' => 'nexgestion-mcp-smoke-trace/v1', 'started_at' => gmdate('c'), 'client' => trim((string) getenv('MCP_DEVELOPER_SMOKE_CLIENT')) ?: 'unspecified', 'model' => trim((string) getenv('MCP_DEVELOPER_SMOKE_MODEL')) ?: 'unspecified', 'endpoint' => $endpoint, 'calls' => [], 'assertions' => []];
$sanitize = static function (mixed $value) use (&$sanitize): mixed {
    if (!is_array($value)) return $value;
    $safe = [];
    foreach ($value as $key => $item) {
        $name = strtolower((string) $key);
        if (preg_match('/token|secret|password|authorization|cookie|key/', $name) === 1) {
            $safe[$key] = '[redacted]';
        } elseif ($name === 'content' && is_string($item)) {
            $safe[$key] = ['sha256' => hash('sha256', $item), 'bytes' => strlen($item)];
        } else {
            $safe[$key] = $sanitize($item);
        }
    }
    return $safe;
};
$assert = static function (bool $condition, string $message) use (&$failures, &$trace): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    $trace['assertions'][] = ['passed' => $condition, 'message' => $message];
    if (!$condition) {
        $failures[] = $message;
    }
};

/** @return array{status:int,headers:array<string,string>,body:string,json:array<string,mixed>|null} */
$request = static function (array $payload, array $extraHeaders = []) use ($endpoint, &$token, &$trace, $sanitize): array {
    $headers = array_merge([
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json, text/event-stream',
    ], $extraHeaders);
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => implode("\r\n", $headers),
        'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'ignore_errors' => true,
        'timeout' => 30,
    ]]);
    $body = file_get_contents($endpoint, false, $context);
    $rawHeaders = $http_response_header ?? [];
    $status = 0;
    $normalizedHeaders = [];
    foreach ($rawHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches)) {
            $status = (int) $matches[1];
            continue;
        }
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $normalizedHeaders[strtolower(trim($name))] = trim($value);
        }
    }
    $body = is_string($body) ? $body : '';
    $decoded = json_decode($body, true);
    $response = ['status' => $status, 'headers' => $normalizedHeaders, 'body' => $body, 'json' => is_array($decoded) ? $decoded : null];
    $trace['calls'][] = ['method' => $payload['method'] ?? '', 'id' => $payload['id'] ?? null, 'tool' => $payload['params']['name'] ?? null, 'arguments' => $sanitize($payload['params']['arguments'] ?? []), 'http_status' => $status, 'jsonrpc_error' => $response['json']['error']['message'] ?? null];
    return $response;
};

/** @return array<string,mixed> */
$tool = static function (string $name, array $arguments, string|int $id, array $headers = []) use ($request, &$negotiatedProtocolVersion): array {
    $response = $request(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]], array_merge(['MCP-Protocol-Version: ' . $negotiatedProtocolVersion], $headers));
    $result = is_array($response['json']['result'] ?? null) ? $response['json']['result'] : [];
    $content = (string) ($result['content'][0]['text'] ?? '');
    $result['payload'] = json_decode($content, true);
    $result['http_status'] = $response['status'];
    $result['headers'] = $response['headers'];
    return $result;
};

$initialize = $request(['jsonrpc' => '2.0', 'id' => 'smoke-init', 'method' => 'initialize', 'params' => ['protocolVersion' => $requestedProtocolVersion]]);
$negotiatedProtocolVersion = (string) ($initialize['json']['result']['protocolVersion'] ?? '');
$assert($initialize['status'] === 200 && ($initialize['json']['result']['serverInfo']['name'] ?? '') === 'nexgestion-module-developer' && $negotiatedProtocolVersion === '2025-06-18', 'initialize negocia la revisión MCP compatible del servidor.');
$sseContext = stream_context_create(['http' => [
    'method' => 'GET',
    'header' => "Authorization: Bearer {$token}\r\nAccept: text/event-stream\r\nMCP-Protocol-Version: {$negotiatedProtocolVersion}",
    'ignore_errors' => true,
    'timeout' => 10,
]]);
$sseBody = file_get_contents($endpoint, false, $sseContext);
$sseHeaders = $http_response_header ?? [];
$sseStatus = 0;
foreach ($sseHeaders as $line) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches)) $sseStatus = (int) $matches[1];
$trace['calls'][] = ['method' => 'GET', 'id' => null, 'tool' => null, 'arguments' => [], 'http_status' => $sseStatus, 'transport' => 'sse'];
$assert($sseStatus === 200 && str_contains((string) $sseBody, 'mcp developer connected'), 'El stream SSE autenticado responde sin ampliar el transporte de escritura.');
$tools = $request(['jsonrpc' => '2.0', 'id' => 'smoke-tools', 'method' => 'tools/list'], ['MCP-Protocol-Version: ' . $negotiatedProtocolVersion]);
$toolNames = array_column((array) ($tools['json']['result']['tools'] ?? []), 'name');
$assert($tools['status'] === 200 && $toolNames === ['get_mcp_auth_context', 'get_platform_context', 'get_contract_changes', 'list_contracts', 'get_package_policy', 'get_contract_definition', 'resolve_module_recipe', 'list_modules', 'get_module', 'read_module_file', 'scaffold_module', 'write_module_file', 'apply_module_changes', 'delete_draft_module', 'preflight_module_install', 'get_module_state', 'get_module_diagnostics', 'validate_module', 'attest_module_package'], 'tools/list expone el catálogo completo de compatibilidad, workspace, preflight, estado y atestación con una key de certificación.');
$resources = $request(['jsonrpc' => '2.0', 'id' => 'smoke-resources', 'method' => 'resources/list'], ['MCP-Protocol-Version: ' . $negotiatedProtocolVersion]);
$resourceUris = array_column((array) ($resources['json']['result']['resources'] ?? []), 'uri');
$assert(in_array('crm://developer/contracts/module.manifest', $resourceUris, true) && in_array('crm://developer/examples/basic-module', $resourceUris, true) && in_array('crm://developer/rules/modules', $resourceUris, true) && in_array('crm://developer/devkit/module/v1', $resourceUris, true), 'resources/list publica schema, ejemplo, reglas y devkit versionado.');
$platform = $tool('get_platform_context', [], 'smoke-platform');
$assert(($platform['isError'] ?? true) === false && preg_match('/^[a-f0-9]{64}$/', (string) ($platform['payload']['platform_context']['contract_fingerprint'] ?? '')) === 1, 'get_platform_context publica una huella compatible antes de resolver la receta.');
$changes = $tool('get_contract_changes', ['since_fingerprint' => (string) ($platform['payload']['platform_context']['contract_fingerprint'] ?? '')], 'smoke-contract-changes');
$assert(($changes['isError'] ?? true) === false && (($changes['payload']['contract_changes']['changed'] ?? true) === false), 'get_contract_changes confirma que la receta usa un snapshot de contratos vigente.');
$recipe = $tool('resolve_module_recipe', ['profile' => 'staff_crud'], 'smoke-recipe');
$assert(($recipe['isError'] ?? true) === false && (($recipe['payload']['recipe']['status'] ?? '') === 'generated_workspace'), 'resolve_module_recipe entrega la receta staff revisada antes de crear un workspace.');

$slug = 'mcp_smoke_' . bin2hex(random_bytes(4));
$scaffoldId = 'smoke-scaffold-' . $slug;
$scaffold = $tool('scaffold_module', ['slug' => $slug, 'name' => 'MCP smoke ' . $slug], $scaffoldId, ['Idempotency-Key: ' . $scaffoldId]);
$assert(($scaffold['isError'] ?? true) === false && (($scaffold['payload']['module']['slug'] ?? '') === $slug), 'scaffold_module crea un namespace custom del tenant.');
$replay = $tool('scaffold_module', ['slug' => $slug, 'name' => 'MCP smoke ' . $slug], $scaffoldId, ['Idempotency-Key: ' . $scaffoldId]);
$assert(($replay['headers']['x-idempotency-replayed'] ?? '') === '1', 'La repetición de scaffold devuelve la respuesta idempotente.');
$write = $tool('write_module_file', ['slug' => $slug, 'path' => 'views/smoke.php', 'content' => "<?php\ndeclare(strict_types=1);\n"], 'smoke-write-' . $slug);
$assert(($write['isError'] ?? true) === false && (($write['payload']['file']['path'] ?? '') === 'views/smoke.php'), 'write_module_file escribe una ruta relativa autorizada.');
$validation = $tool('validate_module', ['slug' => $slug], 'smoke-validate-' . $slug);
$assert(($validation['isError'] ?? true) === false && (($validation['payload']['validation']['valid'] ?? false) === true), 'validate_module aprueba el módulo scaffolded.');
$preflight = $tool('preflight_module_install', ['slug' => $slug], 'smoke-preflight-' . $slug);
$assert(($preflight['isError'] ?? true) === false && (($preflight['payload']['preflight']['installable'] ?? false) === true), 'preflight_module_install revisa SQL aislado antes de la instalación manual.');
$state = $tool('get_module_state', ['slug' => $slug], 'smoke-state-' . $slug);
$assert(($state['isError'] ?? true) === false && (($state['payload']['module_state']['present'] ?? false) === true) && (($state['payload']['module_state']['installed'] ?? true) === false), 'get_module_state confirma el borrador validado sin alterar lifecycle.');
$diagnostics = $tool('get_module_diagnostics', ['slug' => $slug], 'smoke-diagnostics-' . $slug);
$assert(($diagnostics['isError'] ?? true) === false && (($diagnostics['payload']['diagnostics'] ?? null) === []), 'get_module_diagnostics sólo consulta el registro saneado y vacío del módulo de smoke.');
$crossOrigin = $request(['jsonrpc' => '2.0', 'id' => 'smoke-origin', 'method' => 'tools/list'], ['MCP-Protocol-Version: ' . $negotiatedProtocolVersion, 'Origin: https://evil.invalid']);
$assert($crossOrigin['status'] === 403, 'Un Origin cruzado se rechaza antes de atender MCP.');

$readonlyToken = trim((string) getenv('MCP_DEVELOPER_SMOKE_READONLY_TOKEN'));
if ($readonlyToken !== '') {
    $originalToken = $token;
    $token = $readonlyToken;
    $denied = $tool('write_module_file', ['slug' => $slug, 'path' => 'views/denied.php', 'content' => '<?php'], 'smoke-denied-' . $slug);
    $assert(($denied['isError'] ?? false) === true && (($denied['_meta']['status'] ?? 0) === 403), 'Una key de sólo contratos no escribe módulos.');
    $token = $originalToken;
}

$invalidToken = trim((string) getenv('MCP_DEVELOPER_SMOKE_INVALID_TOKEN'));
if ($invalidToken !== '') {
    $originalToken = $token;
    $token = $invalidToken;
    $invalid = $request(['jsonrpc' => '2.0', 'id' => 'smoke-invalid', 'method' => 'initialize', 'params' => ['protocolVersion' => $requestedProtocolVersion]]);
    $assert($invalid['status'] === 401, 'Un Bearer inválido se rechaza antes de atender MCP.');
    $token = $originalToken;
}

$revokedToken = trim((string) getenv('MCP_DEVELOPER_SMOKE_REVOKED_TOKEN'));
if ($revokedToken !== '') {
    $originalToken = $token;
    $token = $revokedToken;
    $revoked = $request(['jsonrpc' => '2.0', 'id' => 'smoke-revoked', 'method' => 'initialize', 'params' => ['protocolVersion' => $requestedProtocolVersion]]);
    $assert($revoked['status'] === 401, 'Un Bearer revocado se rechaza antes de atender MCP.');
    $token = $originalToken;
}

$rateLimitToken = trim((string) getenv('MCP_DEVELOPER_SMOKE_RATE_LIMIT_TOKEN'));
if ($rateLimitToken !== '') {
    $originalToken = $token;
    $token = $rateLimitToken;
    $attempts = max(2, min(10, (int) (getenv('MCP_DEVELOPER_SMOKE_RATE_LIMIT_ATTEMPTS') ?: 2)));
    $rateStatuses = [];
    for ($attempt = 1; $attempt <= $attempts; $attempt++) {
        $rateResponse = $request(['jsonrpc' => '2.0', 'id' => 'smoke-rate-' . $attempt, 'method' => 'initialize', 'params' => ['protocolVersion' => $requestedProtocolVersion]]);
        $rateStatuses[] = $rateResponse['status'];
    }
    $assert(in_array(429, $rateStatuses, true), 'Una key con cuota reducida recibe 429 al superar su límite.');
    $token = $originalToken;
}

$assert($failures === [], 'Smoke MCP terminado; el módulo de smoke queda validado y pendiente de instalación desde Módulos: ' . $slug . '.');
$trace['finished_at'] = gmdate('c');
$trace['result'] = $failures === [] ? 'passed' : 'failed';
$trace['module_slug'] = $slug;
$tracePath = trim((string) getenv('MCP_DEVELOPER_SMOKE_TRACE_PATH'));
if ($tracePath !== '') {
    $encodedTrace = json_encode($trace, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($encodedTrace) || file_put_contents($tracePath, $encodedTrace . "\n") === false) {
        fwrite(STDERR, "No se pudo guardar MCP_DEVELOPER_SMOKE_TRACE_PATH.\n");
        exit(1);
    }
    fwrite(STDOUT, "Trace saneado: {$tracePath}\n");
}
exit($failures === [] ? 0 : 1);
