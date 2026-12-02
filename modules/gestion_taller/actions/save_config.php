<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$base = gt_settings_get($pdo);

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
        $staleHours[$s] = max(0, min(720, (int) ($_POST['stale_hours_' . $s] ?? gt_status_stale_threshold_hours($base, $s))));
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
if (array_key_exists('mo_coste_hora', $_POST)) {
    $settings['operations']['coste_hora'] = max(0, round((float) str_replace(',', '.', (string) $_POST['mo_coste_hora']), 2));
    $tarifas = [];
    foreach ((array) ($_POST['mo_tarifa_tipo'] ?? []) as $ot => $valor) {
        $valor = (float) str_replace(',', '.', (string) $valor);
        if (isset(gt_order_type_options()[$ot]) && $valor > 0) {
            $tarifas[$ot] = round($valor, 2);
        }
    }
    $settings['operations']['tarifas'] = $tarifas;
    // La tarifa general es la del flujo operativo (imputación de tareas): un único sitio.
    if (array_key_exists('mo_tarifa_hora', $_POST) && is_file(__DIR__ . '/../lib/orden_flujo.php')) {
        require_once __DIR__ . '/../lib/orden_flujo.php';
        if (function_exists('gtot_ajuste_guardar')) {
            gtot_ensure_schema($pdo);
            gtot_ajuste_guardar($pdo, 'tarifa_hora', (string) max(0, round((float) str_replace(',', '.', (string) $_POST['mo_tarifa_hora']), 2)));
        }
    }
}
if (array_key_exists('checklist', $_POST) && is_array($_POST['checklist'])) {
    $listas = [];
    foreach ($_POST['checklist'] as $fam => $texto) {
        $lineas = array_values(array_filter(array_map(static fn ($l) => mb_substr(trim((string) $l), 0, 80), preg_split('/\R/', (string) $texto) ?: []), static fn ($l) => $l !== ''));
        // Igual que la de serie: no se guarda (se conservan sus claves estables).
        require_once __DIR__ . '/../lib/tipos_taller.php';
        $serie = array_values(gt_checklist_plantillas_defecto()[$fam] ?? []);
        if (in_array($fam, ['coche', 'moto', 'bici', 'patinete', 'agricola', 'remolque', 'otro'], true) && $lineas !== $serie) {
            $listas[$fam] = array_slice($lineas, 0, 30);
        }
    }
    $settings['checklists'] = $listas;
}
if (array_key_exists('doc_validez_dias', $_POST)) {
    // Mínimo legal de validez del presupuesto: 12 días hábiles (RD 1457/1986).
    $settings['documentos'] = [
        'validez_dias' => max(12, min(250, (int) $_POST['doc_validez_dias'])),
        'texto_legal' => mb_substr(trim((string) ($_POST['doc_texto_legal'] ?? '')), 0, 4000),
        'pie' => mb_substr(trim((string) ($_POST['doc_pie'] ?? '')), 0, 500),
        'registro' => mb_substr(trim((string) ($_POST['doc_registro'] ?? '')), 0, 60),
        'garantia_meses' => max(0, min(120, (int) ($_POST['doc_garantia_meses'] ?? 3))),
        'garantia_km' => max(0, min(1000000, (int) ($_POST['doc_garantia_km'] ?? 2000))),
        'reclamaciones' => !empty($_POST['doc_reclamaciones']),
        'rgpd' => mb_substr(trim((string) ($_POST['doc_rgpd'] ?? '')), 0, 3000),
    ];
}

if (array_key_exists('etq_presente', $_POST)) {
    require_once __DIR__ . '/../lib/movil.php';
    $gtEtqUrl = trim((string) ($_POST['etq_url_base'] ?? ''));
    if ($gtEtqUrl !== '' && !preg_match('#^https?://[^\s]+$#i', $gtEtqUrl)) {
        return ['ok' => false, 'error' => 'La dirección del CRM para el QR debe empezar por https:// (o http://).'];
    }
    $settings['etiquetas'] = [
        'formato' => isset(gtm_etiqueta_formatos()[(string) ($_POST['etq_formato'] ?? '')]) ? (string) $_POST['etq_formato'] : 'brother62',
        'ancho' => max(20, min(210, (float) str_replace(',', '.', (string) ($_POST['etq_ancho'] ?? 60)))),
        'alto' => max(15, min(297, (float) str_replace(',', '.', (string) ($_POST['etq_alto'] ?? 40)))),
        'copias' => max(1, min(48, (int) ($_POST['etq_copias'] ?? 1))),
        'campos' => array_values(array_intersect((array) ($_POST['etq_campos'] ?? []), array_keys(gtm_etiqueta_campos()))),
        'auto_recepcion' => !empty($_POST['etq_auto_recepcion']),
        'imputar_tiempo' => !empty($_POST['etq_imputar_tiempo']),
        'url_base' => mb_substr($gtEtqUrl, 0, 300),
    ];
}

if (!gt_settings_save($pdo, $settings)) {
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración del módulo.'];
}

return ['ok' => true, 'message' => 'Configuración del módulo guardada.'];
