<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { fwrite(STDERR, "CLI only\n"); exit(1); }

$opts = getopt('', ['mode:', 'partner-id:', 'user-id:', 'email:', 'name:']);
$mode = strtolower(trim((string) ($opts['mode'] ?? '')));
$partnerId = (int) ($opts['partner-id'] ?? 0);
$controlUserId = (int) ($opts['user-id'] ?? 0);
$email = strtolower(trim((string) ($opts['email'] ?? '')));
$name = trim((string) ($opts['name'] ?? ''));
if (!in_array($mode, ['upsert', 'revoke'], true) || $partnerId <= 0 || $controlUserId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: --mode=upsert|revoke --partner-id=N --user-id=N --email=correo [--name=Nombre]\n"); exit(2);
}

require dirname(__DIR__) . '/config.php';
require dirname(__DIR__) . '/db.php';

try {
    $pdo->beginTransaction();
    $mapped = $pdo->prepare('SELECT user_id FROM partner_delegated_admins WHERE control_plane_user_id=:id LIMIT 1');
    $mapped->execute([':id' => $controlUserId]);
    $localUserId = (int) ($mapped->fetchColumn() ?: 0);
    if ($mode === 'revoke') {
        if ($localUserId > 0) {
            $pdo->prepare("UPDATE users SET status='inactive' WHERE id=:id")->execute([':id' => $localUserId]);
            $pdo->prepare("UPDATE partner_delegated_admins SET status='revoked', revoked_at=COALESCE(revoked_at,CURRENT_TIMESTAMP) WHERE control_plane_user_id=:id")->execute([':id' => $controlUserId]);
        }
        $pdo->commit(); echo json_encode(['ok' => true, 'mode' => 'revoke', 'user_id' => $localUserId]) . PHP_EOL; exit(0);
    }
    $admin = $pdo->query("SELECT id FROM groups WHERE LOWER(name) IN ('administrador','admin','administrator') ORDER BY id LIMIT 1")->fetchColumn();
    $adminGroupId = (int) ($admin ?: 0);
    if ($adminGroupId <= 0) throw new RuntimeException('No existe el grupo Administrador del tenant.');
    if ($localUserId <= 0) {
        $collision = $pdo->prepare('SELECT id FROM users WHERE LOWER(email)=LOWER(:email) LIMIT 1');
        $collision->execute([':email' => $email]);
        if ($collision->fetchColumn()) throw new RuntimeException('El email ya pertenece a un usuario local no delegado.');
        $password = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $insert = $pdo->prepare("INSERT INTO users (group_id,name,email,password_hash,status) VALUES (:group_id,:name,:email,:password_hash,'active')");
        $insert->execute([':group_id' => $adminGroupId, ':name' => $name !== '' ? $name : $email, ':email' => $email, ':password_hash' => $password]);
        $localUserId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO partner_delegated_admins (control_plane_partner_id,control_plane_user_id,user_id,email,status) VALUES (:partner,:control_user,:user,:email,'active')")
            ->execute([':partner' => $partnerId, ':control_user' => $controlUserId, ':user' => $localUserId, ':email' => $email]);
    } else {
        $pdo->prepare("UPDATE users SET group_id=:group_id,name=:name,email=:email,status='active' WHERE id=:id")
            ->execute([':group_id' => $adminGroupId, ':name' => $name !== '' ? $name : $email, ':email' => $email, ':id' => $localUserId]);
        $pdo->prepare("UPDATE partner_delegated_admins SET control_plane_partner_id=:partner,email=:email,status='active',revoked_at=NULL WHERE control_plane_user_id=:control_user")
            ->execute([':partner' => $partnerId, ':email' => $email, ':control_user' => $controlUserId]);
    }
    $pdo->commit(); echo json_encode(['ok' => true, 'mode' => 'upsert', 'user_id' => $localUserId]) . PHP_EOL;
} catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }
