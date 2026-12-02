<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_companias.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** COMPAÑÍAS · borrado suave. */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$cia = cs_fetch('cs_companies', $id);
if (!$cia) return ['ok' => false, 'msg' => 'Compañía no encontrada.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_companies SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('companias', $id, 'eliminar', null, $cia['name'], null);
return ['ok' => true, 'msg' => 'Compañía «' . $cia['name'] . '» eliminada. Restaurable desde la papelera.'];
