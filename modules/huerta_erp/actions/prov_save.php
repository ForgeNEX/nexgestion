<?php
/** prov_save · Alta/edición de proveedor (modal fetch JSON). Valida nombre y
 *  rangos 1-5 de puntualidad/calidad; audita crear/editar. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proveedores.editar'], ['POST']);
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
if (!isset(hue_estados_proveedor()[$estado])) $estado = 'activo';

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
        if (!hue_fetch('hue_proveedores', $id)) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
        $pdo->prepare('UPDATE hue_proveedores SET nombre=?, razon_social=?, nif=?, telefono=?, email=?, condiciones_pago=?, puntualidad=?, calidad=?, estado=? WHERE id=?')
            ->execute(array_merge($vals, [$id]));
        hue_audit('compras', 'hue_proveedores', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO hue_proveedores (nombre, razon_social, nif, telefono, email, condiciones_pago, puntualidad, calidad, estado) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute($vals);
        $id = (int)$pdo->lastInsertId();
        hue_audit('compras', 'hue_proveedores', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Proveedor guardado.', 'type' => 'success'];
