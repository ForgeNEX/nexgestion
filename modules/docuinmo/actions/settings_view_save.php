<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../views/_helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$view = di_post_str('default_view', 'kanban');
if (!in_array($view, ['kanban','lista'], true)) {
    return ['ok' => false, 'error' => 'Vista no válida.'];
}
try {
    di_set_setting($pdo, 'default_view', $view);
    return ['ok' => true, 'message' => 'Vista por defecto guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la preferencia.'];
}
