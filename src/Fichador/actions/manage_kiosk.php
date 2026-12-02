<?php

declare(strict_types=1);

if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php';
}
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_audit.php';

$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
fichador_ensure_schema($pdo);
$adminId = (int) ($current_user_id ?? $_SESSION['user_id'] ?? 0);
$op = (string) ($_POST['op'] ?? '');

try {
    if ($op === 'rotate_pin' || $op === 'revoke_pin') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT employee_code FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        $code = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($userId <= 0 || $code === '') {
            return ['ok' => false, 'error' => 'El empleado necesita un código de empleado único.'];
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM time_clock_staff WHERE employee_code = :code');
        $count->execute([':code' => $code]);
        if ((int) $count->fetchColumn() !== 1) {
            return ['ok' => false, 'error' => 'El código de empleado está duplicado.'];
        }
        $pin = $op === 'rotate_pin' ? (string) random_int(10000000, 99999999) : null;
        $update = $pdo->prepare('UPDATE time_clock_staff SET kiosk_pin_hash = :hash, kiosk_pin_failures = 0, kiosk_pin_locked_until = NULL WHERE user_id = :user_id');
        $update->execute([':hash' => $pin !== null ? password_hash($pin, PASSWORD_DEFAULT) : null, ':user_id' => $userId]);
        fichador_audit_log($pdo, 'time_clock_staff', (string) $userId, $op, null, ['kiosk_pin_enabled' => $pin !== null], 'Gestión de PIN de kiosco', $adminId);
        return ['ok' => true, 'error' => null, 'meta' => $pin !== null ? ['pin' => $pin, 'employee_code' => $code] : []];
    }
    return ['ok' => false, 'error' => 'Operación de kiosco inválida.'];
} catch (Throwable $e) {
    error_log('fichador manage_kiosk: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo gestionar el kiosco.'];
}
