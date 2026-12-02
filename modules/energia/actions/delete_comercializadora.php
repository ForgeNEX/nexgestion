<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_comercializadoras.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID no valido.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_energia_comercializadoras WHERE id = ?');
    $stmt->execute([$id]);
    return ['ok' => true, 'message' => 'Comercializadora eliminada.'];
} catch (Throwable $e) {
    error_log('[energia] delete_comercializadora: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la comercializadora.'];
}

