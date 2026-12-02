<?php

declare(strict_types=1);

function fichador_kiosk_worker(PDO $pdo, string $employeeCode, string $pin): ?int
{
    if (!preg_match('/^[0-9]{8}$/', $pin) || $employeeCode === '' || mb_strlen($employeeCode) > 40) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT user_id, kiosk_pin_hash, kiosk_pin_failures, kiosk_pin_locked_until FROM time_clock_staff WHERE employee_code = :code AND employment_status = 'active' LIMIT 2");
    $stmt->execute([':code' => $employeeCode]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (count($rows) !== 1) {
        return null;
    }
    $row = $rows[0];
    $userId = (int) ($row['user_id'] ?? 0);
    $hash = (string) ($row['kiosk_pin_hash'] ?? '');
    $lockedUntil = (string) ($row['kiosk_pin_locked_until'] ?? '');
    if ($userId <= 0 || $hash === '' || ($lockedUntil !== '' && strtotime($lockedUntil) > time())) {
        return null;
    }
    if (!password_verify($pin, $hash)) {
        $failures = (int) ($row['kiosk_pin_failures'] ?? 0) + 1;
        $lock = $failures >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
        $update = $pdo->prepare('UPDATE time_clock_staff SET kiosk_pin_failures = :failures, kiosk_pin_locked_until = :locked_until WHERE user_id = :user_id');
        $update->execute([':failures' => $failures >= 5 ? 0 : $failures, ':locked_until' => $lock, ':user_id' => $userId]);
        return null;
    }
    $pdo->prepare('UPDATE time_clock_staff SET kiosk_pin_failures = 0, kiosk_pin_locked_until = NULL WHERE user_id = :user_id')->execute([':user_id' => $userId]);
    return $userId;
}
