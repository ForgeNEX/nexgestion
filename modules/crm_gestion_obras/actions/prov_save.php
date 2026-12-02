<?php
/** prov_save · Alta/edición de proveedor (modal fetch JSON). Valida nombre y
 *  rangos 1-5 de puntualidad/calidad; audita crear/editar. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proveedores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$email  = trim((string)($_POST['email'] ?? ''));
$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email no válido.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

$punt = min(5, max(1, (int)($_POST['puntualidad'] ?? 3)));
$cal  = min(5, max(1, (int)($_POST['calidad'] ?? 3)));
$estado = (string)($_POST['estado'] ?? 'activo');
if (!isset(go_estados_proveedor()[$estado])) $estado = 'activo';

$vals = [
    $nombre,
    trim((string)($_POST['razon_social'] ?? '')) ?: null,
    trim((string)($_POST['nif'] ?? '')) ?: null,
    trim((string)($_POST['telefono'] ?? '')) ?: null,
    $email ?: null,
    trim((string)($_POST['condiciones_pago'] ?? '')) ?: null,
    $punt, $cal, $estado,
];

try {
    if ($id > 0) {
        if (!go_fetch('go_proveedores', $id)) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
        $pdo->prepare('UPDATE go_proveedores SET nombre=?, razon_social=?, nif=?, telefono=?, email=?, condiciones_pago=?, puntualidad=?, calidad=?, estado=? WHERE id=?')
            ->execute(array_merge($vals, [$id]));
        go_audit('compras', 'go_proveedores', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO go_proveedores (nombre, razon_social, nif, telefono, email, condiciones_pago, puntualidad, calidad, estado) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute($vals);
        $id = (int)$pdo->lastInsertId();
        go_audit('compras', 'go_proveedores', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Proveedor guardado.', 'type' => 'success'];
