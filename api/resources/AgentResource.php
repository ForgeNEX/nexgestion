<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Agent\AgentActionService;
use App\Agent\AgentKnowledgeService;
use App\Agent\AgentManifestRegistry;
use App\Agent\AgentMemoryService;
use App\Agent\AgentProfileRegistry;
use App\Agent\AgentOperationProtocolRegistry;
use App\Agent\AgentCoreChatService;
use App\Agent\AgentScopeCatalog;
use App\Agent\AgentWorkspaceService;
use App\Modulos\ModuleApiRegistry;
use App\Api\Auth;
use App\Api\RequestContext;
use App\Api\Idempotency;
use App\Api\Response;
use App\Cache\StaleResponseCache;
use PDO;
use Throwable;

class AgentResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function capabilities(): never
    {
        Response::ok($this->descubrimientoCacheado('capabilities', fn(): array => $this->construirCapabilities()), 'Capacidades agenticas');
    }

    private function construirCapabilities(): array
    {
        $registry = $this->registry();
        $profile = $this->profile();
        $actions = array_values(array_map(function (array $action) use ($profile): array {
            $actionId = (string) ($action['id'] ?? '');
            $action['requires_confirmation'] = $this->profileRegistry()->actionRequiresConfirmation($profile, $actionId);
            $action['confirmation_aliases'] = $this->profileRegistry()->actionConfirmationAliases($actionId);
            return $action;
        }, $registry->listActions(is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [])));

        return [
            'actions' => $actions,
            'scope_catalog' => AgentScopeCatalog::forScopes(is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : []),
            'module_manifests' => $registry->listModuleManifests(),
            'module_api' => $this->moduleApiRegistry()->capabilities(is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : []),
            'response_contract' => [
                'fields' => ['ok', 'action', 'entity_type', 'entity_id', 'canonical_url', 'preview_url', 'ui_visible_in', 'warnings', 'payload'],
                'notes' => [
                    'canonical_url' => 'apunta al recurso API estable.',
                    'preview_url' => 'apunta a la vista rápida HTML cuando existe.',
                    'ui_visible_in' => 'enumera superficies del CRM donde el resultado debería ser visible.',
                    'payload.protocol_trace' => 'describe el protocolo operativo aplicado y los pasos de trazabilidad ejecutados, omitidos o resueltos nativamente.',
                ],
            ],
        ];
    }

    public function runtimeProfile(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        Response::ok($this->descubrimientoCacheado('runtime-profile', fn(): array => $this->knowledge()->runtimeProfile()), 'Perfil runtime agentic');
    }

    public function health(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        Response::ok($this->cachedHealth(), 'Health agentic');
    }

    public function knowledgeDocument(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $options = [
            'sections' => (string) ($_GET['sections'] ?? ''),
            'include_changes' => ((string) ($_GET['include_changes'] ?? '0')) === '1',
            'since' => (string) ($_GET['since'] ?? ''),
        ];
        // La variante lleva los tres parametros que cambian la respuesta y el
        // nombre de agente, porque este documento -a diferencia de los otros
        // cinco de descubrimiento- lo rinde en su cabecera `agent_name`.
        Response::ok(
            $this->descubrimientoCacheado(
                'knowledge',
                fn(): array => $this->knowledge()->knowledge($options),
                $options + ['agent_name' => RequestContext::agentName()]
            ),
            'Conocimiento agentic'
        );
    }

    public function knowledgeSection(string $sectionKey): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $data = $this->knowledge()->knowledgeSection($sectionKey);
        if (!is_array($data)) {
            Response::notFound('Sección de conocimiento');
        }
        Response::ok($data, 'Sección de conocimiento');
    }

    public function knowledgeChanges(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $since = trim((string) ($_GET['since'] ?? ''));
        Response::ok($this->knowledge()->changes($since !== '' ? $since : null), 'Cambios de conocimiento');
    }

    public function instructionsMarkdown(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $markdown = $this->knowledge()->instructionsMarkdown();
        RequestContext::onResponse(200, ['ok' => true, 'message' => 'Instrucciones agenticas']);
        Idempotency::finalize(200, ['markdown_length' => strlen($markdown)]);
        http_response_code(200);
        header('Content-Type: text/markdown; charset=utf-8');
        header('X-Request-Id: ' . Response::requestId());
        header('X-Correlation-Id: ' . RequestContext::correlationId());
        echo $markdown;
        exit;
    }

    public function workspace(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        Response::ok($this->descubrimientoCacheado('workspace', fn(): array => $this->workspaceService()->workspaceMap()), 'Mapa navegable del CRM');
    }

    public function modules(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        Response::ok($this->descubrimientoCacheado('modules', fn(): array => $this->workspaceService()->moduleCatalog()), 'Catalogo navegable de modulos');
    }

    /**
     * Health is polled frequently by agent clients, while its underlying
     * runtime profile reads manifests, settings and knowledge sections. A
     * short per-key cache avoids making that bootstrap work compete with CRM
     * traffic on every poll.
     */
    private function cachedHealth(): array
    {
        return $this->descubrimientoCacheado('health', fn(): array => $this->knowledge()->health());
    }

    /**
     * Cache corta para los endpoints de descubrimiento, que reconstruyen el
     * catalogo entero (manifiestos, acciones, scopes) en cada peticion aunque
     * nadie haya tocado el CRM.
     *
     * La clave lleva siempre el id de la api key y sus scopes ordenados: los
     * catalogos se filtran por scope, asi que una respuesta cacheada no puede
     * cruzarse entre dos agentes. Las ventanas son las mismas que /agent/health
     * venia usando: 20 s fresca, 120 s servible mientras se revalida.
     *
     * `$variante` es para los recursos que ademas aceptan parametros: todo lo
     * que entre ahi pasa a formar parte de la clave, de modo que dos peticiones
     * con parametros distintos no comparten entrada. Se ordena por clave para
     * que el orden de escritura no genere dos entradas del mismo estado. Un
     * recurso sin parametros la omite y conserva su clave byte a byte.
     */
    private function descubrimientoCacheado(string $recurso, callable $productor, array $variante = []): array
    {
        $keyId = (int) ($this->apiKey['id'] ?? 0);
        $scopes = is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [];
        sort($scopes);
        $cacheKey = 'agent:' . $recurso . ':' . $keyId . ':' . hash('sha256', implode('|', $scopes));
        if ($variante !== []) {
            ksort($variante);
            $cacheKey .= ':' . hash(
                'sha256',
                (string) json_encode($variante, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        return StaleResponseCache::remember($cacheKey, 20, 120, $productor);
    }

    public function module(string $moduleSlug): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $data = $this->workspaceService()->moduleContext($moduleSlug);
        if (!is_array($data)) {
            Response::notFound('Modulo agentic');
        }
        Response::ok($data, 'Detalle de modulo');
    }

    public function moduleView(string $moduleSlug, string $viewId): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $data = $this->workspaceService()->moduleViewContext($moduleSlug, $viewId);
        if (!is_array($data)) {
            Response::notFound('Vista modular agentic');
        }
        Response::ok($data, 'Detalle de vista modular');
    }

    public function moduleRecords(string $moduleSlug): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $model = trim((string) ($_GET['model'] ?? ''));
        $limit = (int) ($_GET['limit'] ?? 25);
        $filters = [
            'q' => (string) ($_GET['q'] ?? $_GET['query'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'client_id' => (int) ($_GET['client_id'] ?? 0),
            'category_id' => (int) ($_GET['category_id'] ?? 0),
        ];
        $data = $this->workspaceService()->moduleRecords($moduleSlug, $model, $filters, $limit);
        if (!is_array($data)) {
            Response::notFound('Coleccion modular agentic');
        }
        Response::ok($data, 'Coleccion modular');
    }

    public function moduleRecord(string $moduleSlug, int $id): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $model = trim((string) ($_GET['model'] ?? ''));
        $data = $this->workspaceService()->moduleRecord($moduleSlug, $model, $id);
        if (!is_array($data)) {
            Response::notFound('Registro modular agentic');
        }
        Response::ok($data, 'Registro modular');
    }

    public function moduleOperation(string $moduleSlug, string $operationId, string $method): never
    {
        $resolved = $this->moduleApiRegistry()->operation($moduleSlug, $operationId);
        if (!is_array($resolved)) {
            Response::notFound('Operacion modular API');
        }
        $operation = is_array($resolved['operation'] ?? null) ? $resolved['operation'] : [];
        if (strtoupper($method) !== (string) ($operation['method'] ?? '')) {
            Response::notFound('Operacion modular API');
        }
        Auth::requireScope($this->apiKey, (string) ($operation['scope'] ?? ''));
        if (strtoupper($method) === 'POST' && trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')) === '') {
            Response::validation('Idempotency-Key obligatoria para una operacion modular de escritura', [[
                'field' => 'Idempotency-Key',
                'message' => 'Usa una clave estable para reintentos seguros.',
            ]]);
        }
        $payload = strtoupper($method) === 'GET' ? $_GET : $this->jsonBody();
        $result = $this->moduleApiRegistry()->invoke($resolved, $payload, $this->apiKey);
        if (!($result['ok'] ?? false)) {
            Response::error(
                (string) ($result['message'] ?? 'Operacion modular fallida'),
                (int) ($result['status'] ?? 400),
                is_array($result['data']['errors'] ?? null) ? $result['data']['errors'] : [],
                is_string($result['data']['error_code'] ?? null) ? $result['data']['error_code'] : null
            );
        }
        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Operacion modular completada'),
            'data' => $result['data'] ?? [],
            'module_slug' => strtolower(trim($moduleSlug)),
            'operation' => strtolower(trim($operationId)),
        ], (int) ($result['status'] ?? 200));
    }

    public function protocols(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        Response::ok([
            'protocols' => AgentOperationProtocolRegistry::compactList(),
            'usage' => [
                'read_first' => 'Lee primero el protocolo aplicable antes de mutar una zona del CRM.',
                'runtime_hint' => 'Las respuestas de acciones pueden incluir protocol_trace con los pasos ejecutados o omitidos.',
                'overrides' => [
                    'protocol_write_note',
                    'protocol_log_interaction',
                    'protocol_create_followup_task',
                    'protocol_note_title',
                    'protocol_note_content',
                    'protocol_note_category',
                    'protocol_note_tags',
                    'protocol_interaction_type',
                    'protocol_interaction_outcome',
                    'protocol_interaction_summary',
                    'protocol_task_title',
                    'protocol_task_description',
                    'protocol_task_due_at',
                    'protocol_task_priority',
                    'protocol_task_assignee_ids',
                ],
            ],
        ], 'Protocolos operativos agentic');
    }

    public function coreChatBootstrap(): never
    {
        Auth::requireScope($this->apiKey, 'corechat:read');
        $result = $this->coreChat()->bootstrap((int) ($_GET['channel_id'] ?? 0), (int) ($_GET['topic_id'] ?? 0));
        $this->respondAgentResult($result, 'CoreChat bootstrap');
    }

    public function coreChatTopic(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:read');
        $result = $this->coreChat()->topicDetail($topicId, [
            'tag' => (string) ($_GET['tag'] ?? ''),
            'scope' => (string) ($_GET['scope'] ?? 'topic'),
            'search' => (string) ($_GET['search'] ?? ''),
            'before_message_id' => (int) ($_GET['before_message_id'] ?? 0),
        ]);
        $this->respondAgentResult($result, 'CoreChat topic');
    }

    public function coreChatSummary(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:read');
        $result = $this->coreChat()->summarizeTopic($topicId, [
            'limit' => (int) ($_GET['limit'] ?? 12),
        ]);
        $this->respondAgentResult($result, 'CoreChat summary');
    }

    public function coreChatMentions(): never
    {
        Auth::requireScope($this->apiKey, 'corechat:read');
        $result = $this->coreChat()->mentionLookup(
            (string) ($_GET['q'] ?? $_GET['query'] ?? ''),
            (int) ($_GET['limit'] ?? 8)
        );
        $this->respondAgentResult($result, 'CoreChat mention lookup');
    }

    public function coreChatUpdateMessage(int $messageId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->updateMessage($messageId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat message updated');
    }

    public function coreChatDeleteMessage(int $messageId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->deleteMessage($messageId);
        $this->respondAgentResult($result, 'CoreChat message deleted');
    }

    public function coreChatSupportMessage(int $messageId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->setMessageSupport($messageId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat message support updated');
    }

    public function coreChatFavoriteMessage(int $messageId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->setMessageFavorite($messageId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat message favorite updated');
    }

    public function coreChatPostMessage(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->postMessage($topicId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat message');
    }

    public function coreChatPostSummary(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->postTopicSummary($topicId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat summary posted');
    }

    public function coreChatCreateChannel(): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->createChannel($this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat channel created');
    }

    public function coreChatRenameChannel(int $channelId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->renameChannel($channelId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat channel updated');
    }

    public function coreChatArchiveChannel(int $channelId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->archiveChannel($channelId);
        $this->respondAgentResult($result, 'CoreChat channel archived');
    }

    public function coreChatDeleteChannel(int $channelId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->deleteChannel($channelId);
        $this->respondAgentResult($result, 'CoreChat channel deleted');
    }

    public function coreChatCreateTopic(): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->createTopic($this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat topic created');
    }

    public function coreChatRenameTopic(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->renameTopic($topicId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat topic updated');
    }

    public function coreChatArchiveTopic(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->archiveTopic($topicId);
        $this->respondAgentResult($result, 'CoreChat topic archived');
    }

    public function coreChatDeleteTopic(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->deleteTopic($topicId);
        $this->respondAgentResult($result, 'CoreChat topic deleted');
    }

    public function coreChatMoveTopic(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->moveTopic($topicId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat topic moved');
    }

    public function coreChatSetTopicStatus(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:admin');
        $result = $this->coreChat()->setTopicStatus($topicId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat topic status updated');
    }

    public function coreChatSetTopicFollowMode(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $result = $this->coreChat()->setTopicFollowMode($topicId, $this->jsonBody());
        $this->respondAgentResult($result, 'CoreChat topic follow mode updated');
    }

    public function coreChatCreateTask(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'tasks:write');
        Auth::requireScope($this->apiKey, 'corechat:write');
        $payload = $this->jsonBody();
        $payload['topic_id'] = $topicId;
        $result = $this->service()->execute('create_corechat_task', $payload);
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo crear la tarea desde CoreChat.');
            if ($status === 403) {
                Response::forbidden($message);
            }
            if ($status === 404) {
                Response::notFound('Operación CoreChat');
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'action' => (string) ($result['action'] ?? 'create_corechat_task'),
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 201));
    }

    public function coreChatCommand(int $topicId): never
    {
        Auth::requireScope($this->apiKey, 'corechat:write');
        $payload = $this->jsonBody();
        $payload['topic_id'] = $topicId;
        $result = $this->service()->execute('run_corechat_command', $payload);
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo ejecutar el comando de CoreChat.');
            if ($status === 403) {
                Response::forbidden($message);
            }
            if ($status === 404) {
                Response::notFound('Comando CoreChat');
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'action' => (string) ($result['action'] ?? 'run_corechat_command'),
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 200));
    }

    public function search(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $query = trim((string) ($_GET['q'] ?? $_GET['query'] ?? ''));
        $domainsRaw = trim((string) ($_GET['domains'] ?? ''));
        $domains = $domainsRaw === ''
            ? []
            : array_values(array_filter(array_map(
                static fn(string $value): string => strtolower(trim($value)),
                explode(',', $domainsRaw)
            )));
        $limit = (int) ($_GET['limit'] ?? 10);
        Response::ok($this->workspaceService()->search($query, $domains, $limit), 'Busqueda agentic transversal');
    }

    public function entityContext(string $entityType, int $entityId): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $context = $this->workspaceService()->entityContext($entityType, $entityId);
        if (!is_array($context)) {
            Response::notFound('Entidad agentic');
        }
        Response::ok($context, 'Contexto operativo de entidad');
    }

    public function relatedCollection(string $entityType, int $entityId, string $collection): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $limit = (int) ($_GET['limit'] ?? 20);
        $data = $this->workspaceService()->relatedCollection($entityType, $entityId, $collection, $limit);
        if (!is_array($data)) {
            Response::notFound('Colección relacionada agentic');
        }
        Response::ok($data, 'Colección relacionada de entidad');
    }

    public function memoryIndex(): never
    {
        Auth::requireScope($this->apiKey, 'agent:read');
        $filters = [
            'entity_type' => (string) ($_GET['entity_type'] ?? ''),
            'entity_id' => (int) ($_GET['entity_id'] ?? 0),
            'memory_type' => (string) ($_GET['memory_type'] ?? ''),
            'origin_agent' => (string) ($_GET['origin_agent'] ?? ''),
            'priority_min' => (int) ($_GET['priority_min'] ?? 0),
            'tags' => (string) ($_GET['tags'] ?? ''),
            'limit' => (int) ($_GET['limit'] ?? 20),
        ];
        Response::ok($this->memory()->list($filters), 'Memoria remota del agente');
    }

    public function memoryStore(): never
    {
        Auth::requireScope($this->apiKey, 'agent:memory:write');
        $result = $this->memory()->create($this->jsonBody());
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo guardar memoria.');
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'message' => 'Memoria guardada.',
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 201));
    }

    public function memoryUpdate(int $memoryId): never
    {
        Auth::requireScope($this->apiKey, 'agent:memory:write');
        $result = $this->memory()->update($memoryId, $this->jsonBody());
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo actualizar memoria.');
            if ($status === 404) {
                Response::notFound('Memoria agentic');
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'message' => 'Memoria actualizada.',
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 200));
    }

    public function memoryDelete(int $memoryId): never
    {
        Auth::requireScope($this->apiKey, 'agent:memory:write');
        $result = $this->memory()->delete($memoryId);
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo borrar memoria.');
            if ($status === 404) {
                Response::notFound('Memoria agentic');
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'message' => 'Memoria eliminada.',
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 200));
    }

    public function tenantProfileUpdate(): never
    {
        Auth::requireScope($this->apiKey, 'agent:memory:write');
        Response::ok($this->knowledge()->updateTenantProfile($this->jsonBody()), 'Perfil del tenant actualizado');
    }

    public function execute(string $actionId): never
    {
        $payload = $this->jsonBody();
        $normalizedAction = strtolower(trim($actionId));
        try {
            $profile = $this->profile();
            if ($this->profileRegistry()->actionRequiresConfirmation($profile, $actionId) && !$this->confirmationProvided($payload)) {
                Response::json([
                    'ok' => false,
                    'action' => $normalizedAction,
                    'message' => 'La accion requiere confirmacion explicita segun el perfil del agente.',
                    'error_code' => 'agent_action_confirmation_required',
                    'confirmation_required' => true,
                    'confirmation_aliases' => $this->profileRegistry()->actionConfirmationAliases($actionId),
                    'confirmation_hint' => ['confirmed' => true],
                    'warnings' => [],
                ], 409);
            }

            $result = $this->service()->execute($actionId, $payload);
        } catch (Throwable $exception) {
            error_log('agent_action_exception action=' . $normalizedAction
                . ' request_id=' . Response::requestId()
                . ' exception=' . get_class($exception));
            Response::json([
                'ok' => false,
                'action' => $normalizedAction,
                'message' => 'No se pudo ejecutar la acción agentica.',
                'error_code' => 'agent_action_internal_error',
                'warnings' => [],
            ], 500);
        }

        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'Acción agentica no disponible.');
            $status = $status >= 400 ? $status : 400;
            $errorCode = trim((string) ($result['error_code'] ?? ''));
            if ($errorCode === '') {
                $errorCode = match ($status) {
                    403 => 'agent_action_forbidden',
                    404 => 'agent_action_not_found',
                    422 => 'agent_action_validation_error',
                    default => 'agent_action_error',
                };
            }
            $errorPayload = [
                'ok' => false,
                'action' => $normalizedAction,
                'message' => $message,
                'error_code' => $errorCode,
                'warnings' => [],
            ];
            if ($status === 422) {
                $errorPayload['errors'] = [['field' => '*', 'message' => $message]];
            }
            Response::json($errorPayload, $status);
        }

        $payloadOut = [
            'ok' => true,
            'action' => (string) ($result['action'] ?? strtolower(trim($actionId))),
            'data' => $result['data'] ?? [],
        ];
        try {
            $this->memory()->recordActionOutcome((string) $payloadOut['action'], $payloadOut);
        } catch (Throwable $exception) {
            error_log('agent_action_memory_exception action=' . $normalizedAction
                . ' request_id=' . Response::requestId()
                . ' exception=' . get_class($exception));
        }
        $status = (int) ($result['status'] ?? 200);
        Response::json($payloadOut, $status);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }

    private function service(): AgentActionService
    {
        return new AgentActionService($this->pdo, $this->apiKey);
    }

    private function knowledge(): AgentKnowledgeService
    {
        return new AgentKnowledgeService($this->pdo, $this->apiKey, dirname(__DIR__, 2));
    }

    private function memory(): AgentMemoryService
    {
        return new AgentMemoryService($this->pdo, $this->apiKey, $this->profile());
    }

    private function coreChat(): AgentCoreChatService
    {
        return new AgentCoreChatService($this->pdo, $this->apiKey);
    }

    private function registry(): AgentManifestRegistry
    {
        return new AgentManifestRegistry($this->pdo, dirname(__DIR__, 2));
    }

    private function workspaceService(): AgentWorkspaceService
    {
        return new AgentWorkspaceService($this->pdo, $this->apiKey, dirname(__DIR__, 2));
    }

    private function moduleApiRegistry(): ModuleApiRegistry
    {
        return new ModuleApiRegistry($this->pdo, dirname(__DIR__, 2));
    }

    private function profileRegistry(): AgentProfileRegistry
    {
        return new AgentProfileRegistry($this->pdo, $this->apiKey);
    }

    private function profile(): array
    {
        return $this->profileRegistry()->resolveActiveProfile();
    }

    private function confirmationProvided(array $payload): bool
    {
        if (($payload['confirmed'] ?? false) === true) {
            return true;
        }
        if (($payload['confirm'] ?? false) === true) {
            return true;
        }

        $confirmation = $payload['confirmation'] ?? null;
        return is_array($confirmation) && (($confirmation['confirmed'] ?? false) === true);
    }

    private function respondAgentResult(array $result, string $label): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'Operación no disponible.');
            if ($status === 404) {
                Response::notFound($label);
            }
            if ($status === 403) {
                Response::forbidden($message);
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'message' => $label,
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 200));
    }
}
