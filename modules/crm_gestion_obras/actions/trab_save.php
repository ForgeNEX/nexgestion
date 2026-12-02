<?php
/** CORECONS · Alta/edición de trabajador (go_trabajadores). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_trabajadores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$cat    = trim((string)($_POST['categoria'] ?? 'peon'));
$coste  = go_dec($_POST['coste_hora'] ?? null) ?? 0.0;
$tel    = trim((string)($_POST['telefono'] ?? '')) ?: null;
$email  = trim((string)($_POST['email'] ?? '')) ?: null;
$estado = (string)($_POST['estado'] ?? 'activo');
$alta   = trim((string)($_POST['fecha_alta'] ?? '')) ?: null;
$jefe   = !empty($_POST['es_jefe_obra']) ? 1 : 0;

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';
if (!isset(go_estados_trabajador()[$estado])) $estado = 'activo';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE go_trabajadores SET nombre=?, categoria=?, coste_hora=?, telefono=?, email=?, estado=?, fecha_alta=?, es_jefe_obra=? WHERE id=?")
            ->execute([$nombre, $cat, $coste, $tel, $email, $estado, $alta, $jefe, $id]);
        go_audit('rrhh', 'go_trabajadores', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO go_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$nombre, $cat, $coste, $tel, $email, $estado, $alta ?: date('Y-m-d'), $jefe]);
        $id = (int)$pdo->lastInsertId();
        go_audit('rrhh', 'go_trabajadores', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Trabajador guardado.', 'type' => 'success', 'id' => $id];
