<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$base = tr_settings_get($pdo);

$moduleName = trim((string) ($_POST['module_name'] ?? ''));
$moduleSubtitle = trim((string) ($_POST['module_subtitle'] ?? ''));
$kanbanTitle = trim((string) ($_POST['kanban_title'] ?? ''));
$activeTitle = trim((string) ($_POST['active_title'] ?? ''));
$historyTitle = trim((string) ($_POST['history_title'] ?? ''));
$trackingTitle = trim((string) ($_POST['tracking_title'] ?? ''));
$receptionTitle = trim((string) ($_POST['reception_title'] ?? ''));
$clientPanelTitle = trim((string) ($_POST['client_panel_title'] ?? ''));
$subjectPrefix = trim((string) ($_POST['subject_prefix'] ?? ''));
$subjectOrderCreated = trim((string) ($_POST['subject_order_created'] ?? ''));
$subjectStatusChanged = trim((string) ($_POST['subject_status_changed'] ?? ''));
$subjectEstimateSent = trim((string) ($_POST['subject_estimate_sent'] ?? ''));
$subjectPartReceived = trim((string) ($_POST['subject_part_received'] ?? ''));
$subjectVehicleReady = trim((string) ($_POST['subject_vehicle_ready'] ?? ''));
$clientOrderCreated = trim((string) ($_POST['client_order_created'] ?? ''));
$clientStatusChanged = trim((string) ($_POST['client_status_changed'] ?? ''));
$clientEstimateSent = trim((string) ($_POST['client_estimate_sent'] ?? ''));
$clientPartReceived = trim((string) ($_POST['client_part_received'] ?? ''));
$clientVehicleReady = trim((string) ($_POST['client_vehicle_ready'] ?? ''));
$staffOrderCreated = trim((string) ($_POST['staff_order_created'] ?? ''));
$staffStatusChanged = trim((string) ($_POST['staff_status_changed'] ?? ''));
$staffEstimateSent = trim((string) ($_POST['staff_estimate_sent'] ?? ''));
$staffPartReceived = trim((string) ($_POST['staff_part_received'] ?? ''));
$staffVehicleReady = trim((string) ($_POST['staff_vehicle_ready'] ?? ''));

$statuses = ['recibido','diagnostico','esperando_aprobacion','esperando_piezas','reparando','control_calidad','listo_entrega','entregado'];
$statusLabels = [];
$staleHours = [];
foreach ($statuses as $s) {
    $statusLabels[$s] = trim((string) ($_POST['label_' . $s] ?? ''));
    if ($s !== 'entregado') {
        $staleHours[$s] = max(0, min(720, (int) ($_POST['stale_hours_' . $s] ?? tr_status_stale_threshold_hours($base, $s))));
    }
}

$settings = $base;
if ($moduleName !== '') {
    $settings['module_name'] = $moduleName;
}
if ($moduleSubtitle !== '') {
    $settings['module_subtitle'] = $moduleSubtitle;
}
if ($kanbanTitle !== '') {
    $settings['texts']['kanban_title'] = $kanbanTitle;
}
if ($activeTitle !== '') {
    $settings['texts']['active_title'] = $activeTitle;
}
if ($historyTitle !== '') {
    $settings['texts']['history_title'] = $historyTitle;
}
if ($trackingTitle !== '') {
    $settings['texts']['tracking_title'] = $trackingTitle;
}
if ($receptionTitle !== '') {
    $settings['texts']['reception_title'] = $receptionTitle;
}
if ($clientPanelTitle !== '') {
    $settings['texts']['client_panel_title'] = $clientPanelTitle;
}
if ($subjectPrefix !== '') {
    $settings['notifications']['subject_prefix'] = $subjectPrefix;
}
if ($subjectOrderCreated !== '') { $settings['notifications']['subject_order_created'] = $subjectOrderCreated; }
if ($subjectStatusChanged !== '') { $settings['notifications']['subject_status_changed'] = $subjectStatusChanged; }
if ($subjectEstimateSent !== '') { $settings['notifications']['subject_estimate_sent'] = $subjectEstimateSent; }
if ($subjectPartReceived !== '') { $settings['notifications']['subject_part_received'] = $subjectPartReceived; }
if ($subjectVehicleReady !== '') { $settings['notifications']['subject_vehicle_ready'] = $subjectVehicleReady; }
if ($clientOrderCreated !== '') { $settings['notifications']['client_order_created'] = $clientOrderCreated; }
if ($clientStatusChanged !== '') { $settings['notifications']['client_status_changed'] = $clientStatusChanged; }
if ($clientEstimateSent !== '') { $settings['notifications']['client_estimate_sent'] = $clientEstimateSent; }
if ($clientPartReceived !== '') { $settings['notifications']['client_part_received'] = $clientPartReceived; }
if ($clientVehicleReady !== '') { $settings['notifications']['client_vehicle_ready'] = $clientVehicleReady; }
if ($staffOrderCreated !== '') { $settings['notifications']['staff_order_created'] = $staffOrderCreated; }
if ($staffStatusChanged !== '') { $settings['notifications']['staff_status_changed'] = $staffStatusChanged; }
if ($staffEstimateSent !== '') { $settings['notifications']['staff_estimate_sent'] = $staffEstimateSent; }
if ($staffPartReceived !== '') { $settings['notifications']['staff_part_received'] = $staffPartReceived; }
if ($staffVehicleReady !== '') { $settings['notifications']['staff_vehicle_ready'] = $staffVehicleReady; }
foreach ($statusLabels as $k => $v) {
    if ($v !== '') {
        $settings['status_labels'][$k] = $v;
    }
}
foreach ($staleHours as $status => $hours) {
    $settings['operations']['stale_hours'][$status] = $hours;
}

if (!tr_settings_save($pdo, $settings)) {
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración del módulo.'];
}

return ['ok' => true, 'message' => 'Configuración del módulo guardada.'];
