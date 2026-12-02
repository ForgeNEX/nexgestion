<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) {
    return $guard;
}
$start = trim((string) ($_POST['start_at'] ?? ''));
$end = trim((string) ($_POST['end_at'] ?? ''));
$reason = trim((string) ($_POST['reason'] ?? ''));
$startAt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $start);
$endAt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $end);
if (!$startAt || !$endAt || $endAt <= $startAt || $reason === '') {
    transfers_action_fail(422, 'Indica un intervalo válido y el motivo del bloqueo.');
}
$stmt = $pdo->prepare('INSERT INTO mod_transfers_blocks (vehicle_id, start_at, end_at, reason, status, created_by_user_id) VALUES (:vehicle_id, :start_at, :end_at, :reason, :status, :user_id)');
$stmt->execute([
    ':vehicle_id' => !empty($_POST['vehicle_id']) ? (int) $_POST['vehicle_id'] : null,
    ':start_at' => $startAt->format('Y-m-d H:i:s'),
    ':end_at' => $endAt->format('Y-m-d H:i:s'),
    ':reason' => mb_substr($reason, 0, 190),
    ':status' => 'active',
    ':user_id' => $guard['user_id'],
]);
transfers_action_redirect('admin.php?view=transfers_calendario&notice=block_created');
