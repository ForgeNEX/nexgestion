<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_gerencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$gerenciaId = (int) ($_POST['gerencia_id'] ?? 0);
$userId = (int) ($_POST['user_id'] ?? 0);
$rol = strtolower(trim((string) ($_POST['rol'] ?? 'miembro')));
if ($gerenciaId <= 0 || $userId <= 0) {
    return ['ok' => false, 'error' => 'Datos de miembro no validos.'];
}
if (!in_array($rol, ['gerente', 'lider', 'miembro'], true)) {
    $rol = 'miembro';
}
try {
    $stmt = $pdo->prepare('INSERT INTO mod_energia_gerencia_miembros (gerencia_id, user_id, rol) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rol = VALUES(rol)');
    if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_gerencia_miembros (gerencia_id, user_id, rol) VALUES (?, ?, ?) ON CONFLICT(gerencia_id, user_id) DO UPDATE SET rol = excluded.rol');
    }
    $stmt->execute([$gerenciaId, $userId, $rol]);
    return ['ok' => true, 'message' => 'Miembro agregado a la gerencia.'];
} catch (Throwable $e) {
    error_log('[energia] add_gerencia_miembro: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo agregar el miembro.'];
}
