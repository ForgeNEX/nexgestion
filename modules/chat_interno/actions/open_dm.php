<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.dm'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$me = chat_user_id();
$targetUserId = (int) ($_POST['target_user_id'] ?? 0);
if ($me <= 0 || $targetUserId <= 0 || $targetUserId === $me) {
    $payload = ['ok' => false, 'error' => 'Usuario objetivo invalido.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$existsStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
$existsStmt->execute([$targetUserId]);
if (!(int) $existsStmt->fetchColumn()) {
    $payload = ['ok' => false, 'error' => 'El usuario no existe.'];
    if (chat_is_json_request()) {
        chat_json_and_exit($payload);
    }
    return $payload;
}

$conversationId = chat_ensure_dm($pdo, $me, $targetUserId);
$payload = ['ok' => true, 'conversation_id' => $conversationId];
if (chat_is_json_request()) {
    chat_json_and_exit($payload);
}
return $payload;
