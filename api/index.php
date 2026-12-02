<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// api/index.php — REST API v1 entry point

define('API_REQUEST', true);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';

use App\Api\Auth;
use App\Api\Idempotency;
use App\Api\RateLimit;
use App\Api\RequestContext;
use App\Api\Router;
use App\Api\Response;
use App\Api\Settings;
use App\Api\Resources\ClientsResource;
use App\Api\Resources\CapabilitiesResource;
use App\Api\Resources\AgentResource;
use App\Api\Resources\ProspectsResource;
use App\Api\Resources\NotesResource;
use App\Api\Resources\TicketsResource;
use App\Api\Resources\WebhooksResource;
use App\Api\Resources\InboundResource;
use App\Api\Resources\IntegrationExtractionsResource;
use App\Api\Resources\ExtractionsResource;
use App\Api\Resources\GoogleAdsLeadsResource;
use App\Api\Resources\StaffResource;
use App\Api\Resources\StaffModulesResource;
use App\Api\Resources\CompanionModulesResource;
use App\Api\Resources\TasksResource;
use App\Api\Resources\CalendarResource;
use App\Api\Resources\DashboardResource;
use App\Api\Resources\BookingResource;
use App\Api\Resources\CommercialDocumentsResource;
use App\Api\Resources\ExpensesResource;
use App\Api\Resources\FiscalInvoicesResource;
use App\Api\Resources\FinanceComposerResource;
use App\Api\Resources\EmailsResource;
use App\Api\Resources\MailThreadsResource;
use App\Api\Resources\KnowledgeResource;
use App\Api\Resources\CommunicationPreferencesResource;
use App\Api\Resources\CampaignSuppressionsResource;
use App\Api\Resources\EmailCampaignsResource;
use App\Api\Resources\FormsResource;
use App\Api\Resources\PortalResource;
use App\Api\Resources\PortalModulesResource;
use App\Api\Resources\MobileGoogleAuthResource;
use App\Api\Resources\McpResource;
use App\Api\Resources\McpDeveloperResource;
use App\Api\Resources\ErpLogisticsResource;

// Ruta: /api/v1/... → extraer la parte desde /v1 antes de decidir CORS.
$requestUri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$requestPath = (string) preg_replace('#^.*?/v1#', '', $requestUri);
if ($requestPath === '' || $requestPath === $requestUri) {
    $requestPath = '/';
}
$routeFallback = trim((string) ($_GET['route'] ?? ($_SERVER['HTTP_X_API_ROUTE'] ?? '')));
if ($requestPath === '/' && $routeFallback !== '') {
    $routeFallback = '/' . ltrim($routeFallback, '/');
    // Sanitizado básico de ruta.
    if (preg_match('#^/[A-Za-z0-9/_\-.{}]+$#', $routeFallback) === 1) {
        $requestPath = $routeFallback;
    }
}
$isCompanionRequest = str_starts_with($requestPath, '/companion/');

if (!function_exists('api_origin_matches_rule')) {
    function api_origin_matches_rule(string $origin, string $rule): bool
    {
        $origin = trim($origin);
        $rule = trim($rule);
        if ($origin === '' || $rule === '') {
            return false;
        }
        if ($rule === '*') {
            return true;
        }
        if (strcasecmp($origin, $rule) === 0) {
            return true;
        }

        // Soporte wildcard por host, p.ej.: https://*.forgenex.com
        $parts = parse_url($origin);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $originScheme = strtolower((string) $parts['scheme']);
        $originHost = strtolower((string) $parts['host']);
        $originPort = isset($parts['port']) ? (int) $parts['port'] : null;

        $ruleParts = parse_url($rule);
        if (!is_array($ruleParts) || empty($ruleParts['scheme']) || empty($ruleParts['host'])) {
            return false;
        }
        $ruleScheme = strtolower((string) $ruleParts['scheme']);
        $ruleHost = strtolower((string) $ruleParts['host']);
        $rulePort = isset($ruleParts['port']) ? (int) $ruleParts['port'] : null;

        if ($originScheme !== $ruleScheme) {
            return false;
        }
        if ($rulePort !== null && $originPort !== $rulePort) {
            return false;
        }

        if (str_starts_with($ruleHost, '*.')) {
            $suffix = substr($ruleHost, 1); // ".forgenex.com"
            return str_ends_with($originHost, $suffix);
        }

        return $originHost === $ruleHost;
    }
}

// CORS configurable desde administración.
$apiSettings = Settings::load($pdo);
$allowedOriginsRaw = trim((string) ($apiSettings['cors_allow_origins'] ?? '*'));
$requestOrigin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
$allowOriginHeader = $isCompanionRequest ? '' : '*';
if (!$isCompanionRequest && $allowedOriginsRaw !== '*') {
    $allowOriginHeader = '';
    if ($requestOrigin !== '') {
        $allowedOrigins = array_values(array_filter(array_map('trim', explode(',', $allowedOriginsRaw))));
        foreach ($allowedOrigins as $rule) {
            if (api_origin_matches_rule($requestOrigin, $rule)) {
                $allowOriginHeader = $requestOrigin;
                break;
            }
        }
    }
}
if ($allowOriginHeader !== '') {
    header('Access-Control-Allow-Origin: ' . $allowOriginHeader);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-API-Key, X-CRM-Signature, X-Staff-Token, X-Portal-Token, X-Agent-Name, X-Device-Token, X-Correlation-Id, Idempotency-Key');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if ($allowOriginHeader === '' && $requestOrigin !== '') {
        Response::forbidden('Origin no permitido por CORS');
    }
    http_response_code(204);
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD']);

// Ping sin autenticación (health check para integraciones)
if ($method === 'GET' && $requestPath === '/ping') {
    Response::ok(['version' => 'v1', 'ts' => time(), 'status' => 'ok'], 'pong');
}

// Autenticación obligatoria para el resto de endpoints, excepto Staff app que usa su propio Bearer token
$isStaffEndpoint = str_starts_with($requestPath, '/staff/');
$isPortalEndpoint = str_starts_with($requestPath, '/portal/');
$isCompanionEndpoint = $isCompanionRequest;
$isGoogleAdsInboundEndpoint = $method === 'POST' && $requestPath === '/integrations/google-ads/lead';
$apiKey = ['id' => 0];
if (!$isStaffEndpoint && !$isPortalEndpoint && !$isCompanionEndpoint && !$isGoogleAdsInboundEndpoint) {
    $apiKey = Auth::resolve($pdo);
}

// Rate limiting: configurable global + override opcional por key.
$globalRateLimit = (int) ($apiSettings['rate_limit_per_min'] ?? 60);
$globalWindow = (int) ($apiSettings['rate_limit_window_sec'] ?? 60);
$effectiveRateLimit = isset($apiKey['rate_limit_per_min']) && (int) $apiKey['rate_limit_per_min'] > 0
    ? (int) $apiKey['rate_limit_per_min']
    : $globalRateLimit;
$ipMultiplier = max(1, (int) ($apiSettings['rate_limit_ip_multiplier'] ?? 3));
$ipRateLimit = max($effectiveRateLimit, $effectiveRateLimit * $ipMultiplier);
$requestIp = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
if ($requestIp !== '' && str_contains($requestIp, ',')) {
    $requestIp = trim((string) explode(',', $requestIp)[0]);
}
if ($requestIp === '') {
    $requestIp = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}
$rateIdentity = $apiKey['id'];
if ($isCompanionEndpoint) {
    $deviceCredential = trim((string) ($_SERVER['HTTP_X_DEVICE_TOKEN'] ?? ''));
    if ($deviceCredential === '') {
        $authorization = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
        if (preg_match('/^Device\s+(.+)$/i', $authorization, $matches)) {
            $deviceCredential = trim($matches[1]);
        }
    }
    $rateIdentity = $deviceCredential !== ''
        ? 'companion-device:' . hash('sha256', $deviceCredential)
        : 'companion-enroll-ip:' . hash('sha256', $requestIp !== '' ? $requestIp : 'unknown');
}
(new RateLimit(app_cache(), $effectiveRateLimit, $globalWindow, $ipRateLimit))->check($rateIdentity, $requestIp);
RequestContext::bootstrap($pdo, is_array($apiKey) ? $apiKey : null, $method, $requestPath, $requestIp, $apiSettings);
Idempotency::begin($pdo, $apiKey, $method, $requestPath);

// Router
// Los 33 recursos se construian en cada peticion para atender exactamente uno.
// Varios constructores hacen trabajo real -tres levantan un GestorModulos,
// Forms y Knowledge preparan su esquema, IntegrationExtractions lee ajustes-,
// asi que ahora cada uno se crea la primera vez que su ruta lo pide. El
// arranque de esquema de Knowledge del que dependia el portal se movio a
// PortalResource, que es quien lo necesita.
$recurso = static function (callable $fabrica): callable {
    $instancia = null;
    return static function () use (&$instancia, $fabrica): object {
        return $instancia ??= $fabrica();
    };
};

$router    = new Router();
$clients = $recurso(static fn(): ClientsResource => new ClientsResource($pdo, $apiKey));
$capabilities = $recurso(static fn(): CapabilitiesResource => new CapabilitiesResource($pdo, $apiKey));
$agent = $recurso(static fn(): AgentResource => new AgentResource($pdo, $apiKey));
$prospects = $recurso(static fn(): ProspectsResource => new ProspectsResource($pdo, $apiKey));
$notes = $recurso(static fn(): NotesResource => new NotesResource($pdo, $apiKey));
$tickets = $recurso(static fn(): TicketsResource => new TicketsResource($pdo, $apiKey));
$webhooks = $recurso(static fn(): WebhooksResource => new WebhooksResource($pdo, $apiKey));
$inbound = $recurso(static fn(): InboundResource => new InboundResource($pdo, $apiKey));
$staff = $recurso(static fn(): StaffResource => new StaffResource($pdo, $apiKey));
$staffModules = $recurso(static fn(): StaffModulesResource => new StaffModulesResource($pdo, $apiKey));
$companionModules = $recurso(static fn(): CompanionModulesResource => new CompanionModulesResource($pdo));
$integrationExtractions = $recurso(static fn(): IntegrationExtractionsResource => new IntegrationExtractionsResource($pdo, $apiKey));
$extractions = $recurso(static fn(): ExtractionsResource => new ExtractionsResource($pdo, $apiKey));
$googleAdsLeads = $recurso(static fn(): GoogleAdsLeadsResource => new GoogleAdsLeadsResource($pdo));
$tasks = $recurso(static fn(): TasksResource => new TasksResource($pdo, $apiKey));
$calendar = $recurso(static fn(): CalendarResource => new CalendarResource($pdo, $apiKey));
$dashboard = $recurso(static fn(): DashboardResource => new DashboardResource($pdo, $apiKey));
$booking = $recurso(static fn(): BookingResource => new BookingResource($pdo, $apiKey));
$commercialDocuments = $recurso(static fn(): CommercialDocumentsResource => new CommercialDocumentsResource($pdo, $apiKey));
$expenses = $recurso(static fn(): ExpensesResource => new ExpensesResource($pdo, $apiKey));
$fiscalInvoices = $recurso(static fn(): FiscalInvoicesResource => new FiscalInvoicesResource($pdo, $apiKey));
$financeComposer = $recurso(static fn(): FinanceComposerResource => new FinanceComposerResource($pdo, $apiKey));
$emails = $recurso(static fn(): EmailsResource => new EmailsResource($pdo, $apiKey));
$mailThreads = $recurso(static fn(): MailThreadsResource => new MailThreadsResource($pdo, $apiKey));
$knowledge = $recurso(static fn(): KnowledgeResource => new KnowledgeResource($pdo, $apiKey));
$forms = $recurso(static fn(): FormsResource => new FormsResource($pdo, $apiKey));
$communicationPreferences = $recurso(static fn(): CommunicationPreferencesResource => new CommunicationPreferencesResource($pdo, $apiKey));
$campaignSuppressions = $recurso(static fn(): CampaignSuppressionsResource => new CampaignSuppressionsResource($pdo, $apiKey));
$emailCampaigns = $recurso(static fn(): EmailCampaignsResource => new EmailCampaignsResource($pdo, $apiKey));
$portal = $recurso(static fn(): PortalResource => new PortalResource($pdo));
$portalModules = $recurso(static fn(): PortalModulesResource => new PortalModulesResource($pdo));
$mobileGoogleAuth = $recurso(static fn(): MobileGoogleAuthResource => new MobileGoogleAuthResource($pdo, $apiKey));
$mcp = $recurso(static fn(): McpResource => new McpResource($pdo, $apiKey));
$mcpDeveloper = $recurso(static fn(): McpDeveloperResource => new McpDeveloperResource($pdo, $apiKey));
$erpLogistics = $recurso(static fn(): ErpLogisticsResource => new ErpLogisticsResource($pdo, $apiKey));

$router->add('GET',    '/capabilities',       fn($p) => $capabilities()->show());
$router->add('GET',    '/mcp', fn($p) => $mcp()->stream());
$router->add('POST',   '/mcp', fn($p) => $mcp()->handle());
$router->add('GET',    '/mcp/developer', fn($p) => $mcpDeveloper()->stream());
$router->add('POST',   '/mcp/developer', fn($p) => $mcpDeveloper()->handle());
$router->add('GET',    '/agent/capabilities', fn($p) => $agent()->capabilities());
$router->add('GET',    '/agent/health', fn($p) => $agent()->health());
$router->add('GET',    '/agent/runtime-profile', fn($p) => $agent()->runtimeProfile());
$router->add('GET',    '/agent/workspace', fn($p) => $agent()->workspace());
$router->add('GET',    '/agent/modules', fn($p) => $agent()->modules());
$router->add('GET',    '/agent/modules/{slug}', fn($p) => $agent()->module((string) $p['slug']));
$router->add('GET',    '/agent/modules/{slug}/views/{view_id}', fn($p) => $agent()->moduleView((string) $p['slug'], (string) $p['view_id']));
$router->add('GET',    '/agent/modules/{slug}/records', fn($p) => $agent()->moduleRecords((string) $p['slug']));
$router->add('GET',    '/agent/modules/{slug}/records/{id}', fn($p) => $agent()->moduleRecord((string) $p['slug'], (int) $p['id']));
$router->add('GET',    '/agent/modules/{slug}/operations/{operation}', fn($p) => $agent()->moduleOperation((string) $p['slug'], (string) $p['operation'], 'GET'));
$router->add('POST',   '/agent/modules/{slug}/operations/{operation}', fn($p) => $agent()->moduleOperation((string) $p['slug'], (string) $p['operation'], 'POST'));
$router->add('GET',    '/agent/protocols', fn($p) => $agent()->protocols());
$router->add('GET',    '/agent/corechat/bootstrap', fn($p) => $agent()->coreChatBootstrap());
$router->add('GET',    '/agent/corechat/mentions', fn($p) => $agent()->coreChatMentions());
$router->add('PATCH',  '/agent/corechat/messages/{id}', fn($p) => $agent()->coreChatUpdateMessage((int) $p['id']));
$router->add('DELETE', '/agent/corechat/messages/{id}', fn($p) => $agent()->coreChatDeleteMessage((int) $p['id']));
$router->add('POST',   '/agent/corechat/messages/{id}/support', fn($p) => $agent()->coreChatSupportMessage((int) $p['id']));
$router->add('POST',   '/agent/corechat/messages/{id}/favorite', fn($p) => $agent()->coreChatFavoriteMessage((int) $p['id']));
$router->add('GET',    '/agent/corechat/topics/{id}', fn($p) => $agent()->coreChatTopic((int) $p['id']));
$router->add('GET',    '/agent/corechat/topics/{id}/summary', fn($p) => $agent()->coreChatSummary((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/messages', fn($p) => $agent()->coreChatPostMessage((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/summary-message', fn($p) => $agent()->coreChatPostSummary((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/tasks', fn($p) => $agent()->coreChatCreateTask((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/commands', fn($p) => $agent()->coreChatCommand((int) $p['id']));
$router->add('POST',   '/agent/corechat/channels', fn($p) => $agent()->coreChatCreateChannel());
$router->add('PATCH',  '/agent/corechat/channels/{id}', fn($p) => $agent()->coreChatRenameChannel((int) $p['id']));
$router->add('POST',   '/agent/corechat/channels/{id}/archive', fn($p) => $agent()->coreChatArchiveChannel((int) $p['id']));
$router->add('DELETE', '/agent/corechat/channels/{id}', fn($p) => $agent()->coreChatDeleteChannel((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics', fn($p) => $agent()->coreChatCreateTopic());
$router->add('PATCH',  '/agent/corechat/topics/{id}', fn($p) => $agent()->coreChatRenameTopic((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/archive', fn($p) => $agent()->coreChatArchiveTopic((int) $p['id']));
$router->add('DELETE', '/agent/corechat/topics/{id}', fn($p) => $agent()->coreChatDeleteTopic((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/move', fn($p) => $agent()->coreChatMoveTopic((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/status', fn($p) => $agent()->coreChatSetTopicStatus((int) $p['id']));
$router->add('POST',   '/agent/corechat/topics/{id}/follow-mode', fn($p) => $agent()->coreChatSetTopicFollowMode((int) $p['id']));
$router->add('GET',    '/agent/search', fn($p) => $agent()->search());
$router->add('GET',    '/agent/entities/{entity_type}/{id}', fn($p) => $agent()->entityContext((string) $p['entity_type'], (int) $p['id']));
$router->add('GET',    '/agent/related/{entity_type}/{id}/{collection}', fn($p) => $agent()->relatedCollection((string) $p['entity_type'], (int) $p['id'], (string) $p['collection']));
$router->add('GET',    '/agent/knowledge', fn($p) => $agent()->knowledgeDocument());
$router->add('GET',    '/agent/knowledge/sections/{section}', fn($p) => $agent()->knowledgeSection((string) $p['section']));
$router->add('GET',    '/agent/knowledge/changes', fn($p) => $agent()->knowledgeChanges());
$router->add('GET',    '/agent/instructions.md', fn($p) => $agent()->instructionsMarkdown());
$router->add('GET',    '/agent/memory', fn($p) => $agent()->memoryIndex());
$router->add('POST',   '/agent/memory', fn($p) => $agent()->memoryStore());
$router->add('PATCH',  '/agent/memory/{id}', fn($p) => $agent()->memoryUpdate((int) $p['id']));
$router->add('DELETE', '/agent/memory/{id}', fn($p) => $agent()->memoryDelete((int) $p['id']));
$router->add('PATCH',  '/agent/tenant/profile', fn($p) => $agent()->tenantProfileUpdate());
$router->add('POST',   '/agent/actions/{action}', fn($p) => $agent()->execute((string) $p['action']));
$router->add('POST',   '/companion/modules/{slug}/{operation}', fn($p) => $companionModules()->operation((string) $p['slug'], (string) $p['operation']));
$router->add('GET',    '/companion/modules/{slug}/{operation}', fn($p) => $companionModules()->operation((string) $p['slug'], (string) $p['operation']));

// Documentos comerciales y correo saliente
$router->add('GET',    '/commercial-documents', fn($p) => $commercialDocuments()->index());
$router->add('POST',   '/commercial-documents', fn($p) => $commercialDocuments()->store());
$router->add('GET',    '/commercial-documents/{type}/{id}', fn($p) => $commercialDocuments()->show((string) $p['type'], (int) $p['id']));
$router->add('PATCH',  '/commercial-documents/{type}/{id}', fn($p) => $commercialDocuments()->update((string) $p['type'], (int) $p['id']));
$router->add('PUT',    '/commercial-documents/{type}/{id}', fn($p) => $commercialDocuments()->update((string) $p['type'], (int) $p['id']));
$router->add('POST',   '/commercial-documents/proposal/{id}/convert-to-budget', fn($p) => $commercialDocuments()->convertProposal((int) $p['id']));
$router->add('POST',   '/commercial-documents/{type}/{id}/send-email', fn($p) => $commercialDocuments()->sendEmail((string) $p['type'], (int) $p['id']));
$router->add('GET',    '/expenses', fn($p) => $expenses()->index());
$router->add('GET',    '/erp/{resource}', fn($p) => $erpLogistics()->show((string) $p['resource']));
$router->add('POST',   '/expenses', fn($p) => $expenses()->store());
$router->add('GET',    '/expenses/{id}', fn($p) => $expenses()->show((int) $p['id']));
$router->add('PATCH',  '/expenses/{id}', fn($p) => $expenses()->update((int) $p['id']));
$router->add('PUT',    '/expenses/{id}', fn($p) => $expenses()->update((int) $p['id']));
$router->add('DELETE', '/expenses/{id}', fn($p) => $expenses()->delete((int) $p['id']));
$router->add('GET',    '/emails/logs', fn($p) => $emails()->index());
$router->add('GET',    '/emails/logs/{id}', fn($p) => $emails()->show((int) $p['id']));
$router->add('POST',   '/emails/send', fn($p) => $emails()->send());
$router->add('GET',    '/communication-preferences', fn($p) => $communicationPreferences()->show());
$router->add('PATCH',  '/communication-preferences', fn($p) => $communicationPreferences()->update());
$router->add('POST',   '/communication-preferences', fn($p) => $communicationPreferences()->update());
$router->add('GET',    '/campaign-suppressions', fn($p) => $campaignSuppressions()->index());
$router->add('POST',   '/campaign-suppressions', fn($p) => $campaignSuppressions()->store());
$router->add('POST',   '/campaign-suppressions/release', fn($p) => $campaignSuppressions()->release());
$router->add('GET',    '/campaigns', fn($p) => $emailCampaigns()->index());
$router->add('POST',   '/campaigns', fn($p) => $emailCampaigns()->store());
$router->add('GET',    '/campaigns/{id}', fn($p) => $emailCampaigns()->show((int) $p['id']));
$router->add('PATCH',  '/campaigns/{id}', fn($p) => $emailCampaigns()->update((int) $p['id']));
$router->add('PUT',    '/campaigns/{id}', fn($p) => $emailCampaigns()->update((int) $p['id']));
$router->add('POST',   '/campaigns/{id}/dispatch', fn($p) => $emailCampaigns()->dispatch((int) $p['id']));
$router->add('POST',   '/campaigns/{id}/pause', fn($p) => $emailCampaigns()->control((int) $p['id'], 'pause'));
$router->add('POST',   '/campaigns/{id}/resume', fn($p) => $emailCampaigns()->control((int) $p['id'], 'resume'));
$router->add('POST',   '/campaigns/{id}/cancel', fn($p) => $emailCampaigns()->control((int) $p['id'], 'cancel'));
$router->add('GET',    '/campaigns/{id}/deliveries', fn($p) => $emailCampaigns()->deliveries((int) $p['id']));
$router->add('GET',    '/campaigns/{id}/events', fn($p) => $emailCampaigns()->events((int) $p['id']));
$router->add('GET',    '/mail/threads', fn($p) => $mailThreads()->index());
$router->add('GET',    '/mail/threads/{id}', fn($p) => $mailThreads()->show((int) $p['id']));
$router->add('POST',   '/mail/threads/{id}/reply', fn($p) => $mailThreads()->reply((int) $p['id']));
$router->add('POST',   '/mail/threads/{id}/assign', fn($p) => $mailThreads()->assign((int) $p['id']));
$router->add('POST',   '/mail/threads/{id}/link', fn($p) => $mailThreads()->link((int) $p['id']));
$router->add('POST',   '/mail/threads/{id}/convert-to-ticket', fn($p) => $mailThreads()->convertToTicket((int) $p['id']));
$router->add('GET',    '/knowledge/books', fn($p) => $knowledge()->books());
$router->add('GET',    '/knowledge/books/{id}', fn($p) => $knowledge()->showBook((int) $p['id']));
$router->add('POST',   '/knowledge/books', fn($p) => $knowledge()->createBook());
$router->add('PATCH',  '/knowledge/books/{id}', fn($p) => $knowledge()->updateBook((int) $p['id']));
$router->add('DELETE', '/knowledge/books/{id}', fn($p) => $knowledge()->deleteBook((int) $p['id']));
$router->add('POST',   '/knowledge/books/{id}/members', fn($p) => $knowledge()->saveBookMembers((int) $p['id']));
$router->add('POST',   '/knowledge/books/{id}/portal-access', fn($p) => $knowledge()->bookPortalAccess((int) $p['id']));
$router->add('GET',    '/knowledge/articles', fn($p) => $knowledge()->articles());
$router->add('GET',    '/knowledge/articles/{id}', fn($p) => $knowledge()->showArticle((int) $p['id']));
$router->add('POST',   '/knowledge/articles', fn($p) => $knowledge()->createArticle());
$router->add('PATCH',  '/knowledge/articles/{id}', fn($p) => $knowledge()->updateArticle((int) $p['id']));
$router->add('DELETE', '/knowledge/articles/{id}', fn($p) => $knowledge()->deleteArticle((int) $p['id']));
$router->add('POST',   '/knowledge/articles/{id}/members', fn($p) => $knowledge()->saveArticleMembers((int) $p['id']));
$router->add('POST',   '/knowledge/articles/{id}/portal-access', fn($p) => $knowledge()->articlePortalAccess((int) $p['id']));
$router->add('GET',    '/knowledge/pages', fn($p) => $knowledge()->pages());
$router->add('GET',    '/knowledge/pages/{id}', fn($p) => $knowledge()->showPage((int) $p['id']));
$router->add('POST',   '/knowledge/pages', fn($p) => $knowledge()->createPage());
$router->add('PATCH',  '/knowledge/pages/{id}', fn($p) => $knowledge()->updatePage((int) $p['id']));
$router->add('POST',   '/knowledge/pages/{id}/publish', fn($p) => $knowledge()->publishPage((int) $p['id']));
$router->add('DELETE', '/knowledge/pages/{id}', fn($p) => $knowledge()->deletePage((int) $p['id']));
$router->add('POST',   '/knowledge/pages/{id}/steps', fn($p) => $knowledge()->savePageSteps((int) $p['id']));
$router->add('POST',   '/knowledge/pages/{id}/tags', fn($p) => $knowledge()->savePageTags((int) $p['id']));
$router->add('POST',   '/knowledge/pages/{id}/order', fn($p) => $knowledge()->updatePageOrder((int) $p['id']));
$router->add('GET',    '/knowledge/pages/{id}/revisions', fn($p) => $knowledge()->pageRevisions((int) $p['id']));
$router->add('POST',   '/knowledge/pages/{id}/revisions/{revision_id}/restore', fn($p) => $knowledge()->restorePageRevision((int) $p['id'], (int) $p['revision_id']));
$router->add('POST',   '/knowledge/pages/{id}/attachments', fn($p) => $knowledge()->uploadPageAttachment((int) $p['id']));
$router->add('GET',    '/knowledge/attachments/{id}', fn($p) => $knowledge()->downloadAttachment((int) $p['id']));
$router->add('GET',    '/forms/templates', fn($p) => $forms()->templates());
$router->add('GET',    '/forms', fn($p) => $forms()->index());
$router->add('POST',   '/forms', fn($p) => $forms()->store());
$router->add('GET',    '/forms/{id}', fn($p) => $forms()->show((int) $p['id']));
$router->add('PATCH',  '/forms/{id}', fn($p) => $forms()->update((int) $p['id']));
$router->add('PUT',    '/forms/{id}', fn($p) => $forms()->update((int) $p['id']));
$router->add('DELETE', '/forms/{id}', fn($p) => $forms()->delete((int) $p['id']));
$router->add('POST',   '/forms/{id}/duplicate', fn($p) => $forms()->duplicate((int) $p['id']));
$router->add('POST',   '/forms/{id}/publish', fn($p) => $forms()->publish((int) $p['id']));
$router->add('GET',    '/forms/{id}/submissions', fn($p) => $forms()->submissions((int) $p['id']));
$router->add('POST',   '/forms/{id}/public-links', fn($p) => $forms()->createPublicLink((int) $p['id']));
$router->add('GET',    '/form-submissions', fn($p) => $forms()->submissions(null));
$router->add('GET',    '/form-submissions/{id}', fn($p) => $forms()->showSubmission((int) $p['id']));
$router->add('PATCH',  '/form-submissions/{id}', fn($p) => $forms()->updateSubmission((int) $p['id']));
$router->add('PUT',    '/form-submissions/{id}', fn($p) => $forms()->updateSubmission((int) $p['id']));
$router->add('POST',   '/form-submissions/{id}/link', fn($p) => $forms()->linkSubmission((int) $p['id']));
$router->add('POST',   '/mail/messages/{id}/forward', fn($p) => $mailThreads()->forwardMessage((int) $p['id']));
$router->add('GET',    '/mail/attachments/{id}', fn($p) => $mailThreads()->showAttachment((int) $p['id']));

// Clientes
$router->add('GET',    '/clients/tags',        fn($p) => $clients()->tagsCatalog());
$router->add('GET',    '/clients',             fn($p) => $clients()->index());
$router->add('POST',   '/clients',             fn($p) => $clients()->store());
$router->add('GET',    '/clients/{id}',        fn($p) => $clients()->show((int)$p['id']));
$router->add('PUT',    '/clients/{id}',        fn($p) => $clients()->update((int)$p['id']));
$router->add('PATCH',  '/clients/{id}',        fn($p) => $clients()->update((int)$p['id']));
$router->add('POST',   '/clients/{id}/notes',  fn($p) => $clients()->addNote((int)$p['id']));
$router->add('POST',   '/clients/{id}/interactions', fn($p) => $clients()->addInteraction((int)$p['id']));
$router->add('POST',   '/clients/{id}/tags',   fn($p) => $clients()->assignTag((int)$p['id']));
$router->add('DELETE', '/clients/{id}/tags/{tag_id}', fn($p) => $clients()->unassignTag((int)$p['id'], (int)$p['tag_id']));
$router->add('POST',   '/clients/{id}/staff/{user_id}', fn($p) => $clients()->assignStaff((int)$p['id'], (int)$p['user_id']));
$router->add('DELETE', '/clients/{id}/staff/{user_id}', fn($p) => $clients()->unassignStaff((int)$p['id'], (int)$p['user_id']));
$router->add('PATCH',  '/clients/{id}/portal', fn($p) => $clients()->updatePortal((int)$p['id']));
$router->add('POST',   '/clients/{id}/portal/reset-password', fn($p) => $clients()->sendPortalReset((int)$p['id']));
$router->add('POST',   '/clients/{id}/interaction-to-task', fn($p) => $clients()->interactionToTask((int)$p['id']));

// Prospectos
$router->add('GET',    '/prospects',           fn($p) => $prospects()->index());
$router->add('POST',   '/prospects',           fn($p) => $prospects()->store());
$router->add('GET',    '/prospects/{id}',      fn($p) => $prospects()->show((int)$p['id']));
$router->add('PUT',    '/prospects/{id}',      fn($p) => $prospects()->update((int)$p['id']));
$router->add('PATCH',  '/prospects/{id}',      fn($p) => $prospects()->update((int)$p['id']));
$router->add('POST',   '/prospects/{id}/convert', fn($p) => $prospects()->convert((int)$p['id']));
$router->add('POST',   '/prospects/{id}/interactions', fn($p) => $prospects()->addInteraction((int)$p['id']));
$router->add('POST',   '/prospects/{id}/labels', fn($p) => $prospects()->assignLabel((int)$p['id']));
$router->add('DELETE', '/prospects/{id}/labels/{label_id}', fn($p) => $prospects()->unassignLabel((int)$p['id'], (int)$p['label_id']));
$router->add('PATCH',  '/prospects/{id}/followup', fn($p) => $prospects()->updateFollowup((int)$p['id']));
$router->add('POST',   '/prospects/{id}/interaction-to-task', fn($p) => $prospects()->interactionToTask((int)$p['id']));

// Notas
$router->add('GET',    '/notes',               fn($p) => $notes()->index());
$router->add('POST',   '/notes',               fn($p) => $notes()->store());
$router->add('GET',    '/notes/{id}',          fn($p) => $notes()->show((int)$p['id']));
$router->add('PUT',    '/notes/{id}',          fn($p) => $notes()->update((int)$p['id']));
$router->add('PATCH',  '/notes/{id}',          fn($p) => $notes()->update((int)$p['id']));
$router->add('DELETE', '/notes/{id}',          fn($p) => $notes()->destroy((int)$p['id']));

// Tickets
$router->add('GET',    '/tickets',             fn($p) => $tickets()->index());
$router->add('POST',   '/tickets',             fn($p) => $tickets()->store());
$router->add('GET',    '/tickets/{id}',        fn($p) => $tickets()->show((int)$p['id']));
$router->add('DELETE', '/tickets/{id}',        fn($p) => $tickets()->destroy((int)$p['id']));
$router->add('POST',   '/tickets/{id}/reply',  fn($p) => $tickets()->reply((int)$p['id']));
$router->add('POST',   '/tickets/{id}/close',  fn($p) => $tickets()->close((int)$p['id']));
$router->add('POST',   '/tickets/{id}/reopen', fn($p) => $tickets()->reopen((int)$p['id']));
$router->add('POST',   '/tickets/{id}/tags',   fn($p) => $tickets()->assignTag((int)$p['id']));
$router->add('DELETE', '/tickets/{id}/tags/{tag_id}', fn($p) => $tickets()->unassignTag((int)$p['id'], (int)$p['tag_id']));
$router->add('PATCH',  '/tickets/{id}/contact', fn($p) => $tickets()->upsertContact((int)$p['id']));

// Tareas
$router->add('GET',    '/tasks',               fn($p) => $tasks()->index());
$router->add('POST',   '/tasks',               fn($p) => $tasks()->store());
$router->add('GET',    '/tasks/{id}',          fn($p) => $tasks()->show((int)$p['id']));
$router->add('PUT',    '/tasks/{id}',          fn($p) => $tasks()->update((int)$p['id']));
$router->add('PATCH',  '/tasks/{id}',          fn($p) => $tasks()->update((int)$p['id']));
$router->add('POST',   '/tasks/{id}/complete', fn($p) => $tasks()->complete((int)$p['id']));
$router->add('GET',    '/tasks/{id}/subtasks', fn($p) => $tasks()->subtasks((int)$p['id']));
$router->add('POST',   '/tasks/{id}/subtasks', fn($p) => $tasks()->createSubtask((int)$p['id']));
$router->add('PATCH',  '/tasks/{id}/subtasks/{subtask_id}', fn($p) => $tasks()->updateSubtask((int)$p['id'], (int)$p['subtask_id']));
$router->add('DELETE', '/tasks/{id}/subtasks/{subtask_id}', fn($p) => $tasks()->deleteSubtask((int)$p['id'], (int)$p['subtask_id']));
$router->add('GET',    '/tasks/{id}/thread/messages', fn($p) => $tasks()->threadMessages((int)$p['id']));
$router->add('POST',   '/tasks/{id}/thread/messages', fn($p) => $tasks()->postThreadMessage((int)$p['id']));
$router->add('PATCH',  '/tasks/{id}/status', fn($p) => $tasks()->updateStatus((int)$p['id']));
$router->add('PATCH',  '/tasks/{id}/due-date', fn($p) => $tasks()->updateDueDate((int)$p['id']));
$router->add('POST',   '/tasks/labels', fn($p) => $tasks()->createLabel());
$router->add('POST',   '/tasks/categories', fn($p) => $tasks()->createCategory());

// Calendario y dashboard
$router->add('GET',    '/calendar/events',     fn($p) => $calendar()->events());
$router->add('POST',   '/calendar/events',     fn($p) => $calendar()->store());
$router->add('GET',    '/calendar/events/{id}', fn($p) => $calendar()->show((int)$p['id']));
$router->add('PATCH',  '/calendar/events/{id}', fn($p) => $calendar()->update((int)$p['id']));
$router->add('DELETE', '/calendar/events/{id}', fn($p) => $calendar()->destroy((int)$p['id']));
$router->add('POST',   '/calendar/events/{id}/move', fn($p) => $calendar()->move((int)$p['id']));
$router->add('POST',   '/calendar/events/{id}/resize', fn($p) => $calendar()->resize((int)$p['id']));
$router->add('POST',   '/calendar/events/{id}/invite', fn($p) => $calendar()->invite((int)$p['id']));
$router->add('POST',   '/calendar/events/{id}/remind', fn($p) => $calendar()->remind((int)$p['id']));
$router->add('GET',    '/dashboard',           fn($p) => $dashboard()->show());

// Booking
$router->add('GET',    '/booking/services', fn($p) => $booking()->services());
$router->add('POST',   '/booking/services', fn($p) => $booking()->storeService());
$router->add('PUT',    '/booking/services/{id}', fn($p) => $booking()->updateService((int) $p['id']));
$router->add('PATCH',  '/booking/services/{id}', fn($p) => $booking()->updateService((int) $p['id']));
$router->add('DELETE', '/booking/services/{id}', fn($p) => $booking()->deleteService((int) $p['id']));
$router->add('GET',    '/booking/profile', fn($p) => $booking()->profile());
$router->add('PATCH',  '/booking/profile', fn($p) => $booking()->updateProfile());
$router->add('GET',    '/booking/capabilities', fn($p) => $booking()->capabilities());
$router->add('GET',    '/booking/settings', fn($p) => $booking()->settings());
$router->add('PATCH',  '/booking/settings', fn($p) => $booking()->updateSettings());
$router->add('GET',    '/booking/groups', fn($p) => $booking()->groups());
$router->add('POST',   '/booking/groups', fn($p) => $booking()->storeGroup());
$router->add('PUT',    '/booking/groups/{id}', fn($p) => $booking()->updateGroup((int) $p['id']));
$router->add('PATCH',  '/booking/groups/{id}', fn($p) => $booking()->updateGroup((int) $p['id']));
$router->add('DELETE', '/booking/groups/{id}', fn($p) => $booking()->deleteGroup((int) $p['id']));
$router->add('GET',    '/booking/resources', fn($p) => $booking()->resources());
$router->add('POST',   '/booking/resources', fn($p) => $booking()->storeResource());
$router->add('PUT',    '/booking/resources/{id}', fn($p) => $booking()->updateResource((int) $p['id']));
$router->add('PATCH',  '/booking/resources/{id}', fn($p) => $booking()->updateResource((int) $p['id']));
$router->add('DELETE', '/booking/resources/{id}', fn($p) => $booking()->deleteResource((int) $p['id']));
$router->add('GET',    '/booking/diary', fn($p) => $booking()->diary());
$router->add('GET',    '/booking/appointments', fn($p) => $booking()->appointments());
$router->add('POST',   '/booking/appointments', fn($p) => $booking()->storeAppointment());
$router->add('GET',    '/booking/appointments/{id}', fn($p) => $booking()->showAppointment((int) $p['id']));
$router->add('PUT',    '/booking/appointments/{id}', fn($p) => $booking()->updateAppointment((int) $p['id']));
$router->add('PATCH',  '/booking/appointments/{id}', fn($p) => $booking()->updateAppointment((int) $p['id']));
$router->add('DELETE', '/booking/appointments/{id}', fn($p) => $booking()->deleteAppointment((int) $p['id']));
$router->add('POST',   '/booking/appointments/{id}/resource', fn($p) => $booking()->assignResource((int) $p['id']));
$router->add('POST',   '/booking/appointments/{id}/status', fn($p) => $booking()->updateAppointmentStatus((int) $p['id']));
$router->add('POST',   '/booking/appointments/{id}/move', fn($p) => $booking()->moveAppointment((int) $p['id']));
$router->add('POST',   '/booking/appointments/{id}/resize', fn($p) => $booking()->resizeAppointment((int) $p['id']));
$router->add('GET',    '/booking/slots', fn($p) => $booking()->slots());

// Webhooks
$router->add('GET',    '/webhooks',            fn($p) => $webhooks()->index());
$router->add('POST',   '/webhooks',            fn($p) => $webhooks()->store());
$router->add('GET',    '/webhooks/{id}',       fn($p) => $webhooks()->show((int)$p['id']));
$router->add('PUT',    '/webhooks/{id}',       fn($p) => $webhooks()->update((int)$p['id']));
$router->add('PATCH',  '/webhooks/{id}',       fn($p) => $webhooks()->update((int)$p['id']));
$router->add('DELETE', '/webhooks/{id}',       fn($p) => $webhooks()->destroy((int)$p['id']));
$router->add('POST',   '/webhooks/{id}/test',  fn($p) => $webhooks()->test((int)$p['id']));

// Inbound mappings + ingestion
$router->add('GET',    '/inbound/mappings',    fn($p) => $inbound()->mappingsIndex());
$router->add('POST',   '/inbound/mappings',    fn($p) => $inbound()->mappingsStore());
$router->add('PATCH',  '/inbound/mappings/{id}', fn($p) => $inbound()->mappingsUpdate((int) $p['id']));
$router->add('DELETE', '/inbound/mappings/{id}', fn($p) => $inbound()->mappingsDelete((int) $p['id']));
$router->add('POST',   '/inbound/mappings/{id}/test', fn($p) => $inbound()->mappingsTest((int) $p['id']));
$router->add('POST',   '/inbound/{event}',     fn($p) => $inbound()->ingest((string) $p['event']));

// Staff App (core)
$router->add('POST',   '/portal/auth/login',   fn($p) => $portal()->login());
$router->add('POST',   '/portal/auth/google/start', fn($p) => $mobileGoogleAuth()->start('client'));
$router->add('POST',   '/portal/auth/google/complete', fn($p) => $mobileGoogleAuth()->complete('client'));
$router->add('GET',    '/portal/auth/me',      fn($p) => $portal()->me());
$router->add('POST',   '/portal/auth/logout',  fn($p) => $portal()->logout());
$router->add('GET',    '/portal/summary',      fn($p) => $portal()->summary());
$router->add('GET',    '/portal/tickets',      fn($p) => $portal()->tickets());
$router->add('POST',   '/portal/tickets',      fn($p) => $portal()->ticketCreate());
$router->add('GET',    '/portal/tickets/{id}', fn($p) => $portal()->ticketShow((int) $p['id']));
$router->add('POST',   '/portal/tickets/{id}/messages', fn($p) => $portal()->ticketPostMessage((int) $p['id']));
$router->add('GET',    '/portal/meetings', fn($p) => $portal()->meetings());
$router->add('GET',    '/portal/meetings/{id}', fn($p) => $portal()->meetingShow((int) $p['id']));
$router->add('GET',    '/portal/knowledge/pages', fn($p) => $portal()->knowledgePages());
$router->add('GET',    '/portal/knowledge/pages/{id}', fn($p) => $portal()->knowledgePage((int) $p['id']));
$router->add('GET',    '/portal/chat/topics', fn($p) => $portal()->chatTopics());
$router->add('GET',    '/portal/chat/topics/{id}', fn($p) => $portal()->chatTopic((int) $p['id']));
$router->add('POST',   '/portal/chat/topics/{id}/messages', fn($p) => $portal()->chatPostMessage((int) $p['id']));
$router->add('GET',    '/portal/budgets', fn($p) => $portal()->budgets());
$router->add('GET',    '/portal/budgets/{id}', fn($p) => $portal()->budgetShow((int) $p['id']));
$router->add('POST',   '/portal/budgets/{id}/decision', fn($p) => $portal()->budgetDecision((int) $p['id']));
$router->add('*',      '/portal/modules/{slug}/{operation}', fn($p) => $portalModules()->operation((string) $p['slug'], (string) $p['operation']));
$router->add('POST',   '/staff/auth/login',    fn($p) => $staff()->login());
$router->add('POST',   '/staff/auth/google/start', fn($p) => $mobileGoogleAuth()->start('staff'));
$router->add('POST',   '/staff/auth/google/complete', fn($p) => $mobileGoogleAuth()->complete('staff'));
$router->add('GET',    '/staff/auth/me',       fn($p) => $staff()->me());
$router->add('POST',   '/staff/auth/heartbeat', fn($p) => $staff()->heartbeat());
$router->add('POST',   '/staff/mobile-push/devices', fn($p) => $staff()->registerPushDevice());
$router->add('DELETE', '/staff/mobile-push/devices', fn($p) => $staff()->unregisterPushDevice());
$router->add('GET',    '/staff/modules',       fn($p) => $staffModules()->index());
$router->add('*',      '/staff/modules/{slug}/{operation}', fn($p) => $staffModules()->operation((string) $p['slug'], (string) $p['operation']));
$router->add('GET',    '/staff/members',       fn($p) => $staff()->members());
$router->add('GET',    '/staff/tasks',         fn($p) => $staff()->tasks());
$router->add('POST',   '/staff/tasks',         fn($p) => $staff()->storeTask());
$router->add('PUT',    '/staff/tasks/{id}',    fn($p) => $staff()->updateTask((int)$p['id']));
$router->add('POST',   '/staff/tasks/{id}/complete', fn($p) => $staff()->completeTask((int)$p['id']));
$router->add('PATCH',  '/staff/tasks/{id}/step', fn($p) => $staff()->moveTaskToStep((int)$p['id']));
$router->add('GET',    '/staff/notes',         fn($p) => $staff()->notes());
$router->add('POST',   '/staff/notes',         fn($p) => $staff()->noteStore());
$router->add('GET',    '/staff/notes/{id}',    fn($p) => $staff()->noteShow((int)$p['id']));
$router->add('PUT',    '/staff/notes/{id}',    fn($p) => $staff()->noteUpdate((int)$p['id']));
$router->add('GET',    '/staff/tickets',       fn($p) => $staff()->tickets());
$router->add('GET',    '/staff/tickets/{id}',  fn($p) => $staff()->ticketShow((int) $p['id']));
$router->add('GET',    '/staff/clients',       fn($p) => $staff()->clients());
$router->add('POST',   '/staff/clients',       fn($p) => $staff()->clientStore());
$router->add('GET',    '/staff/clients/{id}/context', fn($p) => $staff()->entityContext('client', (int) $p['id']));
$router->add('GET',    '/staff/clients/{id}',  fn($p) => $staff()->clientShow((int) $p['id']));
$router->add('GET',    '/staff/prospects',     fn($p) => $staff()->prospects());
$router->add('POST',   '/staff/prospects',     fn($p) => $staff()->prospectStore());
$router->add('GET',    '/staff/prospects/{id}/context', fn($p) => $staff()->entityContext('prospect', (int) $p['id']));
$router->add('GET',    '/staff/prospects/{id}', fn($p) => $staff()->prospectShow((int) $p['id']));
$router->add('GET',    '/staff/forms',         fn($p) => $staff()->forms());
$router->add('GET',    '/staff/forms/{id}/submissions', fn($p) => $staff()->formSubmissions((int) $p['id']));
$router->add('GET',    '/staff/form-submissions/{id}', fn($p) => $staff()->formSubmissionShow((int) $p['id']));
$router->add('GET',    '/staff/bookings',      fn($p) => $staff()->bookings());
$router->add('GET',    '/staff/bookings/{id}', fn($p) => $staff()->bookingShow((int) $p['id']));
$router->add('GET',    '/staff/calendar',      fn($p) => $staff()->calendar());
$router->add('POST',   '/staff/calendar',      fn($p) => $staff()->storeCalendarEvent());
$router->add('GET',    '/staff/calendar/{type}/{id}', fn($p) => $staff()->calendarItemShow((string) $p['type'], (int) $p['id']));
$router->add('GET',    '/staff/corechat/bootstrap', fn($p) => $staff()->coreChatBootstrap());
$router->add('GET',    '/staff/corechat/channels/{id}/topics', fn($p) => $staff()->coreChatBootstrap((int) $p['id']));
$router->add('POST',   '/staff/corechat/topics', fn($p) => $staff()->coreChatCreateTopic());
$router->add('GET',    '/staff/corechat/topics/{id}', fn($p) => $staff()->coreChatTopic((int) $p['id']));
$router->add('POST',   '/staff/corechat/topics/{id}/messages', fn($p) => $staff()->coreChatPostMessage((int) $p['id']));
$router->add('GET',    '/staff/corechat/references/{type}/{id}', fn($p) => $staff()->coreChatReference((string) $p['type'], (int) $p['id']));
$router->add('GET',    '/staff/commercial-documents', fn($p) => $staff()->commercialDocuments());
$router->add('POST',   '/staff/commercial-documents', fn($p) => $staff()->commercialDocumentStore());
$router->add('GET',    '/staff/commercial-documents/{type}/{id}', fn($p) => $staff()->commercialDocumentShow((string) $p['type'], (int) $p['id']));
$router->add('GET',    '/staff/commercial-documents/{type}/{id}/pdf', fn($p) => $staff()->commercialDocumentPdf((string) $p['type'], (int) $p['id']));
$router->add('PUT',    '/staff/commercial-documents/{type}/{id}', fn($p) => $staff()->commercialDocumentUpdate((string) $p['type'], (int) $p['id']));
$router->add('POST',   '/staff/commercial-documents/{type}/{id}/send-email', fn($p) => $staff()->commercialDocumentSendEmail((string) $p['type'], (int) $p['id']));
$router->add('GET',    '/staff/finance/composer/{type}', fn($p) => $financeComposer()->schema((string) $p['type']));
$router->add('GET',    '/staff/expenses', fn($p) => $expenses()->staffIndex());
$router->add('POST',   '/staff/expenses', fn($p) => $expenses()->staffStore());
$router->add('GET',    '/staff/expenses/{id}', fn($p) => $expenses()->staffShow((int) $p['id']));
$router->add('PUT',    '/staff/expenses/{id}', fn($p) => $expenses()->staffUpdate((int) $p['id']));
$router->add('DELETE', '/staff/expenses/{id}', fn($p) => $expenses()->staffDelete((int) $p['id']));
$router->add('GET',    '/staff/fiscal-invoices', fn($p) => $fiscalInvoices()->staffIndex());
$router->add('GET',    '/staff/fiscal-invoices/{id}', fn($p) => $fiscalInvoices()->staffShow((int) $p['id']));
$router->add('PUT',    '/staff/fiscal-invoices/{id}', fn($p) => $fiscalInvoices()->staffUpdateDraft((int) $p['id']));
$router->add('POST',   '/staff/fiscal-invoices/{id}/rectification-draft', fn($p) => $fiscalInvoices()->staffCreateRectificationDraft((int) $p['id']));
$router->add('POST',   '/staff/fiscal-invoices', fn($p) => $fiscalInvoices()->staffStoreDraft());
$router->add('POST',   '/staff/extractions/import', fn($p) => $staff()->importExtractions());
$router->add('POST',   '/staff/extractions/upload-image', fn($p) => $staff()->uploadExtractionImage());

// Integraciones automatizadas (n8n / similares)
$router->add('GET',    '/integrations/extractions/records', fn($p) => $integrationExtractions()->records());
$router->add('GET',    '/integrations/extractions/export/n8n', fn($p) => $integrationExtractions()->exportN8n());
$router->add('POST',   '/integrations/extractions/records/mark-contacted', fn($p) => $integrationExtractions()->markContacted());
$router->add('POST',   '/integrations/extractions/records/update-contact-status', fn($p) => $integrationExtractions()->updateContactStatus());
$router->add('GET',    '/extractions', fn($p) => $extractions()->index());
$router->add('GET',    '/extractions/{id}', fn($p) => $extractions()->show((int) $p['id']));
$router->add('PATCH',  '/extractions/{id}', fn($p) => $extractions()->update((int) $p['id']));
$router->add('POST',   '/extractions/{id}/contact-attempts', fn($p) => $extractions()->registerContactAttempt((int) $p['id']));
$router->add('POST',   '/integrations/google-ads/lead', fn($p) => $googleAdsLeads()->ingest());

$router->dispatch($method, $requestPath);
