<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Idempotency;
use App\Api\RequestContext;
use App\Api\Response;
use App\Modulos\Developer\DeveloperScopeCatalog;
use App\Modulos\Developer\ModuleWorkspaceGuard;
use App\Modulos\Developer\ModuleWorkspaceService;
use App\Modulos\Developer\ModuleInstallPreflightService;
use App\Modulos\Developer\ModuleRuntimeStateService;
use App\Modulos\Developer\ModuleRuntimeDiagnostics;
use App\Modulos\Developer\ModuleValidationService;
use App\Modulos\Developer\ModulePackageSignatureService;
use App\Modulos\Developer\ModulePlatformContextProvider;
use App\Modulos\Developer\ModuleDevkitSnapshotService;
use App\Modulos\Developer\ModuleRecipeResolver;
use App\Modulos\Developer\PublicContractCatalog;
use App\Modulos\Developer\PublicModuleGuideCatalog;
use PDO;

/** MCP Streamable HTTP adapter for the public module-development contract. */
final class McpDeveloperResource
{
    private const PROTOCOL_VERSION = '2025-06-18';
    private const MAX_REQUEST_BYTES = 262144;

    public function __construct(private PDO $pdo, private array $apiKey)
    {
    }

    public function handle(): never
    {
        $this->assertDeveloperAccess();
        if (!$this->originIsAllowed()) {
            $this->respond(self::error(null, -32600, 'Origin no permitido'), 403, 403);
        }
        if (!self::isJsonContentType((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''))) {
            $this->respond(self::error(null, -32600, 'Content-Type debe ser application/json'), 415, 415);
        }
        if (!self::accepts((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || !self::accepts((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/event-stream')) {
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
        if (($request['jsonrpc'] ?? null) !== '2.0' || !is_string($request['method'] ?? null) || (array_key_exists('id', $request) && !is_int($id) && !is_float($id) && !is_string($id)) || (isset($request['params']) && !is_array($request['params']))) {
            $this->respond(self::error($id, -32600, 'Invalid Request'), 400, 400);
        }
        if (!$this->protocolVersionIsAccepted($request)) {
            $this->respond(self::error($id, -32600, 'Versión MCP no compatible'), 400, 400);
        }
        if (!array_key_exists('id', $request)) {
            $this->respondAcceptedNotification();
        }
        $this->beginMutationIdempotency($request);
        $this->respond($this->dispatch($request), 200);
    }

    /** Stateless optional SSE stream; tool progress is added with mutations. */
    public function stream(): never
    {
        $this->assertDeveloperAccess();
        if (!$this->originIsAllowed()) {
            $this->respond(self::error(null, -32600, 'Origin no permitido'), 403, 403);
        }
        if (!self::accepts((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/event-stream')) {
            $this->respond(self::error(null, -32600, 'Accept debe admitir text/event-stream'), 406, 406);
        }
        if (!$this->headerProtocolVersionIsAccepted(false)) {
            $this->respond(self::error(null, -32600, 'Versión MCP no compatible'), 400, 400);
        }
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        header('MCP-Protocol-Version: ' . self::PROTOCOL_VERSION);
        echo ': mcp developer connected' . "\n\n";
        exit;
    }

    /** @return array<string, mixed> */
    private function dispatch(array $request): array
    {
        $id = $request['id'] ?? null;
        $method = (string) $request['method'];
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];
        if (!array_key_exists('id', $request)) {
            return self::error(null, -32600, 'Las notificaciones no están admitidas en esta frontera MCP.');
        }
        return match ($method) {
            'initialize' => self::result($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => ['tools' => ['listChanged' => false], 'resources' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'nexgestion-module-developer', 'version' => '1.0.0'],
                'contract_fingerprint' => $this->platformContext()['contract_fingerprint'],
                'next_actions' => ['get_platform_context', 'resources/list', 'get_mcp_auth_context'],
                'instructions' => 'Este servidor sólo expone contratos públicos y módulos del tenant. No entrega código ni rutas del core.',
            ]),
            'notifications/initialized', 'ping' => self::result($id, []),
            'tools/list' => self::result($id, ['tools' => self::toolDefinitions($this->apiKey)]),
            'tools/call' => self::result($id, $this->callTool($params)),
            'resources/list' => self::result($id, ['resources' => $this->resources()]),
            'resources/read' => self::result($id, $this->readResource($params)),
            default => self::error($id, -32601, 'Method not found'),
        };
    }

    /** @return array<int, array<string, mixed>> */
    public static function toolDefinitions(array $apiKey): array
    {
        $tools = [];
        if (Auth::hasScope($apiKey, 'developer:contracts:read')) {
            $tools[] = ['name' => 'get_mcp_auth_context', 'title' => 'Consultar capacidades MCP', 'description' => 'Devuelve los scopes y herramientas efectivos de la API key actual sin revelar el token.', 'inputSchema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false]];
            $tools[] = ['name' => 'get_platform_context', 'title' => 'Consultar contexto de plataforma', 'description' => 'Devuelve versión, fingerprint de contratos, runtime y capacidades públicas para elegir una receta compatible sin revelar secretos ni rutas.', 'inputSchema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false]];
            $tools[] = ['name' => 'get_contract_changes', 'title' => 'Comprobar cambios de contrato', 'description' => 'Compara un fingerprint local con el catálogo público vigente y obliga a refrescar recursos antes de empaquetar si cambió.', 'inputSchema' => ['type' => 'object', 'properties' => ['since_fingerprint' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'], 'known_contracts' => ['type' => 'array', 'maxItems' => 128, 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'minLength' => 1], 'version' => ['type' => 'string', 'minLength' => 1]], 'required' => ['id', 'version'], 'additionalProperties' => false]]], 'required' => ['since_fingerprint'], 'additionalProperties' => false]];
            $tools[] = [
                'name' => 'list_contracts',
                'title' => 'Listar contratos públicos',
                'description' => 'Devuelve contratos, primitives y hooks públicos disponibles para módulos externos.',
                'inputSchema' => ['type' => 'object', 'properties' => ['category' => ['type' => 'string']], 'additionalProperties' => false],
            ];
            $tools[] = ['name' => 'get_package_policy', 'title' => 'Obtener política de paquete', 'description' => 'Devuelve el formato y key_id vigentes para atestar un ZIP local sin subirlo.', 'inputSchema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false]];
            $tools[] = [
                'name' => 'get_contract_definition',
                'title' => 'Obtener definición de contrato',
                'description' => 'Devuelve la firma y reglas públicas de un contrato concreto.',
                'inputSchema' => ['type' => 'object', 'properties' => ['contract_id' => ['type' => 'string', 'minLength' => 1]], 'required' => ['contract_id'], 'additionalProperties' => false],
            ];
            $tools[] = [
                'name' => 'resolve_module_recipe',
                'title' => 'Resolver receta de módulo',
                'description' => 'Devuelve recursos, archivos, límites y aceptación aplicables a un perfil ModuleSpec antes de crear el workspace.',
                'inputSchema' => ['type' => 'object', 'properties' => ['profile' => ['type' => 'string', 'enum' => ['staff_crud', 'dashboard_charts', 'entity_profile_extension', 'calendar_provider', 'settings_module', 'media_module', 'module_api_provider', 'hybrid_custom']], 'capabilities' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['profile'], 'additionalProperties' => false],
            ];
        }
        if (Auth::hasScope($apiKey, 'developer:module:read')) {
            $tools[] = ['name' => 'list_modules', 'title' => 'Listar módulos del workspace', 'description' => 'Devuelve los slugs de módulos presentes en el workspace custom del tenant.', 'inputSchema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false]];
            $tools[] = ['name' => 'get_module', 'title' => 'Inspeccionar módulo', 'description' => 'Devuelve manifiesto, archivos permitidos, hashes y tamaños de un módulo del workspace.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']], 'required' => ['slug'], 'additionalProperties' => false]];
            $tools[] = ['name' => 'read_module_file', 'title' => 'Leer archivo de módulo', 'description' => 'Lee un archivo permitido dentro del módulo, con hash de revisión y límite de tamaño.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'], 'path' => ['type' => 'string', 'minLength' => 1]], 'required' => ['slug', 'path'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:scaffold')) {
            $tools[] = ['name' => 'scaffold_module', 'title' => 'Crear módulo', 'description' => 'Crea el scaffold canónico, un CRUD staff, un panel de ficha de cliente/prospecto o un resumen gráfico de dashboard desde module_spec dentro del workspace del tenant.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'], 'name' => ['type' => 'string', 'minLength' => 1], 'profile' => ['type' => 'string', 'enum' => ['staff_crud', 'entity_profile_extension', 'dashboard_charts']], 'module_spec' => ['type' => 'object']], 'required' => ['slug', 'name'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:write')) {
            $tools[] = ['name' => 'write_module_file', 'title' => 'Escribir archivo de módulo', 'description' => 'Escribe atómicamente un archivo permitido del módulo asignado.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'], 'path' => ['type' => 'string', 'minLength' => 1], 'content' => ['type' => 'string', 'maxLength' => 524288], 'expected_sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']], 'required' => ['slug', 'path', 'content'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:batch')) {
            $tools[] = ['name' => 'apply_module_changes', 'title' => 'Aplicar lote atómico de módulo', 'description' => 'Previsualiza o publica un lote acotado de create, update, delete y move dentro de un único módulo custom; no instala ni activa el módulo.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'], 'dry_run' => ['type' => 'boolean'], 'changes' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 64, 'items' => ['oneOf' => [
                ['type' => 'object', 'properties' => ['op' => ['const' => 'create'], 'path' => ['type' => 'string', 'minLength' => 1], 'content' => ['type' => 'string', 'maxLength' => 524288]], 'required' => ['op', 'path', 'content'], 'additionalProperties' => false],
                ['type' => 'object', 'properties' => ['op' => ['const' => 'update'], 'path' => ['type' => 'string', 'minLength' => 1], 'content' => ['type' => 'string', 'maxLength' => 524288], 'expected_sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']], 'required' => ['op', 'path', 'content', 'expected_sha256'], 'additionalProperties' => false],
                ['type' => 'object', 'properties' => ['op' => ['const' => 'delete'], 'path' => ['type' => 'string', 'minLength' => 1], 'expected_sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']], 'required' => ['op', 'path', 'expected_sha256'], 'additionalProperties' => false],
                ['type' => 'object', 'properties' => ['op' => ['const' => 'move'], 'from' => ['type' => 'string', 'minLength' => 1], 'path' => ['type' => 'string', 'minLength' => 1], 'expected_sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']], 'required' => ['op', 'from', 'path', 'expected_sha256'], 'additionalProperties' => false],
            ]]]], 'required' => ['slug', 'dry_run', 'changes'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:delete-draft')) {
            $tools[] = ['name' => 'delete_draft_module', 'title' => 'Borrar borrador no instalado', 'description' => 'Elimina un módulo custom sólo si no está instalado; no desinstala, desactiva ni afecta módulos core.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']], 'required' => ['slug'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:preflight')) {
            $tools[] = ['name' => 'preflight_module_install', 'title' => 'Prevalidar instalación de módulo', 'description' => 'Ejecuta únicamente SQL del módulo en una base efímera disponible; no incluye PHP ni modifica el tenant.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']], 'required' => ['slug'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:state')) {
            $tools[] = ['name' => 'get_module_state', 'title' => 'Consultar estado de módulo', 'description' => 'Lee el estado, hashes, permisos y migraciones de un módulo custom sin instalarlo ni modificarlo.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']], 'required' => ['slug'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:diagnostics')) {
            $tools[] = ['name' => 'get_module_diagnostics', 'title' => 'Consultar diagnósticos de módulo', 'description' => 'Devuelve errores runtime saneados y acotados al módulo solicitado; no expone logs globales.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']], 'required' => ['slug'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:validate')) {
            $tools[] = ['name' => 'validate_module', 'title' => 'Validar módulo', 'description' => 'Ejecuta comprobaciones estáticas de scripts, sintaxis PHP y coherencia semántica de contrato/UI/actions contra una copia aislada. Devuelve issues estructurados; no instala ni ejecuta el módulo.', 'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']], 'required' => ['slug'], 'additionalProperties' => false]];
        }
        if (Auth::hasScope($apiKey, 'developer:module:package')) {
            $tools[] = ['name' => 'attest_module_package', 'title' => 'Atestar paquete local', 'description' => 'Firma el índice canónico de un ZIP local; no sube, instala ni activa el módulo.', 'inputSchema' => ['type' => 'object', 'properties' => ['package' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'], 'version' => ['type' => 'string', 'minLength' => 1], 'files' => ['type' => 'array'], 'package_sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']], 'required' => ['slug', 'version', 'files', 'package_sha256'], 'additionalProperties' => false]], 'required' => ['package'], 'additionalProperties' => false]];
        }
        return $tools;
    }

    /** @return array<string, mixed> */
    private function callTool(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $catalog = new PublicContractCatalog();
        if ($name === 'get_mcp_auth_context') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if ($arguments !== []) return $this->toolError('get_mcp_auth_context no admite argumentos.', 422);
            $scopes = array_values(array_filter(array_keys(DeveloperScopeCatalog::labels()), fn(string $scope): bool => Auth::hasScope($this->apiKey, $scope)));
            return $this->toolSuccess(['auth_context' => ['scopes' => $scopes, 'tools' => array_column(self::toolDefinitions($this->apiKey), 'name')]]);
        }
        if ($name === 'get_platform_context') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if ($arguments !== []) return $this->toolError('get_platform_context no admite argumentos.', 422);
            return $this->toolSuccess(['platform_context' => (new ModulePlatformContextProvider($this->pdo))->describe(self::PROTOCOL_VERSION, self::MAX_REQUEST_BYTES)]);
        }
        if ($name === 'get_contract_changes') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if (array_diff(array_keys($arguments), ['since_fingerprint', 'known_contracts']) !== [] || !is_string($arguments['since_fingerprint'] ?? null) || preg_match('/^[a-f0-9]{64}$/', $arguments['since_fingerprint']) !== 1 || (isset($arguments['known_contracts']) && !is_array($arguments['known_contracts']))) return $this->toolError('since_fingerprint debe ser SHA-256 hexadecimal; known_contracts es opcional.', 422);
            $knownContracts = $arguments['known_contracts'] ?? [];
            if (count($knownContracts) > 128) return $this->toolError('known_contracts supera el límite permitido.', 422);
            foreach ($knownContracts as $contract) {
                if (!is_array($contract) || array_diff(array_keys($contract), ['id', 'version']) !== [] || count($contract) !== 2 || !is_string($contract['id']) || trim($contract['id']) === '' || !is_string($contract['version']) || trim($contract['version']) === '') return $this->toolError('known_contracts sólo admite objetos id/version no vacíos.', 422);
            }
            return $this->toolSuccess(['contract_changes' => (new ModulePlatformContextProvider($this->pdo))->changesSince($arguments['since_fingerprint'], $knownContracts)]);
        }
        if ($name === 'list_contracts') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if (array_diff(array_keys($arguments), ['category']) !== [] || (isset($arguments['category']) && !is_string($arguments['category']))) {
                return $this->toolError('Argumentos inválidos para list_contracts.', 422);
            }
            $category = strtolower(trim((string) ($arguments['category'] ?? '')));
            $contracts = array_values(array_filter($catalog->all(), static fn(array $contract): bool => $category === '' || ($contract['category'] ?? '') === $category));
            return $this->toolSuccess(['contracts' => $contracts]);
        }
        if ($name === 'get_contract_definition') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if (array_keys($arguments) !== ['contract_id'] || !is_string($arguments['contract_id']) || trim($arguments['contract_id']) === '') {
                return $this->toolError('contract_id es obligatorio y no admite campos adicionales.', 422);
            }
            $contract = $catalog->find(trim($arguments['contract_id']));
            return $contract === null ? $this->toolError('Contrato público no encontrado.', 404) : $this->toolSuccess(['contract' => $contract]);
        }
        if ($name === 'resolve_module_recipe') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if (array_diff(array_keys($arguments), ['profile', 'capabilities']) !== [] || !is_string($arguments['profile'] ?? null) || (isset($arguments['capabilities']) && !is_array($arguments['capabilities']))) {
                return $this->toolError('profile es obligatorio; capabilities es una lista opcional de texto.', 422);
            }
            try {
                $recipe = (new ModuleRecipeResolver())->resolve($arguments['profile'], $arguments['capabilities'] ?? []);
                $recipe['contract_fingerprint'] = $this->platformContext()['contract_fingerprint'];
                $recipe['next_actions'] = ['get_contract_definition', 'resources/read', 'scaffold_module'];
                $recipe['pending_conditions'] = ['Leer todos los required_resources antes de scaffold_module.', 'Volver a consultar get_platform_context si cambia el contract_fingerprint.'];
                return $this->toolSuccess(['recipe' => $recipe]);
            } catch (\RuntimeException $e) {
                return $this->toolError($e->getMessage(), 422);
            }
        }
        if ($name === 'get_package_policy') {
            if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) return $this->missingScope('developer:contracts:read', $name);
            if ($arguments !== []) return $this->toolError('get_package_policy no admite argumentos.', 422);
            return $this->toolSuccess(['policy' => ModulePackageSignatureService::fromEnvironment()->policy()]);
        }
        if ($name === 'list_modules') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:read')) return $this->missingScope('developer:module:read', $name);
            if ($arguments !== []) return $this->toolError('list_modules no admite argumentos.', 422);
            try { return $this->toolSuccess(['modules' => $this->workspace()->list()]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'get_module') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:read')) return $this->missingScope('developer:module:read', $name);
            if (array_keys($arguments) !== ['slug'] || !is_string($arguments['slug']) || trim($arguments['slug']) === '') return $this->toolError('slug es obligatorio y no admite campos adicionales.', 422);
            try { return $this->toolSuccess(['module' => $this->workspace()->describe($arguments['slug'])]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'read_module_file') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:read')) return $this->missingScope('developer:module:read', $name);
            if (array_keys($arguments) !== ['slug', 'path'] || !is_string($arguments['slug']) || !is_string($arguments['path']) || trim($arguments['slug']) === '' || trim($arguments['path']) === '') return $this->toolError('slug y path son obligatorios y no admiten campos adicionales.', 422);
            try { return $this->toolSuccess(['file' => $this->workspace()->read($arguments['slug'], $arguments['path'])]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'scaffold_module') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:scaffold')) return $this->missingScope('developer:module:scaffold', $name);
            if (array_diff(array_keys($arguments), ['slug', 'name', 'profile', 'module_spec']) !== [] || !array_key_exists('slug', $arguments) || !array_key_exists('name', $arguments) || !is_string($arguments['slug']) || !is_string($arguments['name']) || trim($arguments['name']) === '' || (isset($arguments['profile']) && !is_string($arguments['profile'])) || (isset($arguments['module_spec']) && !is_array($arguments['module_spec']))) return $this->toolError('slug y name son obligatorios; profile y module_spec son opcionales y deben recibirse juntos.', 422);
            $profile = strtolower(trim((string) ($arguments['profile'] ?? '')));
            $moduleSpec = $arguments['module_spec'] ?? null;
            if (($profile === '') !== ($moduleSpec === null) || ($profile !== '' && (!in_array($profile, \App\Modulos\Developer\ModuleSpecNormalizer::GENERATED_PROFILES, true) || (($moduleSpec['profile'] ?? null) !== $profile)))) return $this->toolError('profile y module_spec deben declarar juntos el profile staff_crud.', 422);
            try {
                $module = $this->workspace()->scaffold($arguments['slug'], $arguments['name'], $moduleSpec);
                return $this->toolSuccess([
                    'module' => $module,
                    'contract_fingerprint' => $this->platformContext()['contract_fingerprint'],
                    'required_resources' => in_array($profile, \App\Modulos\Developer\ModuleSpecNormalizer::GENERATED_PROFILES, true) ? (new ModuleRecipeResolver())->resolve($profile)['required_resources'] : ['crm://developer/contracts/module.manifest', 'crm://developer/rules/modules'],
                    'next_actions' => [
                        ['tool' => 'get_module', 'arguments' => ['slug' => $module['slug']]],
                        ['tool' => 'read_module_file', 'arguments' => ['slug' => $module['slug'], 'path' => 'manifest.json']],
                        ['tool' => 'validate_module', 'arguments' => ['slug' => $module['slug']], 'when' => 'Tras revisar o adaptar los archivos scaffolded.'],
                    ],
                ]);
            } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'write_module_file') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:write')) return $this->missingScope('developer:module:write', $name);
            if (array_diff(array_keys($arguments), ['slug', 'path', 'content', 'expected_sha256']) !== [] || !is_string($arguments['slug'] ?? null) || !is_string($arguments['path'] ?? null) || !is_string($arguments['content'] ?? null) || (isset($arguments['expected_sha256']) && !is_string($arguments['expected_sha256']))) return $this->toolError('slug, path y content son obligatorios; expected_sha256 es opcional.', 422);
            try { return $this->toolSuccess(['file' => $this->workspace()->write($arguments['slug'], $arguments['path'], $arguments['content'], $arguments['expected_sha256'] ?? null)]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'apply_module_changes') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:batch')) return $this->missingScope('developer:module:batch', $name);
            if (array_keys($arguments) !== ['slug', 'dry_run', 'changes'] || !is_string($arguments['slug'] ?? null) || !is_bool($arguments['dry_run'] ?? null) || !is_array($arguments['changes'] ?? null)) return $this->toolError('slug, dry_run y changes son obligatorios y no admiten campos adicionales.', 422);
            try {
                $result = $this->workspace()->applyChanges($arguments['slug'], $arguments['changes'], $arguments['dry_run']);
                return $this->toolSuccess(['workspace_changes' => $result, 'contract_fingerprint' => $this->platformContext()['contract_fingerprint'], 'next_actions' => $arguments['dry_run'] ? [['tool' => 'apply_module_changes', 'reason' => 'Revisar el diff lógico y reenviar el mismo lote con dry_run=false.']] : [['tool' => 'get_module', 'arguments' => ['slug' => $arguments['slug']]], ['tool' => 'validate_module', 'arguments' => ['slug' => $arguments['slug']]]]]);
            } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'delete_draft_module') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:delete-draft')) return $this->missingScope('developer:module:delete-draft', $name);
            if (array_keys($arguments) !== ['slug'] || !is_string($arguments['slug']) || trim($arguments['slug']) === '') return $this->toolError('slug es obligatorio y no admite campos adicionales.', 422);
            try { return $this->toolSuccess(['module' => $this->workspace()->deleteDraft($this->pdo, $arguments['slug'])]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'preflight_module_install') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:preflight')) return $this->missingScope('developer:module:preflight', $name);
            if (array_keys($arguments) !== ['slug'] || !is_string($arguments['slug']) || trim($arguments['slug']) === '') return $this->toolError('slug es obligatorio y no admite campos adicionales.', 422);
            try {
                $preflight = (new ModuleInstallPreflightService(new ModuleWorkspaceGuard($this->customModulesRoot())))->preflight($arguments['slug']);
                $nextActions = ($preflight['installable'] ?? false)
                    ? [['action' => 'manual_module_installation', 'reason' => 'El preflight no instala ni activa: la decisión sigue perteneciendo a la sesión Módulos autorizada.']]
                    : [['tool' => 'get_module', 'arguments' => ['slug' => $arguments['slug']], 'reason' => 'Revisar los archivos y remediation estructurada antes de corregir.'], ['tool' => 'apply_module_changes', 'reason' => 'Corregir el módulo mediante un lote con dry_run obligatorio.'], ['tool' => 'preflight_module_install', 'arguments' => ['slug' => $arguments['slug']], 'when' => 'Después de cada corrección.']];
                return $this->toolSuccess(['preflight' => $preflight, 'contract_fingerprint' => $this->platformContext()['contract_fingerprint'], 'next_actions' => $nextActions]);
            } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'get_module_state') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:state')) return $this->missingScope('developer:module:state', $name);
            if (array_keys($arguments) !== ['slug'] || !is_string($arguments['slug']) || trim($arguments['slug']) === '') return $this->toolError('slug es obligatorio y no admite campos adicionales.', 422);
            try { return $this->toolSuccess(['module_state' => (new ModuleRuntimeStateService($this->pdo, new ModuleWorkspaceGuard($this->customModulesRoot())))->describe($arguments['slug'])]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'get_module_diagnostics') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:diagnostics')) return $this->missingScope('developer:module:diagnostics', $name);
            if (array_keys($arguments) !== ['slug'] || !is_string($arguments['slug']) || trim($arguments['slug']) === '') return $this->toolError('slug es obligatorio y no admite campos adicionales.', 422);
            try { (new ModuleWorkspaceGuard($this->customModulesRoot()))->existingModulePath($arguments['slug']); return $this->toolSuccess(['diagnostics' => ModuleRuntimeDiagnostics::read($arguments['slug'])]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'validate_module') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:validate')) return $this->missingScope('developer:module:validate', $name);
            if (array_keys($arguments) !== ['slug'] || !is_string($arguments['slug']) || trim($arguments['slug']) === '') return $this->toolError('slug es obligatorio y no admite campos adicionales.', 422);
            try {
                $validation = $this->validator()->validate($arguments['slug']);
                $nextActions = ($validation['valid'] ?? false)
                    ? [['action' => 'manual_module_installation', 'reason' => 'La instalación y activación siguen siendo una decisión manual de la sesión Módulos autorizada.']]
                    : [
                        ['tool' => 'get_module', 'arguments' => ['slug' => $arguments['slug']], 'reason' => 'Revisar hashes y archivos antes de corregir.'],
                        ['tool' => 'write_module_file', 'reason' => 'Corregir los issues estructurados sin sustituir el scaffold.'],
                        ['tool' => 'validate_module', 'arguments' => ['slug' => $arguments['slug']], 'when' => 'Después de cada corrección.'],
                    ];
                return $this->toolSuccess(['validation' => $validation, 'contract_fingerprint' => $this->platformContext()['contract_fingerprint'], 'next_actions' => $nextActions]);
            } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        if ($name === 'attest_module_package') {
            if (!Auth::hasScope($this->apiKey, 'developer:module:package')) return $this->missingScope('developer:module:package', $name);
            if (array_keys($arguments) !== ['package'] || !is_array($arguments['package'])) return $this->toolError('package es obligatorio y no admite campos adicionales.', 422);
            try { return $this->toolSuccess(['attestation' => ModulePackageSignatureService::fromEnvironment()->attest($arguments['package'])]); } catch (\RuntimeException $e) { return $this->toolError($e->getMessage(), 422); }
        }
        return $this->toolError('Herramienta de desarrollo no disponible.', 404);
    }

    /** @return array<int, array<string, mixed>> */
    private function resources(): array
    {
        if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) {
            return [];
        }
        $resources = [[
            'uri' => 'crm://developer/contracts',
            'name' => 'Contratos públicos de módulos',
            'description' => 'Índice de contratos disponibles para desarrollo externo.',
            'mimeType' => 'application/json',
        ]];
        $resources[] = [
            'uri' => 'crm://developer/devkit/module/v1',
            'name' => 'Devkit local de módulos',
            'description' => 'Snapshot versionado con contratos, recetas, SDK y harness para trabajo local verificable.',
            'mimeType' => 'application/json',
        ];
        foreach ((new PublicContractCatalog())->all() as $contract) {
            $resources[] = [
                'uri' => $contract['resource_uri'],
                'name' => $contract['title'],
                'description' => $contract['description'],
                'mimeType' => 'application/json',
            ];
        }
        foreach ((new PublicModuleGuideCatalog())->all() as $guide) {
            $resources[] = [
                'uri' => $guide['uri'],
                'name' => $guide['name'],
                'description' => $guide['description'],
                'mimeType' => $guide['mimeType'],
                '_meta' => ['version' => $guide['version'], 'contract_ids' => $guide['contract_ids']],
            ];
        }
        return $resources;
    }

    /** @return array<string, mixed> */
    private function readResource(array $params): array
    {
        if (!Auth::hasScope($this->apiKey, 'developer:contracts:read')) {
            return $this->resourceError('La API key no tiene el scope de lectura de contratos.');
        }
        $uri = trim((string) ($params['uri'] ?? ''));
        if ($uri === 'crm://developer/contracts') {
            return ['contents' => [['uri' => $uri, 'mimeType' => 'application/json', 'text' => json_encode(['contracts' => (new PublicContractCatalog())->all()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]];
        }
        if ($uri === 'crm://developer/devkit/module/v1') {
            try {
                $snapshot = (new ModuleDevkitSnapshotService($this->pdo, dirname(__DIR__, 2) . '/scripts/nexgestion-module.py'))->build(self::PROTOCOL_VERSION, self::MAX_REQUEST_BYTES);
                return ['contents' => [['uri' => $uri, 'mimeType' => 'application/json', 'text' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]];
            } catch (\RuntimeException $e) {
                return $this->resourceError($e->getMessage());
            }
        }
        foreach ((new PublicContractCatalog())->all() as $contract) {
            if (($contract['resource_uri'] ?? '') === $uri) {
                return ['contents' => [['uri' => $uri, 'mimeType' => 'application/json', 'text' => json_encode(['contract' => $contract], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]];
            }
        }
        $guide = (new PublicModuleGuideCatalog())->read($uri);
        if ($guide !== null) {
            return ['contents' => [$guide]];
        }
        return $this->resourceError('Recurso público no encontrado.');
    }

    /** @return array<string, mixed> */
    private function toolSuccess(array $payload): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]], 'isError' => false];
    }

    /** @return array<string, mixed> */
    private function toolError(string $message, int $status): array
    {
        return ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true, '_meta' => ['status' => $status]];
    }

    /** @return array<string, mixed> */
    private function missingScope(string $scope, string $tool): array
    {
        $payload = [
            'error_code' => 'missing_scope',
            'message' => "La herramienta {$tool} requiere el scope {$scope}.",
            'required_scope' => $scope,
            'tool' => $tool,
        ];
        return ['content' => [['type' => 'text', 'text' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]], 'isError' => true, '_meta' => ['status' => 403] + $payload];
    }

    /** @return array<string, mixed> */
    private function resourceError(string $message): array
    {
        return ['contents' => [], '_meta' => ['error' => $message]];
    }

    private function assertDeveloperAccess(): void
    {
        foreach (array_keys(DeveloperScopeCatalog::labels()) as $scope) {
            if (Auth::hasScope($this->apiKey, $scope)) {
                return;
            }
        }
        $this->respond(self::error(null, -32003, 'La API key no tiene scopes de desarrollo de módulos.'), 403, 403);
    }

    public static function isJsonContentType(string $contentType): bool
    {
        return preg_match('/^application\/json(?:\s*;|$)/i', trim($contentType)) === 1;
    }

    public static function accepts(string $accept, string $mediaType): bool
    {
        foreach (explode(',', strtolower($accept)) as $accepted) {
            $accepted = trim(explode(';', $accepted, 2)[0]);
            if ($accepted === '*/*' || $accepted === strtolower($mediaType)) {
                return true;
            }
        }
        return false;
    }

    private function protocolVersionIsAccepted(array $request): bool
    {
        if (($request['method'] ?? '') === 'initialize') {
            // MCP negotiate version during initialize. A current client can ask
            // for a newer revision and continue with the version returned below.
            return !isset($request['params']['protocolVersion']) || is_string($request['params']['protocolVersion']);
        }
        return $this->headerProtocolVersionIsAccepted();
    }

    private function headerProtocolVersionIsAccepted(bool $required = true): bool
    {
        $version = trim((string) ($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? ''));
        return $version === self::PROTOCOL_VERSION || (!$required && $version === '');
    }

    private function beginMutationIdempotency(array $request): void
    {
        if (($request['method'] ?? '') !== 'tools/call' || !is_array($request['params'] ?? null)) return;
        $tool = (string) ($request['params']['name'] ?? '');
        if (!in_array($tool, ['scaffold_module', 'write_module_file', 'apply_module_changes', 'delete_draft_module', 'validate_module', 'attest_module_package'], true)) return;
        if (!array_key_exists('id', $request) || (!is_int($request['id']) && !is_string($request['id']))) return;
        if (trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')) === '') {
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'mcp-developer-' . hash('sha256', json_encode($request['id'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        Idempotency::begin($this->pdo, $this->apiKey, 'POST', '/mcp/developer');
    }

    private function workspace(): ModuleWorkspaceService
    {
        $root = dirname(__DIR__, 2);
        $customRoot = $this->customModulesRoot();
        return new ModuleWorkspaceService(new ModuleWorkspaceGuard($customRoot), $root . '/modules/_plantilla', $root . '/modules');
    }

    private function validator(): ModuleValidationService
    {
        $root = dirname(__DIR__, 2);
        return new ModuleValidationService(new ModuleWorkspaceGuard($this->customModulesRoot()), $root . '/scripts/validate_module_manifests.php');
    }

    /** @return array<string, mixed> */
    private function platformContext(): array
    {
        return (new ModulePlatformContextProvider($this->pdo))->describe(self::PROTOCOL_VERSION, self::MAX_REQUEST_BYTES);
    }

    private function customModulesRoot(): string
    {
        $root = dirname(__DIR__, 2);
        $customRoot = ModuleWorkspaceGuard::configuredRoot($root, (string) app_env('MODULES_CUSTOM_PATH', ''));
        if ($customRoot === null) {
            throw new \RuntimeException('MODULES_CUSTOM_PATH no está configurado para este tenant.');
        }
        return $customRoot;
    }

    private function originIsAllowed(): bool
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $forwardedScheme = trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $scheme = $forwardedScheme !== '' ? explode(',', $forwardedScheme, 2)[0] : ((($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http');
        return $host !== '' && McpResource::originMatchesHost($origin, $host, $scheme);
    }

    /** @return array<string, mixed> */
    private static function result(mixed $id, array $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @return array<string, mixed> */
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

    /** MCP notifications are acknowledged with no JSON-RPC response. */
    private function respondAcceptedNotification(): never
    {
        Idempotency::finalize(202, null);
        RequestContext::onResponse(202, null);
        http_response_code(202);
        header('Cache-Control: no-store');
        header('MCP-Protocol-Version: ' . self::PROTOCOL_VERSION);
        header('X-Request-Id: ' . Response::requestId());
        header('X-Correlation-Id: ' . RequestContext::correlationId());
        exit;
    }
}
