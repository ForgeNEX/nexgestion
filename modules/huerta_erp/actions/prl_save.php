<?php
/** Grupo Huerta · Alta/edición de formación PRL (hue_prl). El estado se deriva de la
 *  fecha de caducidad: caducada si ya pasó, si no vigente. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_prl.editar', 'hue_trabajador_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id      = (int)($_POST['id'] ?? 0);
$trab    = (int)($_POST['trabajador_id'] ?? 0);
$form    = trim((string)($_POST['formacion'] ?? ''));
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: null;
$cad     = trim((string)($_POST['fecha_caducidad'] ?? '')) ?: null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($form === '') $errors['formacion'] = 'Indica la formación.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

// Estado calculado por la caducidad
$estado = 'vigente';
if ($cad !== null) {
    $estado = strtotime($cad) < strtotime(date('Y-m-d')) ? 'caducada' : 'vigente';
} elseif ($fecha === null) {
    $estado = 'pendiente';
}

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_prl SET trabajador_id=?, formacion=?, estado=?, fecha=?, fecha_caducidad=? WHERE id=?")
            ->execute([$trab, $form, $estado, $fecha, $cad, $id]);
        hue_audit('rrhh', 'hue_prl', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO hue_prl (trabajador_id, formacion, estado, fecha, fecha_caducidad) VALUES (?,?,?,?,?)")
            ->execute([$trab, $form, $estado, $fecha, $cad]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('rrhh', 'hue_prl', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Formación PRL guardada.', 'type' => 'success', 'id' => $id];
