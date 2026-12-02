<?php

require_once __DIR__ . '/_guard.php';

$guard = formularios_action_bootstrap(__FILE__, ['formularios_submissions.ver', 'formularios_submissions.editar', 'formularios_submissions.gestionar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$submissionId = (int) ($_GET['id'] ?? 0);
if ($submissionId <= 0) {
    return ['ok' => false, 'msg' => 'Respuesta no válida.'];
}

$submission = formularios_find_submission($pdo, $submissionId);
if (!is_array($submission)) {
    return ['ok' => false, 'msg' => 'La respuesta no existe o fue archivada.'];
}

return [
    'ok' => true,
    'title' => 'Respuesta #' . $submissionId,
    'html' => formularios_render_submission_detail_html($submission),
];
