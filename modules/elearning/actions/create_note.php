<?php
require_once __DIR__ . '/_guard.php';
$guard = elearning_action_bootstrap(__FILE__, ['elearning_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$title = trim((string) ($_POST['title'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
$clientId = (int) ($_POST['client_id'] ?? 0);
$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($title === '') {
    return ['ok' => false, 'error' => 'El título es obligatorio.'];
}

try {
    $stmt = $pdo->prepare('INSERT INTO mod_prueba_notes (client_id, title, content, created_by_user_id, created_at) VALUES (:client_id, :title, :content, :created_by_user_id, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':client_id' => $clientId > 0 ? $clientId : null,
        ':title' => mb_substr($title, 0, 190),
        ':content' => $content !== '' ? $content : null,
        ':created_by_user_id' => $userId > 0 ? $userId : null,
    ]);
    return ['ok' => true, 'message' => 'Nota creada.'];
} catch (Throwable $e) {
    error_log('modulo_prueba create_note error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la nota.'];
}
