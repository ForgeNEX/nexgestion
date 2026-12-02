<?php
/** @var PDO $pdo */
// Contrato: la acción DEVUELVE el array de resultado; el router/core lo emite como JSON.
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) { return ['ok' => false, 'error' => 'ID inválido.']; }

try {
    $stmt = $pdo->prepare('DELETE FROM es_custom_formats WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('email_studio delete_custom_format error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el formato.'];
}
