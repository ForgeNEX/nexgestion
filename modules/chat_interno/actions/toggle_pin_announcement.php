<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.anuncios_moderar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$announcementId = (int) ($_POST['announcement_id'] ?? 0);
if ($announcementId <= 0) {
    $payload = ['ok' => false, 'error' => 'Anuncio invalido.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$stmt = $pdo->prepare("UPDATE mod_chat_announcements SET is_pinned = CASE WHEN is_pinned = 1 THEN 0 ELSE 1 END, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
$stmt->execute([$announcementId]);

$val = $pdo->prepare("SELECT is_pinned FROM mod_chat_announcements WHERE id = ? LIMIT 1");
$val->execute([$announcementId]);
$isPinned = ((int) $val->fetchColumn()) === 1;

$payload = ['ok' => true, 'is_pinned' => $isPinned];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
