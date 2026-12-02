<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.configurar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** COMISIONES · eliminar estructura de comisión. */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('configurar');
$id = (int)($_POST['id'] ?? 0);
$str = cs_fetch('cs_commission_structures', $id);
if (!$str) return ['ok' => false, 'msg' => 'Estructura no encontrada.', 'type' => 'error'];

$pdo->prepare('DELETE FROM cs_commission_structures WHERE id = ?')->execute([$id]);
cs_audit('comisiones_config', $id, 'eliminar', null, $str['insurance_type'] . ' @ cia ' . $str['company_id'], null);
return ['ok' => true, 'msg' => 'Estructura eliminada. Las pólizas usarán su % propio hasta recalcular.'];
