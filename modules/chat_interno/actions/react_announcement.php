<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.anuncios_ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$me = chat_user_id();
$announcementId = (int) ($_POST['announcement_id'] ?? 0);
$reaction = trim((string) ($_POST['reaction'] ?? 'like'));
if ($reaction === '') {
    $reaction = 'like';
}
if ($me <= 0 || $announcementId <= 0) {
    $payload = ['ok' => false, 'error' => 'Reaccion invalida.'];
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

$del = $pdo->prepare("DELETE FROM mod_chat_announcement_reactions WHERE announcement_id = ? AND user_id = ? AND reaction = ?");
$del->execute([$announcementId, $me, $reaction]);
if ($del->rowCount() === 0) {
    $ins = $pdo->prepare("INSERT INTO mod_chat_announcement_reactions (announcement_id, user_id, reaction) VALUES (?, ?, ?)");
    $ins->execute([$announcementId, $me, $reaction]);
    $active = true;
} else {
    $active = false;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_chat_announcement_reactions WHERE announcement_id = ? AND reaction = ?");
$countStmt->execute([$announcementId, $reaction]);
$count = (int) $countStmt->fetchColumn();

$payload = ['ok' => true, 'active' => $active, 'count' => $count];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
