<?php
/**
 * Core IMAP -> Tickets ingest
 */

require_once __DIR__ . '/../Tickets/ticket_notifications.php';

use App\Triggers\TriggerEngine;
use App\Application\Service\TicketService;

function imap_ticket_ingest_load_settings(PDO $pdo): array
{
    $keys = [
        'imap_enabled',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'imap_password',
        'imap_mailbox',
        'imap_validate_cert',
        'imap_poll_minutes',
        'imap_ticket_department',
        'imap_ticket_priority',
        'imap_default_owner_user_id',
        'imap_owner_rules_json',
        'imap_mark_seen',
        'imap_max_per_run',
    ];

    $in = implode(', ', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ($in)");
    $stmt->execute($keys);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $map = [];
    foreach ($rows as $row) {
        $k = (string) ($row['key'] ?? '');
        $map[$k] = (string) ($row['value'] ?? '');
    }

    $password = app_secret_decrypt_string((string) ($map['imap_password'] ?? ''));

    return [
        'enabled' => ((string) ($map['imap_enabled'] ?? '0')) === '1',
        'host' => trim((string) ($map['imap_host'] ?? '')),
        'port' => max(1, (int) ($map['imap_port'] ?? 993)),
        'encryption' => strtolower(trim((string) ($map['imap_encryption'] ?? 'ssl'))),
        'username' => trim((string) ($map['imap_username'] ?? '')),
        'password' => $password,
        'mailbox' => trim((string) ($map['imap_mailbox'] ?? 'INBOX')),
        'validate_cert' => ((string) ($map['imap_validate_cert'] ?? '1')) === '1',
        'poll_minutes' => max(1, (int) ($map['imap_poll_minutes'] ?? 5)),
        'ticket_department' => trim((string) ($map['imap_ticket_department'] ?? 'Soporte')),
        'ticket_priority' => trim((string) ($map['imap_ticket_priority'] ?? 'normal')),
        'default_owner_user_id' => max(0, (int) ($map['imap_default_owner_user_id'] ?? 0)),
        'owner_rules' => imap_ticket_ingest_parse_owner_rules((string) ($map['imap_owner_rules_json'] ?? '')),
        'mark_seen' => ((string) ($map['imap_mark_seen'] ?? '1')) === '1',
        'max_per_run' => max(1, min(200, (int) ($map['imap_max_per_run'] ?? 25))),
    ];
}

/** @return array<int, array<string, mixed>> */
function imap_ticket_ingest_parse_owner_rules(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }

    try {
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        return [];
    }

    if (!is_array($decoded)) {
        return [];
    }

    $rules = [];
    foreach ($decoded as $rule) {
        if (!is_array($rule)) {
            continue;
        }
        $ownerUserId = max(0, (int) ($rule['owner_user_id'] ?? 0));
        if ($ownerUserId <= 0) {
            continue;
        }
        $rules[] = [
            'owner_user_id' => $ownerUserId,
            'department' => trim((string) ($rule['department'] ?? '')),
            'from_email' => strtolower(trim((string) ($rule['from_email'] ?? ''))),
            'from_domain' => strtolower(trim((string) ($rule['from_domain'] ?? ''))),
            'subject_contains' => trim((string) ($rule['subject_contains'] ?? '')),
            'client_id' => max(0, (int) ($rule['client_id'] ?? 0)),
        ];
    }

    return $rules;
}

function imap_ticket_ingest_validate(array $s): array
{
    if (!in_array($s['encryption'], ['none', 'ssl', 'tls'], true)) {
        return [false, 'Cifrado IMAP inválido.'];
    }
    if ($s['host'] === '') {
        return [false, 'Host IMAP obligatorio.'];
    }
    if ($s['port'] < 1 || $s['port'] > 65535) {
        return [false, 'Puerto IMAP inválido.'];
    }
    if ($s['username'] === '') {
        return [false, 'Usuario IMAP obligatorio.'];
    }
    if (trim((string) ($s['password'] ?? '')) === '') {
        return [false, 'Contraseña IMAP obligatoria.'];
    }
    if (trim((string) ($s['mailbox'] ?? '')) === '') {
        return [false, 'Carpeta IMAP obligatoria.'];
    }
    return [true, null];
}

function imap_ticket_ingest_build_mailbox_path(array $s): string
{
    $flags = [];
    if ($s['encryption'] === 'ssl') {
        $flags[] = 'ssl';
    } elseif ($s['encryption'] === 'tls') {
        $flags[] = 'tls';
    }
    if (!$s['validate_cert']) {
        $flags[] = 'novalidate-cert';
    }
    $flagExpr = empty($flags) ? '' : '/' . implode('/', $flags);
    return '{' . $s['host'] . ':' . (int) $s['port'] . '/imap' . $flagExpr . '}' . $s['mailbox'];
}

function imap_ticket_ingest_connect(array $s, &$err = null)
{
    $err = null;
    if (!function_exists('imap_open')) {
        $err = 'La extensión IMAP no está instalada en PHP.';
        return false;
    }
    $mailbox = imap_ticket_ingest_build_mailbox_path($s);
    $imap = @imap_open($mailbox, $s['username'], $s['password']);
    if ($imap === false) {
        $errors = imap_errors();
        $err = 'No se pudo conectar IMAP: ' . trim((string) (is_array($errors) ? implode(' | ', $errors) : 'error'));
        return false;
    }
    return $imap;
}

function imap_ticket_ingest_test(array $settings): array
{
    [$ok, $error] = imap_ticket_ingest_validate($settings);
    if (!$ok) {
        return ['ok' => false, 'error' => $error];
    }
    $imapErr = null;
    $imap = imap_ticket_ingest_connect($settings, $imapErr);
    if ($imap === false) {
        return ['ok' => false, 'error' => $imapErr ?: 'Conexión IMAP fallida.'];
    }
    $status = @imap_status($imap, imap_ticket_ingest_build_mailbox_path($settings), SA_ALL);
    @imap_close($imap);
    return [
        'ok' => true,
        'error' => null,
        'mailbox' => (string) ($settings['mailbox'] ?? 'INBOX'),
        'messages' => (int) (($status->messages ?? 0)),
        'unseen' => (int) (($status->unseen ?? 0)),
    ];
}

function imap_ticket_ingest_decode_text(string $body, int $encoding): string
{
    if ($encoding === 3) {
        $decoded = base64_decode($body, true);
        return is_string($decoded) ? $decoded : $body;
    }
    if ($encoding === 4) {
        return quoted_printable_decode($body);
    }
    return $body;
}

function imap_ticket_ingest_extract_parts($imap, int $uid, stdClass $structure, string $prefix = ''): array
{
    $plain = [];
    $html = [];

    $partNo = $prefix === '' ? '1' : $prefix;
    if ((int) ($structure->type ?? -1) === 0) {
        $subtype = strtoupper((string) ($structure->subtype ?? 'PLAIN'));
        $bodyRaw = @imap_fetchbody($imap, (string) $uid, $partNo, FT_UID);
        if (!is_string($bodyRaw)) {
            $bodyRaw = '';
        }
        $body = imap_ticket_ingest_decode_text($bodyRaw, (int) ($structure->encoding ?? 0));
        if ($subtype === 'HTML') {
            $html[] = $body;
        } else {
            $plain[] = $body;
        }
    }

    if (!empty($structure->parts) && is_array($structure->parts)) {
        foreach ($structure->parts as $idx => $part) {
            $childNo = $prefix === '' ? (string) ($idx + 1) : ($prefix . '.' . ($idx + 1));
            $child = imap_ticket_ingest_extract_parts($imap, $uid, $part, $childNo);
            $plain = array_merge($plain, $child['plain']);
            $html = array_merge($html, $child['html']);
        }
    }

    return ['plain' => $plain, 'html' => $html];
}

function imap_ticket_ingest_best_body($imap, int $uid): string
{
    $structure = @imap_fetchstructure($imap, (string) $uid, FT_UID);
    if (!$structure) {
        $raw = (string) @imap_body($imap, (string) $uid, FT_UID);
        return trim($raw);
    }
    $parts = imap_ticket_ingest_extract_parts($imap, $uid, $structure);
    $plain = trim(implode("\n\n", array_filter(array_map('trim', $parts['plain']))));
    if ($plain !== '') {
        return $plain;
    }
    $html = trim(implode("\n\n", array_filter(array_map('trim', $parts['html']))));
    if ($html === '') {
        return '';
    }
    $html = preg_replace('/<\s*br\s*\/?>/i', "\n", $html);
    $html = preg_replace('/<\/\s*p\s*>/i', "\n\n", $html);
    $text = strip_tags((string) $html);
    return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function imap_ticket_ingest_decode_header_text(string $value): string
{
    $parts = @imap_mime_header_decode($value);
    if (!is_array($parts) || $parts === []) {
        return trim($value);
    }
    $out = '';
    foreach ($parts as $p) {
        $txt = (string) ($p->text ?? '');
        $charset = strtoupper((string) ($p->charset ?? 'default'));
        if ($charset !== 'DEFAULT' && $charset !== 'UTF-8' && function_exists('iconv')) {
            $converted = @iconv($charset, 'UTF-8//IGNORE', $txt);
            if (is_string($converted)) {
                $txt = $converted;
            }
        }
        $out .= $txt;
    }
    return trim($out);
}

function imap_ticket_ingest_parse_from(?string $fromHeader): array
{
    $raw = trim((string) $fromHeader);
    if ($raw === '') {
        return ['name' => 'Cliente', 'email' => ''];
    }
    $parsed = @imap_rfc822_parse_adrlist($raw, '');
    $email = '';
    if (is_array($parsed) && isset($parsed[0])) {
        $mailbox = (string) ($parsed[0]->mailbox ?? '');
        $host = (string) ($parsed[0]->host ?? '');
        if ($mailbox !== '' && $host !== '' && $mailbox !== 'INVALID_ADDRESS') {
            $email = strtolower($mailbox . '@' . $host);
        }
    }
    $name = $raw;
    if (preg_match('/^(.+?)\s*<[^>]+>$/', $raw, $m)) {
        $name = trim((string) $m[1], "\" \t");
    }
    $name = imap_ticket_ingest_decode_header_text($name);
    if ($name === '') {
        $name = $email !== '' ? $email : 'Cliente';
    }
    return ['name' => $name, 'email' => $email];
}

function imap_ticket_ingest_collect_message_ids(array $overviewRow): array
{
    $ids = [];
    foreach (['message_id', 'in_reply_to', 'references'] as $k) {
        $v = trim((string) ($overviewRow[$k] ?? ''));
        if ($v === '') continue;
        if (preg_match_all('/<[^>]+>/', $v, $m)) {
            foreach ($m[0] as $id) {
                $ids[] = strtolower(trim($id));
            }
        }
    }
    return array_values(array_unique($ids));
}

function imap_ticket_ingest_ensure_tables(PDO $pdo): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS imap_ingest_state (
                mailbox_key TEXT PRIMARY KEY,
                last_uid INTEGER NOT NULL DEFAULT 0,
                last_run_at TEXT NULL,
                last_error TEXT NULL
            );
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS imap_ticket_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mailbox_key TEXT NOT NULL,
                imap_uid INTEGER NOT NULL,
                message_id TEXT NULL,
                ticket_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (mailbox_key, imap_uid)
            );
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_imap_ticket_links_msgid ON imap_ticket_links(message_id);");
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS imap_ingest_state (
            mailbox_key VARCHAR(191) PRIMARY KEY,
            last_uid BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_run_at DATETIME NULL,
            last_error TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS imap_ticket_links (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mailbox_key VARCHAR(191) NOT NULL,
            imap_uid BIGINT UNSIGNED NOT NULL,
            message_id VARCHAR(255) NULL,
            ticket_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_imap_ticket_uid (mailbox_key, imap_uid),
            KEY idx_imap_ticket_links_msgid (message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

function imap_ticket_ingest_fire_trigger(PDO $pdo, string $eventName, array $payload): void
{
    try {
        if (!class_exists(TriggerEngine::class)) {
            require_once __DIR__ . '/../Triggers/TriggerEngine.php';
        }
        $engine = new TriggerEngine($pdo);
        $engine->evaluate($eventName, $payload);
    } catch (Throwable $e) {
        error_log('[imap_ticket_ingest] trigger ' . $eventName . ' error: ' . $e->getMessage());
    }
}

function imap_ticket_ingest_fetch_ticket_context(PDO $pdo, int $ticketId): ?array
{
    if ($ticketId <= 0) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT t.id, t.client_id, t.created_by_user_id, t.subject, t.department, t.priority, t.status, t.source,
                   t.guest_name, t.guest_email, c.name AS client_name, c.email AS client_email
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    } catch (Throwable) {
        return null;
    }
}

function imap_ticket_ingest_find_active_user(PDO $pdo, int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }

    $queries = [
        'SELECT id FROM users WHERE id = :id AND LOWER(COALESCE(status, \'active\')) = \'active\' LIMIT 1',
        'SELECT id FROM users WHERE id = :id AND COALESCE(is_active, 1) = 1 LIMIT 1',
        'SELECT id FROM users WHERE id = :id LIMIT 1',
    ];

    foreach ($queries as $sql) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':id' => $userId]);
            $resolved = (int) ($stmt->fetchColumn() ?: 0);
            if ($resolved > 0) {
                return $resolved;
            }
        } catch (Throwable) {
            continue;
        }
    }

    return 0;
}

function imap_ticket_ingest_pick_recent_client_owner(PDO $pdo, int $clientId): int
{
    if ($clientId <= 0) {
        return 0;
    }

    $candidates = [
        'SELECT created_by_user_id FROM mod_tickets WHERE client_id = :client_id AND created_by_user_id IS NOT NULL ORDER BY updated_at DESC, id DESC LIMIT 1',
        'SELECT created_by_user_id FROM crm_interactions WHERE client_id = :client_id AND created_by_user_id IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT 1',
        'SELECT created_by_user_id FROM tasks WHERE client_id = :client_id AND created_by_user_id IS NOT NULL ORDER BY COALESCE(updated_at, created_at) DESC, id DESC LIMIT 1',
        'SELECT created_by_user_id FROM core_notes WHERE client_id = :client_id AND created_by_user_id IS NOT NULL ORDER BY COALESCE(updated_at, created_at) DESC, id DESC LIMIT 1',
    ];

    foreach ($candidates as $sql) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':client_id' => $clientId]);
            $userId = imap_ticket_ingest_find_active_user($pdo, (int) ($stmt->fetchColumn() ?: 0));
            if ($userId > 0) {
                return $userId;
            }
        } catch (Throwable) {
            continue;
        }
    }

    return 0;
}

function imap_ticket_ingest_match_owner_rule(array $rule, int $clientId, string $fromEmail, string $subject, string $department): bool
{
    $fromEmail = strtolower(trim($fromEmail));
    $subject = trim($subject);
    $department = mb_strtolower(trim($department), 'UTF-8');

    $ruleClientId = max(0, (int) ($rule['client_id'] ?? 0));
    if ($ruleClientId > 0 && $ruleClientId !== $clientId) {
        return false;
    }

    $ruleDepartment = mb_strtolower(trim((string) ($rule['department'] ?? '')), 'UTF-8');
    if ($ruleDepartment !== '' && $ruleDepartment !== $department) {
        return false;
    }

    $ruleFromEmail = strtolower(trim((string) ($rule['from_email'] ?? '')));
    if ($ruleFromEmail !== '' && $ruleFromEmail !== $fromEmail) {
        return false;
    }

    $ruleFromDomain = strtolower(trim((string) ($rule['from_domain'] ?? '')));
    if ($ruleFromDomain !== '') {
        if ($fromEmail === '' || !str_contains($fromEmail, '@')) {
            return false;
        }
        $domain = strtolower(substr($fromEmail, (int) strrpos($fromEmail, '@') + 1));
        if ($domain !== $ruleFromDomain) {
            return false;
        }
    }

    $subjectContains = trim((string) ($rule['subject_contains'] ?? ''));
    if ($subjectContains !== '') {
        if (mb_stripos($subject, $subjectContains, 0, 'UTF-8') === false) {
            return false;
        }
    }

    return true;
}

function imap_ticket_ingest_pick_rule_based_owner(PDO $pdo, array $rules, int $clientId, string $fromEmail, string $subject, string $department): array
{
    foreach ($rules as $rule) {
        if (!is_array($rule) || !imap_ticket_ingest_match_owner_rule($rule, $clientId, $fromEmail, $subject, $department)) {
            continue;
        }
        $userId = imap_ticket_ingest_find_active_user($pdo, (int) ($rule['owner_user_id'] ?? 0));
        if ($userId > 0) {
            $parts = [];
            if (trim((string) ($rule['department'] ?? '')) !== '') {
                $parts[] = 'department=' . trim((string) $rule['department']);
            }
            if (trim((string) ($rule['from_email'] ?? '')) !== '') {
                $parts[] = 'from_email=' . trim((string) $rule['from_email']);
            }
            if (trim((string) ($rule['from_domain'] ?? '')) !== '') {
                $parts[] = 'from_domain=' . trim((string) $rule['from_domain']);
            }
            if (trim((string) ($rule['subject_contains'] ?? '')) !== '') {
                $parts[] = 'subject_contains=' . trim((string) $rule['subject_contains']);
            }
            if ((int) ($rule['client_id'] ?? 0) > 0) {
                $parts[] = 'client_id=' . (int) $rule['client_id'];
            }
            return [
                'user_id' => $userId,
                'source' => 'imap_rule',
                'note' => $parts !== [] ? implode(' | ', $parts) : 'rule_match',
            ];
        }
    }

    return ['user_id' => 0, 'source' => '', 'note' => ''];
}

function imap_ticket_ingest_resolve_owner_assignment(PDO $pdo, int $clientId, string $fromEmail, string $subject, string $department, array $ownerRules, int $defaultOwnerUserId): array
{
    $ruleMatch = imap_ticket_ingest_pick_rule_based_owner($pdo, $ownerRules, $clientId, $fromEmail, $subject, $department);
    if ((int) ($ruleMatch['user_id'] ?? 0) > 0) {
        return $ruleMatch;
    }

    $ownerUserId = imap_ticket_ingest_pick_recent_client_owner($pdo, $clientId);
    if ($ownerUserId > 0) {
        return [
            'user_id' => $ownerUserId,
            'source' => 'client_history',
            'note' => 'historial reciente del cliente',
        ];
    }

    $fallbackUserId = imap_ticket_ingest_find_active_user($pdo, $defaultOwnerUserId);
    if ($fallbackUserId > 0) {
        return [
            'user_id' => $fallbackUserId,
            'source' => 'default_fallback',
            'note' => 'responsable IMAP por defecto',
        ];
    }

    return ['user_id' => 0, 'source' => '', 'note' => ''];
}

function imap_ticket_ingest_backfill_ticket_owner(PDO $pdo, int $ticketId, array $assignment): void
{
    $ownerUserId = max(0, (int) ($assignment['user_id'] ?? 0));
    if ($ticketId <= 0 || $ownerUserId <= 0) {
        return;
    }

    try {
        $stmt = $pdo->prepare('
            UPDATE mod_tickets
            SET created_by_user_id = :user_id,
                owner_assignment_source = :assignment_source,
                owner_assignment_note = :assignment_note
            WHERE id = :id AND (created_by_user_id IS NULL OR created_by_user_id = 0)
        ');
        $stmt->execute([
            ':user_id' => $ownerUserId,
            ':assignment_source' => trim((string) ($assignment['source'] ?? '')) !== '' ? trim((string) $assignment['source']) : null,
            ':assignment_note' => trim((string) ($assignment['note'] ?? '')) !== '' ? trim((string) $assignment['note']) : null,
            ':id' => $ticketId,
        ]);
    } catch (Throwable) {
        // noop
    }
}

function imap_ticket_ingest_build_trigger_payload(array $ticket, string $message, int $messageId = 0): array
{
    $clientName = trim((string) ($ticket['client_name'] ?? $ticket['guest_name'] ?? 'Cliente'));
    $clientEmail = trim((string) ($ticket['client_email'] ?? $ticket['guest_email'] ?? ''));

    return [
        'ticket_id' => (int) ($ticket['id'] ?? 0),
        'client_id' => (int) ($ticket['client_id'] ?? 0),
        'created_by_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
        'ticket_subject' => (string) ($ticket['subject'] ?? ''),
        'ticket_message' => $message,
        'ticket_message_id' => max(0, $messageId),
        'ticket_status' => (string) ($ticket['status'] ?? 'open'),
        'ticket_priority' => (string) ($ticket['priority'] ?? ''),
        'priority' => (string) ($ticket['priority'] ?? ''),
        'ticket_department' => (string) ($ticket['department'] ?? ''),
        'ticket_source' => (string) ($ticket['source'] ?? ''),
        'ticket_client_name' => $clientName,
        'ticket_client_email' => $clientEmail,
        'guest_name' => (string) ($ticket['guest_name'] ?? ''),
        'guest_email' => (string) ($ticket['guest_email'] ?? ''),
        'ticket' => [
            'id' => (int) ($ticket['id'] ?? 0),
            'client_id' => (int) ($ticket['client_id'] ?? 0),
            'created_by_user_id' => (int) ($ticket['created_by_user_id'] ?? 0),
            'subject' => (string) ($ticket['subject'] ?? ''),
            'department' => (string) ($ticket['department'] ?? ''),
            'priority' => (string) ($ticket['priority'] ?? ''),
            'status' => (string) ($ticket['status'] ?? 'open'),
            'source' => (string) ($ticket['source'] ?? ''),
            'guest_name' => (string) ($ticket['guest_name'] ?? ''),
            'guest_email' => (string) ($ticket['guest_email'] ?? ''),
        ],
    ];
}

function imap_ticket_ingest_run(PDO $pdo, ?int $maxPerRun = null): array
{
    $settings = imap_ticket_ingest_load_settings($pdo);
    if (!$settings['enabled']) {
        return ['ok' => true, 'skipped' => true, 'reason' => 'disabled', 'created' => 0, 'updated' => 0, 'processed' => 0];
    }
    [$ok, $error] = imap_ticket_ingest_validate($settings);
    if (!$ok) {
        return ['ok' => false, 'error' => $error, 'created' => 0, 'updated' => 0, 'processed' => 0];
    }
    imap_ticket_ingest_ensure_tables($pdo);

    $mailboxKey = strtolower($settings['host'] . ':' . $settings['port'] . '/' . $settings['mailbox'] . '/' . $settings['username']);
    $st = $pdo->prepare('SELECT last_uid, last_run_at FROM imap_ingest_state WHERE mailbox_key = :k LIMIT 1');
    $st->execute([':k' => $mailboxKey]);
    $state = $st->fetch(PDO::FETCH_ASSOC) ?: ['last_uid' => '0', 'last_run_at' => null];
    $lastUid = (int) ($state['last_uid'] ?? 0);
    $lastRunAt = trim((string) ($state['last_run_at'] ?? ''));
    if ($lastRunAt !== '') {
        $lastTs = strtotime($lastRunAt);
        if ($lastTs !== false && (time() - $lastTs) < ((int) $settings['poll_minutes'] * 60)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'cooldown', 'created' => 0, 'updated' => 0, 'processed' => 0];
        }
    }

    $imapErr = null;
    $imap = imap_ticket_ingest_connect($settings, $imapErr);
    if ($imap === false) {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? "INSERT INTO imap_ingest_state (mailbox_key, last_uid, last_run_at, last_error)
               VALUES (:k, :u, CURRENT_TIMESTAMP, :e)
               ON CONFLICT(mailbox_key) DO UPDATE SET last_run_at = excluded.last_run_at, last_error = excluded.last_error"
            : "INSERT INTO imap_ingest_state (mailbox_key, last_uid, last_run_at, last_error)
               VALUES (:k, :u, CURRENT_TIMESTAMP, :e)
               ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at), last_error = VALUES(last_error)";
        $up = $pdo->prepare($sql);
        try {
            $up->execute([':k' => $mailboxKey, ':u' => $lastUid, ':e' => (string) $imapErr]);
        } catch (Throwable $e) {}
        return ['ok' => false, 'error' => $imapErr ?: 'IMAP error', 'created' => 0, 'updated' => 0, 'processed' => 0];
    }

    $uids = @imap_search($imap, 'ALL', SE_UID);
    if (!is_array($uids)) {
        $uids = [];
    }
    sort($uids, SORT_NUMERIC);
    $uids = array_values(array_filter($uids, static fn ($uid): bool => (int) $uid > $lastUid));
    $limit = $maxPerRun !== null ? max(1, min(200, $maxPerRun)) : (int) $settings['max_per_run'];
    if (count($uids) > $limit) {
        $uids = array_slice($uids, 0, $limit);
    }

    $created = 0;
    $updated = 0;
    $processed = 0;
    $newLastUid = $lastUid;

    foreach ($uids as $uidRaw) {
        $uid = (int) $uidRaw;
        if ($uid <= 0) continue;
        $newLastUid = max($newLastUid, $uid);

        $stmtHas = $pdo->prepare('SELECT id FROM imap_ticket_links WHERE mailbox_key = :k AND imap_uid = :u LIMIT 1');
        $stmtHas->execute([':k' => $mailboxKey, ':u' => $uid]);
        if ($stmtHas->fetchColumn()) {
            continue;
        }

        $overviewRows = @imap_fetch_overview($imap, (string) $uid, FT_UID);
        $ov = (is_array($overviewRows) && isset($overviewRows[0])) ? (array) $overviewRows[0] : [];

        $subject = imap_ticket_ingest_decode_header_text((string) ($ov['subject'] ?? ''));
        if ($subject === '') $subject = 'Correo entrante';
        $from = imap_ticket_ingest_parse_from((string) ($ov['from'] ?? ''));
        $body = imap_ticket_ingest_best_body($imap, $uid);
        if ($body === '') $body = '(mensaje sin contenido de texto)';

        $messageIds = imap_ticket_ingest_collect_message_ids($ov);
        $messageId = $messageIds[0] ?? ('<imap-uid-' . $uid . '-' . md5($mailboxKey) . '@nexgestion.local>');

        $ticketId = 0;
        $replyRefs = $messageIds;
        if (!empty($replyRefs)) {
            $ph = implode(',', array_fill(0, count($replyRefs), '?'));
            $sql = "SELECT ticket_id FROM imap_ticket_links WHERE message_id IN ($ph) ORDER BY id DESC LIMIT 1";
            $stmtRef = $pdo->prepare($sql);
            $stmtRef->execute($replyRefs);
            $ticketId = (int) ($stmtRef->fetchColumn() ?: 0);
        }

        $wasCreated = false;
        $previousStatus = '';
        if ($ticketId <= 0) {
            $clientId = null;
            if ($from['email'] !== '') {
                $stClient = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = :e LIMIT 1');
                $stClient->execute([':e' => strtolower($from['email'])]);
                $cid = (int) ($stClient->fetchColumn() ?: 0);
                if ($cid > 0) $clientId = $cid;
            }
            $ticketLeadService = new TicketService($pdo);
            $prospectId = $ticketLeadService->ensureProspectForContact(
                (string) ($from['name'] ?? ''),
                (string) ($from['email'] ?? ''),
                '',
                (int) ($clientId ?? 0),
                'IMAP'
            );
            $department = $settings['ticket_department'] !== '' ? $settings['ticket_department'] : 'Soporte';
            $ownerAssignment = imap_ticket_ingest_resolve_owner_assignment(
                $pdo,
                (int) ($clientId ?? 0),
                (string) ($from['email'] ?? ''),
                $subject,
                $department,
                isset($settings['owner_rules']) && is_array($settings['owner_rules']) ? $settings['owner_rules'] : [],
                (int) ($settings['default_owner_user_id'] ?? 0)
            );
            $insTicket = $pdo->prepare("
                INSERT INTO mod_tickets (client_id, prospect_id, created_by_user_id, owner_assignment_source, owner_assignment_note, guest_name, guest_email, subject, department, priority, status, source, created_at, updated_at)
                VALUES (:client_id, :prospect_id, :created_by_user_id, :owner_assignment_source, :owner_assignment_note, :guest_name, :guest_email, :subject, :department, :priority, 'open', 'IMAP', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            $insTicket->execute([
                ':client_id' => $clientId,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':created_by_user_id' => (int) ($ownerAssignment['user_id'] ?? 0) > 0 ? (int) $ownerAssignment['user_id'] : null,
                ':owner_assignment_source' => trim((string) ($ownerAssignment['source'] ?? '')) !== '' ? trim((string) $ownerAssignment['source']) : null,
                ':owner_assignment_note' => trim((string) ($ownerAssignment['note'] ?? '')) !== '' ? trim((string) $ownerAssignment['note']) : null,
                ':guest_name' => $from['name'],
                ':guest_email' => $from['email'] !== '' ? $from['email'] : null,
                ':subject' => $subject,
                ':department' => $department,
                ':priority' => $settings['ticket_priority'] !== '' ? $settings['ticket_priority'] : 'normal',
            ]);
            $ticketId = (int) $pdo->lastInsertId();
            $created++;
            $wasCreated = true;
        } else {
            $previousTicket = imap_ticket_ingest_fetch_ticket_context($pdo, $ticketId);
            $previousStatus = strtolower(trim((string) ($previousTicket['status'] ?? '')));
            if ((int) ($previousTicket['created_by_user_id'] ?? 0) <= 0) {
                $fallbackClientId = (int) ($previousTicket['client_id'] ?? 0);
                if ($fallbackClientId <= 0 && $from['email'] !== '') {
                    $stClient = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = :e LIMIT 1');
                    $stClient->execute([':e' => strtolower($from['email'])]);
                    $fallbackClientId = (int) ($stClient->fetchColumn() ?: 0);
                }
                $ownerAssignment = imap_ticket_ingest_resolve_owner_assignment(
                    $pdo,
                    $fallbackClientId,
                    (string) ($from['email'] ?? ''),
                    $subject,
                    (string) ($previousTicket['department'] ?? ($settings['ticket_department'] ?? '')),
                    isset($settings['owner_rules']) && is_array($settings['owner_rules']) ? $settings['owner_rules'] : [],
                    (int) ($settings['default_owner_user_id'] ?? 0)
                );
                if ((int) ($ownerAssignment['user_id'] ?? 0) > 0) {
                    imap_ticket_ingest_backfill_ticket_owner($pdo, $ticketId, $ownerAssignment);
                }
            }
            $stStatus = $pdo->prepare("UPDATE mod_tickets SET status = CASE WHEN status='closed' THEN status ELSE 'answered_customer' END, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $stStatus->execute([':id' => $ticketId]);
            $updated++;
        }

        $insMsg = $pdo->prepare("
            INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at)
            VALUES (:ticket_id, NULL, :message, 0, CURRENT_TIMESTAMP)
        ");
        $insMsg->execute([
            ':ticket_id' => $ticketId,
            ':message' => $body,
        ]);
        $ticketMessageId = (int) $pdo->lastInsertId();

        $ticketContext = imap_ticket_ingest_fetch_ticket_context($pdo, $ticketId);
        if (is_array($ticketContext)) {
            $payload = imap_ticket_ingest_build_trigger_payload($ticketContext, $body, $ticketMessageId);
            if ($wasCreated) {
                imap_ticket_ingest_fire_trigger($pdo, 'ticket.created', $payload);
                tickets_notify_new_from_client(
                    $pdo,
                    $ticketId,
                    (string) ($ticketContext['subject'] ?? $subject),
                    trim((string) ($ticketContext['client_name'] ?? $ticketContext['guest_name'] ?? $from['name'] ?? 'Cliente')),
                    trim((string) ($ticketContext['client_email'] ?? $ticketContext['guest_email'] ?? $from['email'] ?? ''))
                );
            } else {
                imap_ticket_ingest_fire_trigger($pdo, 'ticket.customer_replied', $payload);
                imap_ticket_ingest_fire_trigger($pdo, 'ticket.status_changed', $payload + [
                    'previous_status' => $previousStatus,
                ]);
                tickets_notify_client_reply(
                    $pdo,
                    $ticketId,
                    (string) ($ticketContext['subject'] ?? $subject),
                    trim((string) ($ticketContext['client_name'] ?? $ticketContext['guest_name'] ?? $from['name'] ?? 'Cliente')),
                    trim((string) ($ticketContext['client_email'] ?? $ticketContext['guest_email'] ?? $from['email'] ?? ''))
                );
            }
        }

        $insLink = $pdo->prepare("
            INSERT INTO imap_ticket_links (mailbox_key, imap_uid, message_id, ticket_id, created_at)
            VALUES (:k, :u, :m, :t, CURRENT_TIMESTAMP)
        ");
        $insLink->execute([
            ':k' => $mailboxKey,
            ':u' => $uid,
            ':m' => $messageId,
            ':t' => $ticketId,
        ]);

        if ($settings['mark_seen']) {
            @imap_setflag_full($imap, (string) $uid, '\\Seen', ST_UID);
        }
        $processed++;
    }

    @imap_close($imap);

    $upStateSqlite = "
        INSERT INTO imap_ingest_state (mailbox_key, last_uid, last_run_at, last_error)
        VALUES (:k, :u, CURRENT_TIMESTAMP, NULL)
        ON CONFLICT(mailbox_key) DO UPDATE SET last_uid = excluded.last_uid, last_run_at = excluded.last_run_at, last_error = NULL
    ";
    $upStateMysql = "
        INSERT INTO imap_ingest_state (mailbox_key, last_uid, last_run_at, last_error)
        VALUES (:k, :u, CURRENT_TIMESTAMP, NULL)
        ON DUPLICATE KEY UPDATE last_uid = VALUES(last_uid), last_run_at = VALUES(last_run_at), last_error = NULL
    ";
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $upState = $pdo->prepare($driver === 'sqlite' ? $upStateSqlite : $upStateMysql);
    $upState->execute([':k' => $mailboxKey, ':u' => $newLastUid]);

    return [
        'ok' => true,
        'skipped' => false,
        'created' => $created,
        'updated' => $updated,
        'processed' => $processed,
        'last_uid' => $newLastUid,
    ];
}
