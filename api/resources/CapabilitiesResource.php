<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api\Resources;

use App\Agent\AgentScopeCatalog;
use App\Agent\AgentScopeResolver;
use App\Api\Idempotency;
use App\Api\Response;
use App\Cache\StaleResponseCache;
use App\Modulos\GestorModulos;
use PDO;

class CapabilitiesResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function show(): never
    {
        Response::ok($this->cargaCacheada(), 'Capacidades API');
    }

    /**
     * El catalogo se reconstruye entero (rutas, dominios, modulos activos) en
     * cada peticion aunque nadie haya tocado el CRM. La clave lleva el id de la
     * api key y todo lo suyo que la respuesta expone -scopes, nombre, usuario y
     * limite-, de modo que ni se cruza entre agentes ni sirve datos viejos de
     * la propia clave si esta cambia. Ventanas iguales a las de /agent/health.
     */
    private function cargaCacheada(): array
    {
        $scopes = is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [];
        sort($scopes);
        $identidad = [
            (int) ($this->apiKey['id'] ?? 0),
            (string) ($this->apiKey['name'] ?? ''),
            (int) ($this->apiKey['user_id'] ?? 0),
            (int) ($this->apiKey['rate_limit_per_min'] ?? 0),
            implode('|', $scopes),
        ];
        $cacheKey = 'api:capabilities:' . (int) ($this->apiKey['id'] ?? 0) . ':' . hash('sha256', implode("\0", $identidad));

        return StaleResponseCache::remember($cacheKey, 20, 120, fn(): array => $this->construirCarga());
    }

    private function construirCarga(): array
    {
        $scopes = $this->apiKey['scopes'] ?? [];
        sort($scopes);

        $coreEndpoints = [
            ['method' => 'GET', 'path' => '/ping'],
            ['method' => 'GET', 'path' => '/capabilities'],
            ['method' => 'GET', 'path' => '/agent/capabilities'],
            ['method' => 'GET', 'path' => '/agent/health'],
            ['method' => 'GET', 'path' => '/agent/runtime-profile'],
            ['method' => 'GET', 'path' => '/agent/workspace'],
            ['method' => 'GET', 'path' => '/agent/modules'],
            ['method' => 'GET', 'path' => '/agent/modules/{slug}'],
            ['method' => 'GET', 'path' => '/agent/modules/{slug}/views/{view_id}'],
            ['method' => 'GET', 'path' => '/agent/modules/{slug}/records'],
            ['method' => 'GET', 'path' => '/agent/modules/{slug}/records/{id}'],
            ['method' => 'GET', 'path' => '/agent/protocols'],
            ['method' => 'GET', 'path' => '/agent/corechat/bootstrap'],
            ['method' => 'GET', 'path' => '/agent/corechat/mentions'],
            ['method' => 'PATCH', 'path' => '/agent/corechat/messages/{id}'],
            ['method' => 'DELETE', 'path' => '/agent/corechat/messages/{id}'],
            ['method' => 'POST', 'path' => '/agent/corechat/messages/{id}/support'],
            ['method' => 'POST', 'path' => '/agent/corechat/messages/{id}/favorite'],
            ['method' => 'GET', 'path' => '/agent/corechat/topics/{id}'],
            ['method' => 'GET', 'path' => '/agent/corechat/topics/{id}/summary'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/messages'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/summary-message'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/tasks'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/commands'],
            ['method' => 'POST', 'path' => '/agent/corechat/channels'],
            ['method' => 'PATCH', 'path' => '/agent/corechat/channels/{id}'],
            ['method' => 'POST', 'path' => '/agent/corechat/channels/{id}/archive'],
            ['method' => 'DELETE', 'path' => '/agent/corechat/channels/{id}'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics'],
            ['method' => 'PATCH', 'path' => '/agent/corechat/topics/{id}'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/archive'],
            ['method' => 'DELETE', 'path' => '/agent/corechat/topics/{id}'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/move'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/status'],
            ['method' => 'POST', 'path' => '/agent/corechat/topics/{id}/follow-mode'],
            ['method' => 'GET', 'path' => '/agent/search'],
            ['method' => 'GET', 'path' => '/agent/entities/{entity_type}/{id}'],
            ['method' => 'GET', 'path' => '/agent/related/{entity_type}/{id}/{collection}'],
            ['method' => 'GET', 'path' => '/agent/knowledge'],
            ['method' => 'GET', 'path' => '/agent/knowledge/sections/{section}'],
            ['method' => 'GET', 'path' => '/agent/knowledge/changes'],
            ['method' => 'GET', 'path' => '/agent/instructions.md'],
            ['method' => 'GET', 'path' => '/agent/memory'],
            ['method' => 'POST', 'path' => '/agent/memory'],
            ['method' => 'PATCH', 'path' => '/agent/memory/{id}'],
            ['method' => 'DELETE', 'path' => '/agent/memory/{id}'],
            ['method' => 'PATCH', 'path' => '/agent/tenant/profile'],
            ['method' => 'POST', 'path' => '/agent/actions/{action}'],
            ['method' => 'GET', 'path' => '/commercial-documents'],
            ['method' => 'POST', 'path' => '/commercial-documents'],
            ['method' => 'GET', 'path' => '/commercial-documents/{type}/{id}'],
            ['method' => 'PATCH', 'path' => '/commercial-documents/{type}/{id}'],
            ['method' => 'POST', 'path' => '/commercial-documents/proposal/{id}/convert-to-budget'],
            ['method' => 'POST', 'path' => '/commercial-documents/{type}/{id}/send-email'],
            ['method' => 'GET', 'path' => '/emails/logs'],
            ['method' => 'GET', 'path' => '/emails/logs/{id}'],
            ['method' => 'POST', 'path' => '/emails/send'],
            ['method' => 'GET', 'path' => '/communication-preferences'],
            ['method' => 'PATCH', 'path' => '/communication-preferences'],
            ['method' => 'POST', 'path' => '/communication-preferences'],
            ['method' => 'GET', 'path' => '/campaign-suppressions'],
            ['method' => 'POST', 'path' => '/campaign-suppressions'],
            ['method' => 'POST', 'path' => '/campaign-suppressions/release'],
            ['method' => 'GET', 'path' => '/campaigns'],
            ['method' => 'POST', 'path' => '/campaigns'],
            ['method' => 'GET', 'path' => '/campaigns/{id}'],
            ['method' => 'PATCH', 'path' => '/campaigns/{id}'],
            ['method' => 'POST', 'path' => '/campaigns/{id}/dispatch'],
            ['method' => 'POST', 'path' => '/campaigns/{id}/pause'],
            ['method' => 'POST', 'path' => '/campaigns/{id}/resume'],
            ['method' => 'POST', 'path' => '/campaigns/{id}/cancel'],
            ['method' => 'GET', 'path' => '/campaigns/{id}/deliveries'],
            ['method' => 'GET', 'path' => '/campaigns/{id}/events'],
            ['method' => 'GET', 'path' => '/mail/threads'],
            ['method' => 'GET', 'path' => '/mail/threads/{id}'],
            ['method' => 'POST', 'path' => '/mail/threads/{id}/reply'],
            ['method' => 'POST', 'path' => '/mail/threads/{id}/assign'],
            ['method' => 'POST', 'path' => '/mail/threads/{id}/link'],
            ['method' => 'POST', 'path' => '/mail/threads/{id}/convert-to-ticket'],
            ['method' => 'GET', 'path' => '/knowledge/books'],
            ['method' => 'GET', 'path' => '/knowledge/books/{id}'],
            ['method' => 'POST', 'path' => '/knowledge/books'],
            ['method' => 'PATCH', 'path' => '/knowledge/books/{id}'],
            ['method' => 'DELETE', 'path' => '/knowledge/books/{id}'],
            ['method' => 'POST', 'path' => '/knowledge/books/{id}/members'],
            ['method' => 'POST', 'path' => '/knowledge/books/{id}/portal-access'],
            ['method' => 'GET', 'path' => '/knowledge/articles'],
            ['method' => 'GET', 'path' => '/knowledge/articles/{id}'],
            ['method' => 'POST', 'path' => '/knowledge/articles'],
            ['method' => 'PATCH', 'path' => '/knowledge/articles/{id}'],
            ['method' => 'DELETE', 'path' => '/knowledge/articles/{id}'],
            ['method' => 'POST', 'path' => '/knowledge/articles/{id}/members'],
            ['method' => 'POST', 'path' => '/knowledge/articles/{id}/portal-access'],
            ['method' => 'GET', 'path' => '/knowledge/pages'],
            ['method' => 'GET', 'path' => '/knowledge/pages/{id}'],
            ['method' => 'POST', 'path' => '/knowledge/pages'],
            ['method' => 'PATCH', 'path' => '/knowledge/pages/{id}'],
            ['method' => 'DELETE', 'path' => '/knowledge/pages/{id}'],
            ['method' => 'POST', 'path' => '/knowledge/pages/{id}/steps'],
            ['method' => 'POST', 'path' => '/knowledge/pages/{id}/tags'],
            ['method' => 'POST', 'path' => '/knowledge/pages/{id}/order'],
            ['method' => 'GET', 'path' => '/knowledge/pages/{id}/revisions'],
            ['method' => 'POST', 'path' => '/knowledge/pages/{id}/revisions/{revision_id}/restore'],
            ['method' => 'POST', 'path' => '/knowledge/pages/{id}/attachments'],
            ['method' => 'GET', 'path' => '/knowledge/attachments/{id}'],
            ['method' => 'GET', 'path' => '/clients'],
            ['method' => 'POST', 'path' => '/clients'],
            ['method' => 'GET', 'path' => '/clients/{id}'],
            ['method' => 'PUT', 'path' => '/clients/{id}'],
            ['method' => 'PATCH', 'path' => '/clients/{id}'],
            ['method' => 'POST', 'path' => '/clients/{id}/notes'],
            ['method' => 'POST', 'path' => '/clients/{id}/interactions'],
            ['method' => 'POST', 'path' => '/clients/{id}/tags'],
            ['method' => 'DELETE', 'path' => '/clients/{id}/tags/{tag_id}'],
            ['method' => 'POST', 'path' => '/clients/{id}/staff/{user_id}'],
            ['method' => 'DELETE', 'path' => '/clients/{id}/staff/{user_id}'],
            ['method' => 'PATCH', 'path' => '/clients/{id}/portal'],
            ['method' => 'POST', 'path' => '/clients/{id}/portal/reset-password'],
            ['method' => 'POST', 'path' => '/clients/{id}/interaction-to-task'],
            ['method' => 'GET', 'path' => '/prospects'],
            ['method' => 'POST', 'path' => '/prospects'],
            ['method' => 'GET', 'path' => '/prospects/{id}'],
            ['method' => 'PUT', 'path' => '/prospects/{id}'],
            ['method' => 'PATCH', 'path' => '/prospects/{id}'],
            ['method' => 'POST', 'path' => '/prospects/{id}/convert'],
            ['method' => 'POST', 'path' => '/prospects/{id}/interactions'],
            ['method' => 'POST', 'path' => '/prospects/{id}/labels'],
            ['method' => 'DELETE', 'path' => '/prospects/{id}/labels/{label_id}'],
            ['method' => 'PATCH', 'path' => '/prospects/{id}/followup'],
            ['method' => 'POST', 'path' => '/prospects/{id}/interaction-to-task'],
            ['method' => 'GET', 'path' => '/notes'],
            ['method' => 'POST', 'path' => '/notes'],
            ['method' => 'GET', 'path' => '/notes/{id}'],
            ['method' => 'PUT', 'path' => '/notes/{id}'],
            ['method' => 'PATCH', 'path' => '/notes/{id}'],
            ['method' => 'DELETE', 'path' => '/notes/{id}'],
            ['method' => 'GET', 'path' => '/tickets'],
            ['method' => 'POST', 'path' => '/tickets'],
            ['method' => 'GET', 'path' => '/tickets/{id}'],
            ['method' => 'DELETE', 'path' => '/tickets/{id}'],
            ['method' => 'POST', 'path' => '/tickets/{id}/reply'],
            ['method' => 'POST', 'path' => '/tickets/{id}/close'],
            ['method' => 'POST', 'path' => '/tickets/{id}/reopen'],
            ['method' => 'POST', 'path' => '/tickets/{id}/tags'],
            ['method' => 'DELETE', 'path' => '/tickets/{id}/tags/{tag_id}'],
            ['method' => 'PATCH', 'path' => '/tickets/{id}/contact'],
            ['method' => 'GET', 'path' => '/tasks'],
            ['method' => 'POST', 'path' => '/tasks'],
            ['method' => 'GET', 'path' => '/tasks/{id}'],
            ['method' => 'PUT', 'path' => '/tasks/{id}'],
            ['method' => 'PATCH', 'path' => '/tasks/{id}'],
            ['method' => 'POST', 'path' => '/tasks/{id}/complete'],
            ['method' => 'GET', 'path' => '/tasks/{id}/subtasks'],
            ['method' => 'POST', 'path' => '/tasks/{id}/subtasks'],
            ['method' => 'PATCH', 'path' => '/tasks/{id}/subtasks/{subtask_id}'],
            ['method' => 'DELETE', 'path' => '/tasks/{id}/subtasks/{subtask_id}'],
            ['method' => 'GET', 'path' => '/tasks/{id}/thread/messages'],
            ['method' => 'POST', 'path' => '/tasks/{id}/thread/messages'],
            ['method' => 'PATCH', 'path' => '/tasks/{id}/status'],
            ['method' => 'PATCH', 'path' => '/tasks/{id}/due-date'],
            ['method' => 'POST', 'path' => '/tasks/labels'],
            ['method' => 'POST', 'path' => '/tasks/categories'],
            ['method' => 'GET', 'path' => '/calendar/events'],
            ['method' => 'POST', 'path' => '/calendar/events'],
            ['method' => 'GET', 'path' => '/calendar/events/{id}'],
            ['method' => 'PATCH', 'path' => '/calendar/events/{id}'],
            ['method' => 'DELETE', 'path' => '/calendar/events/{id}'],
            ['method' => 'POST', 'path' => '/calendar/events/{id}/move'],
            ['method' => 'POST', 'path' => '/calendar/events/{id}/resize'],
            ['method' => 'POST', 'path' => '/calendar/events/{id}/invite'],
            ['method' => 'POST', 'path' => '/calendar/events/{id}/remind'],
            ['method' => 'GET', 'path' => '/booking/services'],
            ['method' => 'POST', 'path' => '/booking/services'],
            ['method' => 'PATCH', 'path' => '/booking/services/{id}'],
            ['method' => 'DELETE', 'path' => '/booking/services/{id}'],
            ['method' => 'GET', 'path' => '/booking/profile'],
            ['method' => 'PATCH', 'path' => '/booking/profile'],
            ['method' => 'GET', 'path' => '/booking/capabilities'],
            ['method' => 'GET', 'path' => '/booking/settings'],
            ['method' => 'PATCH', 'path' => '/booking/settings'],
            ['method' => 'GET', 'path' => '/booking/groups'],
            ['method' => 'POST', 'path' => '/booking/groups'],
            ['method' => 'PATCH', 'path' => '/booking/groups/{id}'],
            ['method' => 'DELETE', 'path' => '/booking/groups/{id}'],
            ['method' => 'GET', 'path' => '/booking/resources'],
            ['method' => 'POST', 'path' => '/booking/resources'],
            ['method' => 'PATCH', 'path' => '/booking/resources/{id}'],
            ['method' => 'DELETE', 'path' => '/booking/resources/{id}'],
            ['method' => 'GET', 'path' => '/booking/diary'],
            ['method' => 'GET', 'path' => '/booking/appointments'],
            ['method' => 'POST', 'path' => '/booking/appointments'],
            ['method' => 'GET', 'path' => '/booking/appointments/{id}'],
            ['method' => 'PATCH', 'path' => '/booking/appointments/{id}'],
            ['method' => 'DELETE', 'path' => '/booking/appointments/{id}'],
            ['method' => 'POST', 'path' => '/booking/appointments/{id}/resource'],
            ['method' => 'POST', 'path' => '/booking/appointments/{id}/status'],
            ['method' => 'POST', 'path' => '/booking/appointments/{id}/move'],
            ['method' => 'POST', 'path' => '/booking/appointments/{id}/resize'],
            ['method' => 'GET', 'path' => '/booking/slots'],
            ['method' => 'GET', 'path' => '/dashboard'],
            ['method' => 'GET', 'path' => '/webhooks'],
            ['method' => 'POST', 'path' => '/webhooks'],
            ['method' => 'GET', 'path' => '/webhooks/{id}'],
            ['method' => 'DELETE', 'path' => '/webhooks/{id}'],
            ['method' => 'POST', 'path' => '/webhooks/{id}/test'],
            ['method' => 'POST', 'path' => '/staff/auth/login'],
            ['method' => 'GET', 'path' => '/staff/auth/me'],
            ['method' => 'POST', 'path' => '/staff/auth/heartbeat'],
            ['method' => 'GET', 'path' => '/staff/tasks'],
            ['method' => 'POST', 'path' => '/staff/tasks'],
            ['method' => 'POST', 'path' => '/staff/tasks/{id}/complete'],
            ['method' => 'GET', 'path' => '/staff/notes'],
            ['method' => 'POST', 'path' => '/staff/notes'],
            ['method' => 'GET', 'path' => '/staff/notes/{id}'],
            ['method' => 'PUT', 'path' => '/staff/notes/{id}'],
            ['method' => 'GET', 'path' => '/staff/tickets'],
            ['method' => 'GET', 'path' => '/staff/calendar'],
            ['method' => 'POST', 'path' => '/staff/extractions/import'],
            ['method' => 'POST', 'path' => '/staff/extractions/upload-image'],
            ['method' => 'GET', 'path' => '/inbound/mappings'],
            ['method' => 'POST', 'path' => '/inbound/mappings'],
            ['method' => 'PATCH', 'path' => '/inbound/mappings/{id}'],
            ['method' => 'DELETE', 'path' => '/inbound/mappings/{id}'],
            ['method' => 'POST', 'path' => '/inbound/mappings/{id}/test'],
            ['method' => 'POST', 'path' => '/inbound/{event}'],
            ['method' => 'GET', 'path' => '/integrations/extractions/records'],
            ['method' => 'GET', 'path' => '/integrations/extractions/export/n8n'],
            ['method' => 'POST', 'path' => '/integrations/extractions/records/mark-contacted'],
            ['method' => 'POST', 'path' => '/integrations/extractions/records/update-contact-status'],
            ['method' => 'GET', 'path' => '/extractions'],
            ['method' => 'GET', 'path' => '/extractions/{id}'],
            ['method' => 'PATCH', 'path' => '/extractions/{id}'],
            ['method' => 'POST', 'path' => '/extractions/{id}/contact-attempts'],
            ['method' => 'POST', 'path' => '/integrations/google-ads/lead'],
        ];

        $modules = [];
        try {
            $manager = new GestorModulos($this->pdo, dirname(__DIR__, 2));
            $rows = $manager->obtenerModulos();
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if (!($row['enabled'] ?? false) || !($row['installed'] ?? false)) {
                    continue;
                }
                $modules[] = [
                    'slug' => (string) ($row['slug'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    'is_core' => (bool) ($row['is_core'] ?? false),
                ];
            }
        } catch (\Throwable) {
            $modules = [];
        }

        $globalRateLimit = 60;
        $globalWindow = 60;
        try {
            $stmt = $this->pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ('rate_limit_per_min', 'rate_limit_window_sec')");
            $stmt->execute();
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $key = (string) ($row['key'] ?? '');
                $value = (int) ($row['value'] ?? 0);
                if ($key === 'rate_limit_per_min' && $value > 0) {
                    $globalRateLimit = $value;
                }
                if ($key === 'rate_limit_window_sec' && $value > 0) {
                    $globalWindow = $value;
                }
            }
        } catch (\Throwable) {
        }

        $domains = $this->buildDomains($scopes);

        return [
            'key' => [
                'id' => (int) ($this->apiKey['id'] ?? 0),
                'name' => (string) ($this->apiKey['name'] ?? ''),
                'scopes' => $scopes,
                'user_id' => (int) ($this->apiKey['user_id'] ?? 0),
                'rate_limit_per_min' => isset($this->apiKey['rate_limit_per_min']) && (int) $this->apiKey['rate_limit_per_min'] > 0
                    ? (int) $this->apiKey['rate_limit_per_min']
                    : $globalRateLimit,
            ],
            'core_endpoints' => $coreEndpoints,
            'scope_catalog' => AgentScopeCatalog::forScopes($scopes),
            'domains' => $domains,
            'features' => [
                'request_ids' => true,
                'correlation_ids' => true,
                'api_audit_log' => true,
                'idempotency_keys' => true,
                'calendar_write_core' => true,
                'booking_api' => true,
                'module_api_registry' => true,
                'agent_action_surface' => true,
                'agent_knowledge_api' => true,
                'agent_remote_memory' => true,
                'module_agent_manifest_registry' => true,
                'agent_workspace_navigation' => true,
                'agent_memory_webhooks' => true,
                'agent_operation_protocols' => true,
            ],
            'supported_headers' => [
                ['name' => 'Authorization', 'direction' => 'request', 'required' => false],
                ['name' => 'X-API-Key', 'direction' => 'request', 'required' => false],
                ['name' => 'X-Agent-Name', 'direction' => 'request', 'required' => false],
                ['name' => 'X-Correlation-Id', 'direction' => 'request', 'required' => false],
                ['name' => 'Idempotency-Key', 'direction' => 'request', 'required' => false],
                ['name' => 'X-Request-Id', 'direction' => 'response', 'required' => true],
                ['name' => 'X-Correlation-Id', 'direction' => 'response', 'required' => true],
            ],
            'limits' => [
                'rate_limit_per_min' => isset($this->apiKey['rate_limit_per_min']) && (int) $this->apiKey['rate_limit_per_min'] > 0
                    ? (int) $this->apiKey['rate_limit_per_min']
                    : $globalRateLimit,
                'rate_limit_window_sec' => $globalWindow,
                'idempotency_ttl_sec' => Idempotency::ttlSeconds(),
            ],
            'modules_enabled' => $modules,
        ];
    }

    private function buildDomains(array $scopes): array
    {
        $definitions = [
            'clients' => [
                'read_scope' => 'clients:read',
                'write_scope' => 'clients:write',
                'features' => ['detail_enriched', 'notes', 'interactions', 'tags', 'staff_assignments', 'portal', 'interaction_to_task'],
                'operations' => [
                    ['id' => 'tags_catalog', 'method' => 'GET', 'path' => '/clients/tags', 'scope' => 'clients:read'],
                    ['id' => 'list', 'method' => 'GET', 'path' => '/clients', 'scope' => 'clients:read'],
                    ['id' => 'create', 'method' => 'POST', 'path' => '/clients', 'scope' => 'clients:write'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/clients/{id}', 'scope' => 'clients:read'],
                    ['id' => 'update', 'method' => 'PATCH', 'path' => '/clients/{id}', 'scope' => 'clients:write'],
                    ['id' => 'add_note', 'method' => 'POST', 'path' => '/clients/{id}/notes', 'scope' => 'clients:write'],
                    ['id' => 'add_interaction', 'method' => 'POST', 'path' => '/clients/{id}/interactions', 'scope' => 'clients:write'],
                    ['id' => 'assign_tag', 'method' => 'POST', 'path' => '/clients/{id}/tags', 'scope' => 'clients:write'],
                    ['id' => 'assign_staff', 'method' => 'POST', 'path' => '/clients/{id}/staff/{user_id}', 'scope' => 'clients:write'],
                    ['id' => 'toggle_portal', 'method' => 'PATCH', 'path' => '/clients/{id}/portal', 'scope' => 'clients:write'],
                ],
            ],
            'prospects' => [
                'read_scope' => 'prospects:read',
                'write_scope' => 'prospects:write',
                'features' => ['detail_enriched', 'convert', 'interactions', 'labels', 'followup', 'interaction_to_task'],
                'operations' => [
                    ['id' => 'list', 'method' => 'GET', 'path' => '/prospects', 'scope' => 'prospects:read'],
                    ['id' => 'create', 'method' => 'POST', 'path' => '/prospects', 'scope' => 'prospects:write'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/prospects/{id}', 'scope' => 'prospects:read'],
                    ['id' => 'update', 'method' => 'PATCH', 'path' => '/prospects/{id}', 'scope' => 'prospects:write'],
                    ['id' => 'convert', 'method' => 'POST', 'path' => '/prospects/{id}/convert', 'scope' => 'prospects:write'],
                    ['id' => 'add_interaction', 'method' => 'POST', 'path' => '/prospects/{id}/interactions', 'scope' => 'prospects:write'],
                    ['id' => 'followup', 'method' => 'PATCH', 'path' => '/prospects/{id}/followup', 'scope' => 'prospects:write'],
                ],
            ],
            'tickets' => [
                'read_scope' => 'tickets:read',
                'write_scope' => 'tickets:write',
                'features' => ['detail_enriched', 'reply', 'close', 'reopen', 'tags', 'upsert_contact', 'delete'],
                'operations' => [
                    ['id' => 'list', 'method' => 'GET', 'path' => '/tickets', 'scope' => 'tickets:read'],
                    ['id' => 'create', 'method' => 'POST', 'path' => '/tickets', 'scope' => 'tickets:write'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/tickets/{id}', 'scope' => 'tickets:read'],
                    ['id' => 'reply', 'method' => 'POST', 'path' => '/tickets/{id}/reply', 'scope' => 'tickets:write'],
                    ['id' => 'close', 'method' => 'POST', 'path' => '/tickets/{id}/close', 'scope' => 'tickets:write'],
                    ['id' => 'reopen', 'method' => 'POST', 'path' => '/tickets/{id}/reopen', 'scope' => 'tickets:write'],
                ],
            ],
            'tasks' => [
                'read_scope' => 'tasks:read',
                'write_scope' => 'tasks:write',
                'features' => ['subtasks', 'thread', 'labels_catalog', 'categories_catalog', 'status_update', 'due_date_update'],
                'operations' => [
                    ['id' => 'list', 'method' => 'GET', 'path' => '/tasks', 'scope' => 'tasks:read'],
                    ['id' => 'create', 'method' => 'POST', 'path' => '/tasks', 'scope' => 'tasks:write'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/tasks/{id}', 'scope' => 'tasks:read'],
                    ['id' => 'update', 'method' => 'PATCH', 'path' => '/tasks/{id}', 'scope' => 'tasks:write'],
                    ['id' => 'subtasks', 'method' => 'GET', 'path' => '/tasks/{id}/subtasks', 'scope' => 'tasks:read'],
                    ['id' => 'post_thread_message', 'method' => 'POST', 'path' => '/tasks/{id}/thread/messages', 'scope' => 'tasks:write'],
                ],
            ],
            'calendar' => [
                'read_scope' => 'calendar:read',
                'write_scope' => 'calendar:write',
                'features' => ['feed_read', 'core_event_write', 'move', 'resize', 'invites', 'reminders'],
                'operations' => [
                    ['id' => 'list_events', 'method' => 'GET', 'path' => '/calendar/events', 'scope' => 'calendar:read'],
                    ['id' => 'create_event', 'method' => 'POST', 'path' => '/calendar/events', 'scope' => 'calendar:write'],
                    ['id' => 'show_event', 'method' => 'GET', 'path' => '/calendar/events/{id}', 'scope' => 'calendar:read'],
                    ['id' => 'update_event', 'method' => 'PATCH', 'path' => '/calendar/events/{id}', 'scope' => 'calendar:write'],
                    ['id' => 'move_event', 'method' => 'POST', 'path' => '/calendar/events/{id}/move', 'scope' => 'calendar:write'],
                    ['id' => 'resize_event', 'method' => 'POST', 'path' => '/calendar/events/{id}/resize', 'scope' => 'calendar:write'],
                    ['id' => 'invite_event', 'method' => 'POST', 'path' => '/calendar/events/{id}/invite', 'scope' => 'calendar:write'],
                    ['id' => 'remind_event', 'method' => 'POST', 'path' => '/calendar/events/{id}/remind', 'scope' => 'calendar:write'],
                ],
            ],
            'booking' => [
                'read_scope' => 'booking:read',
                'write_scope' => 'booking:write',
                'features' => ['services_catalog', 'settings', 'profile_switching', 'profile_discovery', 'appointments', 'slot_lookup', 'move', 'resize', 'calendar_source', 'resources', 'resource_groups', 'resource_assignment', 'diary', 'restaurant_turnover'],
                'operations' => [
                    ['id' => 'show_profile', 'method' => 'GET', 'path' => '/booking/profile', 'scope' => 'booking:read'],
                    ['id' => 'update_profile', 'method' => 'PATCH', 'path' => '/booking/profile', 'scope' => 'booking:write'],
                    ['id' => 'show_capabilities', 'method' => 'GET', 'path' => '/booking/capabilities', 'scope' => 'booking:read'],
                    ['id' => 'list_services', 'method' => 'GET', 'path' => '/booking/services', 'scope' => 'booking:read'],
                    ['id' => 'save_service', 'method' => 'POST', 'path' => '/booking/services', 'scope' => 'booking:write'],
                    ['id' => 'list_groups', 'method' => 'GET', 'path' => '/booking/groups', 'scope' => 'booking:read'],
                    ['id' => 'save_group', 'method' => 'POST', 'path' => '/booking/groups', 'scope' => 'booking:write'],
                    ['id' => 'list_resources', 'method' => 'GET', 'path' => '/booking/resources', 'scope' => 'booking:read'],
                    ['id' => 'save_resource', 'method' => 'POST', 'path' => '/booking/resources', 'scope' => 'booking:write'],
                    ['id' => 'show_diary', 'method' => 'GET', 'path' => '/booking/diary', 'scope' => 'booking:read'],
                    ['id' => 'list_appointments', 'method' => 'GET', 'path' => '/booking/appointments', 'scope' => 'booking:read'],
                    ['id' => 'create_appointment', 'method' => 'POST', 'path' => '/booking/appointments', 'scope' => 'booking:write'],
                    ['id' => 'show_appointment', 'method' => 'GET', 'path' => '/booking/appointments/{id}', 'scope' => 'booking:read'],
                    ['id' => 'update_appointment', 'method' => 'PATCH', 'path' => '/booking/appointments/{id}', 'scope' => 'booking:write'],
                    ['id' => 'assign_resource', 'method' => 'POST', 'path' => '/booking/appointments/{id}/resource', 'scope' => 'booking:write'],
                    ['id' => 'move_appointment', 'method' => 'POST', 'path' => '/booking/appointments/{id}/move', 'scope' => 'booking:write'],
                    ['id' => 'resize_appointment', 'method' => 'POST', 'path' => '/booking/appointments/{id}/resize', 'scope' => 'booking:write'],
                    ['id' => 'lookup_slots', 'method' => 'GET', 'path' => '/booking/slots', 'scope' => 'booking:read'],
                ],
            ],
            'extractions' => [
                'read_scope' => 'extractions:read',
                'write_scope' => 'extractions:write',
                'features' => ['records_feed', 'record_detail', 'agentic_curation', 'contact_attempt_audit', 'compact_export', 'contact_status_updates'],
                'operations' => [
                    ['id' => 'list', 'method' => 'GET', 'path' => '/extractions', 'scope' => 'extractions:read'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/extractions/{id}', 'scope' => 'extractions:read'],
                    ['id' => 'update', 'method' => 'PATCH', 'path' => '/extractions/{id}', 'scope' => 'extractions:write'],
                    ['id' => 'register_contact_attempt', 'method' => 'POST', 'path' => '/extractions/{id}/contact-attempts', 'scope' => 'extractions:write'],
                    ['id' => 'list_records', 'method' => 'GET', 'path' => '/integrations/extractions/records', 'scope' => 'extractions:read'],
                    ['id' => 'export_compact', 'method' => 'GET', 'path' => '/integrations/extractions/export/n8n', 'scope' => 'extractions:read'],
                    ['id' => 'mark_contacted', 'method' => 'POST', 'path' => '/integrations/extractions/records/mark-contacted', 'scope' => 'extractions:write'],
                    ['id' => 'update_contact_status', 'method' => 'POST', 'path' => '/integrations/extractions/records/update-contact-status', 'scope' => 'extractions:write'],
                ],
            ],
            'commercial_documents' => [
                'read_scope' => 'commercial_documents:read',
                'write_scope' => 'commercial_documents:write',
                'features' => ['proposals', 'budgets', 'line_items', 'status_updates', 'email_delivery', 'proposal_to_budget'],
                'operations' => [
                    ['id' => 'list', 'method' => 'GET', 'path' => '/commercial-documents', 'scope' => 'commercial_documents:read'],
                    ['id' => 'create', 'method' => 'POST', 'path' => '/commercial-documents', 'scope' => 'commercial_documents:write'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/commercial-documents/{type}/{id}', 'scope' => 'commercial_documents:read'],
                    ['id' => 'update', 'method' => 'PATCH', 'path' => '/commercial-documents/{type}/{id}', 'scope' => 'commercial_documents:write'],
                    ['id' => 'convert_to_budget', 'method' => 'POST', 'path' => '/commercial-documents/proposal/{id}/convert-to-budget', 'scope' => 'commercial_documents:write'],
                    ['id' => 'send_email', 'method' => 'POST', 'path' => '/commercial-documents/{type}/{id}/send-email', 'scope' => 'commercial_documents:write'],
                ],
            ],
            'erp_logistics' => [
                'read_scope' => 'erp:read',
                'write_scope' => null,
                'features' => ['stock', 'sales_orders', 'purchase_orders', 'shipments', 'dashboard_read_only'],
                'operations' => [
                    ['id' => 'dashboard', 'method' => 'GET', 'path' => '/erp/dashboard', 'scope' => 'erp:read'],
                    ['id' => 'stock', 'method' => 'GET', 'path' => '/erp/stock', 'scope' => 'erp:read'],
                    ['id' => 'sales_orders', 'method' => 'GET', 'path' => '/erp/sales-orders', 'scope' => 'erp:read'],
                    ['id' => 'purchase_orders', 'method' => 'GET', 'path' => '/erp/purchase-orders', 'scope' => 'erp:read'],
                    ['id' => 'shipments', 'method' => 'GET', 'path' => '/erp/shipments', 'scope' => 'erp:read'],
                ],
            ],
            'emails' => [
                'read_scope' => 'emails:read',
                'write_scope' => 'emails:send',
                'features' => ['smtp_delivery', 'crm_interaction_logging', 'delivery_logs'],
                'operations' => [
                    ['id' => 'list_logs', 'method' => 'GET', 'path' => '/emails/logs', 'scope' => 'emails:read'],
                    ['id' => 'show_log', 'method' => 'GET', 'path' => '/emails/logs/{id}', 'scope' => 'emails:read'],
                    ['id' => 'send', 'method' => 'POST', 'path' => '/emails/send', 'scope' => 'emails:send'],
                ],
            ],
            'communications' => [
                'read_scope' => 'communications:read',
                'write_scope' => 'communications:write',
                'features' => ['marketing_consent_snapshot', 'campaign_suppressions', 'public_preference_center', 'reactivation_guardrails'],
                'operations' => [
                    ['id' => 'show_preferences', 'method' => 'GET', 'path' => '/communication-preferences', 'scope' => 'communications:read'],
                    ['id' => 'update_preferences', 'method' => 'PATCH', 'path' => '/communication-preferences', 'scope' => 'communications:write'],
                    ['id' => 'list_suppressions', 'method' => 'GET', 'path' => '/campaign-suppressions', 'scope' => 'communications:read'],
                    ['id' => 'create_suppression', 'method' => 'POST', 'path' => '/campaign-suppressions', 'scope' => 'communications:write'],
                    ['id' => 'release_suppression', 'method' => 'POST', 'path' => '/campaign-suppressions/release', 'scope' => 'communications:write'],
                ],
            ],
            'campaigns' => [
                'read_scope' => 'campaigns:read',
                'write_scope' => 'campaigns:write',
                'features' => ['campaign_crud', 'dispatch_controls', 'delivery_totals', 'delivery_traces', 'webhook_events', 'compliance_footer'],
                'operations' => [
                    ['id' => 'list', 'method' => 'GET', 'path' => '/campaigns', 'scope' => 'campaigns:read'],
                    ['id' => 'create', 'method' => 'POST', 'path' => '/campaigns', 'scope' => 'campaigns:write'],
                    ['id' => 'show', 'method' => 'GET', 'path' => '/campaigns/{id}', 'scope' => 'campaigns:read'],
                    ['id' => 'update', 'method' => 'PATCH', 'path' => '/campaigns/{id}', 'scope' => 'campaigns:write'],
                    ['id' => 'dispatch', 'method' => 'POST', 'path' => '/campaigns/{id}/dispatch', 'scope' => 'campaigns:write'],
                    ['id' => 'pause', 'method' => 'POST', 'path' => '/campaigns/{id}/pause', 'scope' => 'campaigns:write'],
                    ['id' => 'resume', 'method' => 'POST', 'path' => '/campaigns/{id}/resume', 'scope' => 'campaigns:write'],
                    ['id' => 'cancel', 'method' => 'POST', 'path' => '/campaigns/{id}/cancel', 'scope' => 'campaigns:write'],
                    ['id' => 'deliveries', 'method' => 'GET', 'path' => '/campaigns/{id}/deliveries', 'scope' => 'campaigns:read'],
                    ['id' => 'events', 'method' => 'GET', 'path' => '/campaigns/{id}/events', 'scope' => 'campaigns:read'],
                ],
            ],
            'mailboxes' => [
                'read_scope' => 'mailboxes:read',
                'write_scope' => 'mailboxes:reply',
                'scope_sets' => [
                    'manage' => [
                        'read' => 'mailboxes:read',
                        'reply' => 'mailboxes:reply',
                        'manage' => 'mailboxes:manage',
                    ],
                ],
                'features' => ['thread_list', 'thread_detail', 'thread_messages', 'thread_reply', 'thread_assign', 'entity_linking', 'convert_to_ticket', 'scope_compat_emails'],
                'operations' => [
                    ['id' => 'list_threads', 'method' => 'GET', 'path' => '/mail/threads', 'scope' => 'mailboxes:read'],
                    ['id' => 'show_thread', 'method' => 'GET', 'path' => '/mail/threads/{id}', 'scope' => 'mailboxes:read'],
                    ['id' => 'reply_thread', 'method' => 'POST', 'path' => '/mail/threads/{id}/reply', 'scope' => 'mailboxes:reply'],
                    ['id' => 'assign_thread', 'method' => 'POST', 'path' => '/mail/threads/{id}/assign', 'scope' => 'mailboxes:manage'],
                    ['id' => 'link_thread', 'method' => 'POST', 'path' => '/mail/threads/{id}/link', 'scope' => 'mailboxes:manage'],
                    ['id' => 'convert_to_ticket', 'method' => 'POST', 'path' => '/mail/threads/{id}/convert-to-ticket', 'scope' => 'mailboxes:manage', 'also_requires' => ['tickets:write']],
                ],
            ],
            'forms' => [
                'read_scope' => 'forms:read',
                'write_scope' => 'forms:write',
                'scope_sets' => [
                    'publish' => [
                        'read' => 'forms:read',
                        'write' => 'forms:write',
                        'publish' => 'forms:publish',
                    ],
                    'responses' => [
                        'read' => 'forms:responses:read',
                        'write' => 'forms:responses:write',
                    ],
                ],
                'features' => ['templates', 'form_crud', 'form_duplicate', 'form_publish', 'public_links', 'submission_list', 'submission_detail', 'submission_assign', 'submission_status', 'submission_entity_link'],
                'operations' => [
                    ['id' => 'list_templates', 'method' => 'GET', 'path' => '/forms/templates', 'scope' => 'forms:read'],
                    ['id' => 'list_forms', 'method' => 'GET', 'path' => '/forms', 'scope' => 'forms:read'],
                    ['id' => 'show_form', 'method' => 'GET', 'path' => '/forms/{id}', 'scope' => 'forms:read'],
                    ['id' => 'create_form', 'method' => 'POST', 'path' => '/forms', 'scope' => 'forms:write'],
                    ['id' => 'update_form', 'method' => 'PATCH', 'path' => '/forms/{id}', 'scope' => 'forms:write'],
                    ['id' => 'delete_form', 'method' => 'DELETE', 'path' => '/forms/{id}', 'scope' => 'forms:write'],
                    ['id' => 'duplicate_form', 'method' => 'POST', 'path' => '/forms/{id}/duplicate', 'scope' => 'forms:write'],
                    ['id' => 'publish_form', 'method' => 'POST', 'path' => '/forms/{id}/publish', 'scope' => 'forms:publish'],
                    ['id' => 'create_public_link', 'method' => 'POST', 'path' => '/forms/{id}/public-links', 'scope' => 'forms:publish'],
                    ['id' => 'list_submissions', 'method' => 'GET', 'path' => '/form-submissions', 'scope' => 'forms:responses:read'],
                    ['id' => 'list_form_submissions', 'method' => 'GET', 'path' => '/forms/{id}/submissions', 'scope' => 'forms:responses:read'],
                    ['id' => 'show_submission', 'method' => 'GET', 'path' => '/form-submissions/{id}', 'scope' => 'forms:responses:read'],
                    ['id' => 'update_submission', 'method' => 'PATCH', 'path' => '/form-submissions/{id}', 'scope' => 'forms:responses:write'],
                    ['id' => 'link_submission', 'method' => 'POST', 'path' => '/form-submissions/{id}/link', 'scope' => 'forms:responses:write'],
                ],
            ],
            'knowledge' => [
                'read_scope' => 'knowledge:read',
                'write_scope' => 'knowledge:write',
                'scope_sets' => [
                    'publish' => [
                        'read' => 'knowledge:read',
                        'write' => 'knowledge:write',
                        'publish' => 'knowledge:publish',
                    ],
                ],
                'features' => ['book_crud', 'book_members', 'article_crud', 'article_members', 'page_crud', 'page_steps', 'page_tags', 'page_reorder', 'page_revisions', 'page_attachments', 'portal_client_grants'],
                'operations' => [
                    ['id' => 'list_books', 'method' => 'GET', 'path' => '/knowledge/books', 'scope' => 'knowledge:read'],
                    ['id' => 'show_book', 'method' => 'GET', 'path' => '/knowledge/books/{id}', 'scope' => 'knowledge:read'],
                    ['id' => 'create_book', 'method' => 'POST', 'path' => '/knowledge/books', 'scope' => 'knowledge:write'],
                    ['id' => 'update_book', 'method' => 'PATCH', 'path' => '/knowledge/books/{id}', 'scope' => 'knowledge:write'],
                    ['id' => 'delete_book', 'method' => 'DELETE', 'path' => '/knowledge/books/{id}', 'scope' => 'knowledge:write'],
                    ['id' => 'save_book_members', 'method' => 'POST', 'path' => '/knowledge/books/{id}/members', 'scope' => 'knowledge:write'],
                    ['id' => 'publish_book_portal', 'method' => 'POST', 'path' => '/knowledge/books/{id}/portal-access', 'scope' => 'knowledge:publish'],
                    ['id' => 'list_articles', 'method' => 'GET', 'path' => '/knowledge/articles', 'scope' => 'knowledge:read'],
                    ['id' => 'show_article', 'method' => 'GET', 'path' => '/knowledge/articles/{id}', 'scope' => 'knowledge:read'],
                    ['id' => 'create_article', 'method' => 'POST', 'path' => '/knowledge/articles', 'scope' => 'knowledge:write'],
                    ['id' => 'update_article', 'method' => 'PATCH', 'path' => '/knowledge/articles/{id}', 'scope' => 'knowledge:write'],
                    ['id' => 'delete_article', 'method' => 'DELETE', 'path' => '/knowledge/articles/{id}', 'scope' => 'knowledge:write'],
                    ['id' => 'save_article_members', 'method' => 'POST', 'path' => '/knowledge/articles/{id}/members', 'scope' => 'knowledge:write'],
                    ['id' => 'publish_article_portal', 'method' => 'POST', 'path' => '/knowledge/articles/{id}/portal-access', 'scope' => 'knowledge:publish'],
                    ['id' => 'list_pages', 'method' => 'GET', 'path' => '/knowledge/pages', 'scope' => 'knowledge:read'],
                    ['id' => 'show_page', 'method' => 'GET', 'path' => '/knowledge/pages/{id}', 'scope' => 'knowledge:read'],
                    ['id' => 'create_page', 'method' => 'POST', 'path' => '/knowledge/pages', 'scope' => 'knowledge:write'],
                    ['id' => 'update_page', 'method' => 'PATCH', 'path' => '/knowledge/pages/{id}', 'scope' => 'knowledge:write'],
                    ['id' => 'delete_page', 'method' => 'DELETE', 'path' => '/knowledge/pages/{id}', 'scope' => 'knowledge:write'],
                    ['id' => 'save_page_steps', 'method' => 'POST', 'path' => '/knowledge/pages/{id}/steps', 'scope' => 'knowledge:write'],
                    ['id' => 'save_page_tags', 'method' => 'POST', 'path' => '/knowledge/pages/{id}/tags', 'scope' => 'knowledge:write'],
                    ['id' => 'update_page_order', 'method' => 'POST', 'path' => '/knowledge/pages/{id}/order', 'scope' => 'knowledge:write'],
                    ['id' => 'list_page_revisions', 'method' => 'GET', 'path' => '/knowledge/pages/{id}/revisions', 'scope' => 'knowledge:read'],
                    ['id' => 'restore_page_revision', 'method' => 'POST', 'path' => '/knowledge/pages/{id}/revisions/{revision_id}/restore', 'scope' => 'knowledge:write'],
                    ['id' => 'upload_page_attachment', 'method' => 'POST', 'path' => '/knowledge/pages/{id}/attachments', 'scope' => 'knowledge:write'],
                    ['id' => 'download_attachment', 'method' => 'GET', 'path' => '/knowledge/attachments/{id}', 'scope' => 'knowledge:read'],
                ],
            ],
            'agent' => [
                'read_scope' => 'agent:read',
                'write_scope' => 'agent:memory:write',
                'scope_sets' => [
                    'corechat' => [
                        'read' => 'corechat:read',
                        'write' => 'corechat:write',
                        'admin' => 'corechat:admin',
                    ],
                ],
                'features' => ['runtime_profile', 'health', 'workspace_navigation', 'module_catalog', 'module_detail', 'module_view_navigation', 'module_structured_records', 'operation_protocols', 'corechat_read', 'corechat_write', 'corechat_admin', 'corechat_summary', 'corechat_mentions', 'corechat_message_edit', 'corechat_message_delete', 'corechat_message_support', 'corechat_message_favorite', 'corechat_channel_admin', 'corechat_topic_admin', 'corechat_topic_follow', 'corechat_topic_status', 'corechat_task_bridge', 'corechat_command_router', 'search', 'entity_context', 'knowledge_sections', 'instructions_markdown', 'remote_memory', 'action_outcome_memory', 'memory_mutation', 'tenant_profile_write', 'memory_webhooks'],
                'operations' => [
                    ['id' => 'health', 'method' => 'GET', 'path' => '/agent/health', 'scope' => 'agent:read'],
                    ['id' => 'runtime_profile', 'method' => 'GET', 'path' => '/agent/runtime-profile', 'scope' => 'agent:read'],
                    ['id' => 'workspace', 'method' => 'GET', 'path' => '/agent/workspace', 'scope' => 'agent:read'],
                    ['id' => 'module_catalog', 'method' => 'GET', 'path' => '/agent/modules', 'scope' => 'agent:read'],
                    ['id' => 'module_detail', 'method' => 'GET', 'path' => '/agent/modules/{slug}', 'scope' => 'agent:read'],
                    ['id' => 'module_view', 'method' => 'GET', 'path' => '/agent/modules/{slug}/views/{view_id}', 'scope' => 'agent:read'],
                    ['id' => 'module_records', 'method' => 'GET', 'path' => '/agent/modules/{slug}/records', 'scope' => 'agent:read'],
                    ['id' => 'module_record', 'method' => 'GET', 'path' => '/agent/modules/{slug}/records/{id}', 'scope' => 'agent:read'],
                    ['id' => 'protocols', 'method' => 'GET', 'path' => '/agent/protocols', 'scope' => 'agent:read'],
                    ['id' => 'corechat_bootstrap', 'method' => 'GET', 'path' => '/agent/corechat/bootstrap', 'scope' => 'corechat:read'],
                    ['id' => 'corechat_mentions', 'method' => 'GET', 'path' => '/agent/corechat/mentions', 'scope' => 'corechat:read', 'query' => ['q' => 'required, texto parcial de usuario/entidad; no puede estar vacío', 'limit' => 'optional, 1-20']],
                    ['id' => 'corechat_edit_message', 'method' => 'PATCH', 'path' => '/agent/corechat/messages/{id}', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_delete_message', 'method' => 'DELETE', 'path' => '/agent/corechat/messages/{id}', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_support_message', 'method' => 'POST', 'path' => '/agent/corechat/messages/{id}/support', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_favorite_message', 'method' => 'POST', 'path' => '/agent/corechat/messages/{id}/favorite', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_topic', 'method' => 'GET', 'path' => '/agent/corechat/topics/{id}', 'scope' => 'corechat:read'],
                    ['id' => 'corechat_summary', 'method' => 'GET', 'path' => '/agent/corechat/topics/{id}/summary', 'scope' => 'corechat:read'],
                    ['id' => 'corechat_post_message', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/messages', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_post_summary', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/summary-message', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_create_task', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/tasks', 'scope' => 'tasks:write', 'also_requires' => ['corechat:write']],
                    ['id' => 'corechat_command', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/commands', 'scope' => 'corechat:write'],
                    ['id' => 'corechat_create_channel', 'method' => 'POST', 'path' => '/agent/corechat/channels', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_rename_channel', 'method' => 'PATCH', 'path' => '/agent/corechat/channels/{id}', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_archive_channel', 'method' => 'POST', 'path' => '/agent/corechat/channels/{id}/archive', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_delete_channel', 'method' => 'DELETE', 'path' => '/agent/corechat/channels/{id}', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_create_topic', 'method' => 'POST', 'path' => '/agent/corechat/topics', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_rename_topic', 'method' => 'PATCH', 'path' => '/agent/corechat/topics/{id}', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_archive_topic', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/archive', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_delete_topic', 'method' => 'DELETE', 'path' => '/agent/corechat/topics/{id}', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_move_topic', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/move', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_set_topic_status', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/status', 'scope' => 'corechat:admin'],
                    ['id' => 'corechat_set_topic_follow_mode', 'method' => 'POST', 'path' => '/agent/corechat/topics/{id}/follow-mode', 'scope' => 'corechat:write'],
                    ['id' => 'search', 'method' => 'GET', 'path' => '/agent/search', 'scope' => 'agent:read'],
                    ['id' => 'entity_context', 'method' => 'GET', 'path' => '/agent/entities/{entity_type}/{id}', 'scope' => 'agent:read'],
                    ['id' => 'related_collection', 'method' => 'GET', 'path' => '/agent/related/{entity_type}/{id}/{collection}', 'scope' => 'agent:read'],
                    ['id' => 'knowledge', 'method' => 'GET', 'path' => '/agent/knowledge', 'scope' => 'agent:read'],
                    ['id' => 'knowledge_section', 'method' => 'GET', 'path' => '/agent/knowledge/sections/{section}', 'scope' => 'agent:read'],
                    ['id' => 'knowledge_changes', 'method' => 'GET', 'path' => '/agent/knowledge/changes', 'scope' => 'agent:read'],
                    ['id' => 'instructions_markdown', 'method' => 'GET', 'path' => '/agent/instructions.md', 'scope' => 'agent:read'],
                    ['id' => 'memory_list', 'method' => 'GET', 'path' => '/agent/memory', 'scope' => 'agent:read'],
                    ['id' => 'memory_write', 'method' => 'POST', 'path' => '/agent/memory', 'scope' => 'agent:memory:write'],
                    ['id' => 'memory_update', 'method' => 'PATCH', 'path' => '/agent/memory/{id}', 'scope' => 'agent:memory:write'],
                    ['id' => 'memory_delete', 'method' => 'DELETE', 'path' => '/agent/memory/{id}', 'scope' => 'agent:memory:write'],
                    ['id' => 'tenant_profile_update', 'method' => 'PATCH', 'path' => '/agent/tenant/profile', 'scope' => 'agent:memory:write'],
                    ['id' => 'action_execute', 'method' => 'POST', 'path' => '/agent/actions/{action}', 'scope' => 'agent:read'],
                ],
            ],
            'media' => [
                'read_scope' => 'media:read',
                'write_scope' => 'media:write',
                'features' => ['list_by_entity', 'metadata_read', 'upload', 'linking', 'unlinking', 'delete'],
                'operations' => [
                    ['id' => 'list_by_entity', 'method' => 'POST', 'path' => '/agent/actions/list_media_by_entity', 'scope' => 'media:read'],
                    ['id' => 'read', 'method' => 'POST', 'path' => '/agent/actions/read_media', 'scope' => 'media:read'],
                    ['id' => 'upload', 'method' => 'POST', 'path' => '/agent/actions/upload_media', 'scope' => 'media:write'],
                    ['id' => 'unlink', 'method' => 'POST', 'path' => '/agent/actions/unlink_media', 'scope' => 'media:write'],
                    ['id' => 'delete', 'method' => 'POST', 'path' => '/agent/actions/delete_media', 'scope' => 'media:write'],
                ],
            ],
        ];

        $domains = [];
        foreach ($definitions as $name => $definition) {
            $readScope = (string) ($definition['read_scope'] ?? '');
            $writeScope = (string) ($definition['write_scope'] ?? '');
            $operations = [];
            foreach (($definition['operations'] ?? []) as $operation) {
                $scope = (string) ($operation['scope'] ?? '');
                $enabled = $scope === '' || AgentScopeResolver::hasScope($scopes, $scope);
                foreach ((array) ($operation['also_requires'] ?? []) as $requiredScope) {
                    if (!AgentScopeResolver::hasScope($scopes, (string) $requiredScope)) {
                        $enabled = false;
                        break;
                    }
                }
                $operation['enabled_for_key'] = $enabled;
                $operations[] = $operation;
            }
            $domains[] = [
                'domain' => $name,
                'read_scope' => $readScope,
                'write_scope' => $writeScope,
                'can_read' => $readScope !== '' && AgentScopeResolver::hasScope($scopes, $readScope),
                'can_write' => $writeScope !== '' && AgentScopeResolver::hasScope($scopes, $writeScope),
                'scope_sets' => is_array($definition['scope_sets'] ?? null) ? $definition['scope_sets'] : [],
                'scope_sets_status' => $this->buildScopeSetStatus($scopes, is_array($definition['scope_sets'] ?? null) ? $definition['scope_sets'] : []),
                'features' => array_values($definition['features'] ?? []),
                'operations' => $operations,
            ];
        }
        return $domains;
    }

    private function buildScopeSetStatus(array $scopes, array $scopeSets): array
    {
        $status = [];
        foreach ($scopeSets as $setName => $setScopes) {
            if (!is_array($setScopes)) {
                continue;
            }
            $status[(string) $setName] = [];
            foreach ($setScopes as $level => $scope) {
                $status[(string) $setName][(string) $level] = AgentScopeResolver::hasScope($scopes, (string) $scope);
            }
        }

        return $status;
    }
}
