<?php
declare(strict_types=1);

namespace App\Modulos;

use App\Agent\AgentScopeResolver;
use App\Api\RequestContext;
use App\Webhook\WebhookDispatcher;
use PDO;

/**
 * Registro del contrato publico que un módulo puede ofrecer a consumidores API.
 *
 * El manifiesto describe una operación; el core conserva la autorización, la
 * auditoría de RequestContext y la idempotencia de la ruta HTTP. El proveedor
 * del módulo recibe únicamente el contexto normalizado de la operación.
 */
final class ModuleApiRegistry
{
    public function __construct(
        private PDO $pdo,
        private string $rootPath
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function activeContracts(): array
    {
        $contracts = [];
        $manager = GestorModulos::compartido($this->pdo, $this->rootPath);
        foreach ($manager->obtenerModulos() as $module) {
            if (!is_array($module) || !($module['installed'] ?? false) || !($module['enabled'] ?? false)) {
                continue;
            }
            $metadata = is_array($module['metadata'] ?? null) ? $module['metadata'] : [];
            $path = trim((string) ($metadata['path'] ?? ''));
            $manifestPath = $path !== '' ? $path . DIRECTORY_SEPARATOR . 'manifest.json' : '';
            $raw = $manifestPath !== '' && is_file($manifestPath) ? file_get_contents($manifestPath) : false;
            $manifest = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($manifest) || !is_array($manifest['module_api'] ?? null)) {
                continue;
            }
            $normalized = self::normalizeDeclaration((string) ($module['slug'] ?? ''), $manifest['module_api']);
            if (!$normalized['valid']) {
                error_log('[module_api] contrato invalido para ' . (string) ($module['slug'] ?? '') . ': ' . implode('; ', $normalized['errors']));
                continue;
            }
            $normalized['name'] = (string) ($module['name'] ?? $module['slug'] ?? '');
            $normalized['module_path'] = $path;
            $contracts[] = $normalized;
        }
        usort($contracts, static fn(array $a, array $b): int => strcmp((string) $a['slug'], (string) $b['slug']));
        return $contracts;
    }

    /** @return array<string, string> */
    public function scopeLabels(): array
    {
        $labels = [];
        foreach ($this->activeContracts() as $contract) {
            foreach ($contract['scopes'] as $scope) {
                $labels[(string) $scope['id']] = (string) $scope['title'];
            }
        }
        ksort($labels);
        return $labels;
    }

    /** @return array<int, array<string, mixed>> */
    public function capabilities(array $grantedScopes): array
    {
        $capabilities = [];
        foreach ($this->activeContracts() as $contract) {
            $operations = [];
            foreach ($contract['operations'] as $operation) {
                $operation['enabled_for_key'] = AgentScopeResolver::hasScope($grantedScopes, (string) $operation['scope']);
                $operations[] = $operation;
            }
            $contract['operations'] = $operations;
            unset($contract['module_path']);
            $capabilities[] = $contract;
        }
        return $capabilities;
    }

    /** @return array<string, string> */
    public function outboundWebhookEvents(): array
    {
        $events = [];
        foreach ($this->activeContracts() as $contract) {
            foreach ((array) ($contract['webhooks'] ?? []) as $webhook) {
                if (($webhook['direction'] ?? '') !== 'outbound' || !is_string($webhook['event'] ?? null) || $webhook['event'] === '') {
                    continue;
                }
                $events[$webhook['event']] = (string) ($webhook['title'] ?? $webhook['event']);
            }
        }
        ksort($events);
        return $events;
    }

    /** @return array<string, mixed>|null */
    public function operation(string $slug, string $operationId): ?array
    {
        foreach ($this->activeContracts() as $contract) {
            if ((string) $contract['slug'] !== strtolower(trim($slug))) {
                continue;
            }
            foreach ($contract['operations'] as $operation) {
                if ((string) $operation['id'] === strtolower(trim($operationId))) {
                    return ['contract' => $contract, 'operation' => $operation];
                }
            }
        }
        return null;
    }

    /** @return array{ok:bool,status:int,message:string,data:array<string,mixed>} */
    public function invoke(array $resolved, array $payload, array $apiKey): array
    {
        $contract = $resolved['contract'];
        $operation = $resolved['operation'];
        $input = is_array($operation['input'] ?? null) ? $operation['input'] : [];
        $errors = self::validatePayload($input, $payload);
        if ($errors !== []) {
            return ['ok' => false, 'status' => 422, 'message' => 'Payload modular invalido', 'data' => ['errors' => $errors]];
        }
        if (($operation['confirmation_required'] ?? false) && !self::confirmationProvided($payload)) {
            return ['ok' => false, 'status' => 409, 'message' => 'Confirmacion requerida', 'data' => ['error_code' => 'module_api_confirmation_required']];
        }
        $context = [
            'payload' => $payload,
            'principal' => [
                'api_key_id' => (int) ($apiKey['id'] ?? 0),
                'user_id' => (int) ($apiKey['user_id'] ?? 0),
                'agent_name' => RequestContext::agentName(),
            ],
            'correlation_id' => RequestContext::correlationId(),
        ];
        $providerDeclaration = is_array($contract['provider'] ?? null) ? $contract['provider'] : [];
        if (($providerDeclaration['transport'] ?? 'local_php') === 'remote_http') {
            $result = (new RemoteModuleProvider())->invoke($contract, $operation, $context);
            $events = is_array($result['events'] ?? null) ? $result['events'] : [];
            unset($result['events']);
            $normalized = self::normalizeProviderResult($result);
            if ($normalized['ok']) {
                $this->emitRemoteProviderEvents($contract, $events);
            }
            return $normalized;
        }
        $providerPath = rtrim((string) ($contract['module_path'] ?? ''), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'provider.php';
        if (!is_file($providerPath)) {
            return ['ok' => false, 'status' => 501, 'message' => 'El modulo no implementa su proveedor API', 'data' => []];
        }
        try {
            // El proveedor se carga en un scope local con la conexión explícita,
            // evitando que los módulos dependan de globals del entrypoint API.
            // Sigue siendo código de confianza del mismo proceso; para aislamiento
            // real el proveedor debe ejecutarse como servicio externo.
            $pdo = $this->pdo;
            $provider = require $providerPath;
            if (!is_callable($provider)) {
                return ['ok' => false, 'status' => 500, 'message' => 'Proveedor API modular invalido', 'data' => []];
            }
            $result = $provider([
                'module_slug' => $contract['slug'],
                'operation' => $operation['id'],
                'method' => $operation['method'],
                ...$context,
                'emit_event' => function (string $event, array $data = []) use ($contract): bool {
                    return $this->emitOutboundWebhookEvent($contract, $event, $data);
                },
            ]);
        } catch (\Throwable $exception) {
            error_log('[module_api] provider_exception module=' . $contract['slug'] . ' operation=' . $operation['id'] . ' exception=' . get_class($exception));
            return ['ok' => false, 'status' => 502, 'message' => 'El proveedor modular no pudo completar la operacion', 'data' => []];
        }
        if (!is_array($result)) {
            return ['ok' => false, 'status' => 502, 'message' => 'El proveedor modular devolvio una respuesta invalida', 'data' => []];
        }
        return self::normalizeProviderResult($result);
    }

    /** @return array{valid:bool,errors:array<int,string>,slug:string,version:int,scopes:array<int,array<string,mixed>>,operations:array<int,array<string,mixed>>,webhooks:array<int,array<string,mixed>>} */
    public static function normalizeDeclaration(string $slug, array $declaration): array
    {
        $slug = strtolower(trim($slug));
        $errors = [];
        $scopes = [];
        $operations = [];
        $webhooks = [];
        $provider = self::normalizeProviderDeclaration($declaration['provider'] ?? null, $errors);
        if (preg_match('/^[a-z][a-z0-9_]*$/', $slug) !== 1 || (int) ($declaration['version'] ?? 0) !== 1) {
            $errors[] = 'slug o version de module_api invalidos.';
        }
        $scopePattern = '#^module:' . preg_quote($slug, '#') . ':[a-z][a-z0-9_]*(?::[a-z][a-z0-9_]*)*$#';
        foreach ((array) ($declaration['scopes'] ?? []) as $entry) {
            if (!is_array($entry)) { $errors[] = 'Cada scope debe ser un objeto.'; continue; }
            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            $title = trim((string) ($entry['title'] ?? ''));
            if (preg_match($scopePattern, $id) !== 1 || $title === '') { $errors[] = 'Scope modular invalido: ' . $id; continue; }
            if (isset($scopes[$id])) { $errors[] = 'Scope modular duplicado: ' . $id; continue; }
            $scopes[$id] = ['id' => $id, 'title' => $title, 'description' => trim((string) ($entry['description'] ?? ''))];
        }
        foreach ((array) ($declaration['operations'] ?? []) as $entry) {
            if (!is_array($entry)) { $errors[] = 'Cada operation debe ser un objeto.'; continue; }
            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            $method = strtoupper(trim((string) ($entry['method'] ?? '')));
            $scope = strtolower(trim((string) ($entry['scope'] ?? '')));
            $risk = strtolower(trim((string) ($entry['risk'] ?? 'low')));
            if (preg_match('/^[a-z][a-z0-9_]*$/', $id) !== 1 || !in_array($method, ['GET', 'POST'], true) || !isset($scopes[$scope]) || !in_array($risk, ['low', 'high'], true)) {
                $errors[] = 'Operation modular invalida: ' . $id; continue;
            }
            if (isset($operations[$id])) { $errors[] = 'Operation modular duplicada: ' . $id; continue; }
            $confirmation = (bool) ($entry['confirmation_required'] ?? false);
            if ($risk === 'high' && !$confirmation) { $errors[] = 'Operation de riesgo alto sin confirmacion: ' . $id; continue; }
            $input = is_array($entry['input'] ?? null) ? $entry['input'] : [];
            $required = array_values(array_filter(array_map(static fn($field): string => trim((string) $field), (array) ($input['required'] ?? []))));
            $properties = self::normalizeInputProperties($input['properties'] ?? [], $id, $errors);
            foreach ($required as $field) {
                if (!isset($properties[$field])) {
                    $errors[] = 'Campo obligatorio no declarado en operation ' . $id . ': ' . $field;
                }
            }
            $operations[$id] = ['id' => $id, 'title' => trim((string) ($entry['title'] ?? $id)), 'description' => trim((string) ($entry['description'] ?? '')), 'method' => $method, 'scope' => $scope, 'risk' => $risk, 'confirmation_required' => $confirmation, 'input' => ['required' => $required, 'properties' => $properties]];
        }
        foreach ((array) ($declaration['webhooks'] ?? []) as $entry) {
            if (!is_array($entry) || !in_array((string) ($entry['direction'] ?? ''), ['inbound', 'outbound'], true) || trim((string) ($entry['id'] ?? '')) === '') {
                $errors[] = 'Webhook modular invalido.'; continue;
            }
            $direction = (string) $entry['direction'];
            $event = strtolower(trim((string) ($entry['event'] ?? '')));
            if ($event === '' || ($direction === 'outbound' && preg_match('#^module\\.' . preg_quote($slug, '#') . '\\.[a-z][a-z0-9_]*(?:\\.[a-z][a-z0-9_]*)*$#', $event) !== 1)) {
                $errors[] = 'Evento webhook modular invalido.'; continue;
            }
            $webhooks[] = ['id' => trim((string) $entry['id']), 'title' => trim((string) ($entry['title'] ?? $event)), 'direction' => $direction, 'event' => $event, 'authentication' => trim((string) ($entry['authentication'] ?? ''))];
        }
        return ['valid' => $errors === [], 'errors' => $errors, 'slug' => $slug, 'version' => 1, 'provider' => $provider, 'scopes' => array_values($scopes), 'operations' => array_values($operations), 'webhooks' => $webhooks];
    }

    /** @return array<int, array{field:string,message:string}> */
    public static function validatePayload(array $input, array $payload): array
    {
        $errors = [];
        $properties = is_array($input['properties'] ?? null) ? $input['properties'] : [];
        $required = is_array($input['required'] ?? null) ? $input['required'] : [];
        foreach ($required as $field) {
            $field = (string) $field;
            if (!array_key_exists($field, $payload) || $payload[$field] === '' || $payload[$field] === null) {
                $errors[] = ['field' => $field, 'message' => 'Campo obligatorio.'];
            }
        }
        foreach ($payload as $field => $value) {
            $field = (string) $field;
            if (!isset($properties[$field])) {
                if (in_array($field, ['confirmed', 'confirm', 'confirmation'], true)) {
                    continue;
                }
                $errors[] = ['field' => $field, 'message' => 'Campo no permitido por el contrato.'];
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            $specification = is_array($properties[$field]) ? $properties[$field] : ['type' => 'any'];
            $type = (string) ($specification['type'] ?? 'any');
            if (!self::matchesInputType($value, $type)) {
                $errors[] = ['field' => $field, 'message' => 'Tipo invalido; se esperaba ' . $type . '.'];
                continue;
            }
            if (($type === 'integer' || $type === 'number') && isset($specification['minimum']) && (float) $value < (float) $specification['minimum']) {
                $errors[] = ['field' => $field, 'message' => 'Valor inferior al minimo permitido.'];
            }
            if (($type === 'integer' || $type === 'number') && isset($specification['maximum']) && (float) $value > (float) $specification['maximum']) {
                $errors[] = ['field' => $field, 'message' => 'Valor superior al maximo permitido.'];
            }
            if ($type === 'string' && isset($specification['min_length']) && mb_strlen($value) < (int) $specification['min_length']) {
                $errors[] = ['field' => $field, 'message' => 'Texto mas corto que el minimo permitido.'];
            }
            if ($type === 'string' && isset($specification['max_length']) && mb_strlen($value) > (int) $specification['max_length']) {
                $errors[] = ['field' => $field, 'message' => 'Texto mas largo que el maximo permitido.'];
            }
            if (isset($specification['enum']) && !in_array($value, $specification['enum'], true)) {
                $errors[] = ['field' => $field, 'message' => 'Valor fuera del conjunto permitido.'];
            }
        }
        return $errors;
    }

    /** @return array{ok:bool,status:int,message:string,data:array<string,mixed>} */
    public static function normalizeProviderResult(array $result): array
    {
        if (isset($result['ok']) && !is_bool($result['ok'])) {
            return ['ok' => false, 'status' => 502, 'message' => 'El proveedor modular devolvio un estado invalido', 'data' => []];
        }
        $ok = $result['ok'] ?? true;
        $status = (int) ($result['status'] ?? ($ok ? 200 : 400));
        if ($ok && ($status < 200 || $status > 299)) {
            $status = 200;
        }
        if (!$ok && ($status < 400 || $status > 499)) {
            $status = 502;
        }
        $message = trim((string) ($result['message'] ?? ''));
        if ($message === '') {
            $message = $ok ? 'Operacion modular completada' : 'La operacion modular no pudo completarse';
        }
        return [
            'ok' => $ok,
            'status' => $status,
            'message' => $message,
            'data' => is_array($result['data'] ?? null) ? $result['data'] : $result,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function normalizeInputProperties(mixed $rawProperties, string $operationId, array &$errors): array
    {
        if (!is_array($rawProperties)) {
            $errors[] = 'Properties invalido en operation ' . $operationId . '.';
            return [];
        }
        $properties = [];
        foreach ($rawProperties as $name => $specification) {
            if (is_int($name)) {
                $name = trim((string) $specification);
                $specification = ['type' => 'any'];
            } else {
                $name = trim((string) $name);
            }
            if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1 || isset($properties[$name])) {
                $errors[] = 'Property invalido en operation ' . $operationId . ': ' . $name;
                continue;
            }
            if (!is_array($specification)) {
                $errors[] = 'Especificacion invalida para property ' . $name . ' en operation ' . $operationId . '.';
                continue;
            }
            $type = strtolower(trim((string) ($specification['type'] ?? 'any')));
            if (!in_array($type, ['any', 'string', 'integer', 'number', 'boolean'], true)) {
                $errors[] = 'Tipo invalido para property ' . $name . ' en operation ' . $operationId . '.';
                continue;
            }
            $normalized = ['type' => $type];
            foreach (['minimum', 'maximum'] as $constraint) {
                if (isset($specification[$constraint])) {
                    if (!is_numeric($specification[$constraint]) || !in_array($type, ['integer', 'number'], true)) {
                        $errors[] = 'Restriccion ' . $constraint . ' invalida para property ' . $name . '.';
                        continue;
                    }
                    $normalized[$constraint] = $specification[$constraint] + 0;
                }
            }
            foreach (['min_length', 'max_length'] as $constraint) {
                if (isset($specification[$constraint])) {
                    if (filter_var($specification[$constraint], FILTER_VALIDATE_INT) === false || (int) $specification[$constraint] < 0 || $type !== 'string') {
                        $errors[] = 'Restriccion ' . $constraint . ' invalida para property ' . $name . '.';
                        continue;
                    }
                    $normalized[$constraint] = (int) $specification[$constraint];
                }
            }
            if (isset($specification['enum'])) {
                if (!is_array($specification['enum']) || $specification['enum'] === []) {
                    $errors[] = 'Enum invalido para property ' . $name . '.';
                    continue;
                }
                $normalized['enum'] = array_values($specification['enum']);
            }
            $properties[$name] = $normalized;
        }
        return $properties;
    }

    private static function matchesInputType(mixed $value, string $type): bool
    {
        return match ($type) {
            'any' => true,
            'string' => is_string($value),
            'integer' => is_int($value) || (is_string($value) && preg_match('/^-?\\d+$/', $value) === 1),
            'number' => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)),
            'boolean' => is_bool($value) || (is_string($value) && in_array(strtolower($value), ['0', '1', 'true', 'false'], true)),
            default => false,
        };
    }

    /** @return array{transport:string,timeout_seconds:int} */
    private static function normalizeProviderDeclaration(mixed $rawProvider, array &$errors): array
    {
        if ($rawProvider === null) {
            return ['transport' => 'local_php', 'timeout_seconds' => 10];
        }
        if (!is_array($rawProvider)) {
            $errors[] = 'Provider module_api invalido.';
            return ['transport' => 'local_php', 'timeout_seconds' => 10];
        }
        $transport = strtolower(trim((string) ($rawProvider['transport'] ?? 'local_php')));
        $timeout = (int) ($rawProvider['timeout_seconds'] ?? 10);
        if (!in_array($transport, ['local_php', 'remote_http'], true) || $timeout < 1 || $timeout > 30) {
            $errors[] = 'Provider module_api invalido.';
            return ['transport' => 'local_php', 'timeout_seconds' => 10];
        }
        return ['transport' => $transport, 'timeout_seconds' => $timeout];
    }

    /** @param array<string, mixed> $contract */
    private function emitOutboundWebhookEvent(array $contract, string $event, array $data): bool
    {
        $event = strtolower(trim($event));
        foreach ((array) ($contract['webhooks'] ?? []) as $webhook) {
            if (($webhook['direction'] ?? '') !== 'outbound' || ($webhook['event'] ?? '') !== $event) {
                continue;
            }
            try {
                (new WebhookDispatcher($this->pdo))->fire($event, [
                    'module_slug' => (string) ($contract['slug'] ?? ''),
                    'payload' => $data,
                ]);
                return true;
            } catch (\Throwable $exception) {
                error_log('[module_api] webhook_dispatch_failed module=' . (string) ($contract['slug'] ?? '') . ' event=' . $event . ' exception=' . get_class($exception));
                return false;
            }
        }
        return false;
    }

    /** @param array<int, mixed> $events */
    private function emitRemoteProviderEvents(array $contract, array $events): void
    {
        foreach (array_slice($events, 0, 10) as $event) {
            if (!is_array($event) || !is_string($event['event'] ?? null) || !is_array($event['data'] ?? null)) {
                continue;
            }
            $this->emitOutboundWebhookEvent($contract, $event['event'], $event['data']);
        }
    }

    private static function confirmationProvided(array $payload): bool
    {
        return ($payload['confirmed'] ?? false) === true
            || ($payload['confirm'] ?? false) === true
            || (is_array($payload['confirmation'] ?? null) && (($payload['confirmation']['confirmed'] ?? false) === true));
    }
}
