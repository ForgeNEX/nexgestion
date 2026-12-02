<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_panel.crear']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
$title = trim((string) ($_POST['title'] ?? ''));
$type = trim((string) ($_POST['coaching_type'] ?? 'personal'));
$status = trim((string) ($_POST['status'] ?? 'active'));
$objective = trim((string) ($_POST['objective'] ?? ''));
$clientId = (int) ($_POST['client_id'] ?? 0);
$coachUserId = (int) ($_POST['coach_user_id'] ?? 0);
$startDate = trim((string) ($_POST['start_date'] ?? ''));
$targetDate = trim((string) ($_POST['target_date'] ?? ''));
$reviewDate = trim((string) ($_POST['next_review_date'] ?? ''));

if ($title === '') {
    return ['ok' => false, 'error' => 'El nombre del acompañamiento es obligatorio.'];
}
$catalogs = coaching_catalogs();
if (!isset($catalogs['types'][$type])) {
    $type = 'personal';
}
if (!isset($catalogs['statuses'][$status])) {
    $status = 'active';
}
foreach (['start_date' => $startDate, 'target_date' => $targetDate, 'next_review_date' => $reviewDate] as $field => $date) {
    if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'error' => 'La fecha indicada no es válida.'];
    }
}

try {
    if ($clientId > 0) {
        $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
        $clientStmt->execute([$clientId]);
        if (!$clientStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'El cliente seleccionado no existe.'];
        }
    }
    $stmt = $pdo->prepare(
        'INSERT INTO coaching_engagements
            (client_id, title, coaching_type, status, objective, coach_user_id, start_date, target_date, next_review_date, created_by_user_id, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
    );
    $stmt->execute([
        $clientId > 0 ? $clientId : null,
        mb_substr($title, 0, 190),
        $type,
        $status,
        $objective !== '' ? mb_substr($objective, 0, 4000) : null,
        $coachUserId > 0 ? $coachUserId : coaching_current_user_id(),
        $startDate !== '' ? $startDate : null,
        $targetDate !== '' ? $targetDate : null,
        $reviewDate !== '' ? $reviewDate : null,
        coaching_current_user_id(),
    ]);
    return ['ok' => true, 'message' => 'Acompañamiento creado.'];
} catch (Throwable $e) {
    error_log('coaching engagement_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el acompañamiento.'];
}
