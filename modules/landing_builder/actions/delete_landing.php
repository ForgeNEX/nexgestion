<?php
require_once __DIR__ . '/_guard.php';
$guard = landing_builder_action_bootstrap(__FILE__, ['landing_builder_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Landing inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_landing_builder_pages WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'Landing no encontrada.'];
    }
    return ['ok' => true, 'message' => 'Landing eliminada correctamente.'];
} catch (Throwable $e) {
    error_log('landing_builder delete_landing: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la landing.'];
}
