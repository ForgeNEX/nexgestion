<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_engagement.editar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
require_once dirname(__DIR__, 3) . '/src/Forms/lib.php';
coaching_ensure_phase_three_schema($pdo);

$engagementId = (int) ($_POST['engagement_id'] ?? 0);
$sessionId = (int) ($_POST['session_id'] ?? 0);
$formId = (int) ($_POST['form_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$type = trim((string) ($_POST['checkin_type'] ?? 'weekly'));
$dueAt = trim((string) ($_POST['due_at'] ?? ''));
$allowedTypes = ['baseline', 'weekly', 'session', 'closure'];

if ($engagementId <= 0 || $formId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'El acompañamiento, formulario y nombre del check-in son obligatorios.'];
}
if (!in_array($type, $allowedTypes, true)) {
    $type = 'weekly';
}
if ($dueAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}(?:T| )\d{2}:\d{2}(?::\d{2})?$/', $dueAt)) {
    return ['ok' => false, 'error' => 'La fecha del check-in no es válida.'];
}

try {
    $engagementStmt = $pdo->prepare('SELECT id, title FROM coaching_engagements WHERE id = ? LIMIT 1');
    $engagementStmt->execute([$engagementId]);
    $engagement = $engagementStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($engagement)) {
        return ['ok' => false, 'error' => 'El acompañamiento no existe.'];
    }

    $form = formularios_get_form($pdo, $formId);
    if (!is_array($form) || (string) ($form['status'] ?? '') === 'archived') {
        return ['ok' => false, 'error' => 'El formulario seleccionado no está disponible.'];
    }
    $published = formularios_get_latest_published_version($pdo, $formId);
    if (!is_array($published)) {
        return ['ok' => false, 'error' => 'Publica el formulario desde Formularios antes de usarlo como check-in.'];
    }

    if ($sessionId > 0) {
        $sessionStmt = $pdo->prepare('SELECT id FROM coaching_sessions WHERE id = ? AND engagement_id = ? LIMIT 1');
        $sessionStmt->execute([$sessionId, $engagementId]);
        if (!$sessionStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'La sesión seleccionada no pertenece al acompañamiento.'];
        }
    }

    $pdo->beginTransaction();
    $link = formularios_create_public_link($pdo, $formId, (int) $published['id'], [
        'source_label' => 'Coaching · ' . $engagementId . ' · ' . mb_substr($title, 0, 100, 'UTF-8'),
        'created_by' => coaching_current_user_id(),
    ]);
    $stmt = $pdo->prepare('INSERT INTO coaching_checkins (engagement_id, session_id, form_id, form_version_id, public_link_id, title, checkin_type, due_at, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $stmt->execute([
        $engagementId,
        $sessionId > 0 ? $sessionId : null,
        $formId,
        (int) ($published['id'] ?? 0),
        (int) ($link['id'] ?? 0),
        mb_substr($title, 0, 190, 'UTF-8'),
        $type,
        $dueAt !== '' ? str_replace('T', ' ', $dueAt) : null,
        coaching_current_user_id(),
    ]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Check-in creado. Ya puedes compartir su enlace.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('coaching checkin_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el check-in.'];
}
