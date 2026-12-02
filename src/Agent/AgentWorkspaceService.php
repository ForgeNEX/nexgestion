<?php
declare(strict_types=1);

namespace App\Agent;

use App\Application\Service\CalendarService;
use App\Application\Service\BookingService;
use App\Application\Service\ClientService;
use App\Application\Service\CommercialDocumentService;
use App\Application\Service\OutboundEmailService;
use App\Application\Service\ProspectService;
use App\Application\Service\TicketService;
use App\Search\SearchService;
use PDO;

class AgentWorkspaceService
{
    private const CORE_SURFACES = [
        [
            'area_key' => 'dashboard',
            'title' => 'Dashboard',
            'description' => 'Resumen operativo global del CRM.',
            'ui_url' => '/admin.php?view=dashboard',
            'api_collection_url' => '/api/v1/dashboard',
            'entity_types' => ['dashboard'],
            'search_domains' => [],
            'common_actions' => [],
        ],
        [
            'area_key' => 'clients',
            'title' => 'Clientes',
            'description' => 'Gestión de clientes, notas, tags e interacciones.',
            'ui_url' => '/router.php?view=clientes',
            'api_collection_url' => '/api/v1/clients',
            'api_detail_pattern' => '/api/v1/clients/{id}',
            'entity_types' => ['client'],
            'search_domains' => ['clients'],
            'common_actions' => ['create_client', 'log_interaction'],
        ],
        [
            'area_key' => 'prospects',
            'title' => 'Prospectos',
            'description' => 'Seguimiento comercial y conversión a cliente.',
            'ui_url' => '/router.php?view=prospectos',
            'api_collection_url' => '/api/v1/prospects',
            'api_detail_pattern' => '/api/v1/prospects/{id}',
            'entity_types' => ['prospect'],
            'search_domains' => ['prospects'],
            'common_actions' => ['create_prospect', 'move_prospect_stage', 'convert_prospect', 'log_interaction'],
        ],
        [
            'area_key' => 'tickets',
            'title' => 'Tickets',
            'description' => 'Soporte y seguimiento de tickets.',
            'ui_url' => '/admin.php?view=tickets',
            'api_collection_url' => '/api/v1/tickets',
            'api_detail_pattern' => '/api/v1/tickets/{id}',
            'entity_types' => ['ticket'],
            'search_domains' => ['tickets'],
            'common_actions' => ['reply_ticket', 'close_ticket', 'reopen_ticket'],
        ],
        [
            'area_key' => 'corechat',
            'title' => 'CoreChat',
            'description' => 'Canales y topics colaborativos para leer, resumir y publicar mensajes.',
            'ui_url' => '/admin.php?view=corechat',
            'api_collection_url' => '/api/v1/agent/corechat/bootstrap',
            'api_detail_pattern' => '/api/v1/agent/corechat/topics/{id}',
            'entity_types' => ['chat_topic', 'chat_message'],
            'search_domains' => [],
            'common_actions' => ['summarize_corechat_topic', 'post_corechat_message', 'post_corechat_topic_summary'],
        ],
        [
            'area_key' => 'tasks',
            'title' => 'Tareas',
            'description' => 'Planificación operativa, subtareas e hilos.',
            'ui_url' => '/router.php?view=tareas',
            'api_collection_url' => '/api/v1/tasks',
            'api_detail_pattern' => '/api/v1/tasks/{id}',
            'entity_types' => ['task'],
            'search_domains' => ['tasks'],
            'common_actions' => ['create_task'],
        ],
        [
            'area_key' => 'notes',
            'title' => 'Notas',
            'description' => 'Notas core compartidas con contexto cliente/prospecto/tarea.',
            'ui_url' => '/router.php?view=notas',
            'api_collection_url' => '/api/v1/notes',
            'api_detail_pattern' => '/api/v1/notes/{id}',
            'entity_types' => ['note'],
            'search_domains' => ['notes'],
            'common_actions' => ['create_note'],
        ],
        [
            'area_key' => 'calendar',
            'title' => 'Calendario',
            'description' => 'Eventos, agenda y previews rápidos.',
            'ui_url' => '/router.php?view=calendario',
            'api_collection_url' => '/api/v1/calendar/events',
            'api_detail_pattern' => '/api/v1/calendar/events/{id}',
            'entity_types' => ['calendar_event'],
            'search_domains' => ['calendar_events'],
            'common_actions' => ['create_calendar_event', 'invite_event_participants'],
        ],
        [
            'area_key' => 'bookings',
            'title' => 'Reservas',
            'description' => 'Reservas y agenda comercial/servicios.',
            'ui_url' => '/router.php?view=reservas',
            'api_collection_url' => '/api/v1/booking/appointments',
            'api_detail_pattern' => '/api/v1/booking/appointments/{id}',
            'entity_types' => ['booking_appointment', 'booking_reservation'],
            'search_domains' => ['booking_appointments', 'booking_reservations'],
            'common_actions' => ['list_booking_appointments', 'read_booking_appointment', 'create_booking_appointment', 'update_booking_appointment', 'delete_booking_appointment', 'update_booking_appointment_status', 'move_booking_appointment', 'resize_booking_appointment'],
        ],
        [
            'area_key' => 'commercial_documents',
            'title' => 'Propuestas y presupuestos',
            'description' => 'Gestión comercial de propuestas, presupuestos y su envío.',
            'ui_url' => '/router.php?view=propuestas_presupuestos',
            'api_collection_url' => '/api/v1/commercial-documents',
            'api_detail_pattern' => '/api/v1/commercial-documents/{type}/{id}',
            'entity_types' => ['proposal', 'budget', 'email_log'],
            'search_domains' => ['commercial_documents'],
            'common_actions' => ['create_proposal', 'create_budget', 'convert_proposal_to_budget', 'update_commercial_document_status', 'send_commercial_document', 'send_email'],
        ],
        [
            'area_key' => 'messages',
            'title' => 'Mensajes y campañas',
            'description' => 'Campañas email, trazabilidad de entregas y cumplimiento de comunicaciones.',
            'ui_url' => '/router.php?view=mensajes',
            'api_collection_url' => '/api/v1/campaigns',
            'api_detail_pattern' => '/api/v1/campaigns/{id}',
            'entity_types' => ['email_campaign', 'email_log'],
            'search_domains' => ['email_campaigns'],
            'common_actions' => ['list_campaigns', 'read_campaign', 'create_campaign', 'dispatch_campaign', 'pause_campaign', 'resume_campaign', 'cancel_campaign', 'read_campaign_deliveries', 'read_campaign_events'],
        ],
        [
            'area_key' => 'staff',
            'title' => 'Staff y usuarios',
            'description' => 'Usuarios internos, grupos y operación administrativa.',
            'ui_url' => '/admin.php?view=configuracion&section=usuarios',
            'api_collection_url' => '/api/v1/staff/users',
            'api_detail_pattern' => '/api/v1/staff/users/{id}',
            'entity_types' => ['user'],
            'search_domains' => ['users'],
            'common_actions' => [],
        ],
        [
            'area_key' => 'agent_config',
            'title' => 'Agentes IA',
            'description' => 'Perfiles, conocimiento, preview y actividad agentic.',
            'ui_url' => '/admin.php?view=configuracion&section=configuracion_agentes',
            'api_collection_url' => '/api/v1/agent/runtime-profile',
            'entity_types' => ['agent_profile', 'agent_knowledge'],
            'search_domains' => [],
            'common_actions' => [],
        ],
    ];

    public function __construct(
        private PDO $pdo,
        private array $apiKey,
        private string $rootPath
    ) {
    }

    public function workspaceMap(): array
    {
        $manifestRegistry = new AgentManifestRegistry($this->pdo, $this->rootPath);
        $profileRegistry = new AgentProfileRegistry($this->pdo, $this->apiKey);
        $profile = $profileRegistry->resolveActiveProfile();
        $actions = $manifestRegistry->listActions($this->effectiveScopes());
        $actionMap = [];
        foreach ($actions as $action) {
            $actionId = (string) ($action['id'] ?? '');
            if ($actionId === '') {
                continue;
            }
            $actionMap[$actionId] = [
                'id' => $actionId,
                'title' => (string) ($action['title'] ?? ''),
                'enabled_for_key' => (bool) ($action['enabled_for_key'] ?? false),
                'requires_confirmation' => $profileRegistry->actionRequiresConfirmation($profile, $actionId),
            ];
        }

        $surfaces = [];
        foreach (self::CORE_SURFACES as $surface) {
            $commonActions = [];
            foreach ((array) ($surface['common_actions'] ?? []) as $actionId) {
                if (isset($actionMap[$actionId])) {
                    $commonActions[] = $actionMap[$actionId];
                }
            }
            $surface['common_actions'] = $commonActions;
            $surface['absolute_ui_url'] = $this->absoluteUrl((string) ($surface['ui_url'] ?? ''));
            $surface['absolute_api_collection_url'] = $this->absoluteUrl((string) ($surface['api_collection_url'] ?? ''));
            if (!empty($surface['api_detail_pattern'])) {
                $surface['absolute_api_detail_pattern'] = $this->absoluteUrl((string) $surface['api_detail_pattern']);
            }
            $surfaces[] = $surface;
        }

        $modules = [];
        foreach ($manifestRegistry->listModuleManifests() as $module) {
            $modules[] = $this->decorateModuleManifest($module, false);
        }

        return [
            'tenant' => [
                'base_url' => $this->baseUrl(),
            ],
            'api_key' => [
                'id' => (int) ($this->apiKey['id'] ?? 0),
                'name' => (string) ($this->apiKey['name'] ?? ''),
                'scopes' => $this->effectiveScopes(),
            ],
            'agent_profile' => [
                'slug' => (string) ($profile['slug'] ?? ''),
                'name' => (string) ($profile['name'] ?? ''),
            ],
            'core_surfaces' => $surfaces,
            'operation_protocols' => AgentOperationProtocolRegistry::compactList(),
            'search_domains' => $this->searchDomains(),
            'modules' => $modules,
            'navigation_rules' => [
                'preferred_flow' => [
                    '1. consulta workspace para ubicar superficies y módulos',
                    '2. usa agent/search para localizar entidades por texto libre',
                    '3. abre agent/entities/{entity_type}/{id} para cargar contexto operativo antes de mutar',
                    '4. revisa operation_protocols para entender la trazabilidad esperada en cada zona',
                    '5. ejecuta agent/actions solo cuando ya conoces la entidad y el objetivo',
                ],
                'single_access_model' => 'agent:read permite descubrir y navegar el CRM desde la Agent API; campañas usa campaigns:read y campaigns:write para operar mensajes, entregas y eventos; CoreChat usa corechat:read, corechat:write y corechat:admin con compatibilidad temporal hacia agent:memory:write para claves antiguas; las mutaciones siguen gobernadas por scopes write y políticas de confirmación del perfil.',
            ],
        ];
    }

    public function moduleCatalog(): array
    {
        $manifestRegistry = new AgentManifestRegistry($this->pdo, $this->rootPath);
        $modules = array_values(array_map(
            fn(array $module): array => $this->decorateModuleManifest($module, false),
            $manifestRegistry->listModuleManifests()
        ));

        return [
            'count' => count($modules),
            'items' => $modules,
            'navigation_notes' => [
                'read_only' => 'Estos endpoints exponen descubrimiento y navegación de módulos, no mutaciones genéricas.',
                'mutations_require_contract' => 'Si un módulo no declara acciones agentic explícitas, la IA debe limitarse a descubrir vistas, mounts y contratos legibles.',
            ],
        ];
    }

    public function moduleContext(string $moduleSlug): ?array
    {
        $manifestRegistry = new AgentManifestRegistry($this->pdo, $this->rootPath);
        $module = $manifestRegistry->getModuleManifest($moduleSlug);
        if (!is_array($module)) {
            return null;
        }

        return $this->decorateModuleManifest($module, true);
    }

    public function moduleViewContext(string $moduleSlug, string $viewId): ?array
    {
        $manifestRegistry = new AgentManifestRegistry($this->pdo, $this->rootPath);
        $module = $manifestRegistry->getModuleManifest($moduleSlug);
        $view = $manifestRegistry->getModuleView($moduleSlug, $viewId);
        if (!is_array($module) || !is_array($view)) {
            return null;
        }

        $decoratedModule = $this->decorateModuleManifest($module, true);
        $viewId = (string) ($view['id'] ?? '');
        $uiUrl = '/router.php?view=' . rawurlencode($viewId);
        $actions = array_values(array_filter(
            (array) (($decoratedModule['actions'] ?? [])),
            static fn(array $action): bool => strtolower(trim((string) ($action['view'] ?? ''))) === strtolower(trim($viewId))
        ));

        return [
            'module' => [
                'slug' => (string) ($decoratedModule['slug'] ?? ''),
                'name' => (string) ($decoratedModule['name'] ?? ''),
                'version' => (string) ($decoratedModule['version'] ?? ''),
                'agent_ready' => (bool) ($decoratedModule['agent_ready'] ?? false),
            ],
            'view' => [
                'id' => $viewId,
                'title' => (string) ($view['title'] ?? $viewId),
                'menu' => (bool) ($view['menu'] ?? false),
                'order' => (int) ($view['order'] ?? 999),
                'permissions' => array_values(array_map('strval', (array) ($view['permissions'] ?? []))),
                'ui_url' => $uiUrl,
                'absolute_ui_url' => $this->absoluteUrl($uiUrl),
                'canonical_url' => '/api/v1/agent/modules/' . rawurlencode((string) ($decoratedModule['slug'] ?? '')) . '/views/' . rawurlencode($viewId),
                'absolute_canonical_url' => $this->absoluteUrl('/api/v1/agent/modules/' . rawurlencode((string) ($decoratedModule['slug'] ?? '')) . '/views/' . rawurlencode($viewId)),
            ],
            'actions' => $actions,
            'mounts' => array_values(array_filter(
                (array) (($decoratedModule['mounts'] ?? [])),
                static fn(array $mount): bool => trim((string) ($mount['view_id'] ?? '')) === $viewId
            )),
            'notes' => [
                'read_only_navigation' => 'La vista queda expuesta para navegación agentic. Para mutarla, el módulo debe declarar acciones agentic o endpoints read/write propios.',
            ],
        ];
    }

    public function moduleRecords(string $moduleSlug, string $model, array $filters = [], int $limit = 25): ?array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        $model = strtolower(trim($model));
        if ($moduleSlug === '' || $model === '') {
            return null;
        }

        return match ($moduleSlug . ':' . $model) {
            'servicios_recurrentes:recurrent_service' => $this->serviciosRecurrentesRecords($filters, $limit),
            default => null,
        };
    }

    public function moduleRecord(string $moduleSlug, string $model, int $id): ?array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        $model = strtolower(trim($model));
        if ($moduleSlug === '' || $model === '' || $id <= 0) {
            return null;
        }

        return match ($moduleSlug . ':' . $model) {
            'servicios_recurrentes:recurrent_service' => $this->serviciosRecurrentesRecord($id),
            default => null,
        };
    }

    public function entityContext(string $entityType, int $entityId): ?array
    {
        $entityType = $this->normalizeEntityType($entityType);
        if ($entityId <= 0 || $entityType === '') {
            return null;
        }

        $context = match ($entityType) {
            'client' => $this->buildClientContext($entityId),
            'prospect' => $this->buildProspectContext($entityId),
            'ticket' => $this->buildTicketContext($entityId),
            'chat_topic' => $this->buildCoreChatTopicContext($entityId),
            'task' => $this->buildTaskContext($entityId),
            'note' => $this->buildNoteContext($entityId),
            'calendar_event' => $this->buildCalendarEventContext($entityId),
            'booking_appointment', 'booking_reservation' => $this->buildBookingAppointmentContext($entityId),
            'proposal', 'budget' => $this->buildCommercialDocumentContext($entityType, $entityId),
            'email_log' => $this->buildEmailLogContext($entityId),
            default => null,
        };

        if (!is_array($context)) {
            return null;
        }

        $context['related_collections'] = $this->relatedCollectionsFor($entityType);
        $context['recent_memory'] = $this->memoryService()->list([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'limit' => 5,
        ]);

        return $context;
    }

    public function relatedCollection(string $entityType, int $entityId, string $collection, int $limit = 20): ?array
    {
        $entityType = $this->normalizeEntityType($entityType);
        $collection = strtolower(trim($collection));
        $limit = max(1, min(50, $limit));
        if ($entityId <= 0 || $entityType === '' || $collection === '') {
            return null;
        }

        $payload = match ($entityType) {
            'client' => $this->clientRelatedCollection($entityId, $collection, $limit),
            'prospect' => $this->prospectRelatedCollection($entityId, $collection, $limit),
            'ticket' => $this->ticketRelatedCollection($entityId, $collection, $limit),
            'chat_topic' => $this->coreChatTopicRelatedCollection($entityId, $collection, $limit),
            'task' => $this->taskRelatedCollection($entityId, $collection, $limit),
            'note' => $this->noteRelatedCollection($entityId, $collection, $limit),
            'calendar_event' => $this->calendarEventRelatedCollection($entityId, $collection, $limit),
            'booking_appointment', 'booking_reservation' => $this->bookingAppointmentRelatedCollection($entityId, $collection, $limit),
            'proposal', 'budget' => $this->commercialDocumentRelatedCollection($entityType, $entityId, $collection, $limit),
            default => null,
        };

        if (!is_array($payload)) {
            return null;
        }

        $items = $this->normalizeRelatedItems($entityType, $entityId, $collection, (array) ($payload['items'] ?? []));
        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $meta['item_contract'] = [
            'fields' => ['entity_type', 'entity_id', 'title', 'subtitle', 'status', 'updated_at', 'canonical_url', 'preview_url', 'ui_visible_in', 'navigation_target', 'raw'],
            'notes' => [
                'canonical_url y preview_url pueden ser null cuando el item no es una entidad canónica sino un fragmento operativo.',
                'navigation_target indica la entidad o superficie que conviene abrir para seguir navegando desde ese item.',
            ],
        ];

        return [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'collection' => $collection,
            'count' => count($items),
            'items' => $items,
            'meta' => $meta,
        ];
    }

    public function search(string $query, array $domains = [], int $limit = 10): array
    {
        $query = trim($query);
        if ($query === '') {
            return [
                'query' => '',
                'results' => [],
                'count' => 0,
            ];
        }

        $limit = max(1, min(50, $limit));
        $search = new SearchService($this->pdo, DB_DRIVER);
        $domainMap = $this->domainSearchMap($search);
        $domains = $domains === [] ? array_keys($domainMap) : array_values(array_intersect(array_keys($domainMap), $domains));

        $results = [];
        foreach ($domains as $domain) {
            $rows = $domainMap[$domain]['callback']($query, $limit);
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $results[] = $this->normalizeSearchResult($domain, $row);
            }
        }

        usort($results, static function (array $a, array $b): int {
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });

        return [
            'query' => $query,
            'domains' => $domains,
            'results' => array_slice($results, 0, $limit),
            'count' => min(count($results), $limit),
        ];
    }

    private function domainSearchMap(SearchService $search): array
    {
        return [
            'clients' => ['callback' => fn(string $q, int $limit): array => $search->searchClients($q, $limit)],
            'prospects' => ['callback' => fn(string $q, int $limit): array => $search->searchProspects($q, $limit)],
            'users' => ['callback' => fn(string $q, int $limit): array => $search->searchUsers($q, $limit)],
            'tasks' => ['callback' => fn(string $q, int $limit): array => $search->searchTasks($q, $limit)],
            'notes' => ['callback' => fn(string $q, int $limit): array => $search->searchNotes($q, $limit)],
            'calendar_events' => ['callback' => fn(string $q, int $limit): array => $search->searchCalendarEvents($q, $limit)],
            'tickets' => ['callback' => fn(string $q, int $limit): array => $search->searchTickets($q, $limit)],
            'media' => ['callback' => fn(string $q, int $limit): array => $search->searchMedia($q, $limit)],
            'intranet_posts' => ['callback' => fn(string $q, int $limit): array => $search->searchIntranetPosts($q, $limit)],
            'whiteboards' => ['callback' => fn(string $q, int $limit): array => $search->searchWhiteboards($q, $limit)],
            'commercial_documents' => ['callback' => fn(string $q, int $limit): array => $search->searchCommercialDocuments($q, $limit)],
            'email_campaigns' => ['callback' => fn(string $q, int $limit): array => $search->searchEmailCampaigns($q, $limit)],
            'booking_appointments' => ['callback' => fn(string $q, int $limit): array => $search->searchBookingReservations($q, $limit)],
            'booking_reservations' => ['callback' => fn(string $q, int $limit): array => $search->searchBookingReservations($q, $limit)],
        ];
    }

    private function normalizeSearchResult(string $domain, array $row): array
    {
        $id = max(0, (int) ($row['id'] ?? 0));
        $entityType = $this->entityTypeForDomain($domain, $row);
        $title = $this->resultTitle($domain, $row);
        $subtitle = $this->resultSubtitle($domain, $row);
        $updatedAt = (string) ($row['updated_at'] ?? $row['created_at'] ?? $row['start_at'] ?? $row['starts_at'] ?? $row['published_at'] ?? '');

        return [
            'domain' => $domain,
            'entity_type' => $entityType,
            'entity_id' => $id,
            'title' => $title,
            'subtitle' => $subtitle,
            'status' => (string) ($row['status'] ?? ''),
            'updated_at' => $updatedAt,
            'canonical_url' => $this->canonicalUrl($entityType, $id, $row),
            'preview_url' => $this->previewUrl($entityType, $id, $row),
            'ui_visible_in' => $this->uiVisibleIn($entityType, $domain),
            'raw' => $row,
        ];
    }

    private function entityTypeForDomain(string $domain, array $row): string
    {
        return match ($domain) {
            'clients' => 'client',
            'prospects' => 'prospect',
            'users' => 'user',
            'tasks' => 'task',
            'notes' => 'note',
            'calendar_events' => 'calendar_event',
            'tickets' => 'ticket',
            'media' => 'media',
            'intranet_posts' => 'intranet_post',
            'whiteboards' => 'whiteboard',
            'commercial_documents' => (string) ($row['document_type'] ?? 'commercial_document'),
            'email_campaigns' => 'email_campaign',
            'booking_appointments', 'booking_reservations' => 'booking_appointment',
            default => $domain,
        };
    }

    private function resultTitle(string $domain, array $row): string
    {
        return match ($domain) {
            'clients', 'prospects', 'users' => (string) ($row['name'] ?? ('#' . (int) ($row['id'] ?? 0))),
            'tasks', 'notes', 'calendar_events', 'tickets', 'whiteboards', 'booking_appointments', 'booking_reservations' => (string) ($row['title'] ?? $row['subject'] ?? ('#' . (int) ($row['id'] ?? 0))),
            'media' => (string) ($row['original_name'] ?? $row['filename'] ?? ('#' . (int) ($row['id'] ?? 0))),
            'intranet_posts' => (string) ($row['title'] ?? ('#' . (int) ($row['id'] ?? 0))),
            'commercial_documents' => (string) ($row['title'] ?? ($row['document_type'] ?? 'Documento') . ' #' . (int) ($row['id'] ?? 0)),
            'email_campaigns' => (string) ($row['subject'] ?? ('#' . (int) ($row['id'] ?? 0))),
            default => (string) ($row['title'] ?? $row['name'] ?? ('#' . (int) ($row['id'] ?? 0))),
        };
    }

    private function resultSubtitle(string $domain, array $row): string
    {
        return match ($domain) {
            'clients' => trim(implode(' | ', array_filter([
                (string) ($row['email'] ?? ''),
                (string) ($row['phone'] ?? ''),
                (string) ($row['lifecycle_stage'] ?? ''),
            ]))),
            'prospects' => trim(implode(' | ', array_filter([
                (string) ($row['email'] ?? ''),
                (string) ($row['phone'] ?? ''),
                (string) ($row['status'] ?? ''),
            ]))),
            'users' => trim(implode(' | ', array_filter([
                (string) ($row['email'] ?? ''),
                (string) ($row['group_name'] ?? ''),
            ]))),
            'tasks' => trim(implode(' | ', array_filter([
                (string) ($row['status'] ?? ''),
                (string) ($row['priority'] ?? ''),
                (string) ($row['due_at'] ?? ''),
            ]))),
            'notes' => trim(implode(' | ', array_filter([
                (string) ($row['category'] ?? ''),
                (string) ($row['created_at'] ?? ''),
            ]))),
            'calendar_events' => trim(implode(' | ', array_filter([
                (string) ($row['event_type'] ?? ''),
                (string) ($row['start_at'] ?? ''),
                (string) ($row['client_name'] ?? $row['prospect_name'] ?? ''),
            ]))),
            'tickets' => trim(implode(' | ', array_filter([
                (string) ($row['status'] ?? ''),
                (string) ($row['priority'] ?? ''),
                (string) ($row['updated_at'] ?? ''),
            ]))),
            'commercial_documents' => trim(implode(' | ', array_filter([
                (string) ($row['document_type'] ?? ''),
                (string) ($row['status'] ?? ''),
                (string) ($row['client_name'] ?? $row['prospect_name'] ?? ''),
            ]))),
            'email_campaigns' => trim(implode(' | ', array_filter([
                (string) ($row['status'] ?? ''),
                (string) ($row['scheduled_at'] ?? ''),
            ]))),
            'booking_appointments', 'booking_reservations' => trim(implode(' | ', array_filter([
                (string) ($row['status'] ?? ''),
                (string) ($row['starts_at'] ?? ''),
                (string) ($row['guest_name'] ?? ''),
            ]))),
            default => trim((string) ($row['description'] ?? $row['excerpt'] ?? '')),
        };
    }

    private function canonicalUrl(string $entityType, int $entityId, array $row): ?string
    {
        if ($entityId <= 0) {
            return null;
        }

        return match ($entityType) {
            'client' => '/api/v1/clients/' . $entityId,
            'prospect' => '/api/v1/prospects/' . $entityId,
            'task' => '/api/v1/tasks/' . $entityId,
            'note' => '/api/v1/notes/' . $entityId,
            'calendar_event' => '/api/v1/calendar/events/' . $entityId,
            'ticket' => '/api/v1/tickets/' . $entityId,
            'chat_topic' => '/api/v1/agent/corechat/topics/' . $entityId,
            'booking_appointment', 'booking_reservation' => '/api/v1/booking/appointments/' . $entityId,
            'proposal', 'budget', 'commercial_document' => '/api/v1/commercial-documents/' . $entityType . '/' . $entityId,
            'email_log' => '/api/v1/emails/logs/' . $entityId,
            default => isset($row['_entity']) && $row['_entity'] === 'client' ? '/api/v1/clients/' . $entityId : null,
        };
    }

    private function previewUrl(string $entityType, int $entityId, array $row): ?string
    {
        if ($entityId <= 0) {
            return null;
        }

        return match ($entityType) {
            'client' => '/router.php?view=clientes&modo=detalle&id=' . $entityId,
            'prospect' => '/router.php?view=calendario&action=preview_prospect&id=' . $entityId,
            'task' => '/router.php?view=calendario&action=preview_task&id=' . $entityId,
            'note' => '/router.php?view=calendario&action=preview_note&id=' . $entityId,
            'calendar_event' => '/router.php?view=calendario&action=preview_event&id=' . $entityId,
            'ticket' => '/admin.php?view=tickets',
            'chat_topic' => '/admin.php?view=corechat',
            'user' => '/admin.php?view=configuracion&section=usuarios',
            'whiteboard' => '/router.php?view=whiteboards',
            'intranet_post' => '/admin.php?view=intranet',
            'email_campaign' => '/router.php?view=mensajes',
            'booking_appointment', 'booking_reservation' => '/router.php?view=reservas',
            'proposal', 'budget', 'commercial_document' => '/router.php?view=propuestas_presupuestos',
            'email_log' => '/router.php?view=propuestas_presupuestos',
            'media' => '/router.php?view=media',
            default => null,
        };
    }

    private function uiVisibleIn(string $entityType, string $domain): array
    {
        return match ($entityType) {
            'client' => ['clientes'],
            'prospect' => ['prospectos'],
            'task' => ['tareas', 'calendario'],
            'note' => ['notas', 'calendario'],
            'calendar_event' => ['calendario'],
            'ticket' => ['tickets'],
            'chat_topic', 'chat_message' => ['corechat'],
            'user' => ['usuarios', 'configuracion'],
            'whiteboard' => ['whiteboards'],
            'intranet_post' => ['intranet'],
            'email_campaign' => ['mensajes', 'clientes', 'prospectos'],
            'booking_appointment', 'booking_reservation' => ['reservas'],
            'proposal', 'budget', 'commercial_document' => ['propuestas_presupuestos'],
            'email_log' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
            'media' => ['media'],
            default => [$domain],
        };
    }

    private function searchDomains(): array
    {
        return [
            ['id' => 'clients', 'title' => 'Clientes', 'entity_types' => ['client']],
            ['id' => 'prospects', 'title' => 'Prospectos', 'entity_types' => ['prospect']],
            ['id' => 'users', 'title' => 'Usuarios', 'entity_types' => ['user']],
            ['id' => 'tasks', 'title' => 'Tareas', 'entity_types' => ['task']],
            ['id' => 'notes', 'title' => 'Notas', 'entity_types' => ['note']],
            ['id' => 'calendar_events', 'title' => 'Eventos de calendario', 'entity_types' => ['calendar_event']],
            ['id' => 'tickets', 'title' => 'Tickets', 'entity_types' => ['ticket']],
            ['id' => 'media', 'title' => 'Media', 'entity_types' => ['media']],
            ['id' => 'intranet_posts', 'title' => 'Intranet', 'entity_types' => ['intranet_post']],
            ['id' => 'whiteboards', 'title' => 'Whiteboards', 'entity_types' => ['whiteboard']],
            ['id' => 'commercial_documents', 'title' => 'Propuestas y presupuestos', 'entity_types' => ['proposal', 'budget']],
            ['id' => 'email_campaigns', 'title' => 'Campañas email', 'entity_types' => ['email_campaign']],
            ['id' => 'booking_appointments', 'title' => 'Reservas', 'entity_types' => ['booking_appointment']],
        ];
    }

    private function relatedCollectionsFor(string $entityType): array
    {
        return match ($entityType) {
            'client' => ['notes', 'interactions', 'tasks', 'tickets', 'staff_assignments', 'commercial_documents', 'email_logs'],
            'prospect' => ['interactions', 'labels', 'tasks', 'notes', 'commercial_documents', 'email_logs'],
            'ticket' => ['messages', 'tags'],
            'chat_topic' => ['messages'],
            'task' => ['subtasks', 'thread_messages', 'assignees', 'labels'],
            'note' => ['tags', 'media'],
            'calendar_event' => ['invitees', 'participants'],
            'proposal' => ['items', 'email_logs', 'converted_budget'],
            'budget' => ['items', 'email_logs', 'source_proposal'],
            'email_campaign' => ['deliveries', 'events'],
            'email_log' => [],
            'booking_appointment', 'booking_reservation' => ['messages'],
            default => [],
        };
    }

    private function normalizeRelatedItems(string $parentEntityType, int $parentEntityId, string $collection, array $items): array
    {
        $normalized = [];
        foreach ($items as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = $this->normalizeRelatedItem($parentEntityType, $parentEntityId, $collection, $row);
            if (is_array($item)) {
                $normalized[] = $item;
            }
        }
        return $normalized;
    }

    private function normalizeRelatedItem(string $parentEntityType, int $parentEntityId, string $collection, array $row): ?array
    {
        return match ($parentEntityType . ':' . $collection) {
            'client:tasks' => $this->buildRelatedEntityItem('task', (int) ($row['id'] ?? 0), (string) ($row['title'] ?? ''), $this->joinParts([
                (string) ($row['status'] ?? ''),
                (string) ($row['priority'] ?? ''),
                (string) ($row['due_at'] ?? ''),
            ]), (string) ($row['status'] ?? ''), (string) ($row['updated_at'] ?? ''), $row, 'tasks'),
            'client:tickets' => $this->buildRelatedEntityItem('ticket', (int) ($row['id'] ?? 0), (string) ($row['subject'] ?? ''), $this->joinParts([
                (string) ($row['status'] ?? ''),
                (string) ($row['priority'] ?? ''),
                (string) ($row['department'] ?? ''),
            ]), (string) ($row['status'] ?? ''), (string) ($row['updated_at'] ?? ''), $row, 'tickets'),
            'chat_topic:messages' => $this->buildRelatedVirtualItem(
                'chat_message',
                (int) ($row['id'] ?? 0),
                (string) (($row['actor']['name'] ?? $row['actor']['label'] ?? 'Mensaje')),
                $this->clipText((string) ($row['body_text'] ?? ''), 180),
                '',
                (string) ($row['created_at'] ?? ''),
                $row,
                'chat_topic',
                $parentEntityId,
                'corechat'
            ),
            'client:staff_assignments' => $this->buildRelatedVirtualItem('user_assignment', (int) ($row['user_id'] ?? 0), (string) ($row['user_name'] ?? 'Asignacion staff'), $this->joinParts([
                (string) ($row['role_label'] ?? ''),
                (string) ($row['user_email'] ?? ''),
            ]), '', '', $row, 'user', (int) ($row['user_id'] ?? 0), 'users'),
            'client:commercial_documents' => $this->buildRelatedEntityItem(
                (string) ($row['document_type'] ?? 'commercial_document'),
                (int) ($row['id'] ?? 0),
                (string) ($row['title'] ?? ((string) ($row['document_type'] ?? 'Documento') . ' #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    (string) ($row['status'] ?? ''),
                    number_format((float) ($row['total'] ?? 0), 2, ',', '.') . ' ' . (string) ($row['currency'] ?? 'EUR'),
                ]),
                (string) ($row['status'] ?? ''),
                (string) ($row['updated_at'] ?? ''),
                $row,
                'commercial_documents'
            ),
            'client:email_logs' => $this->buildRelatedEntityItem(
                'email_log',
                (int) ($row['id'] ?? 0),
                (string) ($row['subject'] ?? ('Correo #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    (string) ($row['to_email'] ?? ''),
                    (string) ($row['source'] ?? ''),
                    (string) ($row['created_at'] ?? ''),
                ]),
                $this->isTruthy($row['interaction_logged'] ?? null) ? 'interaction_logged' : '',
                (string) ($row['created_at'] ?? ''),
                $row,
                'commercial_documents'
            ),
            'client:notes' => $this->buildRelatedVirtualItem('client_note', (int) ($row['id'] ?? 0), 'Nota cliente #' . (int) ($row['id'] ?? 0), trim(mb_substr((string) ($row['note'] ?? ''), 0, 160, 'UTF-8')), '', (string) ($row['created_at'] ?? ''), $row, 'client', $parentEntityId, 'clients'),
            'client:interactions' => $this->buildRelatedVirtualItem('interaction', (int) ($row['id'] ?? 0), (string) ($row['summary'] ?? ('Interaccion #' . (int) ($row['id'] ?? 0))), $this->joinParts([
                (string) ($row['interaction_type'] ?? ''),
                (string) ($row['outcome'] ?? ''),
                (string) ($row['next_step_at'] ?? ''),
            ]), (string) ($row['outcome'] ?? ''), (string) ($row['created_at'] ?? ''), $row, 'client', $parentEntityId, 'clients'),
            'prospect:tasks' => $this->buildRelatedEntityItem('task', (int) ($row['id'] ?? 0), (string) ($row['title'] ?? ''), $this->joinParts([
                (string) ($row['status'] ?? ''),
                (string) ($row['priority'] ?? ''),
                (string) ($row['due_at'] ?? ''),
            ]), (string) ($row['status'] ?? ''), (string) ($row['updated_at'] ?? ''), $row, 'tasks'),
            'prospect:notes' => $this->buildRelatedEntityItem('note', (int) ($row['id'] ?? 0), (string) ($row['title'] ?? ''), $this->joinParts([
                (string) ($row['category'] ?? ''),
                (string) ($row['created_at'] ?? ''),
            ]), '', (string) ($row['updated_at'] ?? $row['created_at'] ?? ''), $row, 'notes'),
            'prospect:commercial_documents' => $this->buildRelatedEntityItem(
                (string) ($row['document_type'] ?? 'commercial_document'),
                (int) ($row['id'] ?? 0),
                (string) ($row['title'] ?? ((string) ($row['document_type'] ?? 'Documento') . ' #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    (string) ($row['status'] ?? ''),
                    number_format((float) ($row['total'] ?? 0), 2, ',', '.') . ' ' . (string) ($row['currency'] ?? 'EUR'),
                ]),
                (string) ($row['status'] ?? ''),
                (string) ($row['updated_at'] ?? ''),
                $row,
                'commercial_documents'
            ),
            'prospect:email_logs' => $this->buildRelatedEntityItem(
                'email_log',
                (int) ($row['id'] ?? 0),
                (string) ($row['subject'] ?? ('Correo #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    (string) ($row['to_email'] ?? ''),
                    (string) ($row['source'] ?? ''),
                    (string) ($row['created_at'] ?? ''),
                ]),
                $this->isTruthy($row['interaction_logged'] ?? null) ? 'interaction_logged' : '',
                (string) ($row['created_at'] ?? ''),
                $row,
                'commercial_documents'
            ),
            'prospect:labels' => $this->buildRelatedVirtualItem('prospect_label', (int) ($row['id'] ?? 0), (string) ($row['name'] ?? 'Label'), (string) ($row['color'] ?? ''), '', '', $row, 'prospect', $parentEntityId, 'prospects'),
            'prospect:interactions' => $this->buildRelatedVirtualItem('interaction', (int) ($row['id'] ?? 0), (string) ($row['summary'] ?? ('Interaccion #' . (int) ($row['id'] ?? 0))), $this->joinParts([
                (string) ($row['interaction_type'] ?? ''),
                (string) ($row['outcome'] ?? ''),
                (string) ($row['next_step_at'] ?? ''),
            ]), (string) ($row['outcome'] ?? ''), (string) ($row['created_at'] ?? ''), $row, 'prospect', $parentEntityId, 'prospects'),
            'proposal:converted_budget', 'budget:source_proposal' => $this->buildRelatedEntityItem(
                (string) ($row['document_type'] ?? 'commercial_document'),
                (int) ($row['id'] ?? 0),
                (string) ($row['title'] ?? ((string) ($row['document_type'] ?? 'Documento') . ' #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    (string) ($row['status'] ?? ''),
                    number_format((float) ($row['total'] ?? 0), 2, ',', '.') . ' ' . (string) ($row['currency'] ?? 'EUR'),
                ]),
                (string) ($row['status'] ?? ''),
                (string) ($row['updated_at'] ?? ''),
                $row,
                'commercial_documents'
            ),
            'proposal:email_logs', 'budget:email_logs' => $this->buildRelatedEntityItem(
                'email_log',
                (int) ($row['id'] ?? 0),
                (string) ($row['subject'] ?? ('Correo #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    (string) ($row['to_email'] ?? ''),
                    (string) ($row['source'] ?? ''),
                    (string) ($row['created_at'] ?? ''),
                ]),
                $this->isTruthy($row['interaction_logged'] ?? null) ? 'interaction_logged' : '',
                (string) ($row['created_at'] ?? ''),
                $row,
                'commercial_documents'
            ),
            'proposal:items', 'budget:items' => $this->buildRelatedVirtualItem(
                'commercial_document_item',
                (int) ($row['id'] ?? 0),
                (string) ($row['concept'] ?? ('Linea #' . (int) ($row['id'] ?? 0))),
                $this->joinParts([
                    'qty ' . (string) ($row['qty'] ?? '0'),
                    number_format((float) ($row['unit_price'] ?? 0), 2, ',', '.') . ' u.',
                    number_format((float) ($row['line_total'] ?? 0), 2, ',', '.') . ' total',
                ]),
                '',
                (string) ($row['updated_at'] ?? $row['created_at'] ?? ''),
                $row,
                $parentEntityType,
                $parentEntityId,
                'commercial_documents'
            ),
            'ticket:messages' => $this->buildRelatedVirtualItem('ticket_message', (int) ($row['id'] ?? 0), 'Mensaje ticket #' . (int) ($row['id'] ?? 0), $this->joinParts([
                ((int) ($row['is_staff_reply'] ?? 0)) === 1 ? 'staff_reply' : 'cliente',
                (string) ($row['staff_name'] ?? ''),
                trim(mb_substr((string) ($row['message'] ?? ''), 0, 160, 'UTF-8')),
            ]), ((int) ($row['is_staff_reply'] ?? 0)) === 1 ? 'staff_reply' : 'client_message', (string) ($row['created_at'] ?? ''), $row, 'ticket', $parentEntityId, 'tickets'),
            'ticket:tags' => $this->buildRelatedVirtualItem('ticket_tag', (int) ($row['id'] ?? 0), (string) ($row['name'] ?? 'Tag'), (string) ($row['color'] ?? ''), '', '', $row, 'ticket', $parentEntityId, 'tickets'),
            'task:subtasks' => $this->buildRelatedVirtualItem('task_subtask', (int) ($row['id'] ?? 0), (string) ($row['title'] ?? ('Subtarea #' . (int) ($row['id'] ?? 0))), $this->joinParts([
                $this->isTruthy($row['is_done'] ?? null) || $this->isTruthy($row['is_completed'] ?? null) || $this->isTruthy($row['done'] ?? null) ? 'done' : 'pending',
                (string) ($row['updated_at'] ?? $row['created_at'] ?? ''),
            ]), $this->isTruthy($row['is_done'] ?? null) || $this->isTruthy($row['is_completed'] ?? null) || $this->isTruthy($row['done'] ?? null) ? 'done' : 'pending', (string) ($row['updated_at'] ?? $row['created_at'] ?? ''), $row, 'task', $parentEntityId, 'tasks'),
            'task:thread_messages' => $this->buildRelatedVirtualItem('task_thread_message', (int) ($row['id'] ?? 0), 'Mensaje tarea #' . (int) ($row['id'] ?? 0), $this->joinParts([
                (string) ($row['user_name'] ?? ''),
                trim(mb_substr((string) ($row['message'] ?? ''), 0, 160, 'UTF-8')),
            ]), '', (string) ($row['created_at'] ?? ''), $row, 'task', $parentEntityId, 'tasks'),
            'task:assignees' => $this->buildRelatedEntityItem('user', (int) ($row['id'] ?? 0), (string) ($row['name'] ?? 'Usuario'), (string) ($row['email'] ?? ''), '', '', $row, 'users'),
            'task:labels' => $this->buildRelatedVirtualItem('task_label', (int) ($row['id'] ?? 0), (string) ($row['name'] ?? 'Label'), (string) ($row['color'] ?? ''), '', '', $row, 'task', $parentEntityId, 'tasks'),
            'note:tags' => $this->buildRelatedVirtualItem('note_tag', 0, (string) ($row['tag'] ?? 'Tag'), '', '', '', $row, 'note', $parentEntityId, 'notes'),
            'note:media' => $this->buildRelatedEntityItem('media', (int) ($row['media_id'] ?? 0), 'Media #' . (int) ($row['media_id'] ?? 0), '', '', '', $row, 'media'),
            'calendar_event:invitees' => $this->buildRelatedVirtualItem('event_invitee', (int) ($row['id'] ?? 0), (string) ($row['name'] ?? $row['email'] ?? 'Invitado'), $this->joinParts([
                (string) ($row['email'] ?? ''),
                (string) ($row['status'] ?? ''),
            ]), (string) ($row['status'] ?? ''), (string) ($row['updated_at'] ?? ''), $row, 'calendar_event', $parentEntityId, 'calendar_events'),
            'calendar_event:participants' => $this->buildRelatedEntityItem('user', (int) ($row['user_id'] ?? 0), 'Usuario #' . (int) ($row['user_id'] ?? 0), '', '', '', $row, 'users'),
            default => $this->buildRelatedVirtualItem($collection, (int) ($row['id'] ?? 0), (string) ($row['title'] ?? $row['name'] ?? ($collection . ' #' . (int) ($row['id'] ?? 0))), '', '', (string) ($row['updated_at'] ?? $row['created_at'] ?? ''), $row, $parentEntityType, $parentEntityId, $this->domainForEntityType($parentEntityType)),
        };
    }

    private function buildRelatedEntityItem(string $entityType, int $entityId, string $title, string $subtitle, string $status, string $updatedAt, array $raw, string $domain): array
    {
        return [
            'entity_type' => $entityType,
            'entity_id' => max(0, $entityId),
            'title' => trim($title) !== '' ? trim($title) : $entityType . ' #' . max(0, $entityId),
            'subtitle' => trim($subtitle),
            'status' => trim($status),
            'updated_at' => trim($updatedAt),
            'canonical_url' => $this->canonicalUrl($entityType, $entityId, $raw),
            'preview_url' => $this->previewUrl($entityType, $entityId, $raw),
            'ui_visible_in' => $this->uiVisibleIn($entityType, $domain),
            'navigation_target' => [
                'entity_type' => $entityType,
                'entity_id' => max(0, $entityId),
                'canonical_url' => $this->canonicalUrl($entityType, $entityId, $raw),
                'preview_url' => $this->previewUrl($entityType, $entityId, $raw),
            ],
            'raw' => $raw,
        ];
    }

    private function buildRelatedVirtualItem(string $entityType, int $entityId, string $title, string $subtitle, string $status, string $updatedAt, array $raw, string $targetEntityType, int $targetEntityId, string $targetDomain): array
    {
        $target = $this->buildNavigationTarget($targetEntityType, $targetEntityId, $raw, $targetDomain);

        return [
            'entity_type' => $entityType,
            'entity_id' => max(0, $entityId),
            'title' => trim($title) !== '' ? trim($title) : $entityType . ' #' . max(0, $entityId),
            'subtitle' => trim($subtitle),
            'status' => trim($status),
            'updated_at' => trim($updatedAt),
            'canonical_url' => null,
            'preview_url' => null,
            'ui_visible_in' => $target['ui_visible_in'],
            'navigation_target' => $target,
            'raw' => $raw,
        ];
    }

    private function buildNavigationTarget(string $entityType, int $entityId, array $row, string $domain): array
    {
        return [
            'entity_type' => $entityType,
            'entity_id' => max(0, $entityId),
            'canonical_url' => $this->canonicalUrl($entityType, $entityId, $row),
            'preview_url' => $this->previewUrl($entityType, $entityId, $row),
            'ui_visible_in' => $this->uiVisibleIn($entityType, $domain),
        ];
    }

    private function domainForEntityType(string $entityType): string
    {
        return match ($entityType) {
            'client' => 'clients',
            'prospect' => 'prospects',
            'user' => 'users',
            'task' => 'tasks',
            'note' => 'notes',
            'calendar_event' => 'calendar_events',
            'ticket' => 'tickets',
            'chat_topic', 'chat_message' => 'corechat',
            'media' => 'media',
            'intranet_post' => 'intranet_posts',
            'whiteboard' => 'whiteboards',
            'proposal', 'budget', 'commercial_document' => 'commercial_documents',
            'email_log' => 'commercial_documents',
            'email_campaign' => 'email_campaigns',
            'booking_appointment', 'booking_reservation' => 'booking_appointments',
            default => $entityType,
        };
    }

    private function joinParts(array $parts): string
    {
        return trim(implode(' | ', array_values(array_filter(array_map(
            static fn($part): string => trim((string) $part),
            $parts
        )))));
    }

    private function clipText(string $text, int $limit): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, max(0, $limit - 1), 'UTF-8') . '…';
    }

    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'yes', 'on'], true);
    }

    private function effectiveScopes(): array
    {
        $scopes = is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [];
        sort($scopes);
        return array_values(array_map('strval', $scopes));
    }

    private function buildClientContext(int $clientId): ?array
    {
        $result = (new ClientService($this->pdo))->fetchClientDetail($clientId);
        $client = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!is_array($client)) {
            return null;
        }

        return [
            'entity_type' => 'client',
            'entity_id' => $clientId,
            'title' => trim((string) ($client['name'] ?? 'Cliente #' . $clientId)),
            'status' => (string) ($client['lifecycle_stage'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($client['email'] ?? ''),
                (string) ($client['phone'] ?? ''),
                (string) ($client['city'] ?? ''),
                (string) ($client['province'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('client', $clientId, $client),
            'preview_url' => $this->previewUrl('client', $clientId, $client),
            'ui_visible_in' => $this->uiVisibleIn('client', 'clients'),
            'suggested_actions' => $this->surfaceActionMap('clients'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('user', (int) ($client['created_by_user_id'] ?? 0), 'created_by_user', null, '/admin.php?view=configuracion&section=usuarios'),
            ]),
            'insights' => [
                'notes_count' => count((array) ($client['notes'] ?? [])),
                'interactions_count' => count((array) ($client['interactions'] ?? [])),
                'tags_count' => count((array) ($client['tags'] ?? [])),
                'staff_assignments_count' => count((array) ($client['staff_assignments'] ?? [])),
                'portal_enabled' => (bool) (($client['portal_account']['is_active'] ?? 0) ? true : false),
            ],
            'record' => [
                'name' => (string) ($client['name'] ?? ''),
                'client_type' => (string) ($client['client_type'] ?? ''),
                'lifecycle_stage' => (string) ($client['lifecycle_stage'] ?? ''),
                'email' => (string) ($client['email'] ?? ''),
                'phone' => (string) ($client['phone'] ?? ''),
                'address' => (string) ($client['address'] ?? ''),
                'city' => (string) ($client['city'] ?? ''),
                'province' => (string) ($client['province'] ?? ''),
                'lead_source' => (string) ($client['lead_source'] ?? ''),
                'created_at' => (string) ($client['created_at'] ?? ''),
                'updated_at' => (string) ($client['updated_at'] ?? ''),
            ],
        ];
    }

    private function buildProspectContext(int $prospectId): ?array
    {
        $result = (new ProspectService($this->pdo))->fetchProspectDetail($prospectId);
        $prospect = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!is_array($prospect)) {
            return null;
        }

        return [
            'entity_type' => 'prospect',
            'entity_id' => $prospectId,
            'title' => trim((string) ($prospect['name'] ?? 'Prospecto #' . $prospectId)),
            'status' => (string) ($prospect['status'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($prospect['email'] ?? ''),
                (string) ($prospect['phone'] ?? ''),
                (string) ($prospect['source'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('prospect', $prospectId, $prospect),
            'preview_url' => $this->previewUrl('prospect', $prospectId, $prospect),
            'ui_visible_in' => $this->uiVisibleIn('prospect', 'prospects'),
            'suggested_actions' => $this->surfaceActionMap('prospects'),
            'linked_entities' => [],
            'insights' => [
                'labels_count' => count((array) ($prospect['labels'] ?? [])),
                'interactions_count' => count((array) ($prospect['interactions'] ?? [])),
            ],
            'record' => [
                'name' => (string) ($prospect['name'] ?? ''),
                'prospect_type' => (string) ($prospect['prospect_type'] ?? ''),
                'status' => (string) ($prospect['status'] ?? ''),
                'source' => (string) ($prospect['source'] ?? ''),
                'email' => (string) ($prospect['email'] ?? ''),
                'phone' => (string) ($prospect['phone'] ?? ''),
                'address' => (string) ($prospect['address'] ?? ''),
                'city' => (string) ($prospect['city'] ?? ''),
                'province' => (string) ($prospect['province'] ?? ''),
                'notes' => (string) ($prospect['notes'] ?? ''),
                'created_at' => (string) ($prospect['created_at'] ?? ''),
                'updated_at' => (string) ($prospect['updated_at'] ?? ''),
            ],
        ];
    }

    private function buildTicketContext(int $ticketId): ?array
    {
        $result = (new TicketService($this->pdo))->fetchTicketDetail($ticketId);
        $ticket = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!is_array($ticket)) {
            return null;
        }

        $messages = is_array($ticket['messages'] ?? null) ? $ticket['messages'] : [];
        $lastMessage = $messages === [] ? null : end($messages);
        if ($lastMessage !== false) {
            reset($messages);
        }

        return [
            'entity_type' => 'ticket',
            'entity_id' => $ticketId,
            'title' => trim((string) ($ticket['subject'] ?? 'Ticket #' . $ticketId)),
            'status' => (string) ($ticket['status'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($ticket['client_name'] ?? $ticket['guest_name'] ?? ''),
                (string) ($ticket['priority'] ?? ''),
                (string) ($ticket['department'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('ticket', $ticketId, $ticket),
            'preview_url' => $this->previewUrl('ticket', $ticketId, $ticket),
            'ui_visible_in' => $this->uiVisibleIn('ticket', 'tickets'),
            'suggested_actions' => $this->surfaceActionMap('tickets'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($ticket['client_id'] ?? 0), 'linked_client', (string) ($ticket['client_name'] ?? '')),
            ]),
            'insights' => [
                'messages_count' => count($messages),
                'tags_count' => count((array) ($ticket['tags'] ?? [])),
                'last_message_excerpt' => trim(mb_substr((string) ($lastMessage['message'] ?? ''), 0, 220, 'UTF-8')),
            ],
            'record' => [
                'subject' => (string) ($ticket['subject'] ?? ''),
                'status' => (string) ($ticket['status'] ?? ''),
                'priority' => (string) ($ticket['priority'] ?? ''),
                'department' => (string) ($ticket['department'] ?? ''),
                'source' => (string) ($ticket['source'] ?? ''),
                'client_name' => (string) ($ticket['client_name'] ?? ''),
                'guest_name' => (string) ($ticket['guest_name'] ?? ''),
                'guest_email' => (string) ($ticket['guest_email'] ?? ''),
                'guest_phone' => (string) ($ticket['guest_phone'] ?? ''),
                'created_at' => (string) ($ticket['created_at'] ?? ''),
                'updated_at' => (string) ($ticket['updated_at'] ?? ''),
            ],
        ];
    }

    private function buildTaskContext(int $taskId): ?array
    {
        $task = $this->fetchTask($taskId);
        if ($task === null) {
            return null;
        }

        return [
            'entity_type' => 'task',
            'entity_id' => $taskId,
            'title' => trim((string) ($task['title'] ?? 'Tarea #' . $taskId)),
            'status' => (string) ($task['status'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($task['priority'] ?? ''),
                (string) ($task['due_at'] ?? ''),
                (string) ($task['client_name'] ?? $task['prospect_name'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('task', $taskId, $task),
            'preview_url' => $this->previewUrl('task', $taskId, $task),
            'ui_visible_in' => $this->uiVisibleIn('task', 'tasks'),
            'suggested_actions' => $this->surfaceActionMap('tasks'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($task['client_id'] ?? 0), 'linked_client', (string) ($task['client_name'] ?? '')),
                $this->linkedEntity('prospect', (int) ($task['prospect_id'] ?? 0), 'linked_prospect', (string) ($task['prospect_name'] ?? '')),
            ]),
            'insights' => [
                'assignees_count' => count((array) ($task['assignees'] ?? [])),
                'labels_count' => count((array) ($task['labels'] ?? [])),
                'subtasks_total' => (int) ($task['subtasks']['total'] ?? 0),
                'subtasks_done' => (int) ($task['subtasks']['done'] ?? 0),
            ],
            'record' => [
                'title' => (string) ($task['title'] ?? ''),
                'description' => (string) ($task['description'] ?? ''),
                'status' => (string) ($task['status'] ?? ''),
                'priority' => (string) ($task['priority'] ?? ''),
                'category_name' => (string) ($task['category_name'] ?? ''),
                'step_name' => (string) ($task['step_name'] ?? ''),
                'start_at' => (string) ($task['start_at'] ?? ''),
                'due_at' => (string) ($task['due_at'] ?? ''),
                'created_at' => (string) ($task['created_at'] ?? ''),
                'updated_at' => (string) ($task['updated_at'] ?? ''),
            ],
        ];
    }

    private function buildNoteContext(int $noteId): ?array
    {
        $note = $this->fetchNote($noteId);
        if ($note === null) {
            return null;
        }

        return [
            'entity_type' => 'note',
            'entity_id' => $noteId,
            'title' => trim((string) ($note['title'] ?? 'Nota #' . $noteId)),
            'status' => '',
            'summary' => trim(implode(' | ', array_filter([
                (string) ($note['category'] ?? ''),
                (string) ($note['created_at'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('note', $noteId, $note),
            'preview_url' => $this->previewUrl('note', $noteId, $note),
            'ui_visible_in' => $this->uiVisibleIn('note', 'notes'),
            'suggested_actions' => $this->surfaceActionMap('notes'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($note['client_id'] ?? 0), 'linked_client', (string) ($note['client_name'] ?? '')),
                $this->linkedEntity('prospect', (int) ($note['prospect_id'] ?? 0), 'linked_prospect', (string) ($note['prospect_name'] ?? '')),
                $this->linkedEntity('task', (int) ($note['task_id'] ?? 0), 'linked_task', (string) ($note['task_title'] ?? '')),
            ]),
            'insights' => [
                'tags_count' => count((array) ($note['tags'] ?? [])),
                'media_ids_count' => count((array) ($note['media_ids'] ?? [])),
            ],
            'record' => [
                'title' => (string) ($note['title'] ?? ''),
                'content' => (string) ($note['content'] ?? ''),
                'category' => (string) ($note['category'] ?? ''),
                'created_at' => (string) ($note['created_at'] ?? ''),
                'updated_at' => (string) ($note['updated_at'] ?? ''),
            ],
        ];
    }

    private function buildCalendarEventContext(int $eventId): ?array
    {
        $result = (new CalendarService($this->pdo))->fetchEventDetail($eventId);
        $event = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!is_array($event)) {
            return null;
        }

        return [
            'entity_type' => 'calendar_event',
            'entity_id' => $eventId,
            'title' => trim((string) ($event['title'] ?? 'Evento #' . $eventId)),
            'status' => (string) ($event['status'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($event['event_type'] ?? ''),
                (string) ($event['start_at'] ?? ''),
                (string) ($event['location'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('calendar_event', $eventId, $event),
            'preview_url' => $this->previewUrl('calendar_event', $eventId, $event),
            'ui_visible_in' => $this->uiVisibleIn('calendar_event', 'calendar_events'),
            'suggested_actions' => $this->surfaceActionMap('calendar'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($event['client_id'] ?? 0), 'linked_client', null),
                $this->linkedEntity('prospect', (int) ($event['prospect_id'] ?? 0), 'linked_prospect', null),
                $this->linkedEntity('user', (int) ($event['owner_user_id'] ?? 0), 'owner_user', null, '/admin.php?view=configuracion&section=usuarios'),
            ]),
            'insights' => [
                'participant_ids_count' => count((array) ($event['participant_ids'] ?? [])),
                'invitees_count' => count((array) ($event['invitees'] ?? [])),
                'all_day' => (bool) ($event['all_day'] ?? false),
            ],
            'record' => [
                'event_type' => (string) ($event['event_type'] ?? ''),
                'title' => (string) ($event['title'] ?? ''),
                'description' => (string) ($event['description'] ?? ''),
                'location' => (string) ($event['location'] ?? ''),
                'start_at' => (string) ($event['start_at'] ?? ''),
                'end_at' => (string) ($event['end_at'] ?? ''),
                'meeting_channel' => (string) ($event['meeting_channel'] ?? ''),
                'meeting_link' => (string) ($event['meeting_link'] ?? ''),
                'context' => (string) ($event['context'] ?? ''),
                'updated_at' => (string) ($event['updated_at'] ?? ''),
            ],
        ];
    }

    private function buildBookingAppointmentContext(int $appointmentId): ?array
    {
        $result = (new BookingService($this->pdo))->fetchAppointmentDetail($appointmentId);
        $appointment = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!($result['ok'] ?? false) || !is_array($appointment)) {
            return null;
        }

        return [
            'entity_type' => 'booking_appointment',
            'entity_id' => $appointmentId,
            'title' => trim((string) ($appointment['service_name'] ?? ('Reserva #' . $appointmentId))),
            'status' => (string) ($appointment['status'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($appointment['guest_name'] ?? $appointment['client_name'] ?? ''),
                (string) ($appointment['start_at'] ?? $appointment['appointment_date'] ?? ''),
                (string) ($appointment['guest_email'] ?? $appointment['client_email'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('booking_appointment', $appointmentId, $appointment),
            'preview_url' => $this->previewUrl('booking_appointment', $appointmentId, $appointment),
            'ui_visible_in' => $this->uiVisibleIn('booking_appointment', 'booking_appointments'),
            'suggested_actions' => $this->surfaceActionMap('bookings'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($appointment['client_id'] ?? 0), 'client', (string) ($appointment['client_name'] ?? ''), '/router.php?view=clientes'),
            ]),
            'insights' => [
                'has_client' => (int) ($appointment['client_id'] ?? 0) > 0,
                'has_calendar_event' => (int) ($appointment['calendar_event_id'] ?? 0) > 0,
                'party_size' => (int) ($appointment['party_size'] ?? 0),
            ],
            'record' => $appointment,
        ];
    }

    private function bookingAppointmentRelatedCollection(int $appointmentId, string $collection, int $limit): ?array
    {
        if ($collection !== 'messages') {
            return null;
        }

        return [
            'items' => [],
            'meta' => [
                'available' => false,
                'note' => 'Booking no expone una colección de mensajes persistidos para esta cita; usa las notas del registro y la trazabilidad de acciones.',
            ],
        ];
    }

    private function clientRelatedCollection(int $clientId, string $collection, int $limit): ?array
    {
        return match ($collection) {
            'notes' => [
                'items' => $this->fetchRows("
                    SELECT id, note, media_id, user_id, created_at
                    FROM client_notes
                    WHERE client_id = :id
                    ORDER BY created_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            'interactions' => [
                'items' => $this->fetchRows("
                    SELECT id, interaction_type, outcome, summary, next_step, next_step_at, source,
                           source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                           created_at
                    FROM crm_interactions
                    WHERE client_id = :id
                    ORDER BY created_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            'tasks' => [
                'items' => $this->fetchRows("
                    SELECT id, title, status, priority, due_at, updated_at
                    FROM tasks
                    WHERE client_id = :id
                    ORDER BY COALESCE(updated_at, created_at) DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            'tickets' => [
                'items' => $this->fetchRows("
                    SELECT id, subject, status, priority, department, updated_at
                    FROM mod_tickets
                    WHERE client_id = :id
                    ORDER BY updated_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            'staff_assignments' => [
                'items' => $this->fetchRows("
                    SELECT csa.user_id, csa.role_label, u.name AS user_name, u.email AS user_email
                    FROM client_staff_assignments csa
                    LEFT JOIN users u ON u.id = csa.user_id
                    WHERE csa.client_id = :id
                    ORDER BY u.name ASC, csa.user_id ASC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            'commercial_documents' => [
                'items' => $this->fetchRows("
                    SELECT *
                    FROM (
                        SELECT p.id, 'proposal' AS document_type, p.title, p.status, p.currency, p.total, p.updated_at
                        FROM core_proposals p
                        WHERE p.client_id = :id
                        UNION ALL
                        SELECT b.id, 'budget' AS document_type, b.title, b.status, b.currency, b.total, b.updated_at
                        FROM core_budgets b
                        WHERE b.client_id = :id
                    ) docs
                    ORDER BY updated_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            'email_logs' => [
                'items' => $this->fetchRows("
                    SELECT id, to_email, subject, source, interaction_logged, commercial_document_type, commercial_document_id, created_at
                    FROM outbound_email_logs
                    WHERE client_id = :id
                    ORDER BY created_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $clientId]),
            ],
            default => null,
        };
    }

    private function prospectRelatedCollection(int $prospectId, string $collection, int $limit): ?array
    {
        return match ($collection) {
            'interactions' => [
                'items' => $this->fetchRows("
                    SELECT id, interaction_type, outcome, summary, next_step, next_step_at, source,
                           source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                           created_at
                    FROM crm_interactions
                    WHERE prospect_id = :id
                    ORDER BY created_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $prospectId]),
            ],
            'labels' => [
                'items' => $this->fetchRows("
                    SELECT pl.id, pl.name, pl.color
                    FROM prospect_label_assignments pla
                    INNER JOIN prospect_labels pl ON pl.id = pla.label_id
                    WHERE pla.prospect_id = :id
                    ORDER BY pl.name ASC
                    LIMIT {$limit}
                ", [':id' => $prospectId]),
            ],
            'tasks' => [
                'items' => $this->fetchRows("
                    SELECT id, title, status, priority, due_at, updated_at
                    FROM tasks
                    WHERE prospect_id = :id
                    ORDER BY COALESCE(updated_at, created_at) DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $prospectId]),
            ],
            'notes' => [
                'items' => $this->fetchRows("
                    SELECT id, title, category, created_at, updated_at
                    FROM core_notes
                    WHERE prospect_id = :id
                    ORDER BY COALESCE(updated_at, created_at) DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $prospectId]),
            ],
            'commercial_documents' => [
                'items' => $this->fetchRows("
                    SELECT *
                    FROM (
                        SELECT p.id, 'proposal' AS document_type, p.title, p.status, p.currency, p.total, p.updated_at
                        FROM core_proposals p
                        WHERE p.prospect_id = :id
                        UNION ALL
                        SELECT b.id, 'budget' AS document_type, b.title, b.status, b.currency, b.total, b.updated_at
                        FROM core_budgets b
                        WHERE b.prospect_id = :id
                    ) docs
                    ORDER BY updated_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $prospectId]),
            ],
            'email_logs' => [
                'items' => $this->fetchRows("
                    SELECT id, to_email, subject, source, interaction_logged, commercial_document_type, commercial_document_id, created_at
                    FROM outbound_email_logs
                    WHERE prospect_id = :id
                    ORDER BY created_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $prospectId]),
            ],
            default => null,
        };
    }

    private function commercialDocumentRelatedCollection(string $documentType, int $documentId, string $collection, int $limit): ?array
    {
        $meta = match ($documentType) {
            'proposal' => ['table' => 'core_proposal_items', 'owner_key' => 'proposal_id'],
            'budget' => ['table' => 'core_budget_items', 'owner_key' => 'budget_id'],
            default => null,
        };
        if ($meta === null) {
            return null;
        }

        return match ($collection) {
            'items' => [
                'items' => $this->fetchRows("
                    SELECT id, sort_order, concept, qty, unit_price, tax_percent, line_discount_pct, line_subtotal, line_discount_amount, line_tax, line_total, created_at, updated_at
                    FROM {$meta['table']}
                    WHERE {$meta['owner_key']} = :id
                    ORDER BY sort_order ASC, id ASC
                    LIMIT {$limit}
                ", [':id' => $documentId]),
            ],
            'email_logs' => [
                'items' => $this->fetchRows("
                    SELECT id, to_email, subject, source, interaction_logged, commercial_document_type, commercial_document_id, created_at
                    FROM outbound_email_logs
                    WHERE commercial_document_type = :document_type
                      AND commercial_document_id = :id
                    ORDER BY created_at DESC, id DESC
                    LIMIT {$limit}
                ", [':document_type' => $documentType, ':id' => $documentId]),
            ],
            'converted_budget' => $documentType === 'proposal' ? [
                'items' => $this->fetchRows("
                    SELECT id, 'budget' AS document_type, title, status, currency, total, updated_at
                    FROM core_budgets
                    WHERE source_proposal_id = :id
                    ORDER BY updated_at DESC, id DESC
                    LIMIT {$limit}
                ", [':id' => $documentId]),
            ] : null,
            'source_proposal' => $documentType === 'budget' ? [
                'items' => $this->fetchRows("
                    SELECT id, 'proposal' AS document_type, title, status, currency, total, updated_at
                    FROM core_proposals
                    WHERE id = (
                        SELECT source_proposal_id
                        FROM core_budgets
                        WHERE id = :id
                        LIMIT 1
                    )
                    LIMIT {$limit}
                ", [':id' => $documentId]),
            ] : null,
            default => null,
        };
    }

    private function ticketRelatedCollection(int $ticketId, string $collection, int $limit): ?array
    {
        return match ($collection) {
            'messages' => [
                'items' => $this->fetchRows("
                    SELECT m.id, m.user_id, m.message, m.is_staff_reply, m.created_at, u.name AS staff_name
                    FROM mod_ticket_messages m
                    LEFT JOIN users u ON u.id = m.user_id
                    WHERE m.ticket_id = :id
                    ORDER BY m.created_at ASC, m.id ASC
                    LIMIT {$limit}
                ", [':id' => $ticketId]),
            ],
            'tags' => [
                'items' => $this->fetchRows("
                    SELECT t.id, t.name, t.color
                    FROM ticket_tag_assignments a
                    INNER JOIN ticket_tags t ON t.id = a.tag_id
                    WHERE a.ticket_id = :id
                    ORDER BY t.name ASC
                    LIMIT {$limit}
                ", [':id' => $ticketId]),
            ],
            default => null,
        };
    }

    private function taskRelatedCollection(int $taskId, string $collection, int $limit): ?array
    {
        return match ($collection) {
            'subtasks' => [
                'items' => $this->fetchRows("
                    SELECT id, title, is_done, is_completed, done, created_at, updated_at
                    FROM task_subtasks
                    WHERE task_id = :id
                    ORDER BY id ASC
                    LIMIT {$limit}
                ", [':id' => $taskId]),
            ],
            'thread_messages' => [
                'items' => $this->fetchRows("
                    SELECT tm.id, tm.user_id, tm.message, tm.created_at, u.name AS user_name
                    FROM task_thread_messages tm
                    LEFT JOIN users u ON u.id = tm.user_id
                    WHERE tm.task_id = :id
                    ORDER BY tm.created_at ASC, tm.id ASC
                    LIMIT {$limit}
                ", [':id' => $taskId]),
            ],
            'assignees' => [
                'items' => $this->fetchRows("
                    SELECT u.id, u.name, u.email
                    FROM task_assignments ta
                    INNER JOIN users u ON u.id = ta.user_id
                    WHERE ta.task_id = :id
                    ORDER BY u.name ASC
                    LIMIT {$limit}
                ", [':id' => $taskId]),
            ],
            'labels' => [
                'items' => $this->fetchRows("
                    SELECT tl.id, tl.name, tl.color
                    FROM task_label_assignments tla
                    INNER JOIN task_labels tl ON tl.id = tla.label_id
                    WHERE tla.task_id = :id
                    ORDER BY tl.name ASC
                    LIMIT {$limit}
                ", [':id' => $taskId]),
            ],
            default => null,
        };
    }

    private function noteRelatedCollection(int $noteId, string $collection, int $limit): ?array
    {
        return match ($collection) {
            'tags' => [
                'items' => $this->fetchRows("
                    SELECT tag
                    FROM core_note_tags
                    WHERE note_id = :id
                    ORDER BY tag ASC
                    LIMIT {$limit}
                ", [':id' => $noteId]),
            ],
            'media' => [
                'items' => $this->fetchRows("
                    SELECT media_id
                    FROM core_note_media_links
                    WHERE note_id = :id
                    ORDER BY media_id ASC
                    LIMIT {$limit}
                ", [':id' => $noteId]),
            ],
            default => null,
        };
    }

    private function calendarEventRelatedCollection(int $eventId, string $collection, int $limit): ?array
    {
        $detail = (new CalendarService($this->pdo))->fetchEventDetail($eventId);
        $event = is_array($detail['data'] ?? null) ? $detail['data'] : null;
        if (!is_array($event)) {
            return null;
        }

        return match ($collection) {
            'invitees' => [
                'items' => array_slice(array_values((array) ($event['invitees'] ?? [])), 0, $limit),
            ],
            'participants' => [
                'items' => array_slice(array_map(
                    static fn($participantId): array => ['user_id' => (int) $participantId],
                    array_values((array) ($event['participant_ids'] ?? []))
                ), 0, $limit),
            ],
            default => null,
        };
    }

    private function fetchTask(int $taskId): ?array
    {
        $sql = "
            SELECT
                t.*,
                c.name AS client_name,
                p.name AS prospect_name,
                tc.name AS category_name,
                ts.name AS step_name
            FROM tasks t
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN prospects p ON p.id = t.prospect_id
            LEFT JOIN task_categories tc ON tc.id = t.category_id
            LEFT JOIN task_steps ts ON ts.id = t.step_id
            WHERE t.id = :id
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($task)) {
            return null;
        }

        $task['assignees'] = $this->fetchRows("
            SELECT u.id, u.name, u.email
            FROM task_assignments ta
            INNER JOIN users u ON u.id = ta.user_id
            WHERE ta.task_id = :id
            ORDER BY u.name ASC
        ", [':id' => $taskId]);
        $task['labels'] = $this->fetchRows("
            SELECT tl.id, tl.name, tl.color
            FROM task_label_assignments tla
            INNER JOIN task_labels tl ON tl.id = tla.label_id
            WHERE tla.task_id = :id
            ORDER BY tl.name ASC
        ", [':id' => $taskId]);
        $task['subtasks'] = [
            'total' => $this->fetchCount('task_subtasks', 'task_id', $taskId),
            'done' => $this->fetchDoneSubtasksCount($taskId),
        ];

        return $task;
    }

    private function fetchNote(int $noteId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                n.*,
                c.name AS client_name,
                p.name AS prospect_name,
                t.title AS task_title
            FROM core_notes n
            LEFT JOIN clients c ON c.id = n.client_id
            LEFT JOIN prospects p ON p.id = n.prospect_id
            LEFT JOIN tasks t ON t.id = n.task_id
            WHERE n.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $noteId]);
        $note = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($note)) {
            return null;
        }

        $note['tags'] = array_map(
            static fn(array $row): string => (string) ($row['tag'] ?? ''),
            $this->fetchRows('SELECT tag FROM core_note_tags WHERE note_id = :id ORDER BY tag ASC', [':id' => $noteId])
        );
        $note['media_ids'] = array_map(
            static fn(array $row): int => (int) ($row['media_id'] ?? 0),
            $this->fetchRows('SELECT media_id FROM core_note_media_links WHERE note_id = :id', [':id' => $noteId])
        );

        return $note;
    }

    private function fetchDoneSubtasksCount(int $taskId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM task_subtasks
            WHERE task_id = :id
              AND (
                is_done = 1
                OR is_completed = 1
                OR done = 1
              )
        ");
        $stmt->execute([':id' => $taskId]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function fetchCount(string $table, string $column, int $entityId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = :id");
        $stmt->execute([':id' => $entityId]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function fetchRows(string $sql, array $params): array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function normalizeEntityType(string $entityType): string
    {
        $entityType = strtolower(trim($entityType));
        return match ($entityType) {
            'clients' => 'client',
            'prospects' => 'prospect',
            'tickets' => 'ticket',
            'chat_topics', 'corechat_topic' => 'chat_topic',
            'tasks' => 'task',
            'notes' => 'note',
            'events' => 'calendar_event',
            'calendar_events' => 'calendar_event',
            'booking_appointments', 'booking_reservations', 'booking_appointment', 'booking_reservation' => 'booking_appointment',
            'commercial_documents' => 'commercial_document',
            'email_log', 'email_logs' => 'email_log',
            default => $entityType,
        };
    }

    private function buildCoreChatTopicContext(int $topicId): ?array
    {
        $result = (new AgentCoreChatService($this->pdo, $this->apiKey))->topicDetail($topicId);
        $detail = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!($result['ok'] ?? false) || !is_array($detail)) {
            return null;
        }

        $topic = is_array($detail['topic'] ?? null) ? $detail['topic'] : [];
        $channel = is_array($detail['channel'] ?? null) ? $detail['channel'] : [];
        $messages = array_values(array_filter((array) ($detail['messages'] ?? []), 'is_array'));
        $lastMessage = $messages !== [] ? $messages[count($messages) - 1] : [];
        $participants = [];
        foreach ($messages as $message) {
            $actor = is_array($message['actor'] ?? null) ? $message['actor'] : [];
            $name = trim((string) ($actor['name'] ?? $actor['label'] ?? ''));
            if ($name !== '') {
                $participants[$name] = true;
            }
        }

        return [
            'entity_type' => 'chat_topic',
            'entity_id' => $topicId,
            'title' => trim((string) ($topic['title'] ?? ('Topic #' . $topicId))),
            'status' => (string) ($topic['status'] ?? 'open'),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($channel['name'] ?? $channel['slug'] ?? ''),
                'mensajes: ' . count($messages),
                (string) ($topic['updated_at'] ?? $topic['created_at'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('chat_topic', $topicId, $topic),
            'preview_url' => $this->previewUrl('chat_topic', $topicId, $topic),
            'ui_visible_in' => $this->uiVisibleIn('chat_topic', 'corechat'),
            'suggested_actions' => $this->surfaceActionMap('corechat'),
            'linked_entities' => $this->linkedEntities([
                !empty($channel['id']) ? [
                    'entity_type' => 'chat_channel',
                    'entity_id' => (int) $channel['id'],
                    'role' => 'channel',
                    'label' => (string) ($channel['name'] ?? $channel['slug'] ?? ('Canal #' . (int) $channel['id'])),
                    'canonical_url' => '/api/v1/agent/corechat/bootstrap?channel_id=' . (int) $channel['id'],
                    'preview_url' => '/admin.php?view=corechat',
                ] : null,
                $this->linkedEntity(
                    'client',
                    (int) ($topic['shared_client_id'] ?? 0),
                    'shared_client',
                    (string) ($topic['shared_client_name'] ?? ''),
                    '/router.php?view=clientes'
                ),
                ...$this->coreChatContextEntityLinks((array) ($detail['context_entities'] ?? [])),
            ]),
            'insights' => [
                'messages_count' => count($messages),
                'participants_count' => count($participants),
                'latest_excerpt' => $this->clipText((string) ($lastMessage['body_text'] ?? ''), 200),
            ],
            'record' => [
                'channel' => $channel,
                'topic' => $topic,
                'messages' => array_slice($messages, max(0, count($messages) - 15)),
                'participants' => array_values(array_keys($participants)),
            ],
        ];
    }

    private function coreChatTopicRelatedCollection(int $topicId, string $collection, int $limit): ?array
    {
        if ($collection !== 'messages') {
            return null;
        }

        $result = (new AgentCoreChatService($this->pdo, $this->apiKey))->topicDetail($topicId);
        $detail = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!($result['ok'] ?? false) || !is_array($detail)) {
            return null;
        }

        $messages = array_values(array_filter((array) ($detail['messages'] ?? []), 'is_array'));

        return [
            'items' => array_slice($messages, -$limit),
            'meta' => [
                'source' => 'agent.corechat.topic_detail',
                'topic_id' => $topicId,
                'limit' => $limit,
            ],
        ];
    }

    private function coreChatContextEntityLinks(array $contextEntities): array
    {
        $links = [];
        foreach ($contextEntities as $entity) {
            if (!is_array($entity)) {
                continue;
            }
            $entityType = strtolower(trim((string) ($entity['entity_type'] ?? '')));
            $entityId = max(0, (int) ($entity['entity_id'] ?? 0));
            if ($entityType === '' || $entityId <= 0) {
                continue;
            }
            $previewUrl = match ($entityType) {
                'client' => '/router.php?view=clientes',
                'prospect' => '/router.php?view=prospectos',
                'task' => '/router.php?view=calendario',
                'ticket' => '/admin.php?view=tickets',
                'proposal', 'budget' => '/router.php?view=propuestas_presupuestos',
                default => '/admin.php?view=corechat',
            };
            $links[] = $this->linkedEntity(
                $entityType,
                $entityId,
                'context_entity',
                (string) ($entity['label'] ?? ''),
                $previewUrl
            );
        }

        return array_values(array_filter($links));
    }

    private function buildCommercialDocumentContext(string $entityType, int $entityId): ?array
    {
        $commercialService = new CommercialDocumentService($this->pdo);
        $result = $commercialService->show(
            $entityType,
            $entityId,
            $commercialService->groupIdForActor((int) ($this->apiKey['user_id'] ?? 0))
        );
        $document = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!is_array($document)) {
            return null;
        }

        return [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'title' => trim((string) ($document['title'] ?? (($entityType === 'budget' ? 'Presupuesto' : 'Propuesta') . ' #' . $entityId))),
            'status' => (string) ($document['status'] ?? ''),
            'summary' => trim(implode(' | ', array_filter([
                (string) ($document['client_name'] ?? $document['prospect_name'] ?? ''),
                number_format((float) ($document['total'] ?? 0), 2, ',', '.') . ' ' . (string) ($document['currency'] ?? 'EUR'),
                (string) ($document['valid_until'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl($entityType, $entityId, $document),
            'preview_url' => $this->previewUrl($entityType, $entityId, $document),
            'ui_visible_in' => $this->uiVisibleIn($entityType, 'commercial_documents'),
            'suggested_actions' => $this->surfaceActionMap('commercial_documents'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($document['client_id'] ?? 0), 'client', (string) ($document['client_name'] ?? ''), '/router.php?view=clientes'),
                $this->linkedEntity('prospect', (int) ($document['prospect_id'] ?? 0), 'prospect', (string) ($document['prospect_name'] ?? ''), '/router.php?view=prospectos'),
                $this->linkedEntity('proposal', (int) ($document['source_proposal_id'] ?? 0), 'source_proposal', null, '/router.php?view=propuestas_presupuestos'),
                $this->linkedEntity('budget', (int) ($document['migrated_budget_id'] ?? 0), 'converted_budget', null, '/router.php?view=propuestas_presupuestos'),
            ]),
            'insights' => [
                'items_count' => count((array) ($document['items'] ?? [])),
                'email_logs_count' => $this->fetchEmailLogCountForDocument($entityType, $entityId),
            ],
            'record' => $document,
        ];
    }

    private function buildEmailLogContext(int $logId): ?array
    {
        $result = (new OutboundEmailService($this->pdo))->showLog($logId);
        $log = is_array($result['data'] ?? null) ? $result['data'] : null;
        if (!is_array($log)) {
            return null;
        }

        $documentType = strtolower(trim((string) ($log['commercial_document_type'] ?? '')));
        $documentId = max(0, (int) ($log['commercial_document_id'] ?? 0));

        return [
            'entity_type' => 'email_log',
            'entity_id' => $logId,
            'title' => trim((string) ($log['subject'] ?? ('Correo #' . $logId))),
            'status' => $this->isTruthy($log['interaction_logged'] ?? null) ? 'interaction_logged' : '',
            'summary' => trim(implode(' | ', array_filter([
                (string) ($log['to_email'] ?? ''),
                (string) ($log['source'] ?? ''),
                (string) ($log['created_at'] ?? ''),
            ]))),
            'canonical_url' => $this->canonicalUrl('email_log', $logId, $log),
            'preview_url' => $this->previewUrl('email_log', $logId, $log),
            'ui_visible_in' => $this->uiVisibleIn('email_log', 'commercial_documents'),
            'suggested_actions' => $this->surfaceActionMap('commercial_documents'),
            'linked_entities' => $this->linkedEntities([
                $this->linkedEntity('client', (int) ($log['client_id'] ?? 0), 'client', null, '/router.php?view=clientes'),
                $this->linkedEntity('prospect', (int) ($log['prospect_id'] ?? 0), 'prospect', null, '/router.php?view=prospectos'),
                $documentType !== '' && $documentId > 0 ? $this->linkedEntity($documentType, $documentId, 'commercial_document', null, '/router.php?view=propuestas_presupuestos') : null,
            ]),
            'insights' => [
                'warnings_count' => count((array) ($log['warnings'] ?? [])),
            ],
            'record' => $log,
        ];
    }

    private function fetchEmailLogCountForDocument(string $documentType, int $documentId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM outbound_email_logs
            WHERE commercial_document_type = :document_type
              AND commercial_document_id = :document_id
        ");
        $stmt->execute([
            ':document_type' => $documentType,
            ':document_id' => $documentId,
        ]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function surfaceActionMap(string $areaKey): array
    {
        foreach (self::CORE_SURFACES as $surface) {
            if ((string) ($surface['area_key'] ?? '') !== $areaKey) {
                continue;
            }
            $actions = [];
            $manifestRegistry = new AgentManifestRegistry($this->pdo, $this->rootPath);
            $profileRegistry = new AgentProfileRegistry($this->pdo, $this->apiKey);
            $profile = $profileRegistry->resolveActiveProfile();
            foreach ($manifestRegistry->listActions($this->effectiveScopes()) as $action) {
                $actionId = (string) ($action['id'] ?? '');
                if (!in_array($actionId, (array) ($surface['common_actions'] ?? []), true)) {
                    continue;
                }
                $actions[] = [
                    'id' => $actionId,
                    'title' => (string) ($action['title'] ?? $actionId),
                    'requires_confirmation' => $profileRegistry->actionRequiresConfirmation($profile, $actionId),
                ];
            }
            return $actions;
        }

        return [];
    }

    private function linkedEntity(string $entityType, int $entityId, string $relation, ?string $title = null, ?string $previewUrl = null): ?array
    {
        if ($entityId <= 0) {
            return null;
        }

        $row = ['id' => $entityId];
        return [
            'relation' => $relation,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'title' => $title !== null && trim($title) !== '' ? trim($title) : $entityType . ' #' . $entityId,
            'canonical_url' => $this->canonicalUrl($entityType, $entityId, $row),
            'preview_url' => $previewUrl ?? $this->previewUrl($entityType, $entityId, $row),
        ];
    }

    private function linkedEntities(array $items): array
    {
        return array_values(array_filter($items, static fn($item): bool => is_array($item)));
    }

    private function memoryService(): AgentMemoryService
    {
        return new AgentMemoryService(
            $this->pdo,
            $this->apiKey,
            (new AgentProfileRegistry($this->pdo, $this->apiKey))->resolveActiveProfile()
        );
    }

    private function absoluteUrl(string $path): string
    {
        if ($path === '') {
            return $this->baseUrl();
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        return app_agent_absolute_url($path, $this->pdo);
    }

    private function baseUrl(): string
    {
        return app_agent_api_base_url($this->pdo) ?? 'https://localhost/api/v1';
    }

    private function decorateModuleManifest(array $module, bool $includeDetail): array
    {
        $legacy = is_array($module['legacy_discovery'] ?? null) ? $module['legacy_discovery'] : [];
        $slug = trim((string) ($module['slug'] ?? ''));
        $moduleApiUrl = '/api/v1/agent/modules/' . rawurlencode($slug);
        $views = [];
        foreach ((array) ($legacy['views'] ?? []) as $view) {
            if (!is_array($view)) {
                continue;
            }
            $viewId = trim((string) ($view['id'] ?? ''));
            if ($viewId === '') {
                continue;
            }
            $uiUrl = '/router.php?view=' . rawurlencode($viewId);
            $views[] = [
                'id' => $viewId,
                'title' => (string) ($view['title'] ?? $viewId),
                'menu' => (bool) ($view['menu'] ?? false),
                'order' => (int) ($view['order'] ?? 999),
                'permissions' => array_values(array_map('strval', (array) ($view['permissions'] ?? []))),
                'ui_url' => $uiUrl,
                'absolute_ui_url' => $this->absoluteUrl($uiUrl),
                'canonical_url' => $moduleApiUrl . '/views/' . rawurlencode($viewId),
                'absolute_canonical_url' => $this->absoluteUrl($moduleApiUrl . '/views/' . rawurlencode($viewId)),
            ];
        }

        $payload = [
            'slug' => $slug,
            'name' => (string) ($module['name'] ?? ''),
            'version' => (string) ($module['version'] ?? ''),
            'is_core' => (bool) ($module['is_core'] ?? false),
            'agent_ready' => (bool) ($module['agent_ready'] ?? false),
            'agent_contract_source' => $module['agent_contract_source'] ?? null,
            'entities' => array_values(array_map('strval', (array) (($module['agent_manifest']['entities'] ?? [])))),
            'events' => array_values(array_map('strval', (array) (($module['agent_manifest']['events'] ?? [])))),
            'provides' => array_values(array_map('strval', (array) ($legacy['provides'] ?? []))),
            'consumes' => array_values(array_map('strval', (array) ($legacy['consumes'] ?? []))),
            'ui_entrypoint_url' => $views !== [] ? (string) ($views[0]['ui_url'] ?? '') : '',
            'absolute_ui_entrypoint_url' => $views !== [] ? (string) ($views[0]['absolute_ui_url'] ?? '') : '',
            'canonical_url' => $moduleApiUrl,
            'absolute_canonical_url' => $this->absoluteUrl($moduleApiUrl),
            'views' => $views,
            'discovery' => [
                'views_count' => count($views),
                'actions_count' => count((array) ($legacy['actions'] ?? [])),
                'mounts_count' => count((array) ($legacy['mounts'] ?? [])),
                'integration_points_count' => count((array) ($legacy['integration_points'] ?? [])),
                'supports_read_contract' => !empty($module['agent_manifest']['read_models']) || !empty($module['agent_manifest']['read_endpoints']),
            ],
        ];

        if (!$includeDetail) {
            return $payload;
        }

        // Conserva el nombre legacy en la respuesta para agentes ya conectados.
        $payload['agent_manifest'] = is_array($module['agent_manifest'] ?? null) ? $module['agent_manifest'] : [];
        $payload['agent_api'] = $payload['agent_manifest'];
        $payload['actions'] = array_values(array_map(function (array $action) use ($slug): array {
            $viewId = trim((string) ($action['view'] ?? ''));
            return [
                'id' => (string) ($action['id'] ?? ''),
                'view' => $viewId,
                'methods' => array_values(array_map('strval', (array) ($action['methods'] ?? []))),
                'permission' => (string) ($action['permission'] ?? ''),
                'view_canonical_url' => $viewId !== '' ? '/api/v1/agent/modules/' . rawurlencode($slug) . '/views/' . rawurlencode($viewId) : '',
            ];
        }, (array) ($legacy['actions'] ?? [])));
        $payload['mounts'] = array_values(array_map(function (array $mount): array {
            $point = trim((string) ($mount['point'] ?? ''));
            $mount['surface_hint'] = $point;
            $mount['view_id'] = $this->inferMountViewId($point);
            return $mount;
        }, (array) ($legacy['mounts'] ?? [])));
        $payload['integration_points'] = array_values((array) ($legacy['integration_points'] ?? []));
        $payload['notes'] = [
            'read_only_navigation' => 'La capa agentic genérica expone descubrimiento, vistas, mounts e integración declarada en manifest.',
            'writes_need_explicit_contract' => 'Las escrituras deben pasar por acciones agentic explícitas o endpoints propios del módulo.',
        ];

        return $payload;
    }

    private function inferMountViewId(string $point): string
    {
        return match ($point) {
            'dashboard.widgets' => 'dashboard',
            'client.profile.panels' => 'clientes',
            'admin.settings.modules' => 'configuracion_general',
            default => '',
        };
    }

    private function serviciosRecurrentesRecords(array $filters, int $limit): ?array
    {
        $helperPath = $this->rootPath . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'servicios_recurrentes' . DIRECTORY_SEPARATOR . 'helpers.php';
        if (!is_file($helperPath)) {
            return null;
        }
        require_once $helperPath;
        if (!function_exists('servicios_recurrentes_agent_list')) {
            return null;
        }

        $items = servicios_recurrentes_agent_list($this->pdo, $filters, $limit);
        return [
            'module_slug' => 'servicios_recurrentes',
            'model' => 'recurrent_service',
            'count' => count($items),
            'items' => $items,
            'filters' => [
                'q' => trim((string) ($filters['q'] ?? '')),
                'status' => trim((string) ($filters['status'] ?? '')),
                'client_id' => max(0, (int) ($filters['client_id'] ?? 0)),
                'category_id' => max(0, (int) ($filters['category_id'] ?? 0)),
                'limit' => max(1, min(100, $limit)),
            ],
        ];
    }

    private function serviciosRecurrentesRecord(int $id): ?array
    {
        $helperPath = $this->rootPath . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'servicios_recurrentes' . DIRECTORY_SEPARATOR . 'helpers.php';
        if (!is_file($helperPath)) {
            return null;
        }
        require_once $helperPath;
        if (!function_exists('servicios_recurrentes_agent_read')) {
            return null;
        }

        $item = servicios_recurrentes_agent_read($this->pdo, $id);
        if (!is_array($item)) {
            return null;
        }

        return [
            'module_slug' => 'servicios_recurrentes',
            'model' => 'recurrent_service',
            'item' => $item,
        ];
    }
}
