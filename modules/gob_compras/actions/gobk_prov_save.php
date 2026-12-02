<?php
/** prov_save · Alta/edición de proveedor (modal fetch JSON). Valida nombre y
 *  rangos 1-5 de puntualidad/calidad; audita crear/editar. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_proveedores.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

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
if (!isset(gobk_estados_proveedor()[$estado])) $estado = 'activo';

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
        if (!gob_fetch('gob_proveedores', $id)) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
        $pdo->prepare('UPDATE gob_proveedores SET nombre=?, razon_social=?, nif=?, telefono=?, email=?, condiciones_pago=?, puntualidad=?, calidad=?, estado=? WHERE id=?')
            ->execute(array_merge($vals, [$id]));
        gob_audit('compras', 'gob_proveedores', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_proveedores (nombre, razon_social, nif, telefono, email, condiciones_pago, puntualidad, calidad, estado) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute($vals);
        $id = (int)$pdo->lastInsertId();
        gob_audit('compras', 'gob_proveedores', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'id' => $id, 'msg' => 'Proveedor guardado.', 'type' => 'success'];
