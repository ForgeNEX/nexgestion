<?php
require_once __DIR__ . '/_guard.php';
$guard = voip_bridge_action_bootstrap(__FILE__, ['voip_panel.usar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$userId = voip_resolve_user_id();
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'Sesion invalida.'];
}

$direction = strtolower(trim((string) ($_POST['direction'] ?? '')));
$direction = in_array($direction, ['inbound', 'outbound'], true) ? $direction : 'outbound';
$status = strtolower(trim((string) ($_POST['status'] ?? 'new')));
$fromNumber = voip_normalize_number((string) ($_POST['from_number'] ?? ''));
$toNumber = voip_normalize_number((string) ($_POST['to_number'] ?? ''));
$startedAt = trim((string) ($_POST['started_at'] ?? ''));
$endedAt = trim((string) ($_POST['ended_at'] ?? ''));
$durationSec = (int) ($_POST['duration_sec'] ?? 0);
$linkedType = trim((string) ($_POST['linked_entity_type'] ?? ''));
$linkedId = (int) ($_POST['linked_entity_id'] ?? 0);
$rawPayload = trim((string) ($_POST['raw_payload'] ?? ''));

if ($status === '') {
    $status = 'new';
}
if ($durationSec < 0) {
    $durationSec = 0;
}
if (!in_array($linkedType, ['', 'client', 'prospect', 'ticket'], true)) {
    $linkedType = '';
}

try {
    $stmt = $pdo->prepare('INSERT INTO mod_voip_call_events (user_id, direction, from_number, to_number, status, started_at, ended_at, duration_sec, linked_entity_type, linked_entity_id, raw_payload)
        VALUES (:user_id, :direction, :from_number, :to_number, :status, :started_at, :ended_at, :duration_sec, :linked_entity_type, :linked_entity_id, :raw_payload)');
    $stmt->execute([
        ':user_id' => $userId,
        ':direction' => $direction,
        ':from_number' => $fromNumber !== '' ? $fromNumber : null,
        ':to_number' => $toNumber !== '' ? $toNumber : null,
        ':status' => substr($status, 0, 32),
        ':started_at' => $startedAt !== '' ? $startedAt : null,
        ':ended_at' => $endedAt !== '' ? $endedAt : null,
        ':duration_sec' => $durationSec > 0 ? $durationSec : null,
        ':linked_entity_type' => $linkedType !== '' ? $linkedType : null,
        ':linked_entity_id' => $linkedId > 0 ? $linkedId : null,
        ':raw_payload' => $rawPayload !== '' ? $rawPayload : null,
    ]);
    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
} catch (Throwable $e) {
    error_log('voip log_call_event error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el evento de llamada.'];
}
