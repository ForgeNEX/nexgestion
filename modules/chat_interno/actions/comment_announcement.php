<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.anuncios_ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$me = chat_user_id();
$announcementId = (int) ($_POST['announcement_id'] ?? 0);
$body = trim((string) ($_POST['body'] ?? ''));
if ($me <= 0 || $announcementId <= 0 || $body === '') {
    $payload = ['ok' => false, 'error' => 'Comentario invalido.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$check = $pdo->prepare("SELECT id FROM mod_chat_announcements WHERE id = ? LIMIT 1");
$check->execute([$announcementId]);
if (!(int) $check->fetchColumn()) {
    $payload = ['ok' => false, 'error' => 'Anuncio no encontrado.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$ins = $pdo->prepare("INSERT INTO mod_chat_announcement_comments (announcement_id, author_user_id, body_text) VALUES (?, ?, ?)");
$ins->execute([$announcementId, $me, $body]);
$commentId = (int) $pdo->lastInsertId();

$ownerStmt = $pdo->prepare("SELECT author_user_id, title FROM mod_chat_announcements WHERE id = ? LIMIT 1");
$ownerStmt->execute([$announcementId]);
$ann = $ownerStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$ownerId = (int) ($ann['author_user_id'] ?? 0);
if ($ownerId > 0 && $ownerId !== $me) {
    $commenterStmt = $pdo->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
    $commenterStmt->execute([$me]);
    $commenterName = trim((string) $commenterStmt->fetchColumn());
    if ($commenterName === '') {
        $commenterName = 'Usuario';
    }
    $title = trim((string) ($ann['title'] ?? 'anuncio'));
    chat_notify_user(
        $pdo,
        $ownerId,
        $commenterName . ' comento tu anuncio: ' . $title,
        'router.php?view=chat_interno_hub',
        'info'
    );
}

$payload = ['ok' => true, 'comment_id' => $commentId];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
