<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_engagement.editar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
$engagementId = (int) ($_POST['engagement_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
if ($engagementId <= 0 || $title === '' || $content === '') {
    return ['ok' => false, 'error' => 'El acompañamiento, título y contenido son obligatorios.'];
}
$exists = $pdo->prepare('SELECT id FROM coaching_engagements WHERE id = ? LIMIT 1');
$exists->execute([$engagementId]);
if (!$exists->fetchColumn()) {
    return ['ok' => false, 'error' => 'El acompañamiento no existe.'];
}

$previousPost = $_POST;
$_POST = [
    'source_module' => 'coaching',
    'source_ref' => 'engagement:' . $engagementId,
    'title' => mb_substr($title, 0, 190, 'UTF-8'),
    'content' => mb_substr($content, 0, 12000, 'UTF-8'),
    'category' => 'Coaching',
    'client_id' => 0,
    'prospect_id' => 0,
    'task_id' => 0,
    'is_editable' => '1',
];
try {
    $result = require dirname(__DIR__, 3) . '/actions/notas/upsert_external.php';
    return is_array($result) && !empty($result['ok'])
        ? ['ok' => true, 'message' => 'Nota guardada en el CRM.']
        : (is_array($result) ? $result : ['ok' => false, 'error' => 'No se pudo guardar la nota.']);
} finally {
    $_POST = $previousPost;
}
