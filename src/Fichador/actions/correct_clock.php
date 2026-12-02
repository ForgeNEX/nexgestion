<?php

declare(strict_types=1);

if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php';
}
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_clock_persistence.php';
require_once __DIR__ . '/_daily_close.php';
require_once __DIR__ . '/_audit.php';

$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
fichador_ensure_schema($pdo);

$userId = (int) ($_POST['user_id'] ?? 0);
$adminId = (int) ($current_user_id ?? $_SESSION['user_id'] ?? 0);
$clockType = trim((string) ($_POST['clock_type'] ?? ''));
$clockedAt = str_replace('T', ' ', trim((string) ($_POST['clocked_at'] ?? '')));
$reason = trim((string) ($_POST['reason'] ?? ''));
if ($userId <= 0 || $adminId <= 0 || mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
    return ['ok' => false, 'error' => 'Empleado, autor o motivo de corrección inválidos (mínimo 10 caracteres).'];
}

$staff = $pdo->prepare('SELECT legal_first_name, legal_surnames, legal_document_type, legal_document_number FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
$staff->execute([':user_id' => $userId]);
$person = $staff->fetch(PDO::FETCH_ASSOC);
if (!is_array($person)) {
    return ['ok' => false, 'error' => 'Empleado no encontrado.'];
}

try {
    $result = fichador_record_clock_entry($pdo, $userId, $clockType, [
        'entry_source' => 'correction',
        'recorded_by' => $adminId,
        'clocked_at' => $clockedAt,
        'timezone' => 'UTC',
        'notes' => $reason,
        'legal_name_snapshot' => trim((string) ($person['legal_first_name'] ?? '') . ' ' . (string) ($person['legal_surnames'] ?? '')),
        'legal_document_snapshot' => trim((string) ($person['legal_document_type'] ?? '') . ':' . (string) ($person['legal_document_number'] ?? '')),
        'source_ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ]);
    if (!$result['ok']) {
        return $result;
    }
    $entryId = (int) ($result['entry_id'] ?? 0);
    fichador_audit_log($pdo, 'time_clock_entries', (string) $entryId, 'correction', null, [
        'user_id' => $userId, 'clock_type' => $clockType, 'clocked_at' => $clockedAt,
    ], $reason, $adminId);
    $date = substr($clockedAt, 0, 10);
    $closed = fichador_close_day($pdo, $date, $adminId);
    if (!$closed['ok']) {
        return ['ok' => false, 'error' => 'La corrección se guardó, pero el resumen diario no se pudo recalcular. Ejecuta el cierre del día.', 'meta' => ['entry_id' => $entryId]];
    }
    if ($clockType !== 'in') {
        $originStmt = $pdo->prepare("SELECT clocked_at FROM time_clock_entries WHERE user_id = :user_id AND clock_type = 'in' AND clocked_at <= :clocked_at ORDER BY clocked_at DESC, id DESC LIMIT 1");
        $originStmt->execute([':user_id' => $userId, ':clocked_at' => $clockedAt]);
        $originDate = substr((string) ($originStmt->fetchColumn() ?: ''), 0, 10);
        if ($originDate !== '' && $originDate !== $date) {
            $closedOrigin = fichador_close_day($pdo, $originDate, $adminId);
            if (!$closedOrigin['ok']) {
                return ['ok' => false, 'error' => 'La corrección se guardó, pero el resumen de la jornada anterior no se pudo recalcular. Ejecuta su cierre.', 'meta' => ['entry_id' => $entryId]];
            }
        }
    }
    return ['ok' => true, 'error' => null, 'meta' => ['entry_id' => $entryId]];
} catch (Throwable $e) {
    error_log('fichador correct_clock: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo añadir la corrección.'];
}
