<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · añadir gestión manual al timeline del expediente.
 * POST id + action_type (cs_gestion_types) + description (+date opcional).
 * Las llamadas/emails dejan además rastro en Comunicaciones (MOD-10).
 */
require_once __DIR__ . '/../includes/mod_siniestros.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$sin = cs_fetch('cs_siniestros', $id);
if (!$sin) return ['ok' => false, 'msg' => 'Siniestro no encontrado.', 'type' => 'error'];

$type = (string)($_POST['action_type'] ?? 'nota');
if (!isset(cs_gestion_types()[$type])) $type = 'nota';

$description = trim((string)($_POST['description'] ?? ''));
if ($description === '') {
    return ['ok' => false, 'errors' => ['description' => 'Escribe el detalle de la gestión.'], 'old' => $_POST,
            'msg' => 'La gestión necesita una nota.', 'type' => 'error'];
}

$date = trim((string)($_POST['date'] ?? ''));
if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d'))) $date = '';

cs_sin_gestion($id, $type, $description, $date ?: null);
cs_audit('siniestros', $id, 'gestion', 'action_type', null, $type);

// Rastro en el log de comunicaciones si la gestión es un contacto real
if (in_array($type, ['llamada', 'email'], true) && cs_module_active('COMUNICACIONES')) {
    cs_log_comm([
        'client_id' => $sin['client_id'] !== null ? (int)$sin['client_id'] : null,
        'policy_id' => $sin['policy_id'] !== null ? (int)$sin['policy_id'] : null,
        'siniestro_id' => $id, 'agent_id' => $sin['agent_id'] !== null ? (int)$sin['agent_id'] : null,
        'channel' => $type === 'email' ? 'email' : 'llamada',
        'subject' => 'Gestión siniestro ' . $sin['claim_number'], 'body' => $description,
    ]);
}

return ['ok' => true, 'id' => $id,
        'msg' => 'Gestión «' . cs_gestion_types()[$type]['label'] . '» registrada en ' . $sin['claim_number'] . '.'];
