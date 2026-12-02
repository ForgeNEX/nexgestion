<?php
/** NEX Obras · gob_rrhh · Alta/edición de trabajador (gob_trabajadores). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajadores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$cat    = trim((string)($_POST['categoria'] ?? 'peon'));
$coste  = gob_dec($_POST['coste_hora'] ?? null) ?? 0.0;
$tel    = trim((string)($_POST['telefono'] ?? '')) ?: null;
$email  = trim((string)($_POST['email'] ?? '')) ?: null;
$estado = (string)($_POST['estado'] ?? 'activo');
$alta   = trim((string)($_POST['fecha_alta'] ?? '')) ?: null;
$jefe   = !empty($_POST['es_jefe_obra']) ? 1 : 0;

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';
if (!isset(gobh_estados_trabajador()[$estado])) $estado = 'activo';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE gob_trabajadores SET nombre=?, categoria=?, coste_hora=?, telefono=?, email=?, estado=?, fecha_alta=?, es_jefe_obra=? WHERE id=?")
            ->execute([$nombre, $cat, $coste, $tel, $email, $estado, $alta, $jefe, $id]);
        gob_audit('rrhh', 'gob_trabajadores', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO gob_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$nombre, $cat, $coste, $tel, $email, $estado, $alta ?: date('Y-m-d'), $jefe]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('rrhh', 'gob_trabajadores', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Trabajador guardado.', 'type' => 'success', 'id' => $id];
