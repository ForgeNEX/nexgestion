<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Idempotency;
use App\Api\RequestContext;
use App\Api\Response;
use App\Modulos\ModuleApiRegistry;
use PDO;

/** MCP HTTP adapter limited to declared module_api operations. */
final class McpResource
{
    private const PROTOCOL_VERSION = '2025-06-18';
    private const MAX_REQUEST_BYTES = 1048576;

    public function __construct(private PDO $pdo, private array $apiKey)
    {
    }

    public function handle(): never
    {
        if (!$this->originIsAllowed()) {
            $this->respond(self::error(null, -32600, 'Origin no permitido'), 403, 403);
        }
        if (!self::isJsonContentType((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''))) {
            $this->respond(self::error(null, -32600, 'Content-Type debe ser application/json'), 415, 415);
        }
        if (!self::acceptsMediaType((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || !self::acceptsMediaType((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/event-stream')) {
            $this->respond(self::error(null, -32600, 'Accept debe admitir application/json y text/event-stream'), 406, 406);
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > self::MAX_REQUEST_BYTES) {
            $this->respond(self::error(null, -32600, 'La petición MCP supera el tamaño máximo permitido'), 413, 413);
        }
        $request = json_decode(RequestContext::rawBody(), true);
        if (!is_array($request) || array_is_list($request)) {
            $this->respond(self::error(null, -32700, 'Parse error'), 400, 400);
        }
        $id = $request['id'] ?? null;
        if (($request['jsonrpc'] ?? null) !== '2.0'
            || !is_string($request['method'] ?? null)
            || (array_key_exists('id', $request) && !self::isRequestId($id))
            || (isset($request['params']) && (!is_array($request['params']) || (array_is_list($request['params']) && $request['params'] !== [])))) {
            $this->respond(self::error($id, -32600, 'Invalid Request'), 400, 400);
        }
        if (!$this->protocolVersionIsAccepted($request)) {
            $this->respond(self::error($id, -32600, 'Versión MCP no compatible'), 400, 400);
        }
        $result = $this->dispatch($request);
        if ($result === null) {
            http_response_code(202);
            header('Cache-Control: no-store');
            exit;
        }
        $this->respond($result['body'], $result['operation_status']);
    }

    /** Stateless Streamable HTTP receive channel; this server has no server-initiated messages. */
    public function stream(): never
    {
        if (!$this->originIsAllowed()) {
            $this->respond(self::error(null, -32600, 'Origin no permitido'), 403, 403);
        }
        if (!self::acceptsMediaType((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/event-stream')) {
            $this->respond(self::error(null, -32600, 'Accept debe admitir text/event-stream'), 406, 406);
        }
        if (!$this->headerProtocolVersionIsAccepted()) {
            $this->respond(self::error(null, -32600, 'Versión MCP no compatible'), 400, 400);
        }
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        header('MCP-Protocol-Version: ' . self::PROTOCOL_VERSION);
        echo ': mcp connected' . "\n\n";
        exit;
    }

    /** @return array{body:array<string,mixed>,operation_status:int}|null */
    private function dispatch(array $request): ?array
    {
        $id = $request['id'] ?? null;
        $notification = !array_key_exists('id', $request);
        $method = (string) $request['method'];
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];
        if ($notification) {
            // MCP no permite responder a notificaciones ni ejecutar herramientas sin id.
            return null;
        }
        if ($method === 'notifications/initialized') {
            return ['body' => self::result($id, []), 'operation_status' => 200];
        }
        if ($method === 'initialize') {
            return ['body' => self::result($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'nexgestion-module-api', 'version' => '1.0.0'],
                'instructions' => 'Las herramientas reflejan module_api y aplican los mismos scopes, confirmaciones e idempotencia que la API REST.',
            ]), 'operation_status' => 200];
        }
        if ($method === 'ping') {
            return ['body' => self::result($id, []), 'operation_status' => 200];
        }
        if ($method === 'tools/list') {
            return ['body' => self::result($id, ['tools' => $this->tools()]), 'operation_status' => 200];
        }
        if ($method === 'tools/call') {
            $call = $this->callTool($id, $params);
            return ['body' => self::result($id, $call['result']), 'operation_status' => $call['operation_status']];
        }
        return ['body' => self::error($id, -32601, 'Method not found'), 'operation_status' => 404];
    }

    /** @return array<int, array<string,mixed>> */
    private function tools(): array
    {
        $tools = [];
        $scopes = is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [];
        foreach ($this->registry()->capabilities($scopes) as $contract) {
            foreach ((array) ($contract['operations'] ?? []) as $operation) {
                if (($operation['enabled_for_key'] ?? false) !== true) {
                    continue;
                }
                $tools[] = [
                    'name' => self::toolName((string) $contract['slug'], (string) $operation['id']),
                    'title' => (string) ($operation['title'] ?? $operation['id']),
                    'description' => trim((string) ($operation['description'] ?? '')) . (($operation['confirmation_required'] ?? false) ? ' Requiere confirmación explícita.' : ''),
                    'inputSchema' => self::inputSchema((array) ($operation['input'] ?? [])),
                    '_meta' => ['module_slug' => (string) $contract['slug'], 'operation' => (string) $operation['id'], 'risk' => (string) ($operation['risk'] ?? 'low')],
                ];
            }
        }
        return $tools;
    }

    /** @return array{result:array<string,mixed>,operation_status:int} */
    private function callTool(mixed $requestId, array $params): array
    {
        $parsed = self::parseToolName((string) ($params['name'] ?? ''));
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        if ($parsed === null) {
            return $this->toolError('Herramienta modular no válida.', 404);
        }
        $resolved = $this->registry()->operation($parsed['slug'], $parsed['operation']);
        if (!is_array($resolved)) {
            return $this->toolError('Herramienta modular no disponible.', 404);
        }
        $operation = is_array($resolved['operation'] ?? null) ? $resolved['operation'] : [];
        if (!Auth::hasScope($this->apiKey, (string) ($operation['scope'] ?? ''))) {
            return $this->toolError('La API key no tiene el scope de esta herramienta.', 403);
        }
        if (($operation['method'] ?? '') === 'POST') {
            if ($requestId === null || (!is_int($requestId) && !is_string($requestId))) {
                return $this->toolError('Una mutación MCP necesita un id JSON-RPC para ser idempotente.', 422);
            }
            if (trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')) === '') {
                $_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'mcp-' . hash('sha256', json_encode($requestId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                Idempotency::begin($this->pdo, $this->apiKey, 'POST', '/mcp');
            }
        }
        $result = $this->registry()->invoke($resolved, $arguments, $this->apiKey);
        $ok = (bool) ($result['ok'] ?? false);
        return [
            'result' => [
                'content' => [['type' => 'text', 'text' => json_encode([
                    'ok' => $ok,
                    'message' => (string) ($result['message'] ?? ''),
                    'data' => $result['data'] ?? [],
                    'module_slug' => $parsed['slug'],
                    'operation' => $parsed['operation'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
                'isError' => !$ok,
            ],
            'operation_status' => (int) ($result['status'] ?? ($ok ? 200 : 400)),
        ];
    }

    /** @return array{result:array<string,mixed>,operation_status:int} */
    private function toolError(string $message, int $status): array
    {
        return ['result' => ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true], 'operation_status' => $status];
    }

    public static function toolName(string $slug, string $operation): string
    {
        return 'module--' . strtolower(trim($slug)) . '--' . strtolower(trim($operation));
    }

    /** @return array{slug:string,operation:string}|null */
    public static function parseToolName(string $name): ?array
    {
        if (preg_match('/^module--([a-z][a-z0-9_]*)--([a-z][a-z0-9_]*)$/', $name, $matches) !== 1) {
            return null;
        }
        return ['slug' => $matches[1], 'operation' => $matches[2]];
    }

    /** @return array<string,mixed> */
    public static function inputSchema(array $input): array
    {
        $properties = [];
        foreach ((array) ($input['properties'] ?? []) as $name => $specification) {
            if (!is_string($name)) {
                continue;
            }
            $specification = is_array($specification) ? $specification : [];
            $type = (string) ($specification['type'] ?? 'string');
            $property = $type === 'any' ? [] : ['type' => $type];
            foreach (['minimum', 'maximum', 'min_length', 'max_length', 'enum'] as $constraint) {
                if (!array_key_exists($constraint, $specification)) {
                    continue;
                }
                $target = match ($constraint) {'min_length' => 'minLength', 'max_length' => 'maxLength', default => $constraint};
                $property[$target] = $specification[$constraint];
            }
            $properties[$name] = $property;
        }
        return ['type' => 'object', 'properties' => $properties, 'required' => array_values((array) ($input['required'] ?? [])), 'additionalProperties' => false];
    }

    public static function isJsonContentType(string $contentType): bool
    {
        return preg_match('/^application\/json(?:\s*;|$)/i', trim($contentType)) === 1;
    }

    public static function acceptsMediaType(string $accept, string $mediaType): bool
    {
        foreach (explode(',', strtolower($accept)) as $accepted) {
            $accepted = trim(explode(';', $accepted, 2)[0]);
            if ($accepted === '*/*' || $accepted === strtolower($mediaType)) {
                return true;
            }
        }
        return false;
    }

    public static function originMatchesHost(string $origin, string $host, string $scheme): bool
    {
        $origin = trim($origin);
        if ($origin === '') {
            return true;
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user'], $parts['pass'], $parts['path'], $parts['query'], $parts['fragment'])) {
            return false;
        }
        $originHost = strtolower((string) $parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        return strtolower((string) $parts['scheme']) === strtolower(trim($scheme))
            && hash_equals(strtolower(trim($host)), $originHost);
    }

    private static function isRequestId(mixed $id): bool
    {
        return is_int($id) || is_float($id) || is_string($id);
    }

    private function originIsAllowed(): bool
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $forwardedScheme = trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $scheme = $forwardedScheme !== '' ? explode(',', $forwardedScheme, 2)[0] : ((($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http');
        return $host !== '' && self::originMatchesHost($origin, $host, $scheme);
    }

    private function protocolVersionIsAccepted(array $request): bool
    {
        $method = (string) ($request['method'] ?? '');
        if ($method === 'initialize') {
            return (string) (($request['params']['protocolVersion'] ?? '') ?: self::PROTOCOL_VERSION) === self::PROTOCOL_VERSION;
        }
        return $this->headerProtocolVersionIsAccepted();
    }

    private function headerProtocolVersionIsAccepted(): bool
    {
        return trim((string) ($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? '')) === self::PROTOCOL_VERSION;
    }

    private function registry(): ModuleApiRegistry
    {
        return new ModuleApiRegistry($this->pdo, dirname(__DIR__, 2));
    }

    /** @return array<string,mixed> */
    private static function result(mixed $id, array $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @return array<string,mixed> */
    private static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private function respond(array $body, int $operationStatus, int $httpStatus = 200): never
    {
        Idempotency::finalize($operationStatus, $body);
        RequestContext::onResponse($httpStatus, $body);
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('MCP-Protocol-Version: ' . self::PROTOCOL_VERSION);
        header('X-Request-Id: ' . Response::requestId());
        header('X-Correlation-Id: ' . RequestContext::correlationId());
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
