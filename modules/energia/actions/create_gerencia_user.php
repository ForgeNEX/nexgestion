<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_gerencias.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../../../src/Modulos/GestorModulos.php';

use App\Modulos\GestorModulos;

if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}

$gerenciaId = (int) ($_POST['gerencia_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');
$groupIdInput = (int) ($_POST['group_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? 'active')));
$documentId = strtoupper(trim((string) ($_POST['document_id'] ?? '')));
$address = trim((string) ($_POST['address'] ?? ''));
$memberRole = strtolower(trim((string) ($_POST['member_role'] ?? 'miembro')));

if ($gerenciaId <= 0 || $name === '' || $email === '' || $password === '') {
    return ['ok' => false, 'error' => 'Gerencia, nombre, email y contraseña son obligatorios.'];
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email no es válido.'];
}
if (!in_array($status, ['active', 'inactive'], true)) {
    $status = 'active';
}
if (!in_array($memberRole, ['gerente', 'lider', 'miembro'], true)) {
    $memberRole = 'miembro';
}

$actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$groupId = isset($_SESSION['group_id']) ? (int) $_SESSION['group_id'] : null;
$moduleManager = new GestorModulos($pdo, dirname(__DIR__, 3));
$canGestionar = $moduleManager->tienePermiso('energia', 'energia_gerencias.gestionar', $groupId);
$canManageThisGerencia = energia_user_can_manage_gerencia($pdo, $gerenciaId, $actorId);
if (!$canGestionar && !$canManageThisGerencia) {
    return ['ok' => false, 'error' => 'No tienes permisos para crear usuarios en esta gerencia.'];
}

try {
    $gerStmt = $pdo->prepare('SELECT id, nombre FROM mod_energia_gerencias WHERE id = ? LIMIT 1');
    $gerStmt->execute([$gerenciaId]);
    $gerencia = $gerStmt->fetch(PDO::FETCH_ASSOC);
    if (!$gerencia) {
        return ['ok' => false, 'error' => 'Gerencia no encontrada.'];
    }

    $groupsStmt = $pdo->query('SELECT id FROM groups');
    $allowedGroupIds = array_map(static fn($v): int => (int) $v, $groupsStmt ? ($groupsStmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : []);
    $groupIdForUser = in_array($groupIdInput, $allowedGroupIds, true) ? $groupIdInput : 0;
    if ($groupIdForUser <= 0) {
        $defaultGroupId = energia_gerencia_default_group_id($pdo, $gerenciaId);
        $groupIdForUser = $defaultGroupId !== null ? $defaultGroupId : 0;
    }
    if ($groupIdForUser <= 0) {
        return ['ok' => false, 'error' => 'Debes seleccionar un grupo válido para el usuario.'];
    }

    $emailCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $emailCheck->execute([$email]);
    if ((int) $emailCheck->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe un usuario con ese email.'];
    }
    if ($documentId !== '') {
        $docCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE document_id = ?');
        $docCheck->execute([$documentId]);
        if ((int) $docCheck->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Ya existe un usuario con ese documento.'];
        }
    }

    $pdo->beginTransaction();
    $ins = $pdo->prepare("
        INSERT INTO users (group_id, name, email, document_id, address, password_hash, status)
        VALUES (:group_id, :name, :email, :document_id, :address, :password_hash, :status)
    ");
    $ins->execute([
        ':group_id' => $groupIdForUser,
        ':name' => $name,
        ':email' => $email,
        ':document_id' => $documentId !== '' ? $documentId : null,
        ':address' => $address !== '' ? $address : null,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ':status' => $status,
    ]);
    $newUserId = (int) $pdo->lastInsertId();
    if ($newUserId <= 0) {
        throw new RuntimeException('No se pudo crear el usuario.');
    }

    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmtSetting = $pdo->prepare("
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, setting_key) DO UPDATE SET
                setting_value = excluded.setting_value,
                updated_at = CURRENT_TIMESTAMP
        ");
    } else {
        $stmtSetting = $pdo->prepare("
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP
        ");
    }
    $stmtSetting->execute([':user_id' => $newUserId]);

    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $memberStmt = $pdo->prepare('INSERT INTO mod_energia_gerencia_miembros (gerencia_id, user_id, rol) VALUES (?, ?, ?) ON CONFLICT(gerencia_id, user_id) DO UPDATE SET rol = excluded.rol');
    } else {
        $memberStmt = $pdo->prepare('INSERT INTO mod_energia_gerencia_miembros (gerencia_id, user_id, rol) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rol = VALUES(rol)');
    }
    $memberStmt->execute([$gerenciaId, $newUserId, $memberRole]);

    $pdo->commit();
    return ['ok' => true, 'message' => 'Usuario creado y asignado a la gerencia.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[energia] create_gerencia_user: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el usuario de la gerencia.'];
}
