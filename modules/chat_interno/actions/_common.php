<?php
require_once __DIR__ . '/../../../db.php';

function chat_user_id(): int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
}

function chat_group_id(): int
{
    return isset($_SESSION['group_id']) ? (int) $_SESSION['group_id'] : 0;
}

function chat_is_json_request(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
}

function chat_json_and_exit(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function chat_ensure_dm(PDO $pdo, int $userA, int $userB): int
{
    $a = min($userA, $userB);
    $b = max($userA, $userB);
    $stmt = $pdo->prepare(
        "SELECT c.id
         FROM mod_chat_conversations c
         INNER JOIN mod_chat_participants p1 ON p1.conversation_id = c.id AND p1.user_id = ?
         INNER JOIN mod_chat_participants p2 ON p2.conversation_id = c.id AND p2.user_id = ?
         WHERE c.conversation_type = 'dm'
         LIMIT 1"
    );
    $stmt->execute([$a, $b]);
    $existing = (int) ($stmt->fetchColumn() ?: 0);
    if ($existing > 0) {
        return $existing;
    }

    $ins = $pdo->prepare("INSERT INTO mod_chat_conversations (conversation_type, created_by) VALUES ('dm', ?)");
    $ins->execute([$userA]);
    $conversationId = (int) $pdo->lastInsertId();
    $pin = $pdo->prepare("INSERT INTO mod_chat_participants (conversation_id, user_id, role) VALUES (?, ?, 'member')");
    $pin->execute([$conversationId, $a]);
    $pin->execute([$conversationId, $b]);
    return $conversationId;
}

function chat_user_can_access_channel(PDO $pdo, int $channelId, int $groupId): bool
{
    $stmt = $pdo->prepare("SELECT group_id, is_active FROM mod_chat_channels WHERE id = ? LIMIT 1");
    $stmt->execute([$channelId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || (int) ($row['is_active'] ?? 0) !== 1) {
        return false;
    }
    $channelGroup = isset($row['group_id']) ? (int) $row['group_id'] : 0;
    return $channelGroup === 0 || $channelGroup === $groupId;
}

function chat_store_message_references(PDO $pdo, int $messageId, mixed $rawReferences): void
{
    if (is_string($rawReferences)) {
        $decoded = json_decode($rawReferences, true);
        $rawReferences = is_array($decoded) ? $decoded : [];
    }
    if ($messageId <= 0 || !is_array($rawReferences)) {
        return;
    }
    $allowed = ['task', 'note', 'budget', 'calendar_event'];
    $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'INSERT OR IGNORE INTO mod_chat_message_references (message_id, entity_type, entity_id) VALUES (?, ?, ?)'
        : 'INSERT IGNORE INTO mod_chat_message_references (message_id, entity_type, entity_id) VALUES (?, ?, ?)';
    $insert = $pdo->prepare($sql);
    foreach (array_slice($rawReferences, 0, 8) as $reference) {
        if (!is_array($reference)) {
            continue;
        }
        $type = strtolower(trim((string) ($reference['entity_type'] ?? '')));
        $id = (int) ($reference['entity_id'] ?? 0);
        if ($id > 0 && in_array($type, $allowed, true)) {
            $insert->execute([$messageId, $type, $id]);
        }
    }
}

function chat_notify_user(PDO $pdo, int $userId, string $message, string $href = '', string $type = 'info'): void
{
    if ($userId <= 0 || $message === '') {
        return;
    }
    try {
        if (function_exists('core_notify')) {
            core_notify($userId, $message, $type, $href);
            return;
        }
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, message, href, is_read, created_at) VALUES (?, ?, ?, ?, 0, CURRENT_TIMESTAMP)");
        $stmt->execute([$userId, $type, $message, $href !== '' ? $href : null]);
    } catch (Throwable $e) {
        error_log('[chat_interno] notify_user: ' . $e->getMessage());
    }
}

function chat_notify_group(PDO $pdo, int $groupId, int $excludeUserId, string $message, string $href = '', string $type = 'info'): void
{
    if ($groupId <= 0 || $message === '') {
        return;
    }
    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE group_id = ? AND status = 'active'");
        $stmt->execute([$groupId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $uid = (int) ($row['id'] ?? 0);
            if ($uid <= 0 || $uid === $excludeUserId) {
                continue;
            }
            chat_notify_user($pdo, $uid, $message, $href, $type);
        }
    } catch (Throwable $e) {
        error_log('[chat_interno] notify_group: ' . $e->getMessage());
    }
}

function chat_avatar_url(string $name, string $email, string $style, string $seed, int $size = 48): string
{
    if (function_exists('user_avatar_choice') && function_exists('user_avatar_url')) {
        try {
            $choice = user_avatar_choice($style, $seed, $email);
            return (string) user_avatar_url((string) ($choice['style'] ?? 'initials'), (string) ($choice['seed'] ?? 'user'), $size);
        } catch (Throwable $e) {
        }
    }
    $initial = strtoupper(substr(trim($name), 0, 1));
    if ($initial === '') {
        $initial = 'U';
    }
    return 'data:image/svg+xml;utf8,' . rawurlencode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '">' .
        '<rect width="100%" height="100%" rx="8" fill="#4f46e5"/>' .
        '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" font-family="Arial" font-size="' . max(12, (int) floor($size * 0.44)) . '" fill="white">' . htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') . '</text>' .
        '</svg>'
    );
}
