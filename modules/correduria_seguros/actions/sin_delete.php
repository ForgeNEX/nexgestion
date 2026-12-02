<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** SINIESTROS · borrado suave (restaurable desde Ajustes → Papelera). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id  = (int)($_POST['id'] ?? 0);
$sin = cs_fetch('cs_siniestros', $id);
if (!$sin) return ['ok' => false, 'msg' => 'Siniestro no encontrado.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_siniestros SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('siniestros', $id, 'eliminar', null, $sin['claim_number'], null);

return ['ok' => true, 'msg' => 'Siniestro «' . $sin['claim_number'] . '» eliminado. Puedes restaurarlo desde la papelera.'];
