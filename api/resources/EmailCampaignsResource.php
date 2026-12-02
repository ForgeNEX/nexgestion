<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;
use PDOException;
use Throwable;

require_once dirname(__DIR__, 2) . '/actions/mensajes/_dispatch_utils.php';
require_once dirname(__DIR__, 2) . '/src/Mail/campaign_preferences.php';

final class EmailCampaignsResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:read');

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        $status = strtolower(trim((string) ($_GET['status'] ?? '')));
        $provider = strtolower(trim((string) ($_GET['provider'] ?? '')));
        $search = trim((string) ($_GET['q'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(c.status, \'\'))) = :status';
            $params[':status'] = $status;
        }
        if ($provider !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(c.delivery_provider, \'\'))) = :provider';
            $params[':provider'] = $provider;
        }
        if ($search !== '') {
            $where[] = 'LOWER(COALESCE(c.subject, \'\')) LIKE LOWER(:q)';
            $params[':q'] = '%' . $search . '%';
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM email_campaigns c WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                COALESCE(d.total_deliveries, 0) AS total_deliveries,
                COALESCE(d.sent_deliveries, 0) AS sent_deliveries,
                COALESCE(d.failed_deliveries, 0) AS failed_deliveries,
                COALESCE(d.pending_deliveries, 0) AS pending_deliveries
            FROM email_campaigns c
            LEFT JOIN (
                SELECT
                    campaign_id,
                    COUNT(*) AS total_deliveries,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_deliveries,
                    SUM(CASE WHEN status IN ('failed', 'cancelled') THEN 1 ELSE 0 END) AS failed_deliveries,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_deliveries
                FROM email_campaign_deliveries
                GROUP BY campaign_id
            ) d ON d.campaign_id = c.id
            WHERE {$whereSql}
            ORDER BY COALESCE(c.scheduled_at, c.created_at) DESC, c.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = array_map(fn(array $row): array => $this->decorateCampaignRow($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

        Response::json([
            'ok' => true,
            'message' => 'Campañas email',
            'data' => $items,
            'count' => count($items),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil(max(1, $total) / $limit),
        ]);
    }

    public function show(int $campaignId): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:read');
        $campaign = $this->fetchCampaign($campaignId);
        if ($campaign === null) {
            Response::notFound('Campaña');
        }

        $deliveries = [];
        $events = [];
        if (in_array(strtolower(trim((string) ($_GET['include'] ?? ''))), ['all', 'deliveries'], true)) {
            $deliveries = $this->fetchDeliveries($campaignId);
        }
        if (in_array(strtolower(trim((string) ($_GET['include'] ?? ''))), ['all', 'events'], true)) {
            $events = $this->fetchEvents($campaignId);
        }

        $payload = $this->decorateCampaignRow($campaign);
        if ($deliveries !== []) {
            $payload['deliveries'] = $deliveries;
        }
        if ($events !== []) {
            $payload['events'] = $events;
        }

        Response::ok($payload, 'Campaña email');
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:write');
        $body = $this->jsonBody();

        $subject = trim((string) ($body['subject'] ?? ''));
        $content = trim((string) ($body['content'] ?? ''));
        if ($subject === '' || $content === '') {
            Response::validation('Asunto y contenido son obligatorios.', [
                ['field' => 'subject', 'message' => 'Campo obligatorio.'],
                ['field' => 'content', 'message' => 'Campo obligatorio.'],
            ]);
        }

        $filters = $this->buildFilters($body);
        $templateId = max(0, (int) ($body['template_id'] ?? 0));
        $provider = strtolower(trim((string) ($body['delivery_provider'] ?? 'default')));
        if (!in_array($provider, ['default', 'brevo', 'smtp', 'resend'], true)) {
            $provider = 'default';
        }
        $dripRate = min(60, max(1, (int) ($body['drip_rate'] ?? 5)));
        $dispatchNow = $this->isTruthy($body['dispatch_now'] ?? false);
        $scheduledAt = $this->normalizeDatetime((string) ($body['scheduled_at'] ?? ''));
        if ($dispatchNow) {
            $scheduledAt = null;
        }
        $status = $scheduledAt !== null ? 'scheduled' : 'draft';

        $payloadFilters = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payloadFilters) || $payloadFilters === '') {
            $payloadFilters = '{}';
        }
        $payloadAttachments = '[]';

        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO email_campaigns (
                    subject, content, filters, attachments, status, drip_rate, scheduled_at,
                    template_id, template_snapshot_subject, template_snapshot_content, delivery_provider
                ) VALUES (
                    :subject, :content, :filters, :attachments, :status, :drip_rate, :scheduled_at,
                    :template_id, :template_snapshot_subject, :template_snapshot_content, :delivery_provider
                )
            ');
            $stmt->execute([
                ':subject' => $subject,
                ':content' => $content,
                ':filters' => $payloadFilters,
                ':attachments' => $payloadAttachments,
                ':status' => $status,
                ':drip_rate' => $dripRate,
                ':scheduled_at' => $scheduledAt,
                ':template_id' => $templateId > 0 ? $templateId : null,
                ':template_snapshot_subject' => $subject,
                ':template_snapshot_content' => $content,
                ':delivery_provider' => $provider,
            ]);
        } catch (PDOException $e) {
            $stmt = $this->pdo->prepare('
                INSERT INTO email_campaigns (subject, content, filters, attachments, status, drip_rate, scheduled_at)
                VALUES (:subject, :content, :filters, :attachments, :status, :drip_rate, :scheduled_at)
            ');
            $stmt->execute([
                ':subject' => $subject,
                ':content' => $content,
                ':filters' => $payloadFilters,
                ':attachments' => $payloadAttachments,
                ':status' => $status,
                ':drip_rate' => $dripRate,
                ':scheduled_at' => $scheduledAt,
            ]);
        }

        $campaignId = (int) $this->pdo->lastInsertId();
        if ($dispatchNow) {
            $dispatch = mensajes_dispatch_campaign($this->pdo, $campaignId);
            if (!($dispatch['ok'] ?? false)) {
                Response::error((string) ($dispatch['error'] ?? 'No se pudo despachar la campaña.'), 422);
            }
        }

        $campaign = $this->fetchCampaign($campaignId);
        Response::created($campaign ? $this->decorateCampaignRow($campaign) : ['id' => $campaignId], 'Campaña creada');
    }

    public function update(int $campaignId): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:write');
        $current = $this->fetchCampaign($campaignId);
        if ($current === null) {
            Response::notFound('Campaña');
        }

        $body = $this->jsonBody();
        $sets = [];
        $params = [':id' => $campaignId];

        if (array_key_exists('subject', $body)) {
            $subject = trim((string) ($body['subject'] ?? ''));
            if ($subject === '') {
                Response::validation('subject no puede quedar vacío.', [['field' => 'subject', 'message' => 'Campo obligatorio.']]);
            }
            $sets[] = 'subject = :subject';
            $params[':subject'] = $subject;
            if ($this->hasColumn('email_campaigns', 'template_snapshot_subject')) {
                $sets[] = 'template_snapshot_subject = :template_snapshot_subject';
                $params[':template_snapshot_subject'] = $subject;
            }
        }
        if (array_key_exists('content', $body)) {
            $content = trim((string) ($body['content'] ?? ''));
            if ($content === '') {
                Response::validation('content no puede quedar vacío.', [['field' => 'content', 'message' => 'Campo obligatorio.']]);
            }
            $sets[] = 'content = :content';
            $params[':content'] = $content;
            if ($this->hasColumn('email_campaigns', 'template_snapshot_content')) {
                $sets[] = 'template_snapshot_content = :template_snapshot_content';
                $params[':template_snapshot_content'] = $content;
            }
        }
        if (array_key_exists('filters', $body) || array_key_exists('filter_province', $body) || array_key_exists('filter_city', $body) || array_key_exists('tags', $body) || array_key_exists('template_key', $body) || array_key_exists('delivery_provider', $body)) {
            $filters = $this->buildFilters($body, is_array($current['filters_decoded'] ?? null) ? $current['filters_decoded'] : []);
            $encodedFilters = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $sets[] = 'filters = :filters';
            $params[':filters'] = is_string($encodedFilters) && $encodedFilters !== '' ? $encodedFilters : '{}';
        }
        if (array_key_exists('drip_rate', $body)) {
            $sets[] = 'drip_rate = :drip_rate';
            $params[':drip_rate'] = min(60, max(1, (int) ($body['drip_rate'] ?? 5)));
        }
        if (array_key_exists('scheduled_at', $body)) {
            $sets[] = 'scheduled_at = :scheduled_at';
            $params[':scheduled_at'] = $this->normalizeDatetime((string) ($body['scheduled_at'] ?? ''));
        }
        if (array_key_exists('status', $body)) {
            $nextStatus = strtolower(trim((string) ($body['status'] ?? '')));
            if (!in_array($nextStatus, ['draft', 'scheduled', 'paused'], true)) {
                Response::validation('status inválido para edición directa.', [['field' => 'status', 'message' => 'Usa draft, scheduled o paused.']]);
            }
            $sets[] = 'status = :status';
            $params[':status'] = $nextStatus;
        }
        if (array_key_exists('delivery_provider', $body) && $this->hasColumn('email_campaigns', 'delivery_provider')) {
            $provider = strtolower(trim((string) ($body['delivery_provider'] ?? 'default')));
            if (!in_array($provider, ['default', 'brevo', 'smtp', 'resend'], true)) {
                $provider = 'default';
            }
            $sets[] = 'delivery_provider = :delivery_provider';
            $params[':delivery_provider'] = $provider;
        }
        if (array_key_exists('template_id', $body) && $this->hasColumn('email_campaigns', 'template_id')) {
            $sets[] = 'template_id = :template_id';
            $params[':template_id'] = max(0, (int) ($body['template_id'] ?? 0)) ?: null;
        }

        if ($sets === []) {
            Response::validation('No se enviaron cambios.', [['field' => '*', 'message' => 'Payload vacío.']]);
        }

        $stmt = $this->pdo->prepare('UPDATE email_campaigns SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $stmt->execute($params);

        $campaign = $this->fetchCampaign($campaignId);
        Response::ok($campaign ? $this->decorateCampaignRow($campaign) : ['id' => $campaignId], 'Campaña actualizada');
    }

    public function dispatch(int $campaignId): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:write');
        $dispatch = mensajes_dispatch_campaign($this->pdo, $campaignId);
        if (!($dispatch['ok'] ?? false)) {
            Response::error((string) ($dispatch['error'] ?? 'No se pudo despachar la campaña.'), 422);
        }
        Response::ok([
            'campaign_id' => $campaignId,
            'queued_recipients' => (int) ($dispatch['queued_recipients'] ?? 0),
            'status' => (string) ($dispatch['status'] ?? 'processing'),
        ], 'Campaña despachada');
    }

    public function control(int $campaignId, string $operation): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:write');
        $result = mensajes_campaign_control($this->pdo, $campaignId, $operation);
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'No se pudo operar la campaña.'), 422);
        }
        Response::ok([
            'campaign_id' => $campaignId,
            'status' => (string) ($result['status'] ?? ''),
            'result_type' => (string) ($result['result_type'] ?? 'campaign_updated'),
        ], 'Campaña actualizada');
    }

    public function deliveries(int $campaignId): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:read');
        if ($this->fetchCampaign($campaignId) === null) {
            Response::notFound('Campaña');
        }
        Response::ok($this->fetchDeliveries($campaignId), 'Entregas de campaña');
    }

    public function events(int $campaignId): never
    {
        Auth::requireScope($this->apiKey, 'campaigns:read');
        if ($this->fetchCampaign($campaignId) === null) {
            Response::notFound('Campaña');
        }
        Response::ok($this->fetchEvents($campaignId), 'Eventos de campaña');
    }

    private function fetchCampaign(int $campaignId): ?array
    {
        if ($campaignId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                COALESCE(d.total_deliveries, 0) AS total_deliveries,
                COALESCE(d.sent_deliveries, 0) AS sent_deliveries,
                COALESCE(d.failed_deliveries, 0) AS failed_deliveries,
                COALESCE(d.pending_deliveries, 0) AS pending_deliveries
            FROM email_campaigns c
            LEFT JOIN (
                SELECT
                    campaign_id,
                    COUNT(*) AS total_deliveries,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_deliveries,
                    SUM(CASE WHEN status IN ('failed', 'cancelled') THEN 1 ELSE 0 END) AS failed_deliveries,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_deliveries
                FROM email_campaign_deliveries
                GROUP BY campaign_id
            ) d ON d.campaign_id = c.id
            WHERE c.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $campaignId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['filters_decoded'] = mensajes_parse_campaign_filters((string) ($row['filters'] ?? ''));
        return $row;
    }

    private function fetchDeliveries(int $campaignId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                id, campaign_id, recipient_name, recipient_email, status, attempts, last_error,
                provider_key, provider_message_id, provider_trace_summary, provider_response_json,
                sent_at, created_at, updated_at
            FROM email_campaign_deliveries
            WHERE campaign_id = :campaign_id
            ORDER BY id DESC
            LIMIT 250
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchEvents(int $campaignId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                id, delivery_id, campaign_id, recipient_email, provider_key, provider_message_id,
                event_key, event_fingerprint, event_at, payload_json, summary, created_at
            FROM email_campaign_delivery_events
            WHERE campaign_id = :campaign_id
            ORDER BY COALESCE(event_at, created_at) DESC, id DESC
            LIMIT 250
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function decorateCampaignRow(array $row): array
    {
        $filters = mensajes_parse_campaign_filters((string) ($row['filters'] ?? ''));
        $attachments = json_decode((string) ($row['attachments'] ?? '[]'), true);
        if (!is_array($attachments)) {
            $attachments = [];
        }
        return [
            'id' => (int) ($row['id'] ?? 0),
            'subject' => (string) ($row['subject'] ?? ''),
            'content' => (string) ($row['content'] ?? ''),
            'status' => strtolower(trim((string) ($row['status'] ?? 'draft'))),
            'drip_rate' => (int) ($row['drip_rate'] ?? 0),
            'scheduled_at' => $row['scheduled_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'delivery_provider' => strtolower(trim((string) ($row['delivery_provider'] ?? ($filters['delivery_provider'] ?? 'default')))),
            'template_id' => isset($row['template_id']) ? ((int) $row['template_id'] ?: null) : null,
            'template_snapshot_subject' => $row['template_snapshot_subject'] ?? null,
            'template_snapshot_content' => $row['template_snapshot_content'] ?? null,
            'filters' => $filters,
            'attachments' => $attachments,
            'audience_estimate' => count(mensajes_build_recipients($this->pdo, $filters)),
            'delivery_totals' => [
                'total' => (int) ($row['total_deliveries'] ?? 0),
                'sent' => (int) ($row['sent_deliveries'] ?? 0),
                'failed' => (int) ($row['failed_deliveries'] ?? 0),
                'pending' => (int) ($row['pending_deliveries'] ?? 0),
            ],
            'preference_center_enabled' => campaign_preferences_base_url($this->pdo) !== null,
        ];
    }

    private function buildFilters(array $body, array $base = []): array
    {
        $filters = $base;
        if (is_array($body['filters'] ?? null)) {
            $filters = $body['filters'];
        }
        if (array_key_exists('filter_province', $body) || array_key_exists('province', $body)) {
            $filters['province'] = trim((string) ($body['filter_province'] ?? $body['province'] ?? ''));
        }
        if (array_key_exists('filter_city', $body) || array_key_exists('city', $body)) {
            $filters['city'] = trim((string) ($body['filter_city'] ?? $body['city'] ?? ''));
        }
        if (array_key_exists('template_key', $body)) {
            $template = strtolower(trim((string) ($body['template_key'] ?? 'standard')));
            if (!in_array($template, ['standard', 'offer', 'newsletter'], true)) {
                $template = 'standard';
            }
            $filters['template'] = $template;
        } elseif (!isset($filters['template'])) {
            $filters['template'] = 'standard';
        }
        if (array_key_exists('delivery_provider', $body)) {
            $provider = strtolower(trim((string) ($body['delivery_provider'] ?? 'default')));
            if (!in_array($provider, ['default', 'brevo', 'smtp', 'resend'], true)) {
                $provider = 'default';
            }
            $filters['delivery_provider'] = $provider;
        } elseif (!isset($filters['delivery_provider'])) {
            $filters['delivery_provider'] = 'default';
        }

        $tags = $body['tags'] ?? ($filters['tags'] ?? []);
        $normalizedTags = [];
        if (is_array($tags)) {
            foreach ($tags as $tag) {
                $tagValue = strtolower(trim((string) $tag));
                if ($tagValue !== '') {
                    $normalizedTags[$tagValue] = $tagValue;
                }
            }
        }
        $filters['tags'] = array_values($normalizedTags);

        return $filters;
    }

    private function normalizeDatetime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d\TH:i', $value);
        if (!$dt instanceof \DateTime) {
            $ts = strtotime($value);
            if ($ts !== false) {
                $dt = new \DateTime('@' . $ts);
                $dt->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            }
        }
        return $dt instanceof \DateTime ? $dt->format('Y-m-d H:i:s') : null;
    }

    private function hasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . ':' . $column;
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $rows = $this->pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    if (strtolower(trim((string) ($row['name'] ?? ''))) === strtolower($column)) {
                        return $cache[$key] = true;
                    }
                }
                return $cache[$key] = false;
            }
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND table_name = :table_name
                  AND column_name = :column_name
            ");
            $stmt->execute([
                ':table_name' => $table,
                ':column_name' => $column,
            ]);
            return $cache[$key] = ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return $cache[$key] = false;
        }
    }

    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'yes', 'on'], true);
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
}
