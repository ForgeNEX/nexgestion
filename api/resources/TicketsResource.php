<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Application\Service\TicketService;
use App\Webhook\CoreWebhookService;
use PDO;

require_once __DIR__ . '/../../src/Tickets/ticket_notifications.php';
require_once __DIR__ . '/../../src/Security/CaptchaVerifier.php';
require_once __DIR__ . '/../../src/Security/HoneycombGuard.php';

class TicketsResource
{
    private ?TicketService $service = null;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'tickets:read');
        $this->ensureTables();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        $status = trim((string) ($_GET['status'] ?? ''));
        $search = trim((string) ($_GET['q'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $where[] = '(t.subject LIKE :q OR t.guest_name LIKE :q OR t.guest_email LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }
        $whereClause = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM mod_tickets t WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT t.id, t.client_id, t.prospect_id, t.guest_name, t.guest_email, t.guest_phone, t.subject, t.department,
                   t.priority, t.status, t.source, t.created_at, t.updated_at, c.name AS client_name, p.name AS prospect_name
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN prospects p ON p.id = t.prospect_id
            WHERE {$whereClause}
            ORDER BY t.updated_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        Response::json([
            'ok' => true,
            'data' => $items,
            'count' => count($items),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / $limit),
        ]);
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:read');
        $result = $this->service()->fetchTicketDetail($id);
        $this->respondServiceResult($result, 'Ticket', false);
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $this->ensureTables();

        $body = $this->jsonBody();
        $rawBody = $this->rawBody();
        $name = trim((string) ($body['name'] ?? $body['guest_name'] ?? $body['nombre'] ?? ''));
        $email = trim((string) ($body['email'] ?? $body['guest_email'] ?? $body['correo'] ?? ''));
        $subject = trim((string) ($body['subject'] ?? 'Nuevo ticket'));
        $message = trim((string) ($body['message'] ?? ''));
        $phone = $this->resolvePhone($body);
        $department = trim((string) ($body['department'] ?? 'General'));
        $priority = trim((string) ($body['priority'] ?? 'normal'));
        $source = trim((string) ($body['source'] ?? 'API'));
        $message = $this->enrichMessageWithExternalFields($message, $body, $name, $email, $phone);

        $this->enforcePublicWriteRateLimit($email);
        $this->guardPublicTicketCreate($body, $rawBody, $name, $email, $subject, $phone, $message);

        if ($name === '') {
            Response::validation('Error de validación', [['field' => 'name', 'message' => 'El campo name es obligatorio']]);
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::validation('Error de validación', [['field' => 'email', 'message' => 'Email inválido']]);
        }
        if ($message === '') {
            Response::validation('Error de validación', [['field' => 'message', 'message' => 'El campo message es obligatorio']]);
        }

        $clientId = null;
        $clientStmt = $this->pdo->prepare("SELECT id FROM clients WHERE email = :email LIMIT 1");
        $clientStmt->execute([':email' => $email]);
        $client = $clientStmt->fetch(PDO::FETCH_ASSOC);
        if ($client && isset($client['id'])) {
            $clientId = (int) $client['id'];
        }
        $prospectId = $this->service()->ensureProspectForContact($name, $email, $phone, (int) ($clientId ?? 0), $source !== '' ? $source : 'API');

        try {
            $this->pdo->beginTransaction();
            $ticketStmt = $this->pdo->prepare("
                INSERT INTO mod_tickets (
                    client_id, prospect_id, guest_name, guest_email, guest_phone, subject, department, priority, status, source
                ) VALUES (
                    :client_id, :prospect_id, :guest_name, :guest_email, :guest_phone, :subject, :department, :priority, 'open', :source
                )
            ");
            $ticketStmt->execute([
                ':client_id' => $clientId,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':guest_name' => $name,
                ':guest_email' => $email,
                ':guest_phone' => $phone !== '' ? $phone : null,
                ':subject' => $subject,
                ':department' => $department !== '' ? $department : 'General',
                ':priority' => $priority !== '' ? $priority : 'normal',
                ':source' => $source !== '' ? $source : 'API',
            ]);
            $ticketId = (int) $this->pdo->lastInsertId();

            $msgStmt = $this->pdo->prepare("
                INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply)
                VALUES (:ticket_id, NULL, :message, 0)
            ");
            $msgStmt->execute([
                ':ticket_id' => $ticketId,
                ':message' => $message,
            ]);
            $this->pdo->commit();

            try {
                tickets_notify_new_from_client($this->pdo, $ticketId, $subject, $name, $email);
            } catch (\Throwable $e) {
                tickets_log_mail_event('error', 'La API creó el ticket pero falló su notificación.', [
                    'ticket_id' => $ticketId,
                    'source' => $source !== '' ? $source : 'API',
                    'error' => $e->getMessage(),
                ]);
            }

            try {
                $triggerEngine = new \App\Triggers\TriggerEngine($this->pdo);
                $triggerEngine->evaluate('ticket.created', [
                    'ticket_id' => $ticketId,
                    'ticket' => [
                        'id' => $ticketId,
                        'subject' => $subject,
                        'status' => 'open',
                        'client_id' => $clientId,
                        'prospect_id' => $prospectId,
                        'guest_name' => $name,
                        'guest_email' => $email,
                    ],
                    'client_id' => $clientId ?? 0,
                    'prospect_id' => $prospectId,
                    'ticket_subject' => $subject,
                    'ticket_message' => $message,
                    'ticket_status' => 'open',
                    'ticket_client_email' => $email,
                    'ticket_client_name' => $name,
                ]);
            } catch (\Throwable $e) {
                // noop
            }
            CoreWebhookService::fireTicketEvent($this->pdo, 'ticket.created', $ticketId, [
                'actor_user_id' => (int) ($this->apiKey['user_id'] ?? 0) > 0 ? (int) ($this->apiKey['user_id'] ?? 0) : null,
                'source' => $source !== '' ? $source : 'API',
            ]);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Response::error('No fue posible crear el ticket', 500);
        }

        $detail = $this->service()->fetchTicketDetail($ticketId);
        if (!($detail['ok'] ?? false)) {
            Response::created([
                'id' => $ticketId,
                'client_id' => $clientId,
                'prospect_id' => $prospectId,
                'guest_name' => $name,
                'guest_email' => $email,
                'guest_phone' => $phone,
                'subject' => $subject,
                'department' => $department !== '' ? $department : 'General',
                'priority' => $priority !== '' ? $priority : 'normal',
                'status' => 'open',
                'source' => $source !== '' ? $source : 'API',
            ], 'Ticket creado');
        }

        Response::created($detail['data'] ?? null, 'Ticket creado');
    }

    public function reply(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $body = $this->jsonBody();
        $message = trim((string) ($body['message'] ?? ''));
        $result = $this->service()->reply($id, $message, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Ticket', true);
    }

    public function close(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $result = $this->service()->close($id);
        $this->respondServiceResult($result, 'Ticket', true);
    }

    public function reopen(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $result = $this->service()->reopen($id);
        $this->respondServiceResult($result, 'Ticket', true);
    }

    public function assignTag(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $body = $this->jsonBody();
        $tagId = (int) ($body['tag_id'] ?? 0);
        $result = $this->service()->assignTag($id, $tagId);
        $this->respondServiceResult($result, 'Ticket', true);
    }

    public function unassignTag(int $id, int $tagId): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $result = $this->service()->unassignTag($id, $tagId);
        $this->respondServiceResult($result, 'Ticket', true);
    }

    public function upsertContact(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $body = $this->jsonBody();
        $target = trim((string) ($body['target'] ?? ''));
        $linkByEmail = filter_var($body['link_by_email'] ?? false, FILTER_VALIDATE_BOOL);
        $result = $this->service()->upsertContact($id, $target, $linkByEmail);
        $this->respondServiceResult($result, 'Ticket', true);
    }

    public function destroy(int $id): never
    {
        Auth::requireScope($this->apiKey, 'tickets:write');
        $result = $this->service()->deleteTickets([$id], (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Ticket', true);
    }

    private function ensureTables(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1";
        } else {
            $sql = "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1";
        }

        $stmtA = $this->pdo->prepare($sql);
        $stmtA->execute([':table' => 'mod_tickets']);
        $ticketsExists = (bool) $stmtA->fetchColumn();

        $stmtB = $this->pdo->prepare($sql);
        $stmtB->execute([':table' => 'mod_ticket_messages']);
        $messagesExists = (bool) $stmtB->fetchColumn();

        if (!$ticketsExists || !$messagesExists) {
            Response::error('El módulo Tickets no está instalado o activo en base de datos', 503);
        }
    }

    private function jsonBody(): array
    {
        $raw = $this->rawBody();
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }

    private function resolvePhone(array $body): string
    {
        $candidates = [
            'phone',
            'guest_phone',
            'telefono',
            'tel',
            'movil',
            'mobile',
            'celular',
            'whatsapp',
        ];
        foreach ($candidates as $key) {
            $val = trim((string) ($body[$key] ?? ''));
            if ($val !== '') {
                return $val;
            }
        }
        return '';
    }

    private function enrichMessageWithExternalFields(string $message, array $body, string $name, string $email, string $phone): string
    {
        $base = trim($message);
        if ($base === '') {
            $base = trim((string) ($body['diagnosis_summary'] ?? $body['mensaje'] ?? ''));
        }
        if ($base === '') {
            $base = 'Solicitud recibida desde formulario/API.';
        }

        $knownKeys = [
            'name', 'guest_name', 'nombre',
            'email', 'guest_email', 'correo',
            'phone', 'guest_phone', 'telefono', 'tel', 'movil', 'mobile', 'celular', 'whatsapp',
            'subject', 'department', 'priority', 'source',
            'message', 'mensaje', 'diagnosis_summary',
        ];
        $knownMap = array_fill_keys($knownKeys, true);

        $extraLines = [];
        $extraLines[] = 'Nombre: ' . ($name !== '' ? $name : 'No especificado');
        $extraLines[] = 'Email: ' . ($email !== '' ? $email : 'No especificado');
        if ($phone !== '') {
            $extraLines[] = 'Teléfono/móvil: ' . $phone;
        }

        foreach ($body as $k => $v) {
            $key = trim((string) $k);
            if ($key === '' || isset($knownMap[$key])) {
                continue;
            }
            if (is_array($v) || is_object($v)) {
                $render = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $val = is_string($render) ? $render : '[estructura]';
            } else {
                $val = trim((string) $v);
            }
            if ($val === '') {
                continue;
            }
            $label = ucwords(str_replace(['_', '-'], ' ', $key));
            $extraLines[] = $label . ': ' . $val;
        }

        return $base . "\n\n---\n" . implode("\n", $extraLines);
    }

    private function rawBody(): string
    {
        static $raw = null;
        if ($raw !== null) {
            return $raw;
        }
        $content = file_get_contents('php://input');
        $raw = is_string($content) ? $content : '';
        return $raw;
    }

    private function service(): TicketService
    {
        if ($this->service === null) {
            $this->service = new TicketService($this->pdo);
        }
        return $this->service;
    }

    private function respondServiceResult(array $result, string $resource, bool $allowValidation): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? ($resource . ' no disponible'));
            if ($status === 404) {
                Response::notFound($resource);
            }
            if ($allowValidation && $status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::ok($result['data'] ?? null, (string) ($result['message'] ?? 'OK'));
    }

    private function guardPublicTicketCreate(array $body, string $rawBody, string $name, string $email, string $subject, string $phone, string $message): void
    {
        if (!$this->isAuthenticatedApiRequest()) {
            $this->ensureTrustedOrCaptcha($body, $rawBody);

            $honeycomb = \App\Security\HoneycombGuard::inspectPublicTicketPayload($body);
            if (!($honeycomb['ok'] ?? false)) {
                error_log('Blocked honeycomb ticket create: ' . json_encode([
                    'email' => $email,
                    'subject' => $subject,
                    'signals' => $honeycomb['signals'] ?? [],
                    'ip' => \App\Security\CaptchaVerifier::clientIp(),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                Response::validation('Solicitud bloqueada', [['field' => 'message', 'message' => 'Solicitud no aceptada.']]);
            }
        }

        $nameLimit = 180;
        $emailLimit = 190;
        $phoneLimit = 40;
        $subjectLimit = 220;
        $messageLimit = 12000;

        if (mb_strlen($name, 'UTF-8') > $nameLimit) {
            Response::validation('Error de validación', [['field' => 'name', 'message' => 'Nombre demasiado largo.']]);
        }
        if (mb_strlen($email, 'UTF-8') > $emailLimit) {
            Response::validation('Error de validación', [['field' => 'email', 'message' => 'Email demasiado largo.']]);
        }
        if (mb_strlen($phone, 'UTF-8') > $phoneLimit) {
            Response::validation('Error de validación', [['field' => 'phone', 'message' => 'Teléfono demasiado largo.']]);
        }
        if (mb_strlen($subject, 'UTF-8') > $subjectLimit) {
            Response::validation('Error de validación', [['field' => 'subject', 'message' => 'Asunto demasiado largo.']]);
        }
        if (mb_strlen($message, 'UTF-8') > $messageLimit) {
            Response::validation('Error de validación', [['field' => 'message', 'message' => 'Mensaje demasiado largo.']]);
        }

        $signals = [];
        $this->collectMaliciousSignals($signals, 'name', $name);
        $this->collectMaliciousSignals($signals, 'subject', $subject);
        $this->collectMaliciousSignals($signals, 'email', $email);
        $this->collectMaliciousSignals($signals, 'phone', $phone);

        $messageSignals = [];
        $this->collectMaliciousSignals($messageSignals, 'message', $message);
        if (count($messageSignals) >= 2) {
            $signals = array_merge($signals, $messageSignals);
        }

        if ($signals !== []) {
            error_log('Blocked suspicious ticket create: ' . json_encode([
                'email' => $email,
                'subject' => $subject,
                'signals' => $signals,
                'ip' => \App\Security\CaptchaVerifier::clientIp(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            Response::validation('Solicitud bloqueada', [['field' => 'message', 'message' => 'Se detectó contenido potencialmente malicioso.']]);
        }
    }

    private function ensureTrustedOrCaptcha(array $body, string $rawBody): void
    {
        if ($this->hasTrustedSignature($rawBody)) {
            return;
        }

        $captchaConfig = \App\Security\CaptchaVerifier::resolveConfig($this->pdo);
        if (!(bool) ($captchaConfig['is_turnstile_ready'] ?? false)) {
            return;
        }

        $tokenCandidates = [
            trim((string) ($body['cf-turnstile-response'] ?? '')),
            trim((string) ($body['turnstile_token'] ?? '')),
            trim((string) ($body['captcha_token'] ?? '')),
        ];
        $token = '';
        foreach ($tokenCandidates as $candidate) {
            if ($candidate !== '') {
                $token = $candidate;
                break;
            }
        }
        $verify = \App\Security\CaptchaVerifier::verifyTurnstile(
            $captchaConfig,
            $token,
            \App\Security\CaptchaVerifier::clientIp()
        );
        if (!($verify['ok'] ?? false)) {
            Response::error('Captcha inválido', 403, [['field' => 'captcha', 'message' => (string) ($verify['error'] ?? 'Captcha inválido.')]]);
        }
    }

    private function hasTrustedSignature(string $rawBody): bool
    {
        $provided = trim((string) ($_SERVER['HTTP_X_CRM_SIGNATURE'] ?? ''));
        if ($provided === '') {
            return false;
        }
        $secret = trim((string) app_env('API_TICKETS_INGEST_SECRET', ''));
        if ($secret === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, $provided);
    }

    private function enforcePublicWriteRateLimit(string $email): void
    {
        if ($this->isAuthenticatedApiRequest()) {
            return;
        }
        if (!function_exists('app_cache')) {
            return;
        }
        $cache = app_cache();
        if (!$cache) {
            return;
        }

        $limit = $this->readPublicWriteLimit();
        $windowSeconds = 60;
        $ip = \App\Security\CaptchaVerifier::clientIp();
        $emailKey = strtolower(trim($email));

        $buckets = [];
        if ($ip !== '') {
            $buckets[] = ['key' => 'ratelimit:public:tickets:ip:' . $ip, 'limit' => max(3, $limit)];
        }
        if ($emailKey !== '') {
            $buckets[] = ['key' => 'ratelimit:public:tickets:email:' . $emailKey, 'limit' => max(2, (int) ceil($limit / 2))];
        }

        $now = time();
        foreach ($buckets as $bucket) {
            $raw = $cache->get($bucket['key'], []);
            $timestamps = is_array($raw) ? $raw : [];
            $timestamps = array_values(array_filter(array_map('intval', $timestamps), static function (int $ts) use ($now, $windowSeconds): bool {
                return $ts > ($now - $windowSeconds);
            }));
            if (count($timestamps) >= $bucket['limit']) {
                Response::tooManyRequests($windowSeconds);
            }
            $timestamps[] = $now;
            $cache->set($bucket['key'], $timestamps, $windowSeconds);
        }
    }

    private function isAuthenticatedApiRequest(): bool
    {
        return (int) ($this->apiKey['id'] ?? 0) > 0;
    }

    private function readPublicWriteLimit(): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => 'public_rate_limit_write_per_min']);
            $value = (int) ($stmt->fetchColumn() ?: 30);
            return max(5, min(1000, $value));
        } catch (\Throwable) {
            return 30;
        }
    }

    private function collectMaliciousSignals(array &$signals, string $field, string $value): void
    {
        $text = trim($value);
        if ($text === '') {
            return;
        }
        $normalized = mb_strtolower($text, 'UTF-8');
        $patterns = [
            'pg_sleep' => '/\bpg_sleep\s*\(/i',
            'waitfor_delay' => '/\bwaitfor\s+delay\b/i',
            'sleep_call' => '/(?<![a-z])sleep\s*\(\s*\d+/i',
            'benchmark_call' => '/\bbenchmark\s*\(/i',
            'union_select' => '/\bunion\b.{0,24}\bselect\b/i',
            'or_true' => '/(?:\'|")?\s+or\s+\d+\s*=\s*\d+/i',
            'sql_comment' => '/--|\/\*|\*\//',
            'inline_select' => '/\bselect\s*\(.*\bfrom\b/i',
        ];
        foreach ($patterns as $code => $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                $signals[] = $field . ':' . $code;
            }
        }
    }
}
