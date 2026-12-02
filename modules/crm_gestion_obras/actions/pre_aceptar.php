<?php
/**
 * pre_aceptar · Acepta el presupuesto llamando al motor go_presupuesto_aceptar():
 * crea la obra + baseline financiero + pedidos borrador por proveedor y notifica.
 * Éxito → HX-Redirect a la obra creada. Error → flash de error.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuestos.aceptar', 'obras_presupuesto_detalle.aceptar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Presupuesto no indicado.', 'type' => 'error'];

$r = go_presupuesto_aceptar($pdo, $id, go_current_user_id());

if (empty($r['ok'])) {
    return ['ok' => false, 'msg' => $r['error'] ?? 'No se pudo aceptar el presupuesto.', 'type' => 'error'];
}

header('HX-Redirect: router.php?view=obras_proyecto_detalle&id=' . (int)$r['obra_id'] . '&saved=1');
return;
