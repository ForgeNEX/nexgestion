<?php
declare(strict_types=1);

namespace App\Agent;

use App\Api\RequestContext;
use App\Modulos\GestorModulos;
use PDO;

class AgentKnowledgeService
{
    private AgentProfileRegistry $profileRegistry;
    private AgentManifestRegistry $manifestRegistry;

    public function __construct(
        private PDO $pdo,
        private array $apiKey,
        private string $rootPath
    ) {
        $this->profileRegistry = new AgentProfileRegistry($pdo, $apiKey);
        $this->manifestRegistry = new AgentManifestRegistry($pdo, $rootPath);
    }

    public function runtimeProfile(): array
    {
        $profile = $this->profileRegistry->resolveActiveProfile();
        $settings = $this->loadSettings([
            'business_name',
            'business_legal_name',
            'business_email',
            'business_phone',
            'business_website',
            'business_privacy_policy_url',
            'business_country',
            'timezone',
        ]);
        $actions = $this->decorateActions($this->manifestRegistry->listActions($this->effectiveScopes()), $profile);
        $modules = $this->listEnabledModules();

        $settings['timezone'] = $this->effectiveTenantTimezone($settings);
        $payload = [
            'tenant' => [
                'business_name' => $this->resolveBusinessName($settings),
                'business_legal_name' => (string) ($settings['business_legal_name'] ?? ''),
                'business_email' => (string) ($settings['business_email'] ?? ''),
                'business_phone' => (string) ($settings['business_phone'] ?? ''),
                'business_website' => (string) ($settings['business_website'] ?? ''),
                'business_privacy_policy_url' => (string) ($settings['business_privacy_policy_url'] ?? ''),
                'business_country' => (string) ($settings['business_country'] ?? ''),
                'timezone' => (string) ($settings['timezone'] ?? date_default_timezone_get()),
                'base_url' => $this->baseUrl(),
            ],
            'agent_profile' => [
                'id' => (int) ($profile['id'] ?? 0),
                'slug' => (string) ($profile['slug'] ?? ''),
                'name' => (string) ($profile['name'] ?? ''),
                'description' => (string) ($profile['description'] ?? ''),
                'linked_to_key' => (bool) ($profile['linked_to_key'] ?? false),
                'base_instruction' => (string) ($profile['base_instruction'] ?? ''),
            ],
            'api_key' => [
                'id' => (int) ($this->apiKey['id'] ?? 0),
                'name' => (string) ($this->apiKey['name'] ?? ''),
                'agent_name' => RequestContext::agentName() !== '' ? RequestContext::agentName() : (string) ($profile['agent_name'] ?? ''),
                'scopes' => $this->effectiveScopes(),
            ],
            'bootstrap' => [
                'must_read_sections' => [
                    'tenant_profile',
                    'agent_policy',
                    'crm_surface',
                    'action_catalog',
                    'scope_catalog',
                    'operation_protocols',
                'memory_read_rules',
                'memory_write_rules',
                'module_navigation',
            ],
                'memory_read_strategy' => [
                    'before_mutation' => 'Lee primero agent/memory filtrando por entity_type + entity_id cuando ya conoces la entidad objetivo.',
                    'recent_outcomes_first' => 'Si hay un outcome reciente equivalente, úsalo para evitar repetir una mutación innecesaria.',
                    'crm_truth_priority' => 'La memoria guía la decisión, pero la verdad final sigue siendo el estado vivo del CRM.',
                ],
                'response_success_contract' => [
                    'ok',
                    'action',
                    'data.entity_type',
                    'data.entity_id',
                    'data.canonical_url',
                    'data.preview_url',
                    'data.warnings',
                ],
                'response_error_contract' => [
                    'ok=false',
                    'error_code',
                    'message',
                    'warnings',
                    'errors cuando el fallo sea de validación',
                ],
                'working_rules' => [
                    'Consulta primero el estado real del CRM antes de decidir.',
                    'Lee outcomes recientes de memoria remota antes de repetir una mutación sobre la misma entidad.',
                    'No confirmes éxito sin entity_id verificable.',
                    'Usa la memoria remota para evitar duplicados y dejar el siguiente paso claro.',
                    'Si operas campañas o comunicaciones masivas, valida siempre consentimiento, supresiones y trazabilidad antes de enviar.',
                    'Las acciones de envío, respuesta externa, publicación, conversión, cancelación, archivo o borrado requieren enviar confirmed=true; si falta, espera HTTP 409 controlado.',
                    'En CoreChat, /agent/corechat/mentions exige el parámetro q no vacío; no lo sustituyas por una consulta implícita.',
                ],
            ],
            'limits' => [
                'memory_summary_max_chars' => max(200, min(2000, (int) ($profile['knowledge_policy']['max_memory_summary_chars'] ?? 800))),
                'memory_detail_max_chars' => max(500, min(20000, (int) ($profile['knowledge_policy']['max_memory_detail_chars'] ?? 4000))),
                'default_memory_ttl_days' => max(1, min(365, (int) ($profile['knowledge_policy']['default_memory_ttl_days'] ?? 30))),
                'recommended_memory_read_limit' => 20,
            ],
            'actions_available' => array_values(array_map(
                static fn(array $action): array => [
                    'id' => (string) ($action['id'] ?? ''),
                    'title' => (string) ($action['title'] ?? ''),
                    'enabled_for_key' => (bool) ($action['enabled_for_key'] ?? false),
                    'requires_confirmation' => (bool) ($action['requires_confirmation'] ?? false),
                ],
                $actions
            )),
            'scope_catalog' => AgentScopeCatalog::forScopes($this->effectiveScopes()),
            'modules_active' => $modules,
        ];

        $this->persistSnapshot('runtime_profile', $payload, null);
        return $this->wrapWithMeta($payload);
    }

    public function knowledge(array $options = []): array
    {
        $profile = $this->profileRegistry->resolveActiveProfile();
        $requestedSections = array_values(array_filter(array_map('trim', explode(',', (string) ($options['sections'] ?? '')))));
        $includeChanges = !empty($options['include_changes']);
        $sections = $this->buildKnowledgeSections($profile);
        if ($requestedSections !== []) {
            $sections = array_intersect_key($sections, array_flip($requestedSections));
        }
        $markdown = $this->renderMarkdown($sections, $profile);
        $payload = [
            'agent_profile' => [
                'slug' => (string) ($profile['slug'] ?? ''),
                'name' => (string) ($profile['name'] ?? ''),
            ],
            'sections' => $sections,
        ];
        if ($includeChanges) {
            $payload['changes'] = $this->profileRegistry->listKnowledgeChanges((string) ($options['since'] ?? ''));
        }
        $payload['rendered_markdown'] = $markdown;
        $this->persistSnapshot('knowledge', $payload, $markdown);
        return $this->wrapWithMeta($payload);
    }

    public function knowledgeSection(string $sectionKey): ?array
    {
        $profile = $this->profileRegistry->resolveActiveProfile();
        $sections = $this->buildKnowledgeSections($profile);
        if (!isset($sections[$sectionKey])) {
            return null;
        }
        $section = $sections[$sectionKey];
        return $this->wrapWithMeta([
            'section' => $section,
            'rendered_markdown' => $this->renderMarkdown([$sectionKey => $section], $profile),
        ]);
    }

    public function changes(?string $since = null): array
    {
        return $this->wrapWithMeta([
            'changes' => $this->profileRegistry->listKnowledgeChanges($since),
        ]);
    }

    public function instructionsMarkdown(): string
    {
        $profile = $this->profileRegistry->resolveActiveProfile();
        $sections = $this->buildKnowledgeSections($profile);
        $markdown = $this->renderMarkdown($sections, $profile);
        $this->persistSnapshot('instructions_markdown', ['sections' => $sections], $markdown);
        return $markdown;
    }

    public function updateTenantProfile(array $payload): array
    {
        $settingsMap = [
            'business_name',
            'business_legal_name',
            'business_email',
            'business_phone',
            'business_website',
            'business_privacy_policy_url',
            'business_country',
            'timezone',
        ];
        $updated = [];
        foreach ($settingsMap as $key) {
            if (!array_key_exists($key, $payload)) {
                continue;
            }
            $value = trim((string) ($payload[$key] ?? ''));
            $this->upsertSetting($key, $value);
            $updated[$key] = $value;
        }

        $rulesMarkdown = null;
        if (array_key_exists('tenant_working_rules', $payload)) {
            $rulesMarkdown = trim((string) ($payload['tenant_working_rules'] ?? ''));
        } elseif (array_key_exists('tenant_working_rules_markdown', $payload)) {
            $rulesMarkdown = trim((string) ($payload['tenant_working_rules_markdown'] ?? ''));
        }

        $rulesJson = null;
        if (array_key_exists('tenant_working_rules_json', $payload)) {
            $rulesJson = is_array($payload['tenant_working_rules_json'] ?? null)
                ? $payload['tenant_working_rules_json']
                : [];
        }

        if ($rulesMarkdown !== null || $rulesJson !== null) {
            $this->upsertKnowledgeSection(
                'tenant_working_rules',
                'Reglas operativas del tenant',
                $rulesMarkdown ?? '',
                $rulesJson ?? []
            );
        }

        return $this->runtimeProfile();
    }

    public function health(): array
    {
        $runtime = $this->runtimeProfile();
        $sections = $this->buildKnowledgeSections($this->profileRegistry->resolveActiveProfile());
        $rules = (string) (($sections['tenant_working_rules']['content_markdown'] ?? '') ?: '');
        $hasPlaceholder = $this->tenantWorkingRulesLooksLikePlaceholder($rules);

        return [
            'status' => $hasPlaceholder ? 'warning' : 'ok',
            'checks' => [
                'runtime_profile' => 'ok',
                'tenant_working_rules' => $hasPlaceholder ? 'placeholder_detected' : 'ok',
                'tenant_timezone' => trim((string) ($runtime['tenant']['timezone'] ?? '')) !== '' ? 'ok' : 'missing',
                'tenant_business_phone' => trim((string) ($runtime['tenant']['business_phone'] ?? '')) !== '' ? 'ok' : 'missing',
                'tenant_business_country' => trim((string) ($runtime['tenant']['business_country'] ?? '')) !== '' ? 'ok' : 'missing',
            ],
            'tenant' => $runtime['tenant'] ?? [],
            'api_key' => $runtime['api_key'] ?? [],
        ];
    }

    private function buildKnowledgeSections(array $profile): array
    {
        $settings = $this->loadSettings([
            'business_name',
            'business_legal_name',
            'business_email',
            'business_phone',
            'business_website',
            'business_privacy_policy_url',
            'business_country',
            'timezone',
        ]);
        $actions = $this->decorateActions($this->manifestRegistry->listActions($this->effectiveScopes()), $profile);
        $moduleManifests = $this->manifestRegistry->listModuleManifests();
        $editable = $this->profileRegistry->listKnowledgeSections();

        $sections = [
            'tenant_profile' => [
                'section_key' => 'tenant_profile',
                'title' => 'Perfil del tenant',
                'type' => 'system',
                'content' => [
                    'business_name' => $this->resolveBusinessName($settings),
                    'business_legal_name' => (string) ($settings['business_legal_name'] ?? ''),
                    'business_email' => (string) ($settings['business_email'] ?? ''),
                    'business_phone' => (string) ($settings['business_phone'] ?? ''),
                    'business_website' => (string) ($settings['business_website'] ?? ''),
                    'business_privacy_policy_url' => (string) ($settings['business_privacy_policy_url'] ?? ''),
                    'business_country' => (string) ($settings['business_country'] ?? ''),
                    'timezone' => $this->effectiveTenantTimezone($settings),
                    'base_url' => $this->baseUrl(),
                ],
            ],
            'agent_policy' => [
                'section_key' => 'agent_policy',
                'title' => 'Policy del agente',
                'type' => 'system',
                'content' => [
                    'profile_slug' => (string) ($profile['slug'] ?? ''),
                    'profile_name' => (string) ($profile['name'] ?? ''),
                    'scopes' => $this->effectiveScopes(),
                    'confirmation_policy' => $profile['confirmation_policy'] ?? [],
                    'knowledge_policy' => $profile['knowledge_policy'] ?? [],
                ],
            ],
            'crm_surface' => [
                'section_key' => 'crm_surface',
                'title' => 'Superficie activa del CRM',
                'type' => 'system',
                'content' => [
                    'modules_enabled' => $this->listEnabledModules(),
                    'module_manifests' => $moduleManifests,
                ],
            ],
            'module_navigation' => [
                'section_key' => 'module_navigation',
                'title' => 'Navegación modular agentic',
                'type' => 'system',
                'content' => [
                    'module_catalog' => '/api/v1/agent/modules',
                    'module_detail_pattern' => '/api/v1/agent/modules/{slug}',
                    'module_view_pattern' => '/api/v1/agent/modules/{slug}/views/{view_id}',
                    'published_module_count' => count($moduleManifests),
                    'active_module_count' => count($this->listEnabledModules()),
                    'rules' => [
                        'Los módulos sin acciones agentic explícitas siguen siendo navegables en modo lectura usando manifests, vistas, mounts e integration_points.',
                        'La IA no debe inferir escrituras genéricas contra módulos externos si el módulo no declara contrato de mutación.',
                        'Si un módulo declara agent_api.read_models o read_endpoints (o el alias legacy agent_manifest), prioriza esos contratos frente al fallback legacy.',
                        'Distingue módulos publicados en /agent/modules de módulos activos en runtime: solo los publicados con manifest son navegables por la Agent API; un módulo activo sin manifest no autoriza a inferir acciones ni contratos.',
                    ],
                ],
            ],
            'action_catalog' => [
                'section_key' => 'action_catalog',
                'title' => 'Catálogo de acciones agentic',
                'type' => 'system',
                'content' => [
                    'actions' => $actions,
                ],
            ],
            'scope_catalog' => [
                'section_key' => 'scope_catalog',
                'title' => 'Scopes y runbooks de uso',
                'type' => 'system',
                'content' => [
                    'scopes' => AgentScopeCatalog::forScopes($this->effectiveScopes()),
                    'rules' => [
                        'Un scope concedido no sustituye la lectura del estado vivo ni la confirmación requerida por el perfil.',
                        'Si una acción no aparece como enabled_for_key, no intentes ejecutarla: solicita el scope o usa una alternativa autorizada.',
                        'Para comunicaciones, consentimiento y supresiones son controles de cumplimiento y deben consultarse antes de enviar.',
                    ],
                ],
            ],
            'operation_protocols' => [
                'section_key' => 'operation_protocols',
                'title' => 'Protocolos operativos agentic',
                'type' => 'system',
                'content' => [
                    'protocols' => AgentOperationProtocolRegistry::compactList(),
                ],
            ],
            'memory_read_rules' => [
                'section_key' => 'memory_read_rules',
                'title' => 'Reglas de lectura de memoria',
                'type' => 'system',
                'content' => [
                    'read_before_repeat' => 'Antes de repetir una mutación sobre una entidad conocida, consulta agent/memory filtrando por entity_type y entity_id.',
                    'prefer_recent_outcomes' => 'Si existe un outcome reciente equivalente, asume continuidad y valida contra el CRM antes de volver a actuar.',
                    'automatic_deduplication' => 'Los outcomes automáticos idénticos se refrescan en vez de duplicarse para reducir ruido operativo.',
                    'crm_truth_priority' => 'La memoria guía la decisión, pero el estado real del CRM sigue siendo la fuente final de verdad.',
                    'campaign_review_path' => 'Para campañas, combina memoria reciente con el estado vivo de entregas, eventos y cumplimiento antes de reintentar o cancelar.',
                ],
            ],
            'memory_write_rules' => [
                'section_key' => 'memory_write_rules',
                'title' => 'Reglas de escritura de memoria',
                'type' => 'system',
                'content' => [
                    'write_after_meaningful_action' => 'Escribe memoria cuando la acción cambie el estado operativo o deje una decisión relevante para el siguiente turno.',
                    'prefer_short_summaries' => 'Resume en pocas palabras y deja el detalle solo cuando aporte contexto real.',
                    'avoid_duplicates' => 'No dupliques outcomes equivalentes sobre la misma entidad; refresca o resume continuidad.',
                    'never_replace_crm_state' => 'La memoria complementa al CRM pero no sustituye la lectura del estado vivo antes de mutar.',
                    'campaign_traceability' => 'Cuando se cree, despache o cancele una campaña, deja outcome claro sobre audiencia, estado y siguiente revisión operativa.',
                ],
            ],
        ];

        foreach ($editable as $sectionKey => $section) {
            if ($sectionKey === 'tenant_working_rules') {
                $markdown = trim((string) ($section['content_markdown'] ?? ''));
                if ($this->tenantWorkingRulesLooksLikePlaceholder($markdown)) {
                    $section['content_markdown'] = $this->defaultTenantWorkingRules($settings);
                }
            }
            $sections[$sectionKey] = [
                'section_key' => $sectionKey,
                'title' => (string) ($section['title'] ?? $sectionKey),
                'type' => 'editable',
                'content_markdown' => (string) ($section['content_markdown'] ?? ''),
                'content_json' => $section['content_json'] ?? [],
                'updated_at' => (string) ($section['updated_at'] ?? ''),
            ];
        }

        if (!isset($sections['tenant_working_rules'])) {
            $sections['tenant_working_rules'] = [
                'section_key' => 'tenant_working_rules',
                'title' => 'Reglas operativas del tenant',
                'type' => 'editable',
                'content_markdown' => $this->defaultTenantWorkingRules($settings),
                'content_json' => [],
                'updated_at' => '',
            ];
        }

        ksort($sections);
        return $sections;
    }

    private function renderMarkdown(array $sections, array $profile): string
    {
        $lines = [];
        $lines[] = '# Instrucciones Agentic del CRM';
        $lines[] = '';
        $lines[] = '- Perfil: ' . (string) ($profile['name'] ?? '');
        $lines[] = '- Base URL: ' . $this->baseUrl();
        $lines[] = '';
        $lines[] = '## Autenticación';
        $lines[] = '';
        $lines[] = 'Usa exactamente uno de estos headers en cada petición:';
        $lines[] = '';
        $lines[] = '- Authorization: Bearer [API_KEY]';
        $lines[] = '- X-API-Key: [API_KEY]';
        $lines[] = '';
        $lines[] = '## Auditoría';
        $agentName = trim(RequestContext::agentName());
        if ($agentName === '') {
            $agentName = trim((string) ($this->apiKey['agent_name'] ?? $profile['agent_name'] ?? ''));
        }
        $lines[] = '  - `X-Agent-Name: ' . ($agentName !== '' ? $agentName : '<AGENT_NAME>') . '`';
        $lines[] = '  - `X-Correlation-Id: <uuid-opcional>`';
        $lines[] = '';

        foreach ($sections as $sectionKey => $section) {
            $lines[] = '## ' . (string) ($section['title'] ?? $sectionKey);
            $lines[] = '';
            if (($section['type'] ?? '') === 'editable') {
                $markdown = trim((string) ($section['content_markdown'] ?? ''));
                if ($markdown !== '') {
                    $lines[] = $markdown;
                    $lines[] = '';
                }
                $contentJson = $section['content_json'] ?? [];
                if (is_array($contentJson) && $contentJson !== []) {
                    $lines[] = '```json';
                    $lines[] = json_encode($contentJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                    $lines[] = '```';
                    $lines[] = '';
                }
                continue;
            }

            $content = $section['content'] ?? [];
            if ($sectionKey === 'action_catalog') {
                foreach ((array) ($content['actions'] ?? []) as $action) {
                    $lines[] = '- `' . (string) ($action['id'] ?? '') . '`'
                        . ' — ' . (string) ($action['description'] ?? '')
                        . ' | scopes: ' . implode(', ', array_values(array_map('strval', (array) (($action['required_scopes'] ?? $action['required_scopes_any'] ?? [])))))
                        . ' | confirmation: ' . ((bool) ($action['requires_confirmation'] ?? false) ? 'required' : 'not_required');
                }
                $lines[] = '';
                continue;
            }

            if ($sectionKey === 'crm_surface') {
                $modules = (array) ($content['modules_enabled'] ?? []);
                foreach ($modules as $module) {
                    $lines[] = '- módulo `' . (string) ($module['slug'] ?? '') . '`'
                        . ' — ' . (string) ($module['name'] ?? '');
                }
                $lines[] = '';
                continue;
            }

            if ($sectionKey === 'module_navigation') {
                $lines[] = '- catálogo: ' . (string) ($content['module_catalog'] ?? '');
                $lines[] = '- detalle: ' . (string) ($content['module_detail_pattern'] ?? '');
                $lines[] = '- vistas: ' . (string) ($content['module_view_pattern'] ?? '');
                foreach ((array) ($content['rules'] ?? []) as $rule) {
                    $lines[] = '- regla: ' . (string) $rule;
                }
                $lines[] = '';
                continue;
            }

            if ($sectionKey === 'operation_protocols') {
                foreach ((array) ($content['protocols'] ?? []) as $protocol) {
                    $lines[] = '- protocolo `' . (string) ($protocol['id'] ?? '') . '`'
                        . ' — ' . (string) ($protocol['title'] ?? '')
                        . ' | dominios: ' . implode(', ', array_values(array_map('strval', (array) ($protocol['domains'] ?? []))))
                        . ' | acciones: ' . implode(', ', array_values(array_map('strval', (array) ($protocol['applies_to_actions'] ?? []))));
                    foreach ((array) ($protocol['coherence_rules'] ?? []) as $rule) {
                        $lines[] = '  - regla: ' . (string) $rule;
                    }
                }
                $lines[] = '';
                continue;
            }

            foreach ($content as $key => $value) {
                if (is_array($value)) {
                    $lines[] = '- ' . $key . ':';
                    foreach ($value as $itemKey => $itemValue) {
                        $label = is_string($itemKey) ? $itemKey : '-';
                        $rendered = is_scalar($itemValue) || $itemValue === null
                            ? (string) $itemValue
                            : json_encode($itemValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        $lines[] = '  - ' . $label . ': ' . $rendered;
                    }
                } else {
                    $lines[] = '- ' . $key . ': ' . (string) $value;
                }
            }
            $lines[] = '';
        }

        return trim(implode("\n", $lines)) . "\n";
    }

    private function wrapWithMeta(array $payload): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $versionHash = sha1($json);
        return array_merge([
            'version' => 'agent-knowledge:' . $versionHash,
            'etag' => '"' . substr(hash('sha256', $json), 0, 24) . '"',
            'generated_at' => gmdate('c'),
            'agent_name' => RequestContext::agentName(),
        ], $payload);
    }

    private function persistSnapshot(string $kind, array $payload, ?string $markdown): void
    {
        $apiKeyId = (int) ($this->apiKey['id'] ?? 0);
        if ($apiKeyId <= 0) {
            return;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return;
        }
        $versionHash = sha1($json);
        $etag = '"' . substr(hash('sha256', $json), 0, 24) . '"';
        $stmt = $this->pdo->prepare("
            INSERT INTO agent_knowledge_snapshots (
                agent_profile_id,
                api_key_id,
                snapshot_kind,
                version_hash,
                etag,
                payload_json,
                rendered_markdown,
                generated_at,
                expires_at
            ) VALUES (
                :agent_profile_id,
                :api_key_id,
                :snapshot_kind,
                :version_hash,
                :etag,
                :payload_json,
                :rendered_markdown,
                CURRENT_TIMESTAMP,
                :expires_at
            )
        ");
        $stmt->execute([
            ':agent_profile_id' => (int) ($this->profileRegistry->resolveActiveProfile()['id'] ?? 0) > 0 ? (int) $this->profileRegistry->resolveActiveProfile()['id'] : null,
            ':api_key_id' => $apiKeyId,
            ':snapshot_kind' => $kind,
            ':version_hash' => $versionHash,
            ':etag' => $etag,
            ':payload_json' => $json,
            ':rendered_markdown' => $markdown,
            ':expires_at' => date('Y-m-d H:i:s', strtotime('+10 minutes')),
        ]);
    }

    private function loadSettings(array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $params = [];
        $placeholders = [];
        foreach (array_values($keys) as $index => $key) {
            $param = ':key_' . $index;
            $placeholders[] = $param;
            $params[$param] = $key;
        }
        $stmt = $this->pdo->prepare("
            SELECT `key`, `value`
            FROM settings
            WHERE `key` IN (" . implode(', ', $placeholders) . ')
        ');
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $items = [];
        foreach ($rows as $row) {
            $items[(string) ($row['key'] ?? '')] = (string) ($row['value'] ?? '');
        }
        return $items;
    }

    private function upsertSetting(string $key, string $value): void
    {
        $sql = '
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ';
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = '
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':key' => $key,
            ':value' => $value,
        ]);
    }

    private function upsertKnowledgeSection(string $sectionKey, string $title, string $markdown, array $contentJson = []): void
    {
        $json = json_encode($contentJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            $json = '{}';
        }

        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $this->pdo->prepare("
                INSERT INTO agent_knowledge_sections (
                    section_key,
                    title,
                    content_markdown,
                    content_json,
                    sort_order,
                    is_active,
                    updated_at
                ) VALUES (
                    :section_key,
                    :title,
                    :content_markdown,
                    :content_json,
                    100,
                    1,
                    CURRENT_TIMESTAMP
                )
                ON CONFLICT(section_key) DO UPDATE SET
                    title = excluded.title,
                    content_markdown = excluded.content_markdown,
                    content_json = excluded.content_json,
                    is_active = 1,
                    updated_at = CURRENT_TIMESTAMP
            ");
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO agent_knowledge_sections (
                    section_key,
                    title,
                    content_markdown,
                    content_json,
                    sort_order,
                    is_active,
                    updated_at
                ) VALUES (
                    :section_key,
                    :title,
                    :content_markdown,
                    :content_json,
                    100,
                    1,
                    CURRENT_TIMESTAMP
                )
                ON DUPLICATE KEY UPDATE
                    title = VALUES(title),
                    content_markdown = VALUES(content_markdown),
                    content_json = VALUES(content_json),
                    is_active = 1,
                    updated_at = CURRENT_TIMESTAMP
            ");
        }

        $stmt->execute([
            ':section_key' => $sectionKey,
            ':title' => $title,
            ':content_markdown' => trim($markdown),
            ':content_json' => $json,
        ]);
    }

    private function defaultTenantWorkingRules(array $settings): string
    {
        $businessName = $this->resolveBusinessName($settings);
        $timezone = $this->effectiveTenantTimezone($settings);
        $country = trim((string) ($settings['business_country'] ?? ''));
        $phone = trim((string) ($settings['business_phone'] ?? ''));
        $email = trim((string) ($settings['business_email'] ?? ''));

        $lines = [
            'Opera sobre el tenant `' . $businessName . '` usando el CRM como fuente de verdad.',
            'Antes de mutar, revisa el estado vivo del CRM y la memoria remota reciente de la entidad afectada.',
            'No repitas respuestas, tickets, correos ni seguimientos si la memoria ya muestra un outcome reciente equivalente.',
            'No envíes campañas ni comunicaciones masivas si el CRM marca bajas, bloqueos, rebotes duros o consentimiento no concedido.',
            'Cuando una orden implique comunicar algo al cliente, deja trazabilidad suficiente en CRM o memoria remota según el protocolo operativo de la zona.',
        ];

        if ($timezone !== '') {
            $lines[] = 'Usa la zona horaria `' . $timezone . '` para interpretar fechas, vencimientos y seguimientos.';
        }
        if ($country !== '') {
            $lines[] = 'Asume país operativo principal: `' . $country . '`.';
        }
        if ($phone !== '' || $email !== '') {
            $contactParts = array_values(array_filter([$phone !== '' ? 'teléfono `' . $phone . '`' : '', $email !== '' ? 'email `' . $email . '`' : '']));
            $lines[] = 'Cuando falten datos de contacto del negocio, toma como referencia ' . implode(' y ', $contactParts) . '.';
        }

        $lines[] = 'Si una acción afecta al cliente, deja memoria corta y accionable para evitar duplicidades en futuros turnos.';

        return implode("\n", array_map(static fn(string $line): string => '- ' . $line, $lines)) . "\n";
    }

    private function effectiveTenantTimezone(array $settings): string
    {
        $timezone = trim((string) ($settings['timezone'] ?? ''));
        $country = mb_strtolower(trim((string) ($settings['business_country'] ?? '')), 'UTF-8');
        if ($timezone === '' || ($timezone === 'UTC' && in_array($country, ['españa', 'espana', 'spain'], true))) {
            return 'Europe/Madrid';
        }

        return $timezone !== '' ? $timezone : 'Europe/Madrid';
    }

    private function tenantWorkingRulesLooksLikePlaceholder(string $rules): bool
    {
        $rules = trim($rules);
        if ($rules === '') {
            return true;
        }

        $normalized = mb_strtolower($rules, 'UTF-8');
        $placeholderMarkers = [
            'este bloque debe adaptarse por cliente',
            'pendiente de personalizar',
            'placeholder',
            'todo tenant rules',
        ];
        foreach ($placeholderMarkers as $marker) {
            if (str_contains($normalized, $marker)) {
                return true;
            }
        }

        if (mb_strlen($rules, 'UTF-8') < 200) {
            return true;
        }

        return false;
    }

    private function resolveBusinessName(array $settings): string
    {
        $name = trim((string) ($settings['business_name'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        if (defined('APP_NAME') && is_string(APP_NAME) && trim(APP_NAME) !== '') {
            return trim(APP_NAME);
        }
        return 'CRM';
    }

    private function baseUrl(): string
    {
        return app_agent_api_base_url($this->pdo) ?? 'https://localhost/api/v1';
    }

    private function effectiveScopes(): array
    {
        $scopes = is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [];
        sort($scopes);
        return array_values(array_map('strval', $scopes));
    }

    private function listEnabledModules(): array
    {
        $items = [];
        try {
            $manager = GestorModulos::compartido($this->pdo, $this->rootPath);
            foreach ($manager->obtenerModulos() as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if (!($row['enabled'] ?? false) || !($row['installed'] ?? false)) {
                    continue;
                }
                $items[] = [
                    'slug' => (string) ($row['slug'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    'is_core' => (bool) ($row['is_core'] ?? false),
                ];
            }
        } catch (\Throwable) {
            return [];
        }
        return $items;
    }

    private function decorateActions(array $actions, array $profile): array
    {
        return array_values(array_map(function (array $action) use ($profile): array {
            $actionId = (string) ($action['id'] ?? '');
            $action['requires_confirmation'] = $this->profileRegistry->actionRequiresConfirmation($profile, $actionId);
            $action['confirmation_aliases'] = $this->profileRegistry->actionConfirmationAliases($actionId);
            return $action;
        }, $actions));
    }
}
