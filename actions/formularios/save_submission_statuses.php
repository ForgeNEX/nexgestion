<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_submissions.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$rawStatuses = trim((string) ($_POST['statuses_json'] ?? ''));
if ($rawStatuses === '') {
    return ['ok' => false, 'msg' => 'No se recibieron estados.', 'type' => 'error'];
}

$items = json_decode($rawStatuses, true);
if (!is_array($items)) {
    return ['ok' => false, 'msg' => 'La configuración de estados no es válida.', 'type' => 'error'];
}

try {
    $result = formularios_save_submission_statuses($pdo, $items);
    if (!($result['ok'] ?? false)) {
        return ['ok' => false, 'msg' => (string) ($result['error'] ?? 'No se pudieron guardar los estados.'), 'type' => 'error'];
    }

    return ['ok' => true, 'msg' => 'Estados guardados.'];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudieron guardar los estados.', 'error' => $e->getMessage(), 'type' => 'error'];
}
