<?php
/**
 * gobp_pre_aceptar · Acepta el presupuesto llamando al motor gobp_presupuesto_aceptar():
 * crea la obra + baseline financiero + pedidos borrador por proveedor y notifica.
 * Éxito → HX-Redirect a la obra creada. Error → flash de error.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.aceptar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Presupuesto no indicado.', 'type' => 'error'];

$r = gobp_presupuesto_aceptar($pdo, $id, gob_current_user_id());

if (empty($r['ok'])) {
    return ['ok' => false, 'msg' => $r['error'] ?? 'No se pudo aceptar el presupuesto.', 'type' => 'error'];
}

header('HX-Redirect: ' . gob_admin_url('router.php?view=gobo_proyecto_detalle&id=' . (int)$r['obra_id'] . '&saved=1'));
return;
