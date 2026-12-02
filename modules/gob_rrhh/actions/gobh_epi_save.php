<?php
/** NEX Obras · gob_rrhh · Registrar/editar entrega de EPI (gob_epis). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajador_detalle.editar', 'gobh_prl.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo); // columna fecha_caducidad en instalaciones previas

$id    = (int)($_POST['id'] ?? 0);
$trab  = (int)($_POST['trabajador_id'] ?? 0);
$epi   = trim((string)($_POST['epi'] ?? ''));
$fecha = trim((string)($_POST['fecha_entrega'] ?? '')) ?: date('Y-m-d');
$notas = trim((string)($_POST['notas'] ?? '')) ?: null;
// Caducidad opcional del EPI (cascos, arneses… tienen vida útil): alimenta las
// alertas automáticas de gobh_alertar_caducidades().
$cad   = trim((string)($_POST['fecha_caducidad'] ?? '')) ?: null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($epi === '') $errors['epi'] = 'Indica el EPI entregado.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE gob_epis SET trabajador_id=?, epi=?, fecha_entrega=?, fecha_caducidad=?, notas=? WHERE id=?")
            ->execute([$trab, $epi, $fecha, $cad, $notas, $id]);
        gob_audit('rrhh', 'gob_epis', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO gob_epis (trabajador_id, epi, fecha_entrega, fecha_caducidad, notas) VALUES (?,?,?,?,?)")
            ->execute([$trab, $epi, $fecha, $cad, $notas]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('rrhh', 'gob_epis', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'EPI registrado.', 'type' => 'success', 'id' => $id];
