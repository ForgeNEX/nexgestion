<?php
namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Api\Settings;
use PDO;

class IntegrationExtractionsResource
{
    private array $config;
    private string $authorizedKeyPrefix = '';

    public function __construct(
        private PDO $pdo,
        private array $apiKey = []
    )
    {
        $this->config = Settings::loadExtractionIntegration($this->pdo);
    }

    public function exportN8n(): never
    {
        $this->authorize('can_read_records');
        $items = $this->fetchRecords(true);
        $this->logUsage('export_n8n', ['count' => count($items), 'filters' => $this->sanitizedFilters()]);
        Response::ok(['items' => $items, 'count' => count($items)], 'Extracciones listas para n8n');
    }

    public function records(): never
    {
        $this->authorize('can_read_records');
        $items = $this->fetchRecords(false);
        $this->logUsage('records', ['count' => count($items), 'filters' => $this->sanitizedFilters()]);
        Response::ok(['records' => $items, 'count' => count($items)], 'Extracciones cargadas');
    }

    public function markContacted(): never
    {
        $this->authorize('can_mark_contacted');
        $this->ensureExtractionContactColumns();

        $body = $this->jsonBody();
        $recordIds = array_values(array_filter(array_map('intval', (array) ($body['record_ids'] ?? [])), static fn(int $id): bool => $id > 0));
        if ($recordIds === []) {
            Response::validation('Debes indicar al menos un registro.');
        }

        $channel = strtolower(trim((string) ($body['channel'] ?? 'n8n')));
        if ($channel === '') {
            $channel = 'n8n';
        }
        $note = trim((string) ($body['note'] ?? ''));
        $campaignName = trim((string) ($body['campaign_name'] ?? ''));
        if ($campaignName !== '') {
            $note = trim($note . ($note !== '' ? ' · ' : '') . $campaignName);
        }
        if (function_exists('mb_substr')) {
            $note = mb_substr($note, 0, 1000);
        } else {
            $note = substr($note, 0, 1000);
        }

        $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
        $sql = "
            UPDATE core_extraction_records
            SET contact_status = 'contacted',
                contact_channel = ?,
                last_contacted_at = " . $this->nowExpression() . ",
                last_contact_note = ?,
                updated_at = " . $this->nowExpression() . "
            WHERE id IN ($placeholders)
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$channel, $note], $recordIds));
        $this->logUsage('mark_contacted', [
            'record_ids' => $recordIds,
            'channel' => $channel,
            'campaign_name' => $campaignName,
        ]);

        Response::ok([
            'record_ids' => $recordIds,
            'contact_status' => 'contacted',
            'contact_channel' => $channel,
        ], 'Registros marcados como contactados');
    }

    public function updateContactStatus(): never
    {
        $this->authorize('can_update_contact_status');
        $this->ensureExtractionContactColumns();

        $body = $this->jsonBody();
        $recordId = (int) ($body['record_id'] ?? 0);
        if ($recordId <= 0) {
            Response::validation('Registro inválido.');
        }
        $status = strtolower(trim((string) ($body['contact_status'] ?? '')));
        $allowedStatuses = ['pending', 'contacted', 'replied', 'bounced', 'do_not_contact'];
        if (!in_array($status, $allowedStatuses, true)) {
            Response::validation('Estado de contacto inválido.');
        }
        $channel = strtolower(trim((string) ($body['channel'] ?? 'n8n')));
        $note = trim((string) ($body['note'] ?? ''));
        if (function_exists('mb_substr')) {
            $note = mb_substr($note, 0, 1000);
        } else {
            $note = substr($note, 0, 1000);
        }

        $stmt = $this->pdo->prepare("
            UPDATE core_extraction_records
            SET contact_status = :contact_status,
                contact_channel = :contact_channel,
                last_contacted_at = CASE WHEN :contact_status = 'pending' THEN last_contacted_at ELSE " . $this->nowExpression() . " END,
                last_contact_note = :last_contact_note,
                updated_at = " . $this->nowExpression() . "
            WHERE id = :id
        ");
        $stmt->execute([
            ':contact_status' => $status,
            ':contact_channel' => $channel,
            ':last_contact_note' => $note,
            ':id' => $recordId,
        ]);
        $this->logUsage('update_contact_status', [
            'record_id' => $recordId,
            'contact_status' => $status,
            'channel' => $channel,
        ]);

        Response::ok([
            'record_id' => $recordId,
            'contact_status' => $status,
            'contact_channel' => $channel,
        ], 'Estado de contacto actualizado');
    }

    private function fetchRecords(bool $compact): array
    {
        $this->ensureExtractionContactColumns();

        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $where = [];
        $params = [];

        $batchId = (int) ($_GET['batch_id'] ?? 0);
        if ($batchId > 0) {
            $where[] = 'r.batch_id = :batch_id';
            $params[':batch_id'] = $batchId;
        }

        $status = strtolower(trim((string) ($_GET['status'] ?? '')));
        if (in_array($status, ['pending_review', 'reviewed', 'discarded'], true)) {
            $where[] = 'r.status = :status';
            $params[':status'] = $status;
        }

        $qualification = strtolower(trim((string) ($_GET['qualification'] ?? '')));
        if (in_array($qualification, ['pendiente', 'interesante', 'prioritario', 'listo_lead'], true)) {
            $where[] = "COALESCE(r.qualification_status, 'pendiente') = :qualification";
            $params[':qualification'] = $qualification;
        }

        $priority = strtolower(trim((string) ($_GET['priority'] ?? '')));
        if (in_array($priority, ['baja', 'media', 'alta'], true)) {
            $where[] = "COALESCE(r.priority_level, 'media') = :priority";
            $params[':priority'] = $priority;
        }

        $tag = trim((string) ($_GET['tag'] ?? ''));
        if ($tag !== '') {
            $where[] = "COALESCE(r.tags_text, '') LIKE :tag";
            $params[':tag'] = '%' . $tag . '%';
        }

        $emailState = strtolower(trim((string) ($_GET['email_state'] ?? '')));
        if ($emailState === 'has_email') {
            $where[] = "COALESCE(r.emails_json, '') <> '' AND COALESCE(r.emails_json, '[]') <> '[]'";
        } elseif ($emailState === 'no_email') {
            $where[] = "(COALESCE(r.emails_json, '') = '' OR COALESCE(r.emails_json, '[]') = '[]')";
        }

        $contactStatus = strtolower(trim((string) ($_GET['contact_status'] ?? '')));
        if (in_array($contactStatus, ['pending', 'contacted', 'replied', 'bounced', 'do_not_contact'], true)) {
            $where[] = "COALESCE(r.contact_status, 'pending') = :contact_status";
            $params[':contact_status'] = $contactStatus;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "
            SELECT
                r.id,
                r.batch_id,
                r.business_name,
                r.address,
                r.website,
                r.phone_number,
                r.emails_json,
                r.quick_note,
                r.tags_text,
                r.reviews_average,
                r.reviews_count,
                r.qualification_status,
                r.priority_level,
                r.contact_status,
                r.contact_channel,
                r.last_contacted_at,
                r.last_contact_note,
                r.created_at,
                b.batch_name,
                b.query_text
            FROM core_extraction_records r
            INNER JOIN core_extraction_batches b ON b.id = r.batch_id
            {$whereSql}
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT :limit
        ";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $items = [];
        foreach ($rows as $row) {
            $emails = json_decode((string) ($row['emails_json'] ?? '[]'), true);
            if (!is_array($emails)) {
                $emails = [];
            }
            $email = '';
            foreach ($emails as $candidateEmail) {
                $candidateEmail = trim((string) $candidateEmail);
                if ($candidateEmail !== '') {
                    $email = $candidateEmail;
                    break;
                }
            }
            if ($compact) {
                $items[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'record_id' => (int) ($row['id'] ?? 0),
                    'batch_id' => (int) ($row['batch_id'] ?? 0),
                    'batch_name' => (string) ($row['batch_name'] ?? ''),
                    'query_text' => (string) ($row['query_text'] ?? ''),
                    'business_name' => (string) ($row['business_name'] ?? ''),
                    'address' => (string) ($row['address'] ?? ''),
                    'website' => (string) ($row['website'] ?? ''),
                    'phone' => (string) ($row['phone_number'] ?? ''),
                    'email' => $email,
                    'rating' => (float) ($row['reviews_average'] ?? 0),
                    'reviews_count' => (int) ($row['reviews_count'] ?? 0),
                    'note' => (string) ($row['quick_note'] ?? ''),
                    'tags' => (string) ($row['tags_text'] ?? ''),
                    'qualification' => (string) ($row['qualification_status'] ?? 'pendiente'),
                    'priority' => (string) ($row['priority_level'] ?? 'media'),
                    'contact_status' => (string) ($row['contact_status'] ?? 'pending'),
                ];
                continue;
            }

            $items[] = [
                'record_id' => (int) ($row['id'] ?? 0),
                'batch_id' => (int) ($row['batch_id'] ?? 0),
                'batch_name' => (string) ($row['batch_name'] ?? ''),
                'query_text' => (string) ($row['query_text'] ?? ''),
                'business_name' => (string) ($row['business_name'] ?? ''),
                'address' => (string) ($row['address'] ?? ''),
                'website' => (string) ($row['website'] ?? ''),
                'phone_number' => (string) ($row['phone_number'] ?? ''),
                'emails' => $emails,
                'quick_note' => (string) ($row['quick_note'] ?? ''),
                'tags_text' => (string) ($row['tags_text'] ?? ''),
                'qualification_status' => (string) ($row['qualification_status'] ?? 'pendiente'),
                'priority_level' => (string) ($row['priority_level'] ?? 'media'),
                'contact_status' => (string) ($row['contact_status'] ?? 'pending'),
                'contact_channel' => (string) ($row['contact_channel'] ?? ''),
                'last_contacted_at' => (string) ($row['last_contacted_at'] ?? ''),
                'last_contact_note' => (string) ($row['last_contact_note'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $items;
    }

    private function authorize(string $capability): void
    {
        if (($this->apiKey['id'] ?? 0) <= 0) {
            Response::unauthorized('Se requiere API key estándar.');
        }
        if (empty($this->config['is_enabled'])) {
            Response::forbidden('El acceso externo de extracciones no está habilitado.');
        }

        $allowedIps = array_values(array_filter(array_map('trim', explode(',', (string) ($this->config['allowed_ips'] ?? '')))));
        if ($allowedIps !== []) {
            $requestIp = $this->resolveClientIp();
            if (!in_array($requestIp, $allowedIps, true)) {
                Response::forbidden('La IP no está autorizada para este acceso.');
            }
        }

        if (empty($this->config[$capability])) {
            Response::forbidden('Este acceso externo no tiene permiso para esta acción.');
        }
        Auth::requireScope($this->apiKey, $this->scopeForCapability($capability));
        $this->authorizedKeyPrefix = trim((string) ($this->apiKey['key_prefix'] ?? ''));
        if ($this->authorizedKeyPrefix === '') {
            $this->authorizedKeyPrefix = 'api-key';
        }
    }

    private function scopeForCapability(string $capability): string
    {
        return $capability === 'can_read_records'
            ? 'extractions:read'
            : 'extractions:write';
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private function ensureExtractionContactColumns(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $hasColumns = [];
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->query("PRAGMA table_info(core_extraction_records)");
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                $hasColumns[strtolower((string) ($row['name'] ?? ''))] = true;
            }
            if (!isset($hasColumns['contact_status'])) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_status TEXT DEFAULT 'pending'");
            }
            if (!isset($hasColumns['contact_channel'])) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_channel TEXT DEFAULT ''");
            }
            if (!isset($hasColumns['last_contacted_at'])) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contacted_at TEXT DEFAULT NULL");
            }
            if (!isset($hasColumns['last_contact_note'])) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contact_note TEXT DEFAULT ''");
            }
            if (!isset($hasColumns['automation_tags'])) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN automation_tags TEXT DEFAULT ''");
            }
            if (!isset($hasColumns['automation_owner'])) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN automation_owner TEXT DEFAULT ''");
            }
            return;
        }

        $stmt = $this->pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'core_extraction_records'");
        $stmt->execute();
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $hasColumns[strtolower((string) ($row['COLUMN_NAME'] ?? ''))] = true;
        }
        if (!isset($hasColumns['contact_status'])) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_status VARCHAR(30) NOT NULL DEFAULT 'pending'");
        }
        if (!isset($hasColumns['contact_channel'])) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_channel VARCHAR(30) NOT NULL DEFAULT ''");
        }
        if (!isset($hasColumns['last_contacted_at'])) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contacted_at DATETIME NULL");
        }
        if (!isset($hasColumns['last_contact_note'])) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contact_note TEXT NULL");
        }
        if (!isset($hasColumns['automation_tags'])) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN automation_tags TEXT NULL");
        }
        if (!isset($hasColumns['automation_owner'])) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN automation_owner VARCHAR(120) NOT NULL DEFAULT ''");
        }
    }

    private function ensureLogsTable(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS core_extraction_integration_logs (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    action_name TEXT NOT NULL,
                    key_prefix TEXT NOT NULL DEFAULT '',
                    request_ip TEXT NOT NULL DEFAULT '',
                    request_meta_json TEXT NOT NULL DEFAULT '{}',
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
            return;
        }
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS core_extraction_integration_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                action_name VARCHAR(80) NOT NULL,
                key_prefix VARCHAR(24) NOT NULL DEFAULT '',
                request_ip VARCHAR(64) NOT NULL DEFAULT '',
                request_meta_json JSON NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_extraction_integration_logs_created_at (created_at),
                KEY idx_extraction_integration_logs_action (action_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function logUsage(string $action, array $meta = []): void
    {
        try {
            $this->ensureLogsTable();
            $stmt = $this->pdo->prepare("
                INSERT INTO core_extraction_integration_logs (action_name, key_prefix, request_ip, request_meta_json, created_at)
                VALUES (:action_name, :key_prefix, :request_ip, :request_meta_json, " . $this->nowExpression() . ")
            ");
            $stmt->execute([
                ':action_name' => $action,
                ':key_prefix' => $this->authorizedKeyPrefix,
                ':request_ip' => $this->resolveClientIp(),
                ':request_meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (\Throwable) {
            // No romper la integración por fallo de logging.
        }
    }

    private function sanitizedFilters(): array
    {
        return [
            'batch_id' => (int) ($_GET['batch_id'] ?? 0),
            'status' => (string) ($_GET['status'] ?? ''),
            'qualification' => (string) ($_GET['qualification'] ?? ''),
            'priority' => (string) ($_GET['priority'] ?? ''),
            'tag' => (string) ($_GET['tag'] ?? ''),
            'email_state' => (string) ($_GET['email_state'] ?? ''),
            'contact_status' => (string) ($_GET['contact_status'] ?? ''),
            'limit' => (int) ($_GET['limit'] ?? 25),
        ];
    }

    private function nowExpression(): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'CURRENT_TIMESTAMP'
            : 'NOW()';
    }

    private function resolveClientIp(): string
    {
        $candidate = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($candidate !== '') {
            $parts = array_map('trim', explode(',', $candidate));
            if (isset($parts[0]) && $parts[0] !== '') {
                return $parts[0];
            }
        }
        return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }
}
