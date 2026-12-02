<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** PROSPECTOS · borrado suave (restaurable desde Ajustes → Papelera). */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$p = cs_fetch('cs_prospectos', $id);
if (!$p) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_prospectos SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('prospectos', $id, 'eliminar', null, cs_pro_name($p) . ' (' . $p['lead_number'] . ')', null);

return ['ok' => true, 'msg' => 'Prospecto «' . cs_pro_name($p) . '» eliminado. Puedes restaurarlo desde la papelera.'];
