<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.anuncios_moderar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$announcementId = (int) ($_POST['announcement_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$body = trim((string) ($_POST['body'] ?? ''));
if ($announcementId <= 0 || $title === '' || $body === '') {
    $payload = ['ok' => false, 'error' => 'Datos invalidos para actualizar anuncio.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$stmt = $pdo->prepare("UPDATE mod_chat_announcements SET title = ?, body_text = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
$stmt->execute([$title, $body, $announcementId]);

$payload = ['ok' => true];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
