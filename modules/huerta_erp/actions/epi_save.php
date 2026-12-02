<?php
/** Grupo Huerta · Registrar/editar entrega de EPI (hue_epis). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajador_detalle.editar', 'hue_prl.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id    = (int)($_POST['id'] ?? 0);
$trab  = (int)($_POST['trabajador_id'] ?? 0);
$epi   = trim((string)($_POST['epi'] ?? ''));
$fecha = trim((string)($_POST['fecha_entrega'] ?? '')) ?: date('Y-m-d');
$notas = trim((string)($_POST['notas'] ?? '')) ?: null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($epi === '') $errors['epi'] = 'Indica el EPI entregado.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_epis SET trabajador_id=?, epi=?, fecha_entrega=?, notas=? WHERE id=?")
            ->execute([$trab, $epi, $fecha, $notas, $id]);
        hue_audit('rrhh', 'hue_epis', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO hue_epis (trabajador_id, epi, fecha_entrega, notas) VALUES (?,?,?,?)")
            ->execute([$trab, $epi, $fecha, $notas]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('rrhh', 'hue_epis', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'EPI registrado.', 'type' => 'success', 'id' => $id];
