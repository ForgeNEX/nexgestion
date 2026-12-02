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
$scope = di_post_str('scope', 'expediente');
$tabs  = $_POST['tabs'] ?? [];
if (!is_array($tabs)) $tabs = [];
$tabs = array_values(array_filter(array_map('strval', $tabs), fn($t) => preg_match('/^[a-z_]+$/', $t)));

if ($scope === 'panel') {
    if (!$tabs) $tabs = ['expedientes'];
    // 'expedientes' is locked
    if (!in_array('expedientes', $tabs, true)) array_unshift($tabs, 'expedientes');
    di_set_setting($pdo, 'panel_tabs_visible', json_encode($tabs, JSON_UNESCAPED_UNICODE));
    return ['ok' => true, 'message' => 'Pestañas del panel actualizadas.'];
}

// expediente scope
if (!in_array('dashboard', $tabs, true)) array_unshift($tabs, 'dashboard');
di_set_setting($pdo, 'tabs_visible', json_encode($tabs, JSON_UNESCAPED_UNICODE));
return ['ok' => true, 'message' => 'Pestañas del expediente actualizadas.'];
