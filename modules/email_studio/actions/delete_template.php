<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_templates.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$id     = (int)($_POST['id'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($id <= 0) { return ['ok' => false, 'error' => 'ID inválido.']; }

try {
    $stmt = $pdo->prepare('DELETE FROM es_templates WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('email_studio delete_template error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la plantilla.'];
}
