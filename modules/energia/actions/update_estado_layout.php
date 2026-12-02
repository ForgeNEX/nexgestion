<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_estados.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$id = (int) ($_POST['id'] ?? 0);
$activo = (int) ($_POST['activo'] ?? 1) === 1 ? 1 : 0;
$orden = (int) ($_POST['orden'] ?? 100);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Estado invalido.'];
}
try {
    $stmt = $pdo->prepare('UPDATE mod_energia_estados SET activo = :activo, orden = :orden WHERE id = :id');
    $stmt->execute([':activo' => $activo, ':orden' => $orden, ':id' => $id]);
    return ['ok' => true, 'message' => 'Estado actualizado.'];
} catch (Throwable $e) {
    error_log('[energia] update_estado_layout: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado.'];
}
