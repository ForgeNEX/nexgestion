<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../actions/_common.php';

$me = chat_user_id();
$groupId = chat_group_id();
if ($me <= 0) {
    chat_json_and_exit(['ok' => false, 'error' => 'Sesion no valida.']);
}

$mode = strtolower(trim((string) ($_GET['mode'] ?? 'snapshot')));

$usersStmt = $pdo->prepare("SELECT u.id, u.name, u.email, u.avatar_style, u.avatar_seed, u.group_id, g.name AS group_name FROM users u LEFT JOIN groups g ON g.id = u.group_id WHERE u.status = 'active' ORDER BY u.name ASC");
$usersStmt->execute();
$users = $usersStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$onlineStmt = $pdo->query("SELECT user_id, last_seen_at, expired_at FROM active_sessions");
$onlineRows = $onlineStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$onlineMap = [];
$nowTs = time();
foreach ($onlineRows as $row) {
    $uid = (int) ($row['user_id'] ?? 0);
    $exp = trim((string) ($row['expired_at'] ?? ''));
    if ($uid <= 0 || $exp !== '') {
        continue;
    }
    $lastSeen = strtotime((string) ($row['last_seen_at'] ?? ''));
    if ($lastSeen !== false && ($nowTs - $lastSeen) <= 300) {
        $onlineMap[$uid] = true;
    }
}

$people = [];
foreach ($users as $u) {
    $uid = (int) ($u['id'] ?? 0);
    if ($uid <= 0) {
        continue;
    }
    $name = (string) ($u['name'] ?? '');
    $email = (string) ($u['email'] ?? '');
    $avatarStyle = (string) ($u['avatar_style'] ?? '');
    $avatarSeed = (string) ($u['avatar_seed'] ?? '');
    $people[] = [
        'id' => $uid,
        'name' => $name,
        'email' => $email,
        'group_id' => (int) ($u['group_id'] ?? 0),
        'group_name' => (string) ($u['group_name'] ?? ''),
        'online' => $uid === $me ? true : isset($onlineMap[$uid]),
        'is_me' => $uid === $me,
        'avatar_url' => chat_avatar_url($name, $email, $avatarStyle, $avatarSeed, 48),
    ];
}

$channelsStmt = $pdo->prepare("SELECT id, name, group_id, is_announcement_board FROM mod_chat_channels WHERE is_active = 1 AND (group_id IS NULL OR group_id = 0 OR group_id = ?) ORDER BY is_announcement_board ASC, name ASC");
$channelsStmt->execute([$groupId]);
$channels = $channelsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

if ($mode === 'snapshot') {
    $dmUnreadByUser = [];
    $dmStmt = $pdo->prepare(
        "SELECT c.id AS conversation_id,
                p_other.user_id AS other_user_id,
                IFNULL(me.last_read_message_id, 0) AS last_read_message_id,
                IFNULL(mm.max_message_id, 0) AS max_message_id
         FROM mod_chat_conversations c
         INNER JOIN mod_chat_participants me ON me.conversation_id = c.id AND me.user_id = ?
         INNER JOIN mod_chat_participants p_other ON p_other.conversation_id = c.id AND p_other.user_id <> ?
         LEFT JOIN (
           SELECT conversation_id, MAX(id) AS max_message_id
           FROM mod_chat_messages
           GROUP BY conversation_id
         ) mm ON mm.conversation_id = c.id
         WHERE c.conversation_type = 'dm'"
    );
    $dmStmt->execute([$me, $me]);
    $dmRows = $dmStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($dmRows as $row) {
        $other = (int) ($row['other_user_id'] ?? 0);
        $lastRead = (int) ($row['last_read_message_id'] ?? 0);
        $maxId = (int) ($row['max_message_id'] ?? 0);
        $dmUnreadByUser[$other] = $maxId > $lastRead ? 1 : 0;
    }

    $channelUnreadById = [];
    foreach ($channels as $channel) {
        if ((int) ($channel['is_announcement_board'] ?? 0) === 1) {
            continue;
        }
        $channelId = (int) ($channel['id'] ?? 0);
        if ($channelId <= 0) {
            continue;
        }
        $convStmt = $pdo->prepare("SELECT id FROM mod_chat_conversations WHERE conversation_type = 'channel' AND channel_id = ? LIMIT 1");
        $convStmt->execute([$channelId]);
        $conversationId = (int) ($convStmt->fetchColumn() ?: 0);
        if ($conversationId <= 0) {
            $channelUnreadById[$channelId] = 0;
            continue;
        }
        $maxStmt = $pdo->prepare("SELECT MAX(id) FROM mod_chat_messages WHERE conversation_id = ?");
        $maxStmt->execute([$conversationId]);
        $maxId = (int) ($maxStmt->fetchColumn() ?: 0);
        $lastReadStmt = $pdo->prepare("SELECT last_read_message_id FROM mod_chat_participants WHERE conversation_id = ? AND user_id = ? LIMIT 1");
        $lastReadStmt->execute([$conversationId, $me]);
        $lastRead = (int) ($lastReadStmt->fetchColumn() ?: 0);
        $channelUnreadById[$channelId] = $maxId > $lastRead ? 1 : 0;
    }

    foreach ($people as &$person) {
        $pid = (int) ($person['id'] ?? 0);
        $person['unread_dm'] = (int) ($dmUnreadByUser[$pid] ?? 0);
    }
    unset($person);
    foreach ($channels as &$channel) {
        $cid = (int) ($channel['id'] ?? 0);
        $channel['unread'] = (int) ($channelUnreadById[$cid] ?? 0);
    }
    unset($channel);

    chat_json_and_exit(['ok' => true, 'people' => $people, 'channels' => $channels]);
}

if ($mode === 'conversation') {
    $conversationId = (int) ($_GET['conversation_id'] ?? 0);
    if ($conversationId <= 0) {
        chat_json_and_exit(['ok' => false, 'error' => 'Conversacion invalida.']);
    }
    $accessStmt = $pdo->prepare("SELECT id FROM mod_chat_participants WHERE conversation_id = ? AND user_id = ? LIMIT 1");
    $accessStmt->execute([$conversationId, $me]);
    if (!(int) $accessStmt->fetchColumn()) {
        chat_json_and_exit(['ok' => false, 'error' => 'Sin acceso a la conversacion.']);
    }

    $msgsStmt = $pdo->prepare(
        "SELECT m.id, m.message_text, m.created_at, m.sender_user_id, u.name AS sender_name, u.email AS sender_email, u.avatar_style AS sender_avatar_style, u.avatar_seed AS sender_avatar_seed
         FROM mod_chat_messages m
         INNER JOIN users u ON u.id = m.sender_user_id
         WHERE m.conversation_id = ?
         ORDER BY m.id DESC
         LIMIT 60"
    );
    $msgsStmt->execute([$conversationId]);
    $messages = array_reverse($msgsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    foreach ($messages as &$m) {
        $m['avatar_url'] = chat_avatar_url(
            (string) ($m['sender_name'] ?? ''),
            (string) ($m['sender_email'] ?? ''),
            (string) ($m['sender_avatar_style'] ?? ''),
            (string) ($m['sender_avatar_seed'] ?? ''),
            44
        );
    }
    unset($m);
    $maxSeen = 0;
    foreach ($messages as $m) {
        $maxSeen = max($maxSeen, (int) ($m['id'] ?? 0));
    }
    if ($maxSeen > 0) {
        $markStmt = $pdo->prepare("UPDATE mod_chat_participants SET last_read_message_id = ? WHERE conversation_id = ? AND user_id = ?");
        $markStmt->execute([$maxSeen, $conversationId, $me]);
    }
    chat_json_and_exit(['ok' => true, 'messages' => $messages]);
}

if ($mode === 'channel_messages') {
    $channelId = (int) ($_GET['channel_id'] ?? 0);
    if ($channelId <= 0 || !chat_user_can_access_channel($pdo, $channelId, $groupId)) {
        chat_json_and_exit(['ok' => false, 'error' => 'Sin acceso al canal.']);
    }
    $convStmt = $pdo->prepare("SELECT id FROM mod_chat_conversations WHERE conversation_type = 'channel' AND channel_id = ? LIMIT 1");
    $convStmt->execute([$channelId]);
    $conversationId = (int) ($convStmt->fetchColumn() ?: 0);
    if ($conversationId <= 0) {
        chat_json_and_exit(['ok' => true, 'messages' => []]);
    }
    $msgsStmt = $pdo->prepare(
        "SELECT m.id, m.message_text, m.created_at, m.sender_user_id, u.name AS sender_name, u.email AS sender_email, u.avatar_style AS sender_avatar_style, u.avatar_seed AS sender_avatar_seed
         FROM mod_chat_messages m
         INNER JOIN users u ON u.id = m.sender_user_id
         WHERE m.conversation_id = ?
         ORDER BY m.id DESC
         LIMIT 80"
    );
    $msgsStmt->execute([$conversationId]);
    $messages = array_reverse($msgsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    foreach ($messages as &$m) {
        $m['avatar_url'] = chat_avatar_url(
            (string) ($m['sender_name'] ?? ''),
            (string) ($m['sender_email'] ?? ''),
            (string) ($m['sender_avatar_style'] ?? ''),
            (string) ($m['sender_avatar_seed'] ?? ''),
            44
        );
    }
    unset($m);
    $partStmt = $pdo->prepare("SELECT id FROM mod_chat_participants WHERE conversation_id = ? AND user_id = ? LIMIT 1");
    $partStmt->execute([$conversationId, $me]);
    if (!(int) $partStmt->fetchColumn()) {
        $insPart = $pdo->prepare("INSERT INTO mod_chat_participants (conversation_id, user_id, role, last_read_message_id) VALUES (?, ?, 'member', NULL)");
        $insPart->execute([$conversationId, $me]);
    }
    $maxSeen = 0;
    foreach ($messages as $m) {
        $maxSeen = max($maxSeen, (int) ($m['id'] ?? 0));
    }
    if ($maxSeen > 0) {
        $markStmt = $pdo->prepare("UPDATE mod_chat_participants SET last_read_message_id = ? WHERE conversation_id = ? AND user_id = ?");
        $markStmt->execute([$maxSeen, $conversationId, $me]);
    }
    chat_json_and_exit(['ok' => true, 'messages' => $messages]);
}

if ($mode === 'announcements') {
    $channelId = (int) ($_GET['channel_id'] ?? 0);
    if ($channelId <= 0 || !chat_user_can_access_channel($pdo, $channelId, $groupId)) {
        chat_json_and_exit(['ok' => false, 'error' => 'Sin acceso al board.']);
    }
    $annStmt = $pdo->prepare(
        "SELECT a.id, a.title, a.body_text, a.is_pinned, a.created_at, u.name AS author_name,
                (SELECT COUNT(*) FROM mod_chat_announcement_comments c WHERE c.announcement_id = a.id) AS comments_count,
                (SELECT COUNT(*) FROM mod_chat_announcement_reactions r WHERE r.announcement_id = a.id AND r.reaction = 'like') AS likes_count
         FROM mod_chat_announcements a
         INNER JOIN users u ON u.id = a.author_user_id
         WHERE a.channel_id = ?
         ORDER BY a.is_pinned DESC, a.id DESC
         LIMIT 40"
    );
    $annStmt->execute([$channelId]);
    $announcements = $annStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    chat_json_and_exit(['ok' => true, 'announcements' => $announcements]);
}

if ($mode === 'announcement_comments') {
    $announcementId = (int) ($_GET['announcement_id'] ?? 0);
    if ($announcementId <= 0) {
        chat_json_and_exit(['ok' => false, 'error' => 'Anuncio invalido.']);
    }
    $scopeStmt = $pdo->prepare(
        "SELECT c.id
         FROM mod_chat_channels c
         INNER JOIN mod_chat_announcements a ON a.channel_id = c.id
         WHERE a.id = ? AND (c.group_id IS NULL OR c.group_id = 0 OR c.group_id = ?)
         LIMIT 1"
    );
    $scopeStmt->execute([$announcementId, $groupId]);
    if (!(int) $scopeStmt->fetchColumn()) {
        chat_json_and_exit(['ok' => false, 'error' => 'Sin acceso a comentarios.']);
    }
    $commentsStmt = $pdo->prepare(
        "SELECT c.id, c.body_text, c.created_at, c.author_user_id, u.name AS author_name
         FROM mod_chat_announcement_comments c
         INNER JOIN users u ON u.id = c.author_user_id
         WHERE c.announcement_id = ?
         ORDER BY c.id DESC
         LIMIT 40"
    );
    $commentsStmt->execute([$announcementId]);
    $comments = array_reverse($commentsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    chat_json_and_exit(['ok' => true, 'comments' => $comments]);
}

chat_json_and_exit(['ok' => false, 'error' => 'Modo no soportado.']);
