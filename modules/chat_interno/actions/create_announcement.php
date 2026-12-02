<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.anuncios_crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$me = chat_user_id();
$groupId = chat_group_id();
$channelId = (int) ($_POST['channel_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$body = trim((string) ($_POST['body'] ?? ''));
$pinned = ((int) ($_POST['is_pinned'] ?? 0)) === 1 ? 1 : 0;
if ($me <= 0 || $channelId <= 0 || $title === '' || $body === '') {
    $payload = ['ok' => false, 'error' => 'Titulo y contenido son obligatorios.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$stmt = $pdo->prepare("SELECT group_id, is_announcement_board FROM mod_chat_channels WHERE id = ? LIMIT 1");
$stmt->execute([$channelId]);
$channel = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$channel || (int) ($channel['is_announcement_board'] ?? 0) !== 1) {
    $payload = ['ok' => false, 'error' => 'Canal de anuncios no valido.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}
$channelGroup = isset($channel['group_id']) ? (int) $channel['group_id'] : 0;
if ($channelGroup !== 0 && $channelGroup !== $groupId) {
    $payload = ['ok' => false, 'error' => 'No puedes publicar en este board de anuncios.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$ins = $pdo->prepare("INSERT INTO mod_chat_announcements (channel_id, author_user_id, title, body_text, is_pinned) VALUES (?, ?, ?, ?, ?)");
$ins->execute([$channelId, $me, $title, $body, $pinned]);
$announcementId = (int) $pdo->lastInsertId();

$authorStmt = $pdo->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
$authorStmt->execute([$me]);
$authorName = trim((string) $authorStmt->fetchColumn());
if ($authorName === '') {
    $authorName = 'Usuario';
}
chat_notify_group(
    $pdo,
    $channelGroup,
    $me,
    'Nuevo anuncio de ' . $authorName . ': ' . $title,
    'router.php?view=chat_interno_hub',
    'warning'
);

$payload = ['ok' => true, 'announcement_id' => $announcementId];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
