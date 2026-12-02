<?php

declare(strict_types=1);

if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php';
}
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_monthly.php';
require_once __DIR__ . '/_audit.php';

$guard = fichador_action_bootstrap(__FILE__, ['fichador_panel.ver', 'fichador_reportes.ver', 'fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
fichador_ensure_schema($pdo);
$actor = (int) ($current_user_id ?? $_SESSION['user_id'] ?? 0);
$op = (string) ($_POST['op'] ?? '');
$userId = $op === 'acknowledge' ? $actor : (int) ($_POST['user_id'] ?? 0);
$month = trim((string) ($_POST['work_month'] ?? ''));
if ($actor <= 0 || $userId <= 0 || preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/', $month) !== 1 || $month >= date('Y-m')) {
    return ['ok' => false, 'error' => 'Empleado o mes cerrado inválido.'];
}
try {
    $basis = fichador_month_basis($pdo, $userId, $month);
    if ($op === 'review') {
        $basePath = realpath(__DIR__ . '/../../../');
        if ($basePath && is_file($basePath . '/db.php') && is_file($basePath . '/auth.php')) {
            require_once $basePath . '/src/Modulos/GestorModulos.php';
            $gm = new \App\Modulos\GestorModulos($pdo, $basePath);
            if (!$gm->tienePermiso('fichador', 'fichador_admin.gestionar', (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0))) {
                return ['ok' => false, 'error' => 'No tienes permiso para revisar resúmenes mensuales.'];
            }
        }
        $staff = $pdo->prepare('SELECT is_part_time FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
        $staff->execute([':user_id' => $userId]);
        if ((int) ($staff->fetchColumn() ?: 0) !== 1) {
            return ['ok' => false, 'error' => 'El empleado no está marcado a tiempo parcial.'];
        }
        if ($basis['incomplete'] > 0 || $basis['days'] === 0) {
            return ['ok' => false, 'error' => 'Hay jornadas sin cerrar o incompletas en el mes.'];
        }
        $ordinary = filter_var($_POST['ordinary_minutes'] ?? null, FILTER_VALIDATE_INT);
        $complementary = filter_var($_POST['complementary_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($ordinary === false || $complementary === false || $ordinary < 0 || $complementary < 0 || $ordinary + $complementary !== $basis['total']) {
            return ['ok' => false, 'error' => 'Ordinarias y complementarias deben sumar ' . $basis['total'] . ' minutos observados.'];
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? 'INSERT INTO time_clock_monthly_statement (user_id, work_month, observed_minutes, ordinary_minutes, complementary_minutes, source_hash, reviewed_by) VALUES (:user_id, :work_month, :observed, :ordinary, :complementary, :source_hash, :reviewed_by) ON CONFLICT(user_id, work_month) DO UPDATE SET observed_minutes=excluded.observed_minutes, ordinary_minutes=excluded.ordinary_minutes, complementary_minutes=excluded.complementary_minutes, source_hash=excluded.source_hash, reviewed_by=excluded.reviewed_by, reviewed_at=CURRENT_TIMESTAMP, acknowledged_at=NULL'
            : 'INSERT INTO time_clock_monthly_statement (user_id, work_month, observed_minutes, ordinary_minutes, complementary_minutes, source_hash, reviewed_by) VALUES (:user_id, :work_month, :observed, :ordinary, :complementary, :source_hash, :reviewed_by) ON DUPLICATE KEY UPDATE observed_minutes=VALUES(observed_minutes), ordinary_minutes=VALUES(ordinary_minutes), complementary_minutes=VALUES(complementary_minutes), source_hash=VALUES(source_hash), reviewed_by=VALUES(reviewed_by), reviewed_at=CURRENT_TIMESTAMP, acknowledged_at=NULL';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':work_month' => $month, ':observed' => $basis['total'], ':ordinary' => $ordinary, ':complementary' => $complementary, ':source_hash' => $basis['source_hash'], ':reviewed_by' => $actor]);
        fichador_audit_log($pdo, 'time_clock_monthly_statement', $userId . ':' . $month, 'review', null, ['ordinary_minutes' => $ordinary, 'complementary_minutes' => $complementary, 'source_hash' => $basis['source_hash']], 'Clasificación mensual revisada', $actor);
        return ['ok' => true, 'error' => null];
    }
    if ($op === 'acknowledge') {
        $stmt = $pdo->prepare('UPDATE time_clock_monthly_statement SET acknowledged_at = CURRENT_TIMESTAMP WHERE user_id = :user_id AND work_month = :work_month AND source_hash = :source_hash AND acknowledged_at IS NULL');
        $stmt->execute([':user_id' => $actor, ':work_month' => $month, ':source_hash' => $basis['source_hash']]);
        if ($stmt->rowCount() !== 1) {
            return ['ok' => false, 'error' => 'No hay un resumen vigente pendiente de confirmar.'];
        }
        fichador_audit_log($pdo, 'time_clock_monthly_statement', $actor . ':' . $month, 'acknowledge', null, ['acknowledged' => true], 'Trabajador confirma la recepción de la copia', $actor);
        return ['ok' => true, 'error' => null];
    }
    return ['ok' => false, 'error' => 'Operación mensual inválida.'];
} catch (Throwable $e) {
    error_log('fichador monthly_statement: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo gestionar el resumen mensual.'];
}
