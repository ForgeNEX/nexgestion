<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.editar_estado'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

if (!energia_db_has_tables($pdo) || !energia_table_exists($pdo, 'mod_energia_incidencias')) {
    return ['ok' => false, 'error' => 'La gestión de incidencias no está disponible hasta actualizar el módulo Energía.'];
}

$contractId = (int) ($_POST['contract_id'] ?? 0);
$operation = strtolower(trim((string) ($_POST['operation'] ?? 'open')));
if ($contractId <= 0 || !in_array($operation, ['open', 'resolve'], true)) {
    return ['ok' => false, 'error' => 'Solicitud de incidencia inválida.'];
}

$options = [
    'actor_user_id' => (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    'group_id' => (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0),
    'status_date' => trim((string) ($_POST['status_date'] ?? '')),
    'source' => 'incidencia',
];

if ($operation === 'open') {
    $options['incident_motive'] = trim((string) ($_POST['motivo'] ?? ''));
    $options['incident_priority'] = trim((string) ($_POST['prioridad'] ?? 'media'));
    $options['incident_notes'] = trim((string) ($_POST['notas'] ?? ''));
    return energia_transition_contract($pdo, $contractId, 'incidencia', $options);
}

$nextState = strtolower(trim((string) ($_POST['next_status'] ?? 'pendiente_comprobacion')));
$options['incident_id'] = (int) ($_POST['incident_id'] ?? 0);
$options['resolution_notes'] = trim((string) ($_POST['resolution_notes'] ?? ''));
if ($options['incident_id'] <= 0 || $nextState === '') {
    return ['ok' => false, 'error' => 'Elige una incidencia y un estado de salida válidos.'];
}

return energia_transition_contract($pdo, $contractId, $nextState, $options);
