<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_submissions.ver', 'formularios_submissions.editar', 'formularios_submissions.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$id = (int) ($_POST['id'] ?? 0);
$force = (int) ($_POST['force'] ?? 0) === 1;

if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Respuesta no válida.', 'type' => 'error'];
}

try {
    $result = formularios_generate_submission_pdf($pdo, $id, $force);
    if (!is_array($result) || trim((string) ($result['url'] ?? '')) === '') {
        return ['ok' => false, 'msg' => 'No se pudo generar el PDF.', 'type' => 'error'];
    }

    return [
        'ok' => true,
        'msg' => 'PDF preparado.',
        'pdf_url' => (string) $result['url'],
        'pdf_path' => (string) ($result['path'] ?? ''),
    ];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo generar el PDF.', 'error' => $e->getMessage(), 'type' => 'error'];
}
