<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.editar_estado'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El módulo Energía no está instalado.'];
}

$contractId = (int) ($_POST['id'] ?? 0);
$targetState = strtolower(trim((string) ($_POST['status'] ?? '')));
if ($contractId <= 0 || $targetState === '') {
    return ['ok' => false, 'error' => 'Selecciona un contrato y un estado válidos.'];
}

return energia_transition_contract($pdo, $contractId, $targetState, [
    'actor_user_id' => (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    'group_id' => (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0),
    'status_date' => trim((string) ($_POST['status_date'] ?? '')),
    'incident_motive' => trim((string) ($_POST['incident_motive'] ?? $_POST['motivo'] ?? '')),
    'incident_priority' => trim((string) ($_POST['incident_priority'] ?? $_POST['prioridad'] ?? 'media')),
    'incident_notes' => trim((string) ($_POST['incident_notes'] ?? $_POST['notas'] ?? '')),
    'source' => trim((string) ($_POST['source'] ?? 'seguimiento')),
]);
