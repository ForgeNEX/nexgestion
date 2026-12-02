<?php
/** Grupo Huerta · Alta/edición de trabajador (hue_trabajadores). user_id = usuario
 *  del CRM que ficha en el fichador del core (enlace de solo lectura para horas). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajadores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$cat    = trim((string)($_POST['categoria'] ?? 'peon'));
$coste  = hue_dec($_POST['coste_hora'] ?? null) ?? 0.0;
$tel    = trim((string)($_POST['telefono'] ?? '')) ?: null;
$email  = trim((string)($_POST['email'] ?? '')) ?: null;
$estado = (string)($_POST['estado'] ?? 'activo');
$alta   = trim((string)($_POST['fecha_alta'] ?? '')) ?: null;
$jefe   = !empty($_POST['es_jefe_obra']) ? 1 : 0;
$userId = (int)($_POST['user_id'] ?? 0) ?: null;

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';
if (!isset(hue_estados_trabajador()[$estado])) $estado = 'activo';
if ($userId && !hue_fetch('users', $userId)) $errors['user_id'] = 'El usuario seleccionado no existe.';
if ($userId) {
    $stU = $pdo->prepare('SELECT nombre FROM hue_trabajadores WHERE user_id = ? AND id <> ? LIMIT 1');
    $stU->execute([$userId, $id]);
    $otro = $stU->fetchColumn();
    if ($otro) $errors['user_id'] = 'Ese usuario ya está enlazado con ' . $otro . '.';
}
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_trabajadores SET nombre=?, categoria=?, coste_hora=?, telefono=?, email=?, estado=?, fecha_alta=?, es_jefe_obra=?, user_id=? WHERE id=?")
            ->execute([$nombre, $cat, $coste, $tel, $email, $estado, $alta, $jefe, $userId, $id]);
        hue_audit('rrhh', 'hue_trabajadores', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO hue_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra, user_id) VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$nombre, $cat, $coste, $tel, $email, $estado, $alta ?: date('Y-m-d'), $jefe, $userId]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('rrhh', 'hue_trabajadores', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Trabajador guardado.', 'type' => 'success', 'id' => $id];
