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

$stmt = $pdo->prepare("DELETE FROM mod_chat_announcements WHERE id = ?");
$stmt->execute([$announcementId]);

$payload = ['ok' => true];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
