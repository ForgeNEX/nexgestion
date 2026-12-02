<?php
/**
 * Smoke test end-to-end de la superficie Agentic del CRM.
 *
 * Uso:
 *   php bin/agent_smoke.php
 *   php bin/agent_smoke.php --ticket-id=2 --user-id=2
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo CLI.\n");
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/api/Auth.php';

use App\Api\Auth;

$rootPath = dirname(__DIR__);
$options = getopt('', ['ticket-id::', 'user-id::']);
$ticketId = max(0, (int) ($options['ticket-id'] ?? 0));
$userId = max(0, (int) ($options['user-id'] ?? 0));
$ticketSeeded = false;

if ($userId <= 0) {
    $stmt = $pdo->query("
        SELECT id
        FROM users
        WHERE status = 'active'
        ORDER BY id ASC
        LIMIT 1
    ");
    $userId = (int) ($stmt->fetchColumn() ?: 0);
}

if ($userId <= 0) {
    fwrite(STDERR, "No hay usuario activo para ejecutar el smoke.\n");
    exit(1);
}

if ($ticketId <= 0) {
    $stmt = $pdo->query("
        SELECT id
        FROM mod_tickets
        WHERE status = 'closed'
        ORDER BY id ASC
        LIMIT 1
    ");
    $ticketId = (int) ($stmt->fetchColumn() ?: 0);
}

if ($ticketId <= 0) {
    $seedTicket = $pdo->prepare("
        INSERT INTO mod_tickets (
            created_by_user_id,
            guest_name,
            guest_email,
            subject,
            department,
            priority,
            status,
            source,
            created_at,
            updated_at
        ) VALUES (
            :created_by_user_id,
            :guest_name,
            :guest_email,
            :subject,
            'soporte',
            'media',
            'closed',
            'agent_smoke',
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
    ");
    $seedTicket->execute([
        ':created_by_user_id' => $userId,
        ':guest_name' => 'Smoke Ticket',
        ':guest_email' => 'smoke-ticket@example.test',
        ':subject' => 'Ticket temporal para smoke agentic',
    ]);
    $ticketId = (int) $pdo->lastInsertId();
    $ticketSeeded = $ticketId > 0;
}

if ($ticketId <= 0) {
    fwrite(STDERR, "No se pudo preparar ticket para el smoke de confirmación.\n");
    exit(1);
}

$profileStmt = $pdo->query("
    SELECT id
    FROM agent_profiles
    WHERE slug = 'system-default'
      AND is_active = 1
    LIMIT 1
");
$profileId = (int) ($profileStmt->fetchColumn() ?: 0);
if ($profileId <= 0) {
    fwrite(STDERR, "No existe perfil activo 'system-default'.\n");
    exit(1);
}

$generated = Auth::generateKey();
$apiKeyRaw = (string) ($generated['key'] ?? '');
$apiKeyId = 0;
$prospectId = 0;
$convertProspectId = 0;
$convertedClientId = 0;
$runnerPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agent_api_runner_' . bin2hex(random_bytes(6)) . '.php';

$results = [];

try {
    $insertKey = $pdo->prepare("
        INSERT INTO api_keys (
            name,
            key_prefix,
            key_hash,
            scopes,
            user_id,
            is_active,
            rate_limit_per_min,
            created_at
        ) VALUES (
            :name,
            :key_prefix,
            :key_hash,
            :scopes,
            :user_id,
            1,
            60,
            CURRENT_TIMESTAMP
        )
    ");
    $insertKey->execute([
        ':name' => 'agent-smoke-' . date('YmdHis'),
        ':key_prefix' => (string) ($generated['prefix'] ?? ''),
        ':key_hash' => (string) ($generated['hash'] ?? ''),
        ':scopes' => json_encode([
            'agent:read',
            'agent:memory:write',
            'prospects:write',
            'tickets:write',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':user_id' => $userId,
    ]);
    $apiKeyId = (int) $pdo->lastInsertId();

    $linkStmt = $pdo->prepare("
        INSERT INTO agent_profile_api_keys (
            agent_profile_id,
            api_key_id,
            agent_name,
            is_active,
            created_at,
            updated_at
        ) VALUES (
            :agent_profile_id,
            :api_key_id,
            :agent_name,
            1,
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
    ");
    $linkStmt->execute([
        ':agent_profile_id' => $profileId,
        ':api_key_id' => $apiKeyId,
        ':agent_name' => 'Hermes Smoke',
    ]);

    file_put_contents($runnerPath, buildAgentRunner($rootPath));

    $capabilities = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/capabilities');
    $capabilitiesJson = decodeJsonOrFail($capabilities['body'], 'agent/capabilities');
    $closeAction = null;
    foreach ((array) ($capabilitiesJson['data']['actions'] ?? []) as $action) {
        if ((string) ($action['id'] ?? '') === 'close_ticket') {
            $closeAction = $action;
            break;
        }
    }
    $results['capabilities_status'] = $capabilities['status'];
    $results['capabilities_actions_count'] = count((array) ($capabilitiesJson['data']['actions'] ?? []));
    $results['close_requires_confirmation'] = (bool) ($closeAction['requires_confirmation'] ?? false);

    $runtime = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/runtime-profile');
    $runtimeJson = decodeJsonOrFail($runtime['body'], 'agent/runtime-profile');
    $results['runtime_status'] = $runtime['status'];
    $results['runtime_profile_slug'] = (string) ($runtimeJson['data']['agent_profile']['slug'] ?? '');
    $results['runtime_has_memory_read_rules'] = in_array('memory_read_rules', (array) ($runtimeJson['data']['bootstrap']['must_read_sections'] ?? []), true);

    $workspace = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/workspace');
    $workspaceJson = decodeJsonOrFail($workspace['body'], 'agent/workspace');
    $coreSurfaces = (array) ($workspaceJson['data']['core_surfaces'] ?? []);
    $results['workspace_status'] = $workspace['status'];
    $results['workspace_has_clients_surface'] = hasWorkspaceSurface($coreSurfaces, 'clients');
    $results['workspace_has_agent_config_surface'] = hasWorkspaceSurface($coreSurfaces, 'agent_config');

    $instructions = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/instructions.md');
    $results['instructions_status'] = $instructions['status'];
    $results['instructions_mentions_memory_rules'] = str_contains($instructions['body'], 'Reglas de lectura de memoria');

    $reopen = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/reopen_ticket', ['ticket_id' => $ticketId]);
    $reopenJson = decodeJsonOrFail($reopen['body'], 'agent/actions/reopen_ticket');
    $results['reopen_ticket_status'] = $reopen['status'];
    $results['reopen_ticket_ok'] = (bool) ($reopenJson['ok'] ?? false);

    $closeWithoutConfirm = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/close_ticket', ['ticket_id' => $ticketId]);
    $closeWithoutConfirmJson = decodeJsonOrFail($closeWithoutConfirm['body'], 'agent/actions/close_ticket');
    $results['close_without_confirm_status'] = $closeWithoutConfirm['status'];
    $results['close_without_confirm_requires_confirmation'] = (bool) ($closeWithoutConfirmJson['confirmation_required'] ?? false);

    $closeWithConfirm = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/close_ticket', [
        'ticket_id' => $ticketId,
        'confirmed' => true,
    ]);
    $closeWithConfirmJson = decodeJsonOrFail($closeWithConfirm['body'], 'agent/actions/close_ticket confirmed');
    $results['close_with_confirm_status'] = $closeWithConfirm['status'];
    $results['close_with_confirm_ok'] = (bool) ($closeWithConfirmJson['ok'] ?? false);

    $replyMessage = 'Respuesta de smoke agentic ' . date('c');
    $replyWithoutConfirm = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/reply_ticket', [
        'ticket_id' => $ticketId,
        'message' => $replyMessage,
    ]);
    $replyWithoutConfirmJson = decodeJsonOrFail($replyWithoutConfirm['body'], 'agent/actions/reply_ticket');
    $results['reply_without_confirm_status'] = $replyWithoutConfirm['status'];
    $results['reply_without_confirm_requires_confirmation'] = (bool) ($replyWithoutConfirmJson['confirmation_required'] ?? false);

    $replyTicket = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/reply_ticket', [
        'ticket_id' => $ticketId,
        'message' => $replyMessage,
        'confirmed' => true,
    ]);
    $replyTicketJson = decodeJsonOrFail($replyTicket['body'], 'agent/actions/reply_ticket confirmed');
    $replyPayload = is_array($replyTicketJson['data']['payload'] ?? null) ? $replyTicketJson['data']['payload'] : [];
    $replyMessages = is_array($replyPayload['messages'] ?? null) ? $replyPayload['messages'] : [];
    $results['reply_ticket_status'] = $replyTicket['status'];
    $results['reply_ticket_ok'] = (bool) ($replyTicketJson['ok'] ?? false);
    $results['reply_ticket_status_after'] = (string) ($replyPayload['status'] ?? '');
    $results['reply_ticket_message_persisted'] = hasTicketMessage($replyMessages, $replyMessage);

    $convertSeedEmail = 'convert-smoke' . random_int(1000, 9999) . '@example.test';
    $insertConvertProspect = $pdo->prepare("
        INSERT INTO prospects (
            name,
            prospect_type,
            status,
            source,
            email,
            notes,
            created_at
        ) VALUES (
            :name,
            'persona',
            'nuevo',
            'agent_smoke_convert',
            :email,
            :notes,
            CURRENT_TIMESTAMP
        )
    ");
    $insertConvertProspect->execute([
        ':name' => 'Smoke Convert Prospect',
        ':email' => $convertSeedEmail,
        ':notes' => 'Prospecto temporal para verificar convert_prospect.',
    ]);
    $convertProspectId = (int) $pdo->lastInsertId();

    $convertWithoutConfirm = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/convert_prospect', [
        'prospect_id' => $convertProspectId,
    ]);
    $convertWithoutConfirmJson = decodeJsonOrFail($convertWithoutConfirm['body'], 'agent/actions/convert_prospect');
    $results['convert_without_confirm_status'] = $convertWithoutConfirm['status'];
    $results['convert_without_confirm_requires_confirmation'] = (bool) ($convertWithoutConfirmJson['confirmation_required'] ?? false);

    if ($convertWithoutConfirm['status'] === 409) {
        $convertProspect = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/convert_prospect', [
            'prospect_id' => $convertProspectId,
            'confirmed' => true,
        ]);
        $convertProspectJson = decodeJsonOrFail($convertProspect['body'], 'agent/actions/convert_prospect confirmed');
    } else {
        $convertProspect = $convertWithoutConfirm;
        $convertProspectJson = $convertWithoutConfirmJson;
    }
    $convertPayload = is_array($convertProspectJson['data']['payload'] ?? null) ? $convertProspectJson['data']['payload'] : [];
    $convertedClientId = (int) ($convertProspectJson['data']['entity_id'] ?? ($convertPayload['client_id'] ?? 0));
    $results['convert_prospect_status'] = $convertProspect['status'];
    $results['convert_prospect_ok'] = (bool) ($convertProspectJson['ok'] ?? false);
    $results['convert_prospect_client_id'] = $convertedClientId;
    $results['convert_prospect_converted_flag'] = (bool) ($convertPayload['converted'] ?? false);

    $randomEmail = 'smoke' . random_int(1000, 9999) . '@example.test';
    $createProspect = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/actions/create_prospect', [
        'name' => 'Smoke Prospect',
        'email' => $randomEmail,
        'source' => 'agent_smoke',
        'notes' => 'Prospecto temporal agentic.',
    ]);
    $createProspectJson = decodeJsonOrFail($createProspect['body'], 'agent/actions/create_prospect');
    $prospectId = (int) ($createProspectJson['data']['entity_id'] ?? 0);
    $results['create_prospect_status'] = $createProspect['status'];
    $results['create_prospect_ok'] = (bool) ($createProspectJson['ok'] ?? false);
    $results['create_prospect_id'] = $prospectId;

    $search = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/search?q=Smoke&domains=tickets,prospects,clients');
    $searchJson = decodeJsonOrFail($search['body'], 'agent/search');
    $searchResults = (array) ($searchJson['data']['results'] ?? []);
    $results['search_status'] = $search['status'];
    $results['search_result_count'] = (int) ($searchJson['data']['count'] ?? 0);
    $results['search_has_ticket_result'] = hasSearchDomain($searchResults, 'tickets');
    $results['search_has_prospect_result'] = hasSearchDomain($searchResults, 'prospects');

    $memoryWrite = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'POST', '/agent/memory', [
        'entity_type' => 'prospect',
        'entity_id' => $prospectId,
        'memory_type' => 'working_note',
        'summary_text' => 'Smoke memory note',
        'detail' => [
            'step' => 'agentic_smoke',
            'note' => 'verificacion manual',
        ],
    ]);
    $memoryWriteJson = decodeJsonOrFail($memoryWrite['body'], 'agent/memory POST');
    $results['memory_write_status'] = $memoryWrite['status'];
    $results['memory_write_ok'] = (bool) ($memoryWriteJson['ok'] ?? false);

    $memoryRead = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/memory?entity_type=prospect&entity_id=' . $prospectId);
    $memoryReadJson = decodeJsonOrFail($memoryRead['body'], 'agent/memory GET');
    $items = (array) ($memoryReadJson['data']['items'] ?? []);
    $results['memory_read_status'] = $memoryRead['status'];
    $results['memory_read_count'] = (int) ($memoryReadJson['data']['count'] ?? 0);
    $results['memory_has_working_note'] = hasMemoryType($items, 'working_note');
    $results['memory_has_outcome'] = hasMemoryType($items, 'crm_entity_outcome');

    $prospectContext = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/entities/prospect/' . $prospectId);
    $prospectContextJson = decodeJsonOrFail($prospectContext['body'], 'agent/entities/prospect/{id}');
    $prospectContextData = is_array($prospectContextJson['data'] ?? null) ? $prospectContextJson['data'] : [];
    $recentMemory = is_array($prospectContextData['recent_memory']['items'] ?? null) ? $prospectContextData['recent_memory']['items'] : [];
    $results['entity_context_status'] = $prospectContext['status'];
    $results['entity_context_type'] = (string) ($prospectContextData['entity_type'] ?? '');
    $results['entity_context_has_suggested_actions'] = count((array) ($prospectContextData['suggested_actions'] ?? [])) > 0;
    $results['entity_context_has_recent_memory'] = hasMemoryType($recentMemory, 'working_note');

    $ticketMessages = invokeAgentEndpoint($rootPath, $runnerPath, $apiKeyRaw, 'GET', '/agent/related/ticket/' . $ticketId . '/messages?limit=10');
    $ticketMessagesJson = decodeJsonOrFail($ticketMessages['body'], 'agent/related/ticket/{id}/messages');
    $ticketMessageItems = (array) ($ticketMessagesJson['data']['items'] ?? []);
    $firstTicketMessage = is_array($ticketMessageItems[0] ?? null) ? $ticketMessageItems[0] : [];
    $navigationTarget = is_array($firstTicketMessage['navigation_target'] ?? null) ? $firstTicketMessage['navigation_target'] : [];
    $results['related_ticket_messages_status'] = $ticketMessages['status'];
    $results['related_ticket_messages_count'] = (int) ($ticketMessagesJson['data']['count'] ?? 0);
    $results['related_ticket_messages_has_reply'] = hasTicketMessage($ticketMessageItems, $replyMessage);
    $results['related_ticket_messages_normalized'] = isset($firstTicketMessage['entity_type'], $firstTicketMessage['title'], $firstTicketMessage['raw']);
    $results['related_ticket_messages_has_navigation_target'] = ((string) ($navigationTarget['entity_type'] ?? '') === 'ticket')
        && ((int) ($navigationTarget['entity_id'] ?? 0) === $ticketId);

    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} finally {
    if ($ticketSeeded && $ticketId > 0) {
        $stmt = $pdo->prepare('DELETE FROM mod_ticket_messages WHERE ticket_id = :ticket_id');
        $stmt->execute([':ticket_id' => $ticketId]);
        $stmt = $pdo->prepare('DELETE FROM mod_tickets WHERE id = :id');
        $stmt->execute([':id' => $ticketId]);
    }
    if ($convertProspectId > 0) {
        $stmt = $pdo->prepare('DELETE FROM prospects WHERE id = :id');
        $stmt->execute([':id' => $convertProspectId]);
    }
    if ($convertedClientId > 0) {
        $stmt = $pdo->prepare('DELETE FROM core_conversion_logs WHERE client_id = :client_id OR prospect_id = :prospect_id');
        $stmt->execute([
            ':client_id' => $convertedClientId,
            ':prospect_id' => $convertProspectId,
        ]);
        $stmt = $pdo->prepare('DELETE FROM clients WHERE id = :id');
        $stmt->execute([':id' => $convertedClientId]);
    }
    if ($prospectId > 0) {
        $stmt = $pdo->prepare('DELETE FROM prospects WHERE id = :id');
        $stmt->execute([':id' => $prospectId]);
    }
    if ($apiKeyId > 0) {
        $stmt = $pdo->prepare('DELETE FROM agent_memory_entries WHERE api_key_id = :api_key_id');
        $stmt->execute([':api_key_id' => $apiKeyId]);
        $stmt = $pdo->prepare('DELETE FROM agent_activity_log WHERE api_key_id = :api_key_id');
        $stmt->execute([':api_key_id' => $apiKeyId]);
        $stmt = $pdo->prepare('DELETE FROM agent_profile_api_keys WHERE api_key_id = :api_key_id');
        $stmt->execute([':api_key_id' => $apiKeyId]);
        $stmt = $pdo->prepare('DELETE FROM api_keys WHERE id = :id');
        $stmt->execute([':id' => $apiKeyId]);
    }
    if (is_file($runnerPath)) {
        @unlink($runnerPath);
    }
}

function buildAgentRunner(string $rootPath): string
{
    $exportedRoot = var_export($rootPath, true);
    return <<<PHP
<?php
\$method = \$argv[1] ?? 'GET';
\$route = \$argv[2] ?? '/agent/capabilities';
\$apiKey = \$argv[3] ?? '';
\$payloadB64 = \$argv[4] ?? '';
\$statusFile = \$argv[5] ?? '';
if (\$statusFile !== '') {
    register_shutdown_function(static function () use (\$statusFile): void {
        @file_put_contents(\$statusFile, (string) http_response_code());
    });
}
\$requestUri = '/api/v1' . \$route;
\$path = parse_url(\$requestUri, PHP_URL_PATH) ?: '/api/v1/agent/capabilities';
\$query = parse_url(\$requestUri, PHP_URL_QUERY) ?: '';
\$_SERVER['REQUEST_METHOD'] = strtoupper(\$method);
\$_SERVER['REQUEST_URI'] = \$requestUri;
\$_SERVER['SCRIPT_NAME'] = '/api/index.php';
\$_SERVER['PHP_SELF'] = '/api/index.php';
\$_SERVER['DOCUMENT_ROOT'] = $exportedRoot;
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['HTTP_X_API_KEY'] = \$apiKey;
\$_SERVER['HTTP_X_AGENT_NAME'] = 'Hermes Smoke';
\$_SERVER['HTTP_X_CORRELATION_ID'] = 'smoke-' . uniqid();
\$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
putenv('CRM_DISABLE_OUTBOUND_EMAIL=1');
\$_ENV['CRM_DISABLE_OUTBOUND_EMAIL'] = '1';
putenv('CRM_DISABLE_TRIGGERS=1');
\$_ENV['CRM_DISABLE_TRIGGERS'] = '1';
putenv('CRM_DISABLE_MODULE_HOOKS=1');
\$_ENV['CRM_DISABLE_MODULE_HOOKS'] = '1';
\$_GET = [];
if (\$query !== '') {
    parse_str(\$query, \$_GET);
}
\$_POST = [];
if (\$payloadB64 !== '') {
    \$decoded = json_decode(base64_decode(\$payloadB64), true);
    if (is_array(\$decoded)) {
        \$_POST = \$decoded;
    }
}
chdir($exportedRoot);
require 'api/index.php';
PHP;
}

/**
 * @return array{status:int,body:string}
 */
function invokeAgentEndpoint(string $rootPath, string $runnerPath, string $apiKeyRaw, string $method, string $route, array $payload = []): array
{
    $statusFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agent_api_status_' . bin2hex(random_bytes(6)) . '.txt';
    $command = [
        PHP_BINARY,
        $runnerPath,
        $method,
        $route,
        $apiKeyRaw,
        $payload !== [] ? base64_encode((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : '',
        $statusFile,
    ];
    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptorSpec, $pipes, $rootPath, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo lanzar el runner de Agent API.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $status = is_file($statusFile) ? (int) trim((string) file_get_contents($statusFile)) : 0;
    if (is_file($statusFile)) {
        @unlink($statusFile);
    }
    $body = trim($stdout);
    if ($exitCode !== 0 && $body === '') {
        throw new RuntimeException('Fallo al invocar ' . $route . ' (exit ' . $exitCode . '): ' . trim($stderr));
    }
    return ['status' => $status, 'body' => $body];
}

/**
 * @return array<string,mixed>
 */
function decodeJsonOrFail(string $body, string $label): array
{
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Respuesta JSON inválida en ' . $label . ': ' . $body);
    }
    return $decoded;
}

/**
 * @param array<int,array<string,mixed>> $items
 */
function hasMemoryType(array $items, string $memoryType): bool
{
    foreach ($items as $item) {
        if ((string) ($item['memory_type'] ?? '') === $memoryType) {
            return true;
        }
    }
    return false;
}

/**
 * @param array<int,array<string,mixed>> $messages
 */
function hasTicketMessage(array $messages, string $message): bool
{
    foreach ($messages as $item) {
        if (trim((string) ($item['message'] ?? '')) === $message) {
            return true;
        }
    }
    return false;
}

/**
 * @param array<int,array<string,mixed>> $surfaces
 */
function hasWorkspaceSurface(array $surfaces, string $areaKey): bool
{
    foreach ($surfaces as $surface) {
        if ((string) ($surface['area_key'] ?? '') === $areaKey) {
            return true;
        }
    }
    return false;
}

/**
 * @param array<int,array<string,mixed>> $results
 */
function hasSearchDomain(array $results, string $domain): bool
{
    foreach ($results as $item) {
        if ((string) ($item['domain'] ?? '') === $domain) {
            return true;
        }
    }
    return false;
}
