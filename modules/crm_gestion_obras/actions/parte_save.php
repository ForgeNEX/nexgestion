<?php
/** CORECONS · Alta/edición de parte diario (go_partes). Los partes se crean en
 *  estado 'pendiente'; validarlos genera el fichaje y el coste de mano de obra. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id      = (int)($_POST['id'] ?? 0);
$trab    = (int)($_POST['trabajador_id'] ?? 0);
$obra    = (int)($_POST['obra_id'] ?? 0);
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$horas   = go_dec($_POST['horas'] ?? null) ?? 0.0;
$tareas  = trim((string)($_POST['tareas'] ?? '')) ?: null;
$mats    = trim((string)($_POST['materiales'] ?? '')) ?: null;
$obs     = trim((string)($_POST['observaciones'] ?? '')) ?: null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($obra <= 0) $errors['obra_id'] = 'Selecciona una obra.';
if ($horas <= 0) $errors['horas'] = 'Las horas deben ser mayores que 0.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        // No se editan partes ya validados (el coste ya está imputado)
        $est = (string)($pdo->query("SELECT estado FROM go_partes WHERE id = " . $id)->fetchColumn() ?: '');
        if ($est === 'validado') return ['ok' => false, 'msg' => 'El parte ya está validado y no puede editarse.', 'type' => 'error'];
        $pdo->prepare("UPDATE go_partes SET trabajador_id=?, obra_id=?, fecha=?, horas=?, tareas=?, materiales=?, observaciones=? WHERE id=?")
            ->execute([$trab, $obra, $fecha, $horas, $tareas, $mats, $obs, $id]);
        go_audit('rrhh', 'go_partes', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO go_partes (trabajador_id, obra_id, fecha, horas, tareas, materiales, observaciones, estado) VALUES (?,?,?,?,?,?,?, 'pendiente')")
            ->execute([$trab, $obra, $fecha, $horas, $tareas, $mats, $obs]);
        $id = (int)$pdo->lastInsertId();
        go_audit('rrhh', 'go_partes', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parte guardado.', 'type' => 'success', 'id' => $id];
